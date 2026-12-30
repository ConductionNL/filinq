<?php

/**
 * Unit tests for TemplateService's edit locks and duplication
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Service;

use DateTime;
use Exception;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateVersionService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * A live lock held by someone else blocks acquiring and releasing; an expired
 * or unreadable lock does not. Duplicates are saved as a fresh "(kopie)".
 */
#[CoversClass(TemplateService::class)]
#[UsesClass(OpenRegisterResolver::class)]
#[UsesClass(OpenRegisterAccess::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\RegisterOptions::class)]
class TemplateServiceLockTest extends TestCase {

	/**
	 * The fake OpenRegister object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The app config holding the lock timeout.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * The objects saved, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Set up the object service and config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				TestCase::assertSame('reg-t', $register);
				TestCase::assertSame('sch-t', $schema);
				$this->saved[] = $object;

				return $object;
			}
		);

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')
			->with('filinq', 'templates.lock_timeout_minutes', '15')
			->willReturn('15');

	}//end setUp()

	/**
	 * The service, over a stored template.
	 *
	 * @param array<string, mixed>|null $template The stored template, or null for none.
	 * @param TemplateVersionService|null $versions The version service, or a plain double.
	 *
	 * @return TemplateService
	 */
	private function service(?array $template, ?TemplateVersionService $versions = null): TemplateService {
		$this->objectService->method('find')->willReturnCallback(
			static function () use ($template): ?array {
				if ($template === null) {
					throw new DoesNotExistException('nope');
				}

				return $template;
			}
		);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($this->objectService);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getAllSettings')->willReturn(
			['configuration' => ['template_register' => 'reg-t', 'template_schema' => 'sch-t']]
		);

		if ($versions === null) {
			$versions = $this->createMock(TemplateVersionService::class);
			$versions->method('getNextVersionNumber')->willReturn(0);
		}

