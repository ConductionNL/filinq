<?php

/**
 * The runner hands four eyes to OpenRegister and turns its refusal into filinq's.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Pseudonymisation
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Pseudonymisation;

use OCA\Filinq\Exception\RedactionNotReviewedException;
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
use OCA\Filinq\Service\ReplacementVerificationService;
use OCA\Filinq\Service\Review\EngineReviewRefusal;
use OCA\Filinq\Service\Support\AnonymisationRecords;
use OCA\Filinq\Service\Support\AnonymisedOutputs;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Tests for the review hand-off in DocumentAnonymizeRunner.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class DocumentAnonymizeRunnerEngineReviewTest extends TestCase {
	use PseudonymDoubles;

	/**
	 * OpenRegister's FileService double.
	 *
	 * @var object
	 */
	private object $fileService;

	/**
	 * The fileIds and four-eyes flags OpenRegister's gate was asked about.
	 *
	 * @var array<int, array{0: int, 1: bool|null}>
	 */
	private array $gateAsked = [];

	/**
	 * A run under four eyes hands OpenRegister its DocumentAnonymization with fourEyes on.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAFourEyesRunHandsOpenRegisterTheRequest(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];

		$this->runner(refusal: null, eml: false)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options(fourEyes: true));

		$request = $this->fileService->calls[0][1];
		$this->assertInstanceOf(expected: DocumentAnonymization::class, actual: $request);
		$this->assertTrue(condition: $request->fourEyes);
		$this->assertSame(expected: 'document', actual: $request->scope);

	}//end testAFourEyesRunHandsOpenRegisterTheRequest()

	/**
	 * A run without four eyes passes the entities as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAPlainRunPassesTheEntities(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];

		$this->runner(refusal: null, eml: false)
			->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options(fourEyes: null));

		$this->assertIsArray(actual: $this->fileService->calls[0][1]);

	}//end testAPlainRunPassesTheEntities()

	/**
	 * OpenRegister's refusal on the write comes out as filinq's, unwrapped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testOpenRegistersRefusalComesOutAsFilinqs(): void {
		$this->entityRows = ['Jan Jansen' => ['id' => 41, 'type' => 'PERSON']];
		$refusal = new ReviewRequiredException(reason: 'stale-mark', undecided: 0, message: 'This document must be checked again.');
		$runner = $this->runner(refusal: $refusal, eml: false);

		try {
			$runner->run(fileId: 812200, entities: [['value' => 'Jan Jansen', 'type' => 'PERSON']], options: $this->options(fourEyes: null));
			$this->fail(message: 'a refused copy was reported as written');
		} catch (RedactionNotReviewedException $refusal) {
			$this->assertSame(expected: 'stale-mark', actual: $refusal->getReason());
			$this->assertSame(expected: '812200', actual: $refusal->getDocument());
		}

	}//end testOpenRegistersRefusalComesOutAsFilinqs()

	/**
	 * The EML path, which OpenRegister's write does not gate, asks OpenRegister's gate first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheEmlPathAsksOpenRegistersGate(): void {
		$runner = $this->runner(refusal: new ReviewRequiredException(reason: 'no-mark', undecided: 0, message: 'Mark it as checked.'), eml: true);

		try {
			$runner->run(fileId: 812200, entities: [], options: $this->options(fourEyes: true));
			$this->fail(message: 'an unchecked EML copy was written');
		} catch (RedactionNotReviewedException $refusal) {
			$this->assertSame(expected: 'no-mark', actual: $refusal->getReason());
		}

		$this->assertSame(expected: [[812200, true]], actual: $this->gateAsked);

	}//end testTheEmlPathAsksOpenRegistersGate()

	/**
	 * The run options.
	 *
	 * @param bool|null $fourEyes Whether the run asks for four eyes.
	 *
	 * @return array<string, mixed> The options.
	 */
	private function options(?bool $fourEyes): array {
		return [
			'appendBasisSummary' => false,
			'outputFormat' => 'preserve',
			'unredactedEntities' => [],
			'scope' => 'document',
			'dossierKey' => null,
			'userId' => 'alice',
			'fourEyes' => $fourEyes,
		];
	}//end options()

	/**
	 * The runner over an OpenRegister that refuses or writes.
	 *
	 * @param ReviewRequiredException|null $refusal What OpenRegister's gate throws, null to let it write.
	 * @param bool                         $eml     Whether the source is an e-mail.
	 *
	 * @return DocumentAnonymizeRunner The runner.
	 */
	private function runner(?ReviewRequiredException $refusal, bool $eml): DocumentAnonymizeRunner {
		$source = $this->createMock(originalClassName: File::class);
		$source->method('getId')->willReturn(812200);
		$source->method('getName')->willReturn('besluit.txt');
		$source->method('getMimeType')->willReturn('text/plain');
		$source->method('getContent')->willReturn('Jan Jansen schreef.');
		$copy = $this->createMock(originalClassName: File::class);
		$copy->method('getId')->willReturn(812201);
		$copy->method('getName')->willReturn('besluit_anonymized.txt');
		$copy->method('getPath')->willReturn('/alice/files/besluit_anonymized.txt');

		$fileService = new class ($source, $copy, $refusal) {
			/**
			 * The anonymise calls.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $calls = [];

			/**
			 * Constructor.
			 *
			 * @param File                         $source  The source.
			 * @param File                         $copy    The copy.
			 * @param ReviewRequiredException|null $refusal The refusal.
			 */
			public function __construct(private readonly File $source, private readonly File $copy, private readonly ?ReviewRequiredException $refusal) {
			}

			/**
			 * The source file.
			 *
			 * @param int $fileId The id.
			 *
			 * @return File The source.
			 */
			public function getFileById(int $fileId): File {
				unset($fileId);
				return $this->source;
			}

			/**
			 * OpenRegister's write, which asks its review gate first.
			 *
			 * @return File The copy.
			 */
			public function anonymizeDocument(): File {
				if ($this->refusal !== null) {
					throw $this->refusal;
				}

				$this->calls[] = func_get_args();
				return $this->copy;
			}

			/**
			 * No placeholders.
			 *
			 * @return array<string, string> None.
			 */
			public function getLastPlaceholderMap(): array {
				return [];
			}
		};
		$this->fileService = $fileService;

		$gate = new class ($refusal, $this->gateAsked) {
			/**
			 * Constructor.
			 *
			 * @param ReviewRequiredException|null $refusal The refusal.
			 * @param array<int, mixed>            $asked   What was asked, by reference.
			 */
			public function __construct(private readonly ?ReviewRequiredException $refusal, private array &$asked) {
			}

			/**
			 * OpenRegister's review gate.
			 *
			 * @param int       $fileId   The file.
			 * @param bool|null $fourEyes Four eyes on this run.
			 *
			 * @return void
			 */
			public function assertMayAnonymise(int $fileId, ?bool $fourEyes=null): void {
				$this->asked[] = [$fileId, $fourEyes];
				if ($this->refusal !== null) {
					throw $this->refusal;
				}
			}
		};

		$base = $this->container();
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				'OCA\OpenRegister\Service\FileService' => $fileService,
				EngineReviewRefusal::ENGINE_GATE => $gate,
				default => $base->get($id),
			}
		);

		$logger = new NullLogger();
		$locator = new OpenRegisterServiceLocator(appManager: $this->apps(), container: $container);
		$persistence = new AnonymizationPersistenceService(
			logger: $logger,
			locator: $locator,
			consentCrud: $this->createMock(originalClassName: ConsentCrudService::class),
			consentService: $this->createMock(originalClassName: ConsentService::class)
		);
		$pdf = $this->createMock(originalClassName: AnonymisedPdfOutputService::class);
		$pdf->method('convertResultToPdf')->willReturnArgument(0);
		$emlService = $this->createMock(originalClassName: EmlAnonymizationService::class);
		$emlService->method('isEmlInput')->willReturn($eml);
		$emlService->expects($this->never())->method('anonymize');
		$verdicts = $this->createMock(originalClassName: RedactionVerdictRecorder::class);
		$verdicts->method('record')->willReturnArgument(0);

		return new DocumentAnonymizeRunner(
			records: new AnonymisationRecords(
				verifier: new ReplacementVerificationService(logger: $logger),
				persistence: $persistence,
				runs: new AnonymisationRunRecords(
					verdicts: $verdicts,
					persistence: $persistence,
					keys: new PseudonymMapRecorder(
						pairs: new PseudonymPairs(),
						maps: $this->mapService(container: $container),
						persistence: $persistence,
						locator: $locator,
						logger: $logger
					)
				)
			),
			outputs: new AnonymisedOutputs(eml: $emlService, pdf: $pdf, summary: $this->createMock(originalClassName: GrondslagenSummaryAttacher::class)),
			logger: $logger,
			locator: $locator,
			entityDetection: new EntityDetectionService(resultParser: new AnonymizationResultParser())
		);

	}//end runner()
}//end class
