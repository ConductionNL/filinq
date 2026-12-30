<?php

/**
 * Unit tests for CustomDictionaryDetectionRunner's early exits
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-23-custom-dictionary-recognition/specs/custom-dictionary-recognition/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\CustomDictionaryDetectionRunner;
use OCA\Filinq\Service\CustomDictionaryMatchService;
use OCA\Filinq\Service\CustomDictionaryService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Nothing to match, nothing to scan, or no OpenRegister: the runner stops early.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(CustomDictionaryDetectionRunner::class)]
class CustomDictionaryDetectionRunnerTest extends TestCase {

	/**
	 * A dictionary service answering the given active dictionaries.
	 *
	 * @param array<int, array<string, mixed>> $dictionaries The active dictionaries.
	 *
	 * @return CustomDictionaryService
	 */
	private function dictionaries(array $dictionaries): CustomDictionaryService {
		$service = $this->createMock(CustomDictionaryService::class);
		$service->method('listActiveDictionariesForDetection')->willReturn($dictionaries);

		return $service;

	}//end dictionaries()

	/**
	 * The app manager, with or without OpenRegister.
	 *
	 * @param bool $installed Whether OpenRegister is installed.
	 *
	 * @return IAppManager
	 */
	private function apps(bool $installed): IAppManager {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installed === true ? ['openregister'] : ['files']);

		return $apps;

	}//end apps()

	/**
	 * Without active dictionaries nothing in OpenRegister is touched.
	 *
	 * @return void
	 */
	public function testNoActiveDictionaryRunsNothing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$runner = new CustomDictionaryDetectionRunner(new NullLogger(), $container, $this->apps(true), $this->dictionaries([]), new CustomDictionaryMatchService());

		$this->assertNull($runner->run(fileId: 7, entityTypeWhitelist: null));

	}//end testNoActiveDictionaryRunsNothing()

	/**
	 * A file without chunks stops before any relation is cleared.
	 *
	 * @return void
	 */
	public function testAFileWithoutChunksStopsBeforeTheRelations(): void {
		$chunkMapper = new class {
			/**
			 * The calls made.
			 *
			 * @var list<string>
			 */
			public array $calls = [];

			/**
			 * The chunks of a source.
			 *
			 * @param string $type The source type.
			 * @param int $id The source id.
			 *
			 * @return array<int, object>
			 */
			public function findBySource(string $type, int $id): array {
				$this->calls[] = $type . ':' . $id;
				return [];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with('OCA\OpenRegister\Files\Db\ChunkMapper')->willReturn($chunkMapper);
		$runner = new CustomDictionaryDetectionRunner(
			new NullLogger(),
			$container,
			$this->apps(true),
			$this->dictionaries([['matchMode' => 'caseInsensitive', 'terms' => [['value' => 'Karekiet']]]]),
			new CustomDictionaryMatchService()
		);

		$this->assertNull($runner->run(fileId: 7, entityTypeWhitelist: null));
		$this->assertSame(['file:7'], $chunkMapper->calls);

	}//end testAFileWithoutChunksStopsBeforeTheRelations()

	/**
	 * Without OpenRegister the run reports a warning instead of throwing.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheRunWarns(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$runner = new CustomDictionaryDetectionRunner(
			new NullLogger(),
			$container,
			$this->apps(false),
			$this->dictionaries([['matchMode' => 'caseInsensitive', 'terms' => [['value' => 'Karekiet']]]]),
			new CustomDictionaryMatchService()
		);

		$this->assertSame(
			'Custom dictionary matching did not run: OCA\OpenRegister\Files\Db\ChunkMapper is not available.',
			$runner->run(fileId: 7, entityTypeWhitelist: null)
		);

	}//end testWithoutOpenRegisterTheRunWarns()
}//end class
