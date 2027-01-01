<?php

/**
 * The status list says whether a filed email has its PDF copy, and a retry that made none is a refusal.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-email-ingestion-page-is-manifest-config
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\EmailIngestionController;
use OCA\Filinq\Kernel\Contracts\EmailDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionSettingsInterface;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The conversion state on the list and the retry answer.
 */
class EmailIngestionControllerConversionTest extends TestCase {
	/**
	 * The ingestion service.
	 *
	 * @var EmailIngestionServiceInterface&MockObject
	 */
	private EmailIngestionServiceInterface&MockObject $ingestion;

	/**
	 * The email records.
	 *
	 * @var EmailDocumentRepositoryInterface&MockObject
	 */
	private EmailDocumentRepositoryInterface&MockObject $repository;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->ingestion = $this->createMock(type: EmailIngestionServiceInterface::class);
		$this->repository = $this->createMock(type: EmailDocumentRepositoryInterface::class);

	}//end setUp()

	/**
	 * The controller over the doubles.
	 *
	 * @return EmailIngestionController
	 */
	private function controller(): EmailIngestionController {
		return new EmailIngestionController(
			appName: 'filinq',
			request: $this->createMock(type: IRequest::class),
			ingestion: $this->ingestion,
			repository: $this->repository,
			settings: $this->createMock(type: EmailIngestionSettingsInterface::class),
			logger: $this->createMock(type: LoggerInterface::class),
		);

	}//end controller()

	/**
	 * A filed email says converted or not-converted; any other status says nothing.
	 *
	 * @return void
	 */
	public function testTheListSaysWhetherAFiledEmailHasItsPdfCopy(): void {
		$this->repository->method('search')->willReturn(
			[
				['uuid' => 'a', 'status' => 'filed', 'pdfFileRef' => '12', 'ingestedAt' => '2027-01-01T10:00:00+00:00'],
				['uuid' => 'b', 'status' => 'filed', 'pdfFileRef' => null, 'ingestedAt' => '2027-01-01T09:00:00+00:00'],
				['uuid' => 'c', 'status' => 'failed', 'ingestedAt' => '2027-01-01T08:00:00+00:00'],
				['uuid' => 'd', 'status' => 'received', 'ingestedAt' => '2027-01-01T07:00:00+00:00'],
			]
		);

		$rows = $this->controller()->index()->getData()['results'];

		$this->assertSame(
			expected: ['a' => 'converted', 'b' => 'not-converted', 'c' => '', 'd' => ''],
			actual: array_column(array: $rows, column_key: 'conversion', index_key: 'uuid')
		);

	}//end testTheListSaysWhetherAFiledEmailHasItsPdfCopy()

	/**
	 * A retry that made no PDF copy is a 409 with the reason, not a success.
	 *
	 * @return void
	 */
	public function testARetryThatMadeNoPdfIsRefused(): void {
		$this->ingestion->method('retryConversion')->willReturn(['uuid' => 'b', 'status' => 'filed', 'pdfFileRef' => '']);

		$response = $this->controller()->retry(uuid: 'b');

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'The email is still not converted. Try again later.'], actual: $response->getData());

	}//end testARetryThatMadeNoPdfIsRefused()

	/**
	 * A retry that made the PDF copy answers the record.
	 *
	 * @return void
	 */
	public function testARetryThatMadeThePdfAnswersTheRecord(): void {
		$this->ingestion->method('retryConversion')->willReturn(['uuid' => 'b', 'status' => 'filed', 'pdfFileRef' => '202']);

		$response = $this->controller()->retry(uuid: 'b');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: '202', actual: $response->getData()['pdfFileRef']);

	}//end testARetryThatMadeThePdfAnswersTheRecord()
}//end class
