<?php

/**
 * Document Anonymize Runner
 *
 * Owns the per-document anonymise pipeline behind AnonymizationService:
 * the EML branch, the standard OpenRegister anonymise call, the replacement
 * statistics, the PDF-output gate, the optional grondslagen summary and the
 * post-run persistence (anonymisation link + publication consents).
 *
 * Extracted from AnonymizationService as a pure refactor so that class stays a
 * thin orchestrator over the detection and anonymise pipelines.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 * @spec openspec/changes/archive/2026-06-14-anonymisation-append-basis-summary-flag/tasks.md#task-2
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCA\Filinq\Service\Sanitization\FinalArtifactSanitizer;
use OCA\Filinq\Service\Support\AnonymisationRecords;
use OCA\Filinq\Service\Support\AnonymisedOutputs;
use Psr\Log\LoggerInterface;

/**
 * Runs the per-document anonymise pipeline.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth type is the
 * EmlAnonymizeRequest value object the EML branch hands its source, entities
 * and scope over in.
 */
class DocumentAnonymizeRunner {
	/**
	 * The EML anonymise + PDF/A-3b assembly path.
	 *
	 * @var EmlAnonymizationService
	 */
	private readonly EmlAnonymizationService $emlAnonymizer;

	/**
	 * The PDF-conversion gate on the anonymised.
	 *
	 * @var AnonymisedPdfOutputService
	 */
	private readonly AnonymisedPdfOutputService $pdfOutput;

	/**
	 * Renders and attaches the per-document.
	 *
	 * @var GrondslagenSummaryAttacher
	 */
	private readonly GrondslagenSummaryAttacher $summaryAttacher;

	/**
	 * The opt-in sanitization pass on the delivered artifact, null when not wired.
	 *
	 * @var FinalArtifactSanitizer|null
	 */
	private readonly ?FinalArtifactSanitizer $finalSanitizer;

	/**
	 * Replacement statistics for a run.
	 *
	 * @var ReplacementVerificationService
	 */
	private readonly ReplacementVerificationService $replacementVerifier;

	/**
	 * Post-run persistence: anonymisation link +.
	 *
	 * @var AnonymizationPersistenceService
	 */
	private readonly AnonymizationPersistenceService $persistence;

	/**
	 * The verdict, the anonymisation link and the.
	 *
	 * @var AnonymisationRunRecords
	 */
	private readonly AnonymisationRunRecords $runRecords;

	/**
	 * OpenRegister's anonymise call and review gate, through the workbench bridge.
	 *
	 * @var WorkbenchEngineBridge|null
	 */
	private readonly ?WorkbenchEngineBridge $engine;

