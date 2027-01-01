<?php

/**
 * The runner keeps what OpenRegister's office sanitiser removed during an anonymise run.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Pseudonymisation
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Pseudonymisation;
use OCA\Filinq\Kernel\Contracts\DocumentSanitizationServiceInterface;
use OCA\Filinq\Service\AnonymisationRunRecords;
use OCA\Filinq\Service\AnonymisedPdfOutputService;
use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\AnonymizationResultParser;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\EmlAnonymizationService;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\GrondslagenSummaryAttacher;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Pseudonymisation\PseudonymMapRecorder;
use OCA\Filinq\Service\Pseudonymisation\PseudonymPairs;
use OCA\Filinq\Service\Redaction\RedactionVerdictRecorder;
use OCA\Filinq\Service\RedactionAccessibilityService;
use OCA\Filinq\Service\ReplacementVerificationService;
use OCA\Filinq\Service\Sanitization\AnonymisationSanitizationRecorder;
use OCA\Filinq\Service\Sanitization\FinalArtifactSanitizer;
use OCA\Filinq\Service\Sanitization\SanitizationRecordRepository;
use OCA\Filinq\Service\Support\AnonymisationRecords;
use OCA\Filinq\Service\Support\AnonymisedOutputs;
use OCP\Files\File;
use OCP\IAppConfig;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The call site: a guard with a full suite and no caller protects nothing, so
 * this runs the real runner and reads what it left in the register.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Pseudonymisation
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[UsesClass(FinalArtifactSanitizer::class)]
class DocumentAnonymizeRunnerSanitizationTest extends TestCase {
	use PseudonymDoubles;

	/** @var object The fake OpenRegister FileService of the last runner. */
	private object $fileService;

	private function runner(?array $report, string $preserveDefault = 'true', ?FinalArtifactSanitizer $final = null, ?GrondslagenSummaryAttacher $summary = null, ?AnonymisedPdfOutputService $converter = null): DocumentAnonymizeRunner {
		$source = $this->createMock(File::class);
		$source->method('getId')->willReturn(812200);
		$source->method('getName')->willReturn('besluit.txt');
		$source->method('getMimeType')->willReturn('text/plain');
		$source->method('getContent')->willReturn('Jan Jansen schreef.');
		$copy = $this->createMock(File::class);
		$copy->method('getId')->willReturn(812201);
		$copy->method('getName')->willReturn('besluit_anonymized.docx');
		$copy->method('getPath')->willReturn('/alice/files/besluit_anonymized.docx');

		$fileService = new class ($source, $copy, $report) {
			/**
			 * The arguments of every anonymizeDocument() call.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param File       $source The original.
			 * @param File       $copy   The anonymised copy.
			 * @param array|null $report What getLastStructurePreservation() reports.
			 */
			public function __construct(private readonly File $source, private readonly File $copy, private readonly ?array $report) {
			}

			/**
			 * OpenRegister's StructurePreservation of the last run, or null.
			 *
			 * @return \JsonSerializable|null
			 */
			public function getLastSanitizationReport(): ?\OCA\OpenRegister\Files\Service\File\SanitizationReport {
				return $this->report === null ? null : new \OCA\OpenRegister\Files\Service\File\SanitizationReport(commentsRemoved: 3, metadataFieldsScrubbed: 5);
			}

			public function getLastStructurePreservation(): ?\JsonSerializable {
				if ($this->report === null) {
					return null;
				}

				return new class ($this->report) implements \JsonSerializable {
					/**
					 * @param array $report The report.
					 */
					public function __construct(private readonly array $report) {
					}

					/**
					 * @return array The report.
					 */
					public function jsonSerialize(): array {
						return $this->report;
					}
				};
			}

			/**
			 * The original.
			 *
			 * @param int $fileId The id.
			 *
			 * @return File The file.
			 */
			public function getFileById(int $fileId): File {
				unset($fileId);
				return $this->source;
			}

			/**
			 * OpenRegister's anonymise: returns the copy.
			 *
			 * @return File The copy.
			 */
			public function anonymizeDocument(): File {
				$this->calls[] = func_get_args();
				return $this->copy;
			}

			/**
			 * What OpenRegister emitted, keyed by its entity id.
			 *
			 * @return array<string, string> The map.
			 */
			public function getLastPlaceholderMap(): array {
				return ['41' => '[PERSOON: 1]'];
			}
		};

		$base = $this->container();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				'OCA\OpenRegister\Service\FileService' => $fileService,
				default => $base->get($id),
			}
		);

		$this->fileService = $fileService;
		$logger = new NullLogger();
		$locator = new OpenRegisterServiceLocator($this->apps(), $container);
		$persistence = new AnonymizationPersistenceService($logger, $locator, $this->createMock(ConsentCrudService::class), $this->createMock(ConsentService::class));
		$pdf = $converter ?? $this->createMock(AnonymisedPdfOutputService::class);
		if ($converter === null) {
			$pdf->method('convertResultToPdf')->willReturnArgument(0);
		}
		$eml = $this->createMock(EmlAnonymizationService::class);
		$eml->method('isEmlInput')->willReturn(false);
		$verdicts = $this->createMock(RedactionVerdictRecorder::class);
		$verdicts->method('record')->willReturnArgument(0);
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === RedactionAccessibilityService::CFG_PRESERVE_DEFAULT ? $preserveDefault : $default
		);

		return new DocumentAnonymizeRunner(
			records: new AnonymisationRecords(verifier: new ReplacementVerificationService(logger: $logger), persistence: $persistence, runs: new AnonymisationRunRecords(
				verdicts: $verdicts,
				persistence: $persistence,
				keys: new PseudonymMapRecorder(new PseudonymPairs(), $this->mapService(container: $container), $persistence, $locator, $logger),
				accessibility: new RedactionAccessibilityService($appConfig),
				sanitization: new AnonymisationSanitizationRecorder(records: $this->sanitizationRecords(), logger: $logger)
			)),
			outputs: new AnonymisedOutputs(eml: $eml, pdf: $pdf, summary: ($summary ?? $this->createMock(GrondslagenSummaryAttacher::class)), sanitizer: $final),
			logger: $logger,
			locator: $locator,
			entityDetection: new EntityDetectionService(new AnonymizationResultParser())
		);

	}//end runner()

	/**
	 * Validate the link row against the register's own anonymizationLink schema.
	 *
	 * @param array<string, mixed> $link The row.
	 *
	 * @return void
	 */
	private function assertValidLink(array $link): void {
		$descriptor = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/filinq_register.json'), true);
		$schema = $descriptor['components']['schemas']['anonymizationLink'];
		$properties = [];
		foreach ($schema['properties'] as $name => $property) {
			unset($property['required'], $property['visible'], $property['order'], $property['facetable']);
			$properties[$name] = $property;
		}

		unset($link['@self'], $link['id'], $link['uuid']);
		$result = (new Validator())->validate(
			json_decode((string) json_encode($link)),
			(string) json_encode(['type' => 'object', 'properties' => $properties, 'additionalProperties' => false])
		);
		$message = '';
		if ($result->isValid() === false) {
			$message = (string) json_encode((new ErrorFormatter())->format($result->error()));
		}

		$this->assertTrue($result->isValid(), $message);
	}

	/**
	 * Options of a plain single-document run.
	 *
	 * @return array<string, mixed>
	 */
	private function options(): array {
		return ['appendBasisSummary' => false, 'outputFormat' => 'preserve', 'unredactedEntities' => [], 'scope' => 'document', 'dossierKey' => null, 'userId' => 'alice'];
	}

	/** @var list<array<string, mixed>> Sanitization records written. */
	private array $sanitizationSaved = [];

	/**
	 * A record store that keeps what is written.
	 *
	 * @return SanitizationRecordRepository
	 */
	private function sanitizationRecords(): SanitizationRecordRepository {
		$repo = $this->createMock(SanitizationRecordRepository::class);
		$repo->method('save')->willReturnCallback(
			function (array $record): array {
				$this->sanitizationSaved[] = $record;
				return $record + ['uuid' => 'san-1'];
			}
		);

		return $repo;

	}//end sanitizationRecords()

	/**
	 * The runner hands OpenRegister's office report to the recorder: a record against the anonymised file, and the counts on the result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-3
	 */
	public function testAnOfficeRunKeepsWhatTheSanitiserRemoved(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$result = $this->runner(report: [])
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options());

		$this->assertSame(3, $result['sanitizationReport']['commentsRemoved']);
		$this->assertCount(1, $this->sanitizationSaved);
		$this->assertSame(812200, $this->sanitizationSaved[0]['fileId']);
		$this->assertSame(812201, $this->sanitizationSaved[0]['sanitizedFileId']);
		$this->assertSame('anonymisation', $this->sanitizationSaved[0]['trigger']);

	}//end testAnOfficeRunKeepsWhatTheSanitiserRemoved()

	/**
	 * No report from OpenRegister: nothing recorded, nothing on the result.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-3
	 */
	public function testARunWithoutAReportRecordsNothing(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$result = $this->runner(report: null)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options());

		$this->assertArrayNotHasKey('sanitizationReport', $result);
		$this->assertSame([], $this->sanitizationSaved);

	}//end testARunWithoutAReportRecordsNothing()

	/**
	 * With `sanitize`, the pass runs on the delivered copy, after the grondslagen summary was appended.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-4
	 */
	public function testTheSanitizeFlagCleansTheDeliveredCopyAfterTheSummary(): void {
		$order = [];
		$summary = $this->createMock(GrondslagenSummaryAttacher::class);
		$summary->method('attachGrondslagenSummary')->willReturnCallback(
			static function (mixed $anonymisedNode, int $sourceFileId, array $resultInfo) use (&$order): array {
				$order[] = 'summary';
				return $resultInfo + ['summaryAppended' => true];
			}
		);
		$service = $this->createMock(DocumentSanitizationServiceInterface::class);
		$service->expects($this->once())->method('sanitize')
			->with(812201, 'alice', 'anonymisation')
			->willReturnCallback(
				static function () use (&$order): array {
					$order[] = 'sanitize';
					return ['sanitized' => true, 'sanitizedFileId' => 812202, 'sanitizedFileName' => 'besluit_anonymized_sanitized.docx', 'report' => ['commentsRemoved' => 0], 'recordId' => 'san-2'];
				}
			);

		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$options = ['appendBasisSummary' => true, 'sanitize' => true] + $this->options();
		$result = $this->runner(report: null, final: new FinalArtifactSanitizer(sanitizer: $service, logger: new NullLogger()), summary: $summary)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $options);

		$this->assertSame(['summary', 'sanitize'], $order);
		$this->assertTrue($result['summaryAppended']);
		$this->assertSame(812202, $result['sanitization']['sanitizedFileId']);
		$this->assertSame(812201, $result['anonymizedFileId']);

	}//end testTheSanitizeFlagCleansTheDeliveredCopyAfterTheSummary()

	/**
	 * With a PDF output and `sanitize`, the pass runs on the converted PDF, after the conversion, and is recorded against it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-sanitize-true-cleans-the-converted-output
	 */
	public function testTheSanitizeFlagCleansTheConvertedPdfAfterTheConversion(): void {
		$order = [];
		$pdfFile = $this->createMock(File::class);
		$pdfFile->method('getId')->willReturn(812301);
		$pdfFile->method('getName')->willReturn('besluit_anonymized.pdf');
		$pdfFile->method('getMimeType')->willReturn('application/pdf');
		$pdfFile->method('getPath')->willReturn('/alice/files/besluit_anonymized.pdf');
		$converter = $this->createMock(AnonymisedPdfOutputService::class);
		$converter->method('convertResultToPdf')->willReturnCallback(
			static function (mixed $result, string $outputFormat, int $fileId) use (&$order, $pdfFile): mixed {
				$order[] = 'convert:' . $outputFormat;
				return $pdfFile;
			}
		);
		$service = $this->createMock(DocumentSanitizationServiceInterface::class);
		$service->expects($this->once())->method('sanitize')
			->with(812301, 'alice', 'anonymisation')
			->willReturnCallback(
				static function () use (&$order): array {
					$order[] = 'sanitize';
					return ['sanitized' => true, 'sanitizedFileId' => 812302, 'sanitizedFileName' => 'besluit_anonymized_sanitized.pdf', 'report' => ['metadataFieldsScrubbed' => 4], 'recordId' => 'san-3'];
				}
			);

		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$options = ['outputFormat' => 'pdf', 'sanitize' => true] + $this->options();
		$result = $this->runner(report: null, final: new FinalArtifactSanitizer(sanitizer: $service, logger: new NullLogger()), converter: $converter)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $options);

		$this->assertSame(['convert:pdf', 'sanitize'], $order);
		$this->assertSame(812301, $result['anonymizedFileId']);
		$this->assertSame(812302, $result['sanitization']['sanitizedFileId']);
		$this->assertSame('san-3', $result['sanitization']['recordId']);

	}//end testTheSanitizeFlagCleansTheConvertedPdfAfterTheConversion()

	/**
	 * Without the flag the pass never runs and the result carries nothing new.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-4
	 */
	public function testWithoutTheFlagNoPassRuns(): void {
		$service = $this->createMock(DocumentSanitizationServiceInterface::class);
		$service->expects($this->never())->method('sanitize');

		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$result = $this->runner(report: null, final: new FinalArtifactSanitizer(sanitizer: $service, logger: new NullLogger()))
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options());

		$this->assertArrayNotHasKey('sanitization', $result);
		$this->assertArrayNotHasKey('sanitizationWarning', $result);

	}//end testWithoutTheFlagNoPassRuns()

	/**
	 * The flag with no pass wired keeps the anonymised copy and warns.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-4
	 */
	public function testTheFlagWithoutAPassWarnsAndKeepsTheCopy(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$result = $this->runner(report: null)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: ['sanitize' => true] + $this->options());

		$this->assertSame('sanitizer_unavailable', $result['sanitizationWarning']['code']);
		$this->assertSame(812201, $result['sanitizationWarning']['unsanitizedFileId']);
		$this->assertSame(812201, $result['anonymizedFileId']);

	}//end testTheFlagWithoutAPassWarnsAndKeepsTheCopy()
}//end class
