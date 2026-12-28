<?php

/**
 * Unit tests for LegalHoldCaseRepository.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\LegalHold
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-09-29-e-discovery-legal-hold/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\LegalHold;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\LegalHold\LegalHoldCaseRepository;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The hold register: filters decide, failures are raised, a uuid-less save is refused.
 */
#[CoversClass(LegalHoldCaseRepository::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class LegalHoldCaseRepositoryTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The repository under test.
	 *
	 * @return LegalHoldCaseRepository
	 */
	private function repository(): LegalHoldCaseRepository {
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);

		return new LegalHoldCaseRepository($resolver);

	}//end repository()

	/**
	 * Build the object service double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectService::class);

	}//end setUp()

	/**
	 * An empty id finds nothing without reading; a case that does not match a filter is dropped.
	 *
	 * @return void
	 */
	public function testFiltersDecideAndAnEmptyIdFindsNothing(): void {
		$this->objects->expects($this->once())->method('searchObjectsBySlug')->willReturn(
			[
				['uuid' => 'c-1', 'status' => 'active'],
				['uuid' => 'c-2', 'status' => 'released'],
			]
		);
		$repository = $this->repository();

		$this->assertNull($repository->find(uuid: ''));
		$this->assertSame(['c-1'], array_column($repository->search(filters: ['status' => 'active']), 'uuid'));

	}//end testFiltersDecideAndAnEmptyIdFindsNothing()

	/**
	 * A register that cannot be read is raised with its cause.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterIsRaised(): void {
		$cause = new RuntimeException('db gone');
		$this->objects->method('searchObjectsBySlug')->willThrowException($cause);

		try {
			$this->repository()->search(filters: []);
			$this->fail('The failure must be raised.');
		} catch (RuntimeException $e) {
			$this->assertSame('The hold register could not be read: db gone', $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}

	}//end testAnUnreadableRegisterIsRaised()

	/**
	 * A save OpenRegister answers without a uuid is refused.
	 *
	 * @return void
	 */
	public function testASaveWithoutAUuidIsRefused(): void {
		$stored = $this->createMock(ObjectEntity::class);
		$stored->method('getObject')->willReturn(['name' => 'Bezwaar']);
		$stored->method('getUuid')->willReturn(null);
		$this->objects->method('saveObject')->willReturn($stored);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister stored the hold case without a uuid.');
		$this->repository()->save(['name' => 'Bezwaar']);

	}//end testASaveWithoutAUuidIsRefused()

	/**
	 * A save OpenRegister fails on is raised with the cause attached.
	 *
	 * @return void
	 */
	public function testAFailedSaveIsRaisedWithItsCause(): void {
		$cause = new RuntimeException('db gone');
		$this->objects->method('saveObject')->willThrowException($cause);

		try {
			$this->repository()->save(['name' => 'Bezwaar']);
			$this->fail(message: 'The failed save should have been raised.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'The hold case could not be saved: db gone', actual: $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}

	}//end testAFailedSaveIsRaisedWithItsCause()
}//end class
