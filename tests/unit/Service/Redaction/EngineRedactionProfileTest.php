<?php

/**
 * filinq's Woo profile in OpenRegister's redaction policy: reading it once,
 * the reads that answer nothing, and writing it with and without a known uuid.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\EngineRedactionProfile;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for EngineRedactionProfile.
 */
#[CoversClass(EngineRedactionProfile::class)]
#[UsesClass(SystemContextSeam::class)]
class EngineRedactionProfileTest extends TestCase {

	/**
	 * The stored app config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The object service double.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Fresh doubles; the object service runs system operations directly.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$this->logger = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * The profile over a locator answering the given service.
	 *
	 * @param mixed $service What the locator answers, or a Throwable it throws.
	 *
	 * @return EngineRedactionProfile
	 */
	private function profile(mixed $service): EngineRedactionProfile {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default)
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->config[$key] = $value;
				return true;
			}
		);
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		if ($service instanceof \Throwable) {
			$locator->method('get')->willThrowException($service);
		} else {
			$locator->method('get')->willReturn($service);
		}

		return new EngineRedactionProfile(appConfig: $appConfig, locator: $locator, logger: $this->logger);

	}//end profile()

	/**
	 * Without a stored uuid, or without OpenRegister, there is no profile and nothing is written.
	 *
	 * @return void
	 */
	public function testNoUuidOrNoEngineReadsNothing(): void {
		$this->objects->expects($this->never())->method('find');
		$this->assertNull($this->profile($this->objects)->read());

		$this->config[EngineRedactionProfile::UUID_KEY] = 'p-1';
		$this->assertNull($this->profile(new \stdClass())->read());
		$this->assertFalse($this->profile(new \stdClass())->write(['anonymize' => ['PERSON'], 'keep' => []]));
		$this->assertNull($this->profile(new RuntimeException('not installed'))->read());

	}//end testNoUuidOrNoEngineReadsNothing()

	/**
	 * A failing read is logged and answers null, and is read only once.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedOnce(): void {
		$this->config[EngineRedactionProfile::UUID_KEY] = 'p-1';
		$this->objects->expects($this->once())->method('find')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')->with('EngineRedactionProfile: the profile could not be read', ['error' => 'db down']);

		$profile = $this->profile($this->objects);
		$this->assertNull($profile->read());
		$this->assertNull($profile->read());

	}//end testAFailingReadIsLoggedOnce()

	/**
	 * A stored row is read as its two lists; a switched-off or malformed one is no profile.
	 *
	 * @return void
	 */
	public function testAStoredRowIsReadAndABadOneIsNot(): void {
		$this->config[EngineRedactionProfile::UUID_KEY] = 'p-1';
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['redact' => ['PERSON', 7], 'keep' => ['ORG'], 'active' => true]);
		$this->objects->method('find')->willReturn($entity);

		$this->assertSame(['anonymize' => ['PERSON', '7'], 'keep' => ['ORG']], $this->profile($this->objects)->read());

		$off = $this->createMock(ObjectEntityInterface::class);
		$off->method('getObject')->willReturn(['redact' => [], 'keep' => [], 'active' => false]);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objects->method('find')->willReturn($off);
		$this->assertNull($this->profile($objects)->read());

		$garbage = $this->createMock(ObjectServiceInterface::class);
		$garbage->method('runAsSystem')->willReturn('not a row');
		$this->assertNull($this->profile($garbage)->read());

	}//end testAStoredRowIsReadAndABadOneIsNot()

	/**
	 * A failing save is logged and leaves the stored uuid alone.
	 *
	 * @return void
	 */
	public function testAFailingWriteIsLogged(): void {
		$this->objects->method('saveObject')->willThrowException(new RuntimeException('forbidden'));
		$this->logger->expects($this->once())->method('warning')->with('EngineRedactionProfile: the profile could not be written', ['error' => 'forbidden']);

		$this->assertFalse($this->profile($this->objects)->write(['anonymize' => ['PERSON'], 'keep' => ['ORG']]));
		$this->assertSame([], $this->config);

	}//end testAFailingWriteIsLogged()

	/**
	 * A known uuid is saved in place, the uuid OpenRegister returns is stored,
	 * and the written profile is what read() answers next without a lookup.
	 *
	 * @return void
	 */
	public function testAWriteUpdatesInPlaceAndCachesTheProfile(): void {
		$this->config[EngineRedactionProfile::UUID_KEY] = 'p-1';
		$saved = $this->createMock(ObjectEntityInterface::class);
		$saved->method('getUuid')->willReturn('p-2');
		$this->objects->expects($this->once())->method('saveObject')->with(
			$this->callback(static fn (array $data): bool => $data['redact'] === ['PERSON'] && $data['keep'] === ['ORG'] && $data['name'] === EngineRedactionProfile::NAME),
			$this->callback(static fn (ObjectSaveOptions $options): bool => $options->uuid === 'p-1' && $options->target->schema === EngineRedactionProfile::SCHEMA)
		)->willReturn($saved);
		$this->objects->expects($this->never())->method('find');

		$profile = $this->profile($this->objects);
		$this->assertTrue($profile->write(['anonymize' => ['x' => 'PERSON'], 'keep' => ['ORG']]));
		$this->assertSame('p-2', $this->config[EngineRedactionProfile::UUID_KEY]);
		$this->assertSame(['anonymize' => ['PERSON'], 'keep' => ['ORG']], $profile->read());

	}//end testAWriteUpdatesInPlaceAndCachesTheProfile()
}//end class
