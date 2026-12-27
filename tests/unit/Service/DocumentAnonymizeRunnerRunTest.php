<?php

/**
 * Unit tests for DocumentAnonymizeRunner::run()
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\AnonymisationRunRecords;
use OCA\Filinq\Service\AnonymisedPdfOutputService;
use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\AnonymizationResultParser;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\EmlAnonymizationService;
use OCA\Filinq\Service\EmlAnonymizeRequest;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\GrondslagenSummaryAttacher;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\ReplacementVerificationService;
use OCA\Filinq\Service\Support\AnonymisationRecords;
use OCA\Filinq\Service\Support\AnonymisedOutputs;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Unit tests for DocumentAnonymizeRunner::run(): the EML branch, the
 * consent tail and how failures surface.
 *
 * @covers \OCA\Filinq\Service\DocumentAnonymizeRunner
 * @uses \OCA\Filinq\Exception\ConversionFailedException
 * @uses \OCA\Filinq\Service\EmlAnonymizeRequest
 * @uses \OCA\Filinq\Service\EntityDetectionService
 * @uses \OCA\Filinq\Service\ReplacementVerificationService
 * @uses \OCA\Filinq\Service\Support\AnonymisationRecords
 * @uses \OCA\Filinq\Service\Support\AnonymisedOutputs
 * @uses \OCA\Filinq\Service\AnonymizationResultParser
 * @uses \OCA\Filinq\Exception\RedactionNotReviewedException
 */
class DocumentAnonymizeRunnerRunTest extends TestCase {

	/** @var OpenRegisterServiceLocator&MockObject */
	private OpenRegisterServiceLocator&MockObject $locator;

	/** @var AnonymizationPersistenceService&MockObject */
	private AnonymizationPersistenceService&MockObject $persistence;

	/** @var EmlAnonymizationService&MockObject */
	private EmlAnonymizationService&MockObject $eml;

	/** @var AnonymisedPdfOutputService&MockObject */
	private AnonymisedPdfOutputService&MockObject $pdf;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface&MockObject $logger;

	/**
	 * The fake OpenRegister FileService.
	 *
	 * @var object
	 */
	private object $fileService;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->fileService = new class {
			/**
			 * What anonymizeDocument throws, if anything.
			 *
			 * @var \Throwable|null
			 */
			public ?\Throwable $throws = null;

			/**
			 * The original.
			 *
			 * @param int $fileId The id.
			 *
			 * @return string
			 */
			public function getFileById(int $fileId): string {
				return 'node-' . $fileId;
			}