	/**
	 * Constructor for DocumentAnonymizeRunner
	 *
	 * @param LoggerInterface $logger Logger for error reporting.
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services and mappers.
	 * @param EntityDetectionService $entityDetection Entity mapping / result parsing service.
	 * @param AnonymisedOutputs $outputs The anonymised email, PDF and summary outputs
	 * @param AnonymisationRecords $records The replacement check, persistence and run records
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly EntityDetectionService $entityDetection,
		AnonymisedOutputs $outputs,
		AnonymisationRecords $records,
	) {
		$this->replacementVerifier = $records->verifier;
		$this->persistence = $records->persistence;
		$this->runRecords = $records->runs;
		$this->engine = $records->engine;
		$this->emlAnonymizer = $outputs->eml;
		$this->pdfOutput = $outputs->pdf;
		$this->summaryAttacher = $outputs->summary;
		$this->finalSanitizer = $outputs->sanitizer;

	}//end __construct()

	/**
	 * Anonymize entities in a document.
	 *
	 * When `$options['appendBasisSummary']` is true, invokes the summary attacher
	 * after the anonymised file has been written. For PDF output the summary is
	 * appended as an extra page; otherwise a separate `<base>_grondslagen.pdf` is
	 * written alongside. Summary failure is non-fatal: the anonymised file is
	 * always preserved and a `warning` field is added to the response instead.
	 *
	 * When `$options['outputFormat']` is "pdf-only" (default) or "pdf", the
	 * anonymised intermediate is run through the PdfConversionService cascade and
	 * replaced with the PDF; on cascade failure the intermediate is rolled back
	 * (best-effort) and a ConversionFailedException is thrown for the controller
	 * to surface as HTTP 422. "pdf-only" additionally best-effort deletes the
	 * native anonymised intermediate after a successful conversion so only the PDF
	 * remains; "pdf" keeps it too; "preserve" skips conversion entirely.
	 *
	 * EML inputs are routed to OpenRegister's dedicated anonymise-EML API and
	 * assembled into a PDF/A-3b by EmlPdfAssemblyService (OR's anonymizeDocument
	 * throws on message/rfc822); "preserve" is overridden to PDF for EML.
	 *
	 * When `$options['unredactedEntities']` is non-empty, a publicationConsent
	 * record is created for each entry AFTER the anonymise pipeline succeeds.
	 *
	 * @param int $fileId The Nextcloud file ID.
	 * @param array<array<string, mixed>> $entities The entities to anonymize.
	 * @param array<string, mixed> $options Run options: appendBasisSummary (bool),
	 *                                      outputFormat (string), unredactedEntities
	 *                                      (array), scope (string) and dossierKey
	 *                                      (string|null).
	 *
	 * @return array<string, mixed> Anonymization result with optional
	 *                              warning/summaryFileId/createdConsents fields.
	 *
	 * @throws Exception If anonymization fails.
	 * @throws ConversionFailedException When the cascade could not convert the anonymised
	 *                                   intermediate. The intermediate is deleted (best-effort)
	 *                                   before the exception propagates.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-append-basis-summary-flag/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	public function run(int $fileId, array $entities, array $options): array {
		try {
			$fileService = $this->locator->get(className: 'OCA\OpenRegister\Service\FileService');
			$node = $fileService->getFileById($fileId);
			$mappedEntities = $this->entityDetection->mapEntitiesForAnonymization($entities);

			$context = $this->runContext(source: ['sourceNode' => $node, 'fileId' => $fileId, 'redactedValues' => $mappedEntities], options: $options);

			// EML branch (eml-pdf-assembly): OR's anonymizeDocument() THROWS on
			// message/rfc822, so EML is routed to OR's dedicated anonymise-EML
			// API and assembled into a PDF/A-3b instead of taking the standard
			// path below. See EmlAnonymizationService.
			if ($this->emlAnonymizer->isEmlInput(node: $node) === true) {
				return $this->anonymizeEml(fileService: $fileService, run: compact('context', 'options'));
			}

			return $this->anonymizeStandardDocument(
				fileService: $fileService,
				mappedEntities: $mappedEntities,
				context: $context,
				options: $options
			);
		} catch (ConversionFailedException | RedactionNotReviewedException $e) {
			// Surface unchanged: the controller builds the 422 body, or answers the engine's review refusal with 409.
			throw $e;
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to anonymize document: ' . $e->getMessage(),
				['fileId' => $fileId, 'exception' => $e]
			);
			throw new Exception('Failed to anonymize document: ' . $e->getMessage(), 0, $e);
		}//end try

	}//end run()

	/**
	 * Anonymise an EML message through OR's dedicated API and assemble it into a PDF/A-3b.
	 *
	 * @param mixed                                                         $fileService OR's file service.
	 * @param array{context: array<string, mixed>, options: array<string, mixed>} $run         The run context, whose
	 *                                                                                         `redactedValues` are the
	 *                                                                                         entities to redact, and
	 *                                                                                         the run options.
	 *
	 * @return array<string, mixed> The result of the run.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function anonymizeEml(mixed $fileService, array $run): array {
		$context = $run['context'];
		$request = new EmlAnonymizeRequest(
			fileId: $context['fileId'],
			node: $context['sourceNode'],
			mappedEntities: $context['redactedValues'],
			options: $run['options']
		);
		$eml     = $this->emlAnonymizer->anonymize(request: $request, fileService: $fileService);

		$context['anonymisedNode'] = $eml['node'];
		$context['placeholderMap'] = $eml['placeholderMap'];

		return $this->finaliseResult(resultInfo: $eml['resultInfo'], context: $context);

	}//end anonymizeEml()

	/**
	 * What the rest of the run reads: the source, the values to redact and the run's options.
	 *
	 * @param array{sourceNode: mixed, fileId: int, redactedValues: array<int, mixed>} $source  The source node, the
	 *                                                                                  source file and the
	 *                                                                                  entities mapped for
	 *                                                                                  anonymisation.
	 * @param array<string, mixed>                                                     $options The run's options.
	 *
	 * @return array<string, mixed> The run context.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function runContext(array $source, array $options): array {
		return ['appendBasisSummary' => $options['appendBasisSummary']] + $source + [
			'outputMode' => (string)($options['outputFormat'] ?? ''),
			'reversible' => (($options['reversible'] ?? false) === true),
			'scope' => (string)($options['scope'] ?? 'document'),
			'userId' => (string)($options['userId'] ?? ''),
			'sanitize' => (($options['sanitize'] ?? false) === true),
		];

	}//end runContext()

	/**
	 * OpenRegister's anonymise call, which enforces the review gate (REQ-RWB-02).
	 *
	 * A run under four eyes asks the engine for them on this run. The engine's
	 * refusal comes back as filinq's, so the single path answers 409 with the
	 * engine's message and the batch path shows it for the document and goes on.
	 *
	 * @param mixed                $fileService    OpenRegister's FileService.
	 * @param mixed                $node           The source node.
	 * @param array<int, mixed>    $mappedEntities The entities to replace.
	 * @param array<string, mixed> $options        The run options, with `fileId` and `fourEyes`.
	 *
	 * @return mixed The anonymised node.
	 *
	 * @throws RedactionNotReviewedException When the engine refuses: nobody checked, or four eyes.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function anonymizeThroughTheEngine(
		mixed $fileService,
		mixed $node,
		array $mappedEntities,
		array $options,
	): mixed {
		$anonymization = $this->engineAnonymization(mappedEntities: $mappedEntities, options: $options);

		try {
			return $fileService->anonymizeDocument($node, ...$this->anonymizeArguments(anonymization: $anonymization, options: $options));
		} catch (Exception $e) {
			$refusal = $this->engine?->refusalOf(error: $e, fileId: (int)($options['fileId'] ?? 0));
			if ($refusal !== null) {
				throw $refusal;
			}

			throw $e;
		}

	}//end anonymizeThroughTheEngine()

	/**
	 * What OpenRegister's anonymise is given after the node: the DocumentAnonymization when it has that
	 * class, otherwise the separate arguments.
	 *
	 * The fifth separate argument asks it to keep the tag structure; an OpenRegister without it ignores
	 * the extra argument and reports nothing, which reads as unknown.
	 *
	 * @param mixed                $anonymization The engine's request, or the entity list.
	 * @param array<string, mixed> $options       The run options, with `scope` and `dossierKey`.
	 *
	 * @return list<mixed> The arguments.
	 */
	private function anonymizeArguments(mixed $anonymization, array $options): array {
		$request = $this->typedAnonymization(anonymization: $anonymization, options: $options);
		if ($request !== null) {
			return [$request];
		}

		return [$anonymization, $options['scope'], $options['dossierKey'], $this->runRecords->preserveStructure()];

	}//end anonymizeArguments()

