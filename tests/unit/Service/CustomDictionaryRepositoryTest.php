<?php

/**
 * Unit tests for CustomDictionaryRepository
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\CustomDictionaryRepository;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for CustomDictionaryRepository
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(CustomDictionaryRepository::class)]
#[UsesClass(SlugSearch::class)]
class CustomDictionaryRepositoryTest extends TestCase {

	/**
	 * The OpenRegister object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * The repository under test.
	 *
	 * @var CustomDictionaryRepository
	 */
	private CustomDictionaryRepository $repository;

	/**
	 * Build the repository over a mocked object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectService::class);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objects);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->repository = new CustomDictionaryRepository(settingsService: $settings, logger: $this->logger);

	}//end setUp()

	/**
	 * A count answer from the slug search is an empty list.
	 *
	 * @return void
	 */
	public function testListBySchemaAnswersEmptyForACount(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn(7);

		$this->assertSame([], $this->repository->listBySchema(schema: 'customDictionary'));

	}//end testListBySchemaAnswersEmptyForACount()

	/**
	 * Rows are serialised or kept; unrecognised values are skipped.
	 *
	 * @return void
	 */
	public function testListBySchemaKeepsRecognisableRows(): void {
		$entity = new class () implements \JsonSerializable {
			/**
			 * Serialise.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'e'];
			}
		};
		$this->objects->expects($this->once())->method('searchObjectsBySlug')
			->with('filinq', 'customDictionary')
			->willReturn([$entity, ['id' => 'a'], 'junk', 5]);

		$this->assertSame([['id' => 'e'], ['id' => 'a']], $this->repository->listBySchema(schema: 'customDictionary'));

	}//end testListBySchemaKeepsRecognisableRows()

	/**
	 * A missing record is null; a found one is serialised or cast.
	 *
	 * @return void
	 */
	public function testFindOne(): void {
		$row = new \stdClass();
		$row->id = 'cast';
		$this->objects->method('find')->willReturnOnConsecutiveCalls(null, $row);

		$this->assertNull($this->repository->findOne(schema: 'customDictionary', uuid: 'x'));
		$this->assertSame(['id' => 'cast'], $this->repository->findOne(schema: 'customDictionary', uuid: 'y'));

	}//end testFindOne()

	/**
	 * A failed save is logged and rethrown.
	 *
	 * @return void
	 */
	public function testSaveFailureIsLoggedAndRethrown(): void {
		$this->objects->method('saveObject')->willThrowException(new Exception('disk full'));
		$this->logger->expects($this->once())->method('error')
			->with(
				'CustomDictionaryRepository: save failed',
				['schema' => 'customDictionary', 'uuid' => 'u-1', 'error' => 'disk full']
			);

		$this->expectExceptionMessage('disk full');
		$this->repository->save(schema: 'customDictionary', data: ['term' => 'x'], uuid: 'u-1');

	}//end testSaveFailureIsLoggedAndRethrown()

	/**
	 * Deletion names the record and the register/schema, with RBAC off.
	 *
	 * @return void
	 */
	public function testDeleteNamesTheRecord(): void {
		$this->objects->expects($this->once())->method('deleteObject')
			->with(
				$this->callback(
					static fn (ObjectDeletion $deletion): bool => $deletion->uuid === 'u-2'
						&& $deletion->target->register === 'filinq'
						&& $deletion->target->schema === 'customDictionaryEntry'
				),
				false,
				false
			)
			->willReturn(true);

		$this->repository->delete(schema: 'customDictionaryEntry', uuid: 'u-2');

	}//end testDeleteNamesTheRecord()
}//end class
