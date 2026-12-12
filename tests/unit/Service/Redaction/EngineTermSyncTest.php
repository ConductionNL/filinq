<?php

/**
 * A rule deleted in filinq is switched off in OpenRegister; a failed sync never breaks the officer's save.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\EngineTermSync;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for EngineTermSync.
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class EngineTermSyncTest extends TestCase {

	/**
	 * The engine's copy of a deleted filinq rule is saved with `active: false`, under its own uuid.
	 *
	 * @return void
	 */
	public function testADeletedRuleIsSwitchedOffInTheEngine(): void {
		$saved = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			static fn (string $registerSlug, string $schemaSlug, array $filters = []): array => [
				['@self' => ['id' => 'tr-1'], 'list' => 'always', 'source' => 'p-1', 'matchRules' => [['type' => 'exact', 'value' => 'X']], 'active' => true],
				['@self' => ['id' => 'tr-2'], 'list' => 'always', 'source' => 'p-other', 'active' => true],
			]
		);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntityInterface {
				$saved[(string)$options->uuid] = $object;
				return $this->createMock(originalClassName: ObjectEntityInterface::class);
			}
		);

		$this->assertTrue(condition: $this->sync(objects: $objects)->retire(uuid: 'p-1'));
		$this->assertSame(expected: ['tr-1'], actual: array_keys($saved), message: 'Only the copy of the deleted rule is touched.');
		$this->assertFalse(condition: $saved['tr-1']['active']);
		$this->assertSame(expected: 'p-1', actual: $saved['tr-1']['source']);
		$this->assertArrayNotHasKey(key: '@self', array: $saved['tr-1']);
		$this->assertFalse(condition: $this->sync(objects: $objects)->retire(uuid: ''));
	}//end testADeletedRuleIsSwitchedOffInTheEngine()

	/**
	 * Without OpenRegister nothing is imported or retired, and a save is not broken by it.
	 *
	 * @return void
	 */
	public function testWithoutTheEngineNothingBreaks(): void {
		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willThrowException(new RuntimeException('not available'));
		$sync = new EngineTermSync(locator: $locator, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertNull(actual: $sync->import());
		$this->assertFalse(condition: $sync->retire(uuid: 'p-1'));
		$sync->afterSave();
	}//end testWithoutTheEngineNothingBreaks()

	/**
	 * A failing import after a save is logged, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingImportAfterASaveIsLogged(): void {
		$importer = new class() {
			/**
			 * @return array<string, mixed>
			 */
			public function import(): array {
				throw new RuntimeException('database gone');
			}
		};
		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($importer);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		(new EngineTermSync(locator: $locator, logger: $logger))->afterSave();
	}//end testAFailingImportAfterASaveIsLogged()

	/**
	 * The sync over one object service.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 *
	 * @return EngineTermSync
	 */
	private function sync(ObjectServiceInterface $objects): EngineTermSync {
		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($objects);
		return new EngineTermSync(locator: $locator, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end sync()

	/**
	 * An importer without import(), or one answering no array, reads as no import.
	 *
	 * @return void
	 */
	public function testAnImporterThatIsNotOneReadsAsNoImport(): void {
		$scalar = new class() {
			/**
			 * @return string
			 */
			public function import(): string {
				return 'done';
			}
		};
		$counted = new class() {
			/**
			 * @return array<string, mixed>
			 */
			public function import(): array {
				return ['created' => '2', 'skipped' => ['p-1', 7]];
			}
		};

		$this->assertNull(actual: $this->syncOver(service: new \stdClass())->import());
		$this->assertNull(actual: $this->syncOver(service: $scalar)->import());
		$this->assertSame(
			expected: ['created' => 2, 'updated' => 0, 'unchanged' => 0, 'skipped' => ['p-1']],
			actual: $this->syncOver(service: $counted)->import()
		);
		$this->assertFalse(condition: $this->syncOver(service: new \stdClass())->retire(uuid: 'p-1'), message: 'No object service, nothing retired.');
	}//end testAnImporterThatIsNotOneReadsAsNoImport()

	/**
	 * Serializable rows are read through jsonSerialize; rows that are no array are skipped.
	 *
	 * @return void
	 */
	public function testSerializableRowsAreReadAndScalarsSkipped(): void {
		$saved = [];
		$row = new class() implements \JsonSerializable {
			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'tr-9', 'source' => 'p-1'];
			}
		};
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objects->method('searchObjectsBySlug')->willReturn(['not a row', $row]);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$saved): ObjectEntityInterface {
				$saved[(string)$options->uuid] = $object;
				return $this->createMock(originalClassName: ObjectEntityInterface::class);
			}
		);

		$this->assertTrue(condition: $this->sync(objects: $objects)->retire(uuid: 'p-1'));
		$this->assertSame(expected: ['tr-9' => ['source' => 'p-1', 'active' => false]], actual: $saved);
	}//end testSerializableRowsAreReadAndScalarsSkipped()

	/**
	 * The sync over a locator answering one service for every name.
	 *
	 * @param object $service The service.
	 *
	 * @return EngineTermSync
	 */
	private function syncOver(object $service): EngineTermSync {
		$locator = $this->createMock(originalClassName: OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($service);
		return new EngineTermSync(locator: $locator, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end syncOver()
}//end class