			/**
			 * OpenRegister's anonymise.
			 *
			 * @return array<string, mixed>
			 */
			public function anonymizeDocument(): array {
				if ($this->throws !== null) {
					throw $this->throws;
				}

				return ['id' => 99, 'name' => 'copy.pdf'];
			}
		};
		$this->locator = $this->createMock(OpenRegisterServiceLocator::class);
		$this->locator->method('get')->willReturn($this->fileService);
		$this->locator->method('lastResidualEntities')->willReturn([]);
		$this->locator->method('lastPlaceholderMap')->willReturn([]);
		$this->persistence = $this->createMock(AnonymizationPersistenceService::class);
		$this->eml         = $this->createMock(EmlAnonymizationService::class);
		$this->pdf         = $this->createMock(AnonymisedPdfOutputService::class);
		$this->logger      = $this->createMock(LoggerInterface::class);

	}//end setUp()

	/**
	 * The runner over the doubles; run records pass the result through.
	 *
	 * @return DocumentAnonymizeRunner
	 */
	private function runner(?GrondslagenSummaryAttacher $summary=null): DocumentAnonymizeRunner {
		$runs = $this->createMock(AnonymisationRunRecords::class);
		$runs->method('record')->willReturnCallback(
			static fn (array $resultInfo, array $context): array => $resultInfo + ['recordedFor' => $context['fileId']]
		);

		return new DocumentAnonymizeRunner(
			logger: $this->logger,
			locator: $this->locator,
			entityDetection: new EntityDetectionService(new AnonymizationResultParser()),
			outputs: new AnonymisedOutputs(eml: $this->eml, pdf: $this->pdf, summary: ($summary ?? $this->createMock(GrondslagenSummaryAttacher::class))),
			records: new AnonymisationRecords(
				verifier: new ReplacementVerificationService(logger: new NullLogger()),
				persistence: $this->persistence,
				runs: $runs
			)
		);

	}//end runner()

	/**
	 * Run options.
	 *
	 * @param array<string, mixed> $extra Options over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private static function options(array $extra = []): array {
		return $extra + ['appendBasisSummary' => false, 'outputFormat' => 'preserve', 'scope' => 'document', 'dossierKey' => null];

	}//end options()

	/**
	 * An EML input takes the EML branch and finalises its result.
	 *
	 * @return void
	 */
	public function testAnEmlInputIsAnonymisedThroughTheEmlService(): void {
		$this->eml->method('isEmlInput')->with('node-7')->willReturn(true);
		$this->eml->expects($this->once())->method('anonymize')->with(
			$this->callback(static fn (EmlAnonymizeRequest $request): bool => $request->fileId === 7 && $request->node === 'node-7'),
			$this->fileService
		)->willReturn(['node' => 'eml-node', 'placeholderMap' => ['1' => '[X]'], 'resultInfo' => ['fileId' => 70]]);
		$this->pdf->expects($this->never())->method('convertResultToPdf');

		$result = $this->runner()->run(7, [['type' => 'PERSON', 'value' => 'Jan']], self::options());

		$this->assertSame(['fileId' => 70, 'recordedFor' => 7], $result);

	}//end testAnEmlInputIsAnonymisedThroughTheEmlService()

	/**
	 * The EML result's node and placeholder map reach the basis summary.
	 *
	 * @return void
	 */
	public function testAnEmlResultFeedsTheBasisSummaryItsNodeAndPlaceholderMap(): void {
		$this->eml->method('isEmlInput')->willReturn(true);
		$this->eml->method('anonymize')
			->willReturn(['node' => 'eml-node', 'placeholderMap' => ['1' => '[X]'], 'resultInfo' => ['fileId' => 70]]);
		$summary = $this->createMock(GrondslagenSummaryAttacher::class);
		$summary->expects($this->once())->method('attachGrondslagenSummary')
			->with('eml-node', 7, ['fileId' => 70], ['1' => '[X]'])
			->willReturn(['fileId' => 70, 'summary' => true]);

		$result = $this->runner(summary: $summary)->run(7, [['type' => 'PERSON', 'value' => 'Jan']], self::options(['appendBasisSummary' => true]));

		$this->assertTrue($result['summary']);

	}//end testAnEmlResultFeedsTheBasisSummaryItsNodeAndPlaceholderMap()

	/**
	 * Whatever the output format, an EML input is assembled into a PDF by the EML service:
	 * the standard path, which would write a native EML copy, never runs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-preserve-for-an-eml-input-is-overridden-to-pdf
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-pdf-only-and-pdf-both-produce-the-assembled-pdf-for-eml
	 */
	public function testAnEmlInputNeverTakesTheNativeStandardPathWhateverTheOutputFormat(): void {
		// The standard path calls OpenRegister's anonymise, which this double makes fail loudly.
		$this->fileService->throws = new \RuntimeException('the standard path must not run for an EML input');
		$this->eml->method('isEmlInput')->willReturn(true);
		$this->eml->expects($this->exactly(3))->method('anonymize')
			->willReturn(['node' => 'eml-node', 'placeholderMap' => [], 'resultInfo' => ['fileId' => 70]]);
		$this->pdf->expects($this->never())->method('convertResultToPdf');

		foreach (['preserve', 'pdf-only', 'pdf'] as $format) {
			$result = $this->runner()->run(7, [['type' => 'PERSON', 'value' => 'Jan']], self::options(['outputFormat' => $format]));

			$this->assertSame(['fileId' => 70, 'recordedFor' => 7], $result, $format);
		}
	}//end testAnEmlInputNeverTakesTheNativeStandardPathWhateverTheOutputFormat()

	/**
	 * Unredacted entities get consents after the standard run.
	 *
	 * @return void
	 */
	public function testUnredactedEntitiesGetConsents(): void {
		$this->eml->method('isEmlInput')->willReturn(false);
		$this->pdf->method('convertResultToPdf')->willReturnArgument(0);
		$unredacted = [['value' => 'Gemeente', 'type' => 'ORG']];
		$this->persistence->expects($this->once())->method('createConsentsForUnredactedEntities')
			->with($this->isType('array'), $unredacted)
			->willReturnCallback(static fn (array $resultInfo): array => $resultInfo + ['createdConsents' => 1]);

		$result = $this->runner()->run(7, [], self::options(['unredactedEntities' => $unredacted]));

		$this->assertSame(1, $result['createdConsents']);
		$this->assertSame(7, $result['recordedFor']);

	}//end testUnredactedEntitiesGetConsents()

	/**
	 * A conversion failure surfaces unchanged and is not logged as an error.
	 *
	 * @return void
	 */
	public function testAConversionFailureSurfacesUnchanged(): void {
		$this->eml->method('isEmlInput')->willReturn(false);
		$failure = new ConversionFailedException();
		$this->pdf->method('convertResultToPdf')->willThrowException($failure);
		$this->logger->expects($this->never())->method('error');

		try {
			$this->runner()->run(7, [], self::options());
			$this->fail('The conversion failure was swallowed');
		} catch (ConversionFailedException $e) {
			$this->assertSame($failure, $e);
		}

	}//end testAConversionFailureSurfacesUnchanged()

	/**
	 * The engine's review refusal surfaces unchanged.
	 *
	 * @return void
	 */
	public function testAReviewRefusalSurfacesUnchanged(): void {
		$this->eml->method('isEmlInput')->willReturn(false);
		$this->logger->expects($this->never())->method('error');

		try {
			$this->runner()->run(7, [], self::options(['fourEyes' => true]));
			$this->fail('The review refusal was swallowed');
		} catch (RedactionNotReviewedException $e) {
			$this->assertSame('four-eyes-unsupported', $e->getReason());
		}

	}//end testAReviewRefusalSurfacesUnchanged()

	/**
	 * Any other failure is logged and wrapped.
	 *
	 * @return void
	 */
	public function testAnotherFailureIsLoggedAndWrapped(): void {
		$this->eml->method('isEmlInput')->willReturn(false);
		$cause = new Exception('disk full');
		$this->fileService->throws = $cause;
		$this->logger->expects($this->once())->method('error')
			->with('Failed to anonymize document: disk full', $this->callback(static fn (array $ctx): bool => $ctx['fileId'] === 7));

		try {
			$this->runner()->run(7, [], self::options());
			$this->fail('The failure was swallowed');
		} catch (Exception $e) {
			$this->assertSame('Failed to anonymize document: disk full', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}

	}//end testAnotherFailureIsLoggedAndWrapped()

	/**
	 * Recording an image redaction is the persistence service's.
	 *
	 * @return void
	 */
	public function testRecordImageRedactionDelegates(): void {
		$fields = ['imageRedactionPending' => true];
		$this->persistence->expects($this->once())->method('recordImageRedaction')->with(5, $fields)->willReturn(true);

		$this->assertTrue($this->runner()->recordImageRedaction(5, $fields));

	}//end testRecordImageRedactionDelegates()
}//end class
