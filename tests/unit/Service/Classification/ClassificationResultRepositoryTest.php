<?php

/**
 * Tests for ClassificationResultRepository
 *
 * The uuid a caller updates is kept when the engine answers without one, and
 * a count answer from the slug search reads as no records.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Classification
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Classification;

use OCA\Filinq\Service\Classification\ClassificationResultRepository;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ClassificationResultRepository::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class ClassificationResultRepositoryTest extends TestCase {

	/**
	 * The repository over an object service double.
	 *
	 * @param ObjectService $objects The object service.
	 *
	 * @return ClassificationResultRepository
	 */
	private function repository(ObjectService $objects): ClassificationResultRepository {
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);

		return new ClassificationResultRepository(objectResolver: $resolver);

	}//end repository()

	/**
	 * An update whose stored answer carries no uuid keeps the uuid that was updated.
	 *
	 * @return void
	 */
	public function testAnUpdateKeepsItsUuidWhenTheAnswerHasNone(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('saveObject')->willReturn(['status' => 'suggested']);

		$saved = $this->repository(objects: $objects)->save(record: ['uuid' => 'ignored', 'status' => 'suggested'], uuid: 'res-1');

		$this->assertSame(['status' => 'suggested', 'uuid' => 'res-1'], $saved);

	}//end testAnUpdateKeepsItsUuidWhenTheAnswerHasNone()

	/**
	 * A create whose answer carries no uuid stays without one.
	 *
	 * @return void
	 */
	public function testACreateWithoutAnAnsweredUuidStaysEmpty(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturn([]);

		$this->assertSame(['uuid' => ''], $this->repository(objects: $objects)->save(record: ['status' => 'suggested']));

	}//end testACreateWithoutAnAnsweredUuidStaysEmpty()

	/**
	 * A count instead of rows from the slug search is no records, so no active record either.
	 *
	 * @return void
	 */
	public function testACountAnswerIsNoRecords(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjectsBySlug')->willReturn(3);

		$repository = $this->repository(objects: $objects);

		$this->assertSame([], $repository->search(filters: ['fileId' => 9]));
		$this->assertNull($repository->activeFor(fileId: 9));

	}//end testACountAnswerIsNoRecords()
}//end class