	/**
	 * The anonymise call as OpenRegister's DocumentAnonymization, or null when the installed OpenRegister has none.
	 *
	 * The engine already builds one for a four-eyes run; an entity list is wrapped with the run's scope,
	 * dossier key and structure option, which the separate arguments carried before.
	 *
	 * @param mixed                $anonymization The engine's request, or the entity list.
	 * @param array<string, mixed> $options       The run options, with `scope` and `dossierKey`.
	 *
	 * @return object|null The request, or null.
	 */
	private function typedAnonymization(mixed $anonymization, array $options): ?object {
		if (is_object($anonymization) === true) {
			return $anonymization;
		}

		$class = WorkbenchEngineBridge::DOCUMENT_ANONYMIZATION;
		if (class_exists($class) === false) {
			return null;
		}

		return new $class(
			entities: (array)$anonymization,
			scope: (string)$options['scope'],
			fileKey: $options['dossierKey'],
			preserveStructure: $this->runRecords->preserveStructure()
		);

	}//end typedAnonymization()

	/**
	 * What the engine's anonymise call is given: the entities, wrapped with the run's call when the engine is here.
	 *
	 * @param array<int, mixed>    $mappedEntities The entities to replace.
	 * @param array<string, mixed> $options        The run options, with `scope`, `dossierKey` and `fourEyes`.
	 *
	 * @return mixed The anonymisation argument.
	 *
	 * @throws RedactionNotReviewedException When four eyes are asked for and no engine can enforce them.
	 */
	private function engineAnonymization(array $mappedEntities, array $options): mixed {
		if ($this->engine !== null) {
			return $this->engine->anonymization(entities: $mappedEntities, call: $this->engineCall(options: $options));
		}

		if (($options['fourEyes'] ?? false) === true) {
			throw new RedactionNotReviewedException(
				reason: 'four-eyes-unsupported',
				message: 'Four eyes are required for this document, and nothing here can enforce them.'
			);
		}

		return $mappedEntities;

	}//end engineAnonymization()

