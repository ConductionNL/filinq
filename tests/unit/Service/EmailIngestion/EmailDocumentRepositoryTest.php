<?php

/**
 * Unit tests for EmailDocumentRepository: rows without a uuid, missing rows
 * and a search that answers no list.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\EmailIngestion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\EmailIngestion;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\EmailIngestion\EmailDocumentRepository;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The repository fills in the uuid it was asked about, and reads odd answers as nothing.
 */
#[CoversClass(EmailDocumentRepository::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class EmailDocumentRepositoryTest extends TestCase {

	/**
	 * The repository over an object service double.
	 *
	 * @param ObjectService&MockObject $objects The object service.
	 *
	 * @return EmailDocumentRepository
	 */
	private function repository(ObjectService $objects): EmailDocumentRepository {
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);

		return new EmailDocumentRepository(objectResolver: $resolver);
	}

	/**
	 * A saved or found row without a uuid carries the uuid it was saved or found under.
	 *
	 * @return void
	 */
	public function testTheKnownUuidFillsARowWithoutOne(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturn(['status' => 'filed']);
		$objects->method('find')->willReturnCallback(static fn (string $id = ''): ?array => ($id === 'e-1' ? ['status' => 'filed'] : null));
		$repository = $this->repository($objects);

		$this->assertSame('e-1', $repository->save(record: ['uuid' => 'ignored', 'status' => 'filed'], uuid: 'e-1')['uuid']);
		$this->assertSame('e-1', $repository->findByUuid(uuid: 'e-1')['uuid']);
		$this->assertNull($repository->findByUuid(uuid: 'e-2'));
	}

	/**
	 * A search that answers a count rather than rows is no rows.
	 *
	 * @return void
	 */
	public function testASearchWithoutRowsIsEmpty(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('searchObjectsBySlug')->willReturn(0);

		$this->assertSame([], $this->repository($objects)->search(filters: ['status' => 'failed']));
	}

	/**
	 * Without a hash match and without a Message-ID there is no duplicate, after one search only.
	 *
	 * @return void
	 */
	public function testNoMessageIdMeansNoSecondLookup(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturn([]);

		$this->assertNull($this->repository($objects)->findFiledDuplicate(dossierRef: 'd-1', contentHash: 'abc', messageId: ''));
	}
}