		return new TemplateService(
			new OpenRegisterAccess($apps, $container),
			new OpenRegisterResolver($settings),
			$versions,
			$this->createMock(IUserSession::class),
			$this->config
		);

	}//end service()

	/**
	 * A lock time the given number of minutes ago.
	 *
	 * @param int $minutes Minutes ago.
	 *
	 * @return string
	 */
	private function minutesAgo(int $minutes): string {
		return (new DateTime('-' . $minutes . ' minutes'))->format('c');

	}//end minutesAgo()

	/**
	 * A template nobody holds is locked by the caller, from now, and the change is stored once.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-acquire-on-an-unlocked-template
	 */
	public function testAnUnlockedTemplateIsLockedByTheCaller(): void {
		$before = new DateTime();

		$locked = $this->service(['id' => 'tpl-1'])->acquireLock('tpl-1', 'alice');

		$this->assertSame('alice', $locked['lockedBy']);
		$at = DateTime::createFromFormat(DATE_ATOM, $locked['lockedAt']);
		$this->assertNotFalse($at, 'lockedAt is an ISO-8601 time');
		$this->assertGreaterThanOrEqual($before->getTimestamp(), $at->getTimestamp());
		$this->assertLessThanOrEqual(time(), $at->getTimestamp());
		$this->assertCount(1, $this->saved);

	}//end testAnUnlockedTemplateIsLockedByTheCaller()

	/**
	 * An unknown template is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownTemplateIsNotFound(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Template not found');
		$this->expectExceptionCode(404);

		$this->service(null)->acquireLock('tpl-1', 'alice');

	}//end testAnUnknownTemplateIsNotFound()

	/**
	 * A live lock of someone else refuses with a 409 naming the holder.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-acquire-when-another-user-holds-a-fresh-lock
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-lock-expiry-helper
	 */
	public function testALiveForeignLockRefusesAcquiring(): void {
		$lockedAt = $this->minutesAgo(5);

		try {
			$this->service(['id' => 'tpl-1', 'lockedBy' => 'bob', 'lockedAt' => $lockedAt])->acquireLock('tpl-1', 'alice');
			$this->fail('A live foreign lock was taken over.');
		} catch (Exception $e) {
			$this->assertSame(409, $e->getCode());
			$this->assertSame(
				['error' => 'Template is locked by another user', 'lockedBy' => 'bob', 'lockedAt' => $lockedAt],
				json_decode($e->getMessage(), true)
			);
			$this->assertSame([], $this->saved);
		}

	}//end testALiveForeignLockRefusesAcquiring()

	/**
	 * An expired foreign lock is taken over by the caller.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-acquire-steals-an-expired-lock
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-lock-expiry-helper
	 */
	public function testAnExpiredLockIsTakenOver(): void {
		$result = $this->service(['id' => 'tpl-1', 'name' => 'Brief', 'lockedBy' => 'bob', 'lockedAt' => $this->minutesAgo(30)])
			->acquireLock('tpl-1', 'alice');

		$this->assertSame('alice', $result['lockedBy']);
		$this->assertSame('tpl-1', $result['id']);
		$this->assertSame('Brief', $result['name']);
		$this->assertCount(1, $this->saved);
		$this->assertLessThan(60, abs((new DateTime())->getTimestamp() - (new DateTime($result['lockedAt']))->getTimestamp()));

	}//end testAnExpiredLockIsTakenOver()

	/**
	 * Releasing someone else's live lock is a 403.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-release-rejected-for-non-holder-of-an-active-lock
	 */
	public function testReleasingAForeignLiveLockIsForbidden(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Cannot release lock held by another user');
		$this->expectExceptionCode(403);

		$this->service(['id' => 'tpl-1', 'lockedBy' => 'bob', 'lockedAt' => $this->minutesAgo(1)])->releaseLock('tpl-1', 'alice');

	}//end testReleasingAForeignLiveLockIsForbidden()

	/**
	 * The holder releases their own lock.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-release-by-the-holder
	 */
	public function testTheHolderReleasesTheirOwnLock(): void {
		$own = $this->service(['id' => 'tpl-1', 'lockedBy' => 'alice', 'lockedAt' => $this->minutesAgo(1)])->releaseLock('tpl-1', 'alice');

		$this->assertNull($own['lockedBy']);
		$this->assertNull($own['lockedAt']);
		$this->assertCount(1, $this->saved);

	}//end testTheHolderReleasesTheirOwnLock()

	/**
	 * Releasing a template that holds no lock writes nothing, so it cannot
	 * write back a stale copy over a publish that landed in between.
	 *
	 * @return void
	 */
	public function testReleasingAnUnlockedTemplateWritesNothing(): void {
		$template = ['id' => 'tpl-3', 'status' => 'published', 'publishedVersion' => 4, 'lockedBy' => null, 'lockedAt' => null];
		$result = $this->service(template: $template)->releaseLock(id: 'tpl-3', userId: 'alice');

		$this->assertSame(expected: $template, actual: $result);
		$this->assertCount(expectedCount: 0, haystack: $this->saved);

	}//end testReleasingAnUnlockedTemplateWritesNothing()

	/**
	 * A lock time that cannot be read counts as expired.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-lock-expiry-helper
	 */
	public function testAnUnreadableLockTimeCountsAsExpired(): void {
		$garbled = $this->service(['id' => 'tpl-2', 'lockedBy' => 'bob', 'lockedAt' => 'not a time'])->releaseLock('tpl-2', 'alice');

		$this->assertNull($garbled['lockedBy']);
		$this->assertSame('tpl-2', $garbled['id']);

	}//end testAnUnreadableLockTimeCountsAsExpired()

	/**
	 * A lock without a lock time is not a live lock, so another user may take it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-lock-expiry-helper
	 */
	public function testALockWithoutATimeIsTakenOver(): void {
		$result = $this->service(['id' => 'tpl-3', 'lockedBy' => 'bob', 'lockedAt' => ''])->acquireLock('tpl-3', 'alice');

		$this->assertSame('alice', $result['lockedBy']);
		$this->assertCount(1, $this->saved);

	}//end testALockWithoutATimeIsTakenOver()

	/**
	 * Duplicating an unknown template propagates the 404 and saves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-duplicate-of-missing-template-returns-404
	 */
	public function testDuplicatingAnUnknownTemplateIsNotFound(): void {
		$service = $this->service(null);

		try {
			$service->duplicateTemplate('missing');
			$this->fail('A missing template must not be duplicated.');
		} catch (Exception $exception) {
			$this->assertSame(404, $exception->getCode());
			$this->assertSame('Template not found', $exception->getMessage());
		}

		$this->assertSame([], $this->saved);

	}//end testDuplicatingAnUnknownTemplateIsNotFound()

	/**
	 * A duplicate carries the content under a "(kopie)" name, with defaults, and no id or lock.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-duplicate-creates-a-new-template-with-copied-content
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-preview-and-duplication
	 */
	public function testDuplicateSavesAFreshCopy(): void {
		$copy = $this->service([
			'id' => 'tpl-1',
			'name' => 'Brief',
			'content' => '<p>Hallo</p>',
			'namespace' => 'filinq',
			'lockedBy' => 'bob',
			'slug' => 'brief',
		])->duplicateTemplate('tpl-1');

		$expected = [
			'name' => 'Brief (kopie)',
			'description' => '',
			'content' => '<p>Hallo</p>',
			'namespace' => 'filinq',
			'format' => 'A4',
			'orientation' => 'P',
			'category' => '',
			'tags' => [],
		];
		$this->assertSame([$expected], $this->saved);
		$this->assertSame($expected, $copy);

	}//end testDuplicateSavesAFreshCopy()

	/**
	 * A copy of a locked, versioned template starts unlocked and with no version snapshot of its own.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-duplicate-does-not-copy-lock-or-version-history
	 */
	public function testADuplicateStartsWithoutLockOrVersionHistory(): void {
		$versions = $this->createMock(TemplateVersionService::class);
		$versions->method('getNextVersionNumber')->willReturn(4);
		foreach ((new \ReflectionClass(TemplateVersionService::class))->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->isConstructor() === false && $method->getName() !== 'getNextVersionNumber') {
				$versions->expects($this->never())->method($method->getName());
			}
		}

		$this->service(
			['id' => 'tpl-1', 'name' => 'Brief', 'content' => '<p>Hallo</p>', 'namespace' => 'filinq', 'lockedBy' => 'bob', 'lockedAt' => $this->minutesAgo(2), 'version' => 3],
			$versions
		)->duplicateTemplate('tpl-1');

		$this->assertCount(1, $this->saved);
		foreach (['id', 'lockedBy', 'lockedAt', 'version'] as $key) {
			$this->assertArrayNotHasKey($key, $this->saved[0], $key);
		}
	}//end testADuplicateStartsWithoutLockOrVersionHistory()

	/**
	 * A duplicate saved as an entity is returned serialised.
	 *
	 * @return void
	 */
	public function testDuplicateSerialisesAnEntityResult(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn(['id' => 'tpl-9', 'name' => 'Brief (kopie)']);

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willReturn($entity);
		$this->objectService = $objectService;

		$copy = $this->service(['id' => 'tpl-1', 'name' => 'Brief', 'namespace' => 'filinq'])->duplicateTemplate('tpl-1');

		$this->assertSame(['id' => 'tpl-9', 'name' => 'Brief (kopie)'], $copy);

	}//end testDuplicateSerialisesAnEntityResult()
}//end class