	/**
	 * The run's call as the engine is given it.
	 *
	 * @param array<string, mixed> $options The run options, with `scope`, `dossierKey` and `fourEyes`.
	 *
	 * @return array{scope: string, fileKey: mixed, preserveStructure: mixed, fourEyes: bool} The call.
	 */
	private function engineCall(array $options): array {
		return [
			'scope' => (string)$options['scope'],
			'fileKey' => $options['dossierKey'],
			'preserveStructure' => $this->runRecords->preserveStructure(),
			'fourEyes' => (($options['fourEyes'] ?? false) === true),
		];

	}//end engineCall()

	/**
	 * Record what the run did to the file's image content on its link.
	 *
	 * @param int                  $fileId The source file.
	 * @param array<string, mixed> $fields `imageRedactionPending` and `burnedRegionCount`.
	 *
	 * @return bool True when the link was updated.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.3
	 */
	public function recordImageRedaction(int $fileId, array $fields): bool {
		return $this->persistence->recordImageRedaction(fileId: $fileId, fields: $fields);

	}//end recordImageRedaction()

	/**
	 * Run the standard (non-EML) anonymise path for one document.
	 *
	 * Captures a textual projection of the ORIGINAL document BEFORE anonymization
	 * so the replacement statistics reflect which mapped entity values were
	 * actually present (and therefore eligible for str_ireplace inside
	 * OpenRegister's DocumentProcessingHandler) instead of a fabricated count —
	 * closes #286.
	 *
	 * Scope and dossierKey are passed positionally to OpenRegister's
	 * reflectively-resolved FileService; a null dossierKey lets OpenRegister fall
	 * back to the file's parent folder.
	 *
	 * @param mixed $fileService OpenRegister FileService.
	 * @param array<int, array<string,mixed>> $mappedEntities Entities forwarded to OpenRegister.
	 * @param array<string, mixed> $context Run context (see finaliseResult).
	 * @param array<string, mixed> $options outputFormat, scope, dossierKey and
	 *                                      unredactedEntities for this run.
	 *
	 * @return array<string, mixed> The anonymisation result.
	 *
	 * @throws ConversionFailedException When the PDF cascade is exhausted.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	private function anonymizeStandardDocument(mixed $fileService, array $mappedEntities, array $context, array $options): array {
		$node = $context['sourceNode'];
		$fileId = $context['fileId'];
		$originalText = $this->replacementVerifier->readNodeText(node: $node);

		$result = $this->anonymizeThroughTheEngine(
			fileService: $fileService,
			node: $node,
			mappedEntities: $mappedEntities,
			options: $options + ['fileId' => $fileId]
		);
		[$context, $residualEntities] = $this->withEngineReports(context: $context, fileService: $fileService);

		$verification = $this->replacementVerifier->verify(mappedEntities: $mappedEntities, originalText: $originalText);
		$this->replacementVerifier->logStats(fileId: $fileId, verification: $verification, residualCount: count($residualEntities));

		$result = $this->pdfOutput->convertResultToPdf(result: $result, outputFormat: $options['outputFormat'], fileId: $fileId);
		$context['anonymisedNode'] = $result;

		$resultInfo = $this->withConsentRequests(
			resultInfo: $this->buildResultInfo(result: $result, verification: $verification, residualEntities: $residualEntities),
			options: $options
		);

		return $this->finaliseResult(resultInfo: $resultInfo, context: $context);
	}//end anonymizeStandardDocument()

	/**
	 * Carry the engine's reports on the copy it just wrote into the context.
	 *
	 * @param array<string, mixed> $context     The run context.
	 * @param mixed                $fileService OpenRegister's file service.
	 *
	 * @return array{0: array<string, mixed>, 1: array<int, mixed>} The context with the
	 *         structure, sanitization, verification and placeholder reports, and the residual entities.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	private function withEngineReports(array $context, mixed $fileService): array {
		$context['structureReport'] = $this->locator->lastStructurePreservation(fileService: $fileService);
		$context['sanitizationReport'] = $this->locator->lastSanitizationReport(fileService: $fileService);
		// The engine's verdict on the copy it wrote (REQ-RWB-01); filinq has no verifier of its own.
		$context['engineVerification'] = $this->locator->lastVerification(fileService: $fileService);

		$residualEntities = $this->locator->lastResidualEntities(fileService: $fileService);
		$context['placeholderMap'] = $this->locator->lastPlaceholderMap(fileService: $fileService);

		return [$context, $residualEntities];
	}//end withEngineReports()

	/**
	 * Ask for publication consent for every entity the caller chose to leave unredacted.
	 *
	 * @param array<string, mixed> $resultInfo The result info.
	 * @param array<string, mixed> $options    The run options; unredactedEntities may be set.
	 *
	 * @return array<string, mixed> The result info, with the consent requests when any were made.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function withConsentRequests(array $resultInfo, array $options): array {
		if (empty($options['unredactedEntities']) === true) {
			return $resultInfo;
		}

		return $this->persistence->createConsentsForUnredactedEntities(
			resultInfo: $resultInfo,
			unredactedEntities: $options['unredactedEntities']
		);
	}//end withConsentRequests()

	/**
	 * Assemble the anonymise response payload.
	 *
	 * Surfaces the truth: `replacementsAttempted` is how many entities we forwarded
	 * to OR; `replacementsApplied` is how many of those actually appeared (and were
	 * therefore replaced) in the source text; `replacementsVerified` signals whether
	 * the source could be read as text at all (binary formats cannot be verified at
	 * this layer — see ReplacementVerificationService::readNodeText()). When
	 * verified is false, `replacementsApplied` is null and `replacementCount` falls
	 * back to attempted.
	 *
	 * @param mixed $result The anonymised node.
	 * @param array<string, mixed> $verification The verify() outcome.
	 * @param array<int, mixed> $residualEntities OpenRegister's best-effort residual list.
	 *
	 * @return array<string, mixed> The result info.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function buildResultInfo(mixed $result, array $verification, array $residualEntities): array {
		$resultInfo = $this->entityDetection->parseAnonymizationResult($result);

		$resultInfo['replacementsAttempted'] = $verification['replacementsAttempted'];
		$resultInfo['replacementsApplied'] = $verification['replacementsApplied'];
		$resultInfo['replacementsVerified'] = $verification['replacementsVerified'];
		$resultInfo['unmatchedEntities'] = $verification['unmatchedEntities'];

		// Legacy field for backwards compatibility. When we could verify, this
		// now reflects what was ACTUALLY replaced (no longer the fabricated
		// count that #286 flagged).
		$resultInfo['replacementCount'] = ($verification['replacementsApplied'] ?? $verification['replacementsAttempted']);

		// Surface best-effort residuals so the UI can warn that the file was
		// produced but some entities could not be fully removed, and let the
		// operator refine them. `complete` drives the warning banner.
		$resultInfo['complete'] = (count($residualEntities) === 0);
		$resultInfo['residualCount'] = count($residualEntities);
		$resultInfo['residualEntities'] = $residualEntities;

		return $resultInfo;
	}//end buildResultInfo()

	/**
	 * Apply the optional grondslagen summary and persist the anonymisation link.
	 *
	 * Shared tail of both the standard and the EML anonymise paths. The link is
	 * recorded on the success path only, guarded on a known anonymised file id.
	 *
	 * @param array<string, mixed> $resultInfo The result assembled so far.
	 * @param array<string, mixed> $context Run context: appendBasisSummary, anonymisedNode,
	 *                                      sourceNode, fileId, placeholderMap.
	 *
	 * @return array<string, mixed> The finalised result info.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-append-basis-summary-flag/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-4
	 */
	private function finaliseResult(array $resultInfo, array $context): array {
		if ($context['appendBasisSummary'] === true) {
			$resultInfo = $this->summaryAttacher->attachGrondslagenSummary(
				anonymisedNode: $context['anonymisedNode'],
				sourceFileId: $context['fileId'],
				resultInfo: $resultInfo,
				placeholderMap: $context['placeholderMap']
			);
		}

		// LAST, after the summary: the verdict is about the bytes actually
		// written, and the link and the key follow it (AnonymisationRunRecords).
		$resultInfo = $this->runRecords->record(resultInfo: $resultInfo, context: $context);

		// Opt-in, on the artifact as delivered: after the conversion and the
		// summary, which both write bytes an earlier pass never saw. Without
		// the flag nothing here runs and the result is what it always was.
		if ($context['sanitize'] === true) {
			$resultInfo = $this->sanitizeFinalArtifact(resultInfo: $resultInfo, context: $context);
		}

		return $resultInfo;
	}//end finaliseResult()

	/**
	 * Run the sanitization pass on the delivered artifact, or warn that it cannot.
	 *
	 * A missing pass never discards the anonymised file: the result keeps it
	 * and says it is unsanitized.
	 *
	 * @param array<string, mixed> $resultInfo The recorded run result.
	 * @param array<string, mixed> $context    The run context.
	 *
	 * @return array<string, mixed> The result with the sanitization outcome.
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-4
	 */
	private function sanitizeFinalArtifact(array $resultInfo, array $context): array {
		if ($this->finalSanitizer !== null) {
			return $this->finalSanitizer->apply(resultInfo: $resultInfo, context: $context);
		}

		$fileId = $resultInfo['anonymizedFileId'] ?? null;
		$resultInfo['sanitization'] = ['sanitized' => false, 'fileId' => $fileId, 'unsanitizedFileId' => $fileId];
		$resultInfo['sanitizationWarning'] = [
			'code' => 'sanitizer_unavailable',
			'message' => 'The anonymised file was kept but not sanitized: sanitizer_unavailable',
			'unsanitizedFileId' => $fileId,
		];

		return $resultInfo;
	}//end sanitizeFinalArtifact()
}//end class
