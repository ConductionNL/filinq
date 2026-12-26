<?php

/**
 * Financial Extraction Service
 *
 * Orchestrates the "scan-en-herken" pipeline: obtains text via OcrService
 * (reusing embedded PDF text where possible), runs the deterministic
 * heuristic extractors, reconciles totals, optionally refines low-confidence
 * fields through the local Nextcloud Assistant provider (absent-safe), and
 * persists the result on a `financialExtraction` OpenRegister object.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/financial-document-field-extraction/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Event\ExtractionVerdictEvent;
use OCA\Filinq\Event\FinancialExtractionCompletedEvent;
use OCA\Filinq\Event\UnattendedOutcome;
use OCA\Filinq\Event\Support\RequestOrigin;
use OCA\Filinq\Kernel\Contracts\FinancialExtractionServiceInterface;
use OCA\Filinq\Service\Extraction\AiPrompt;
use OCA\Filinq\Service\Extraction\AmountExtractor;
use OCA\Filinq\Service\Extraction\DateExtractor;
use OCA\Filinq\Service\Extraction\IbanExtractor;
use OCA\Filinq\Service\Extraction\KvkExtractor;
use OCA\Filinq\Service\Extraction\TotalsReconciler;
use OCA\Filinq\Service\Extraction\UnattendedVerdict;
use OCA\Filinq\Service\Extraction\VatIdExtractor;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Orchestrates financial-document field extraction.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 *
 * @spec openspec/specs/financial-document-field-extraction/spec.md
 */
class FinancialExtractionService implements FinancialExtractionServiceInterface {

	/**
	 * Valid `docType` values accepted by the extraction endpoint.
	 *
	 * @var array<int, string>
	 */
	private const VALID_DOC_TYPES = ['receipt', 'supplier-invoice'];

	/**
	 * Field keys that always exist in the shaped result (REQ-FIN-03), and
	 * their "empty" default value.
	 *
	 * @var array<string, mixed>
	 */
	private const FIELD_DEFAULTS = [
		'supplierName' => null,
		'supplierIban' => null,
		'supplierKvk' => null,
		'supplierVatId' => null,
		'invoiceNumber' => null,
		'issueDate' => null,
		'dueDate' => null,
		'currency' => null,
		'totalExcl' => null,
		'totalVat' => null,
		'totalIncl' => null,
		'vatBreakdown' => [],
		'lines' => [],
	];

	/**
	 * Labels used to locate the invoice/issue date.
	 *
	 * @var array<int, string>
	 */
	private const ISSUE_DATE_LABELS = ['factuurdatum', 'invoice date', 'datum'];

	/**
	 * Labels used to locate the due date.
	 *
	 * @var array<int, string>
	 */
	private const DUE_DATE_LABELS = ['vervaldatum', 'betaaldatum', 'due date', 'uiterste betaaldatum'];

	/**
	 * Labels used to locate the amount excluding VAT.
	 *
	 * @var array<int, string>
	 */
	private const TOTAL_EXCL_LABELS = ['subtotaal', 'totaal excl. btw', 'totaal exclusief btw', 'exclusief btw'];

	/**
	 * Labels used to locate the VAT amount.
	 *
	 * @var array<int, string>
	 */
	private const TOTAL_VAT_LABELS = ['btw', 'vat', 'omzetbelasting'];

	/**
	 * Labels used to locate the amount including VAT.
	 *
	 * @var array<int, string>
	 */
	private const TOTAL_INCL_LABELS = ['totaal', 'totaalbedrag', 'te betalen', 'total'];

	/**
	 * Labels used to locate the invoice number.
	 *
	 * @var array<int, string>
	 */
	private const INVOICE_NUMBER_LABELS = ['factuurnummer', 'factuur nr', 'invoice number', 'invoice no'];

	/**
	 * Confidence assigned to a heuristic supplier-name match.
	 *
	 * @var float
	 */
	private const SUPPLIER_NAME_CONFIDENCE = 0.55;

	/**
	 * Confidence assigned to a heuristic invoice-number match.
	 *
	 * @var float
	 */
	private const INVOICE_NUMBER_CONFIDENCE = 0.7;

	/**
	 * Confidence assigned to a currency-marker match.
	 *
	 * @var float
	 */
	private const CURRENCY_CONFIDENCE = 0.8;

	/**
	 * Confidence boost applied to totalExcl/totalVat/totalIncl when they reconcile.
	 *
	 * @var float
	 */
	private const RECONCILIATION_BOOST = 0.2;

	/**
	 * Confidence assigned to a field filled by the optional AI enhancement step.
	 *
	 * @var float
	 */
	private const AI_FILL_CONFIDENCE = 0.55;

	/**
	 * Fields at or below this confidence (or null) are eligible for AI
	 * enhancement, unless checksum-locked.
	 *
	 * @var float
	 */
	private const LOW_CONFIDENCE_THRESHOLD = 0.6;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Resolves OpenRegister's ObjectService.
	 * @param OpenRegisterResolver $registerResolver Resolves register/schema bindings, failing closed.
	 * @param IUserSession $userSession User session, for file resolution.
	 * @param IRootFolder $rootFolder Root folder, for file resolution.
	 * @param OcrService $ocrService OCR service (text acquisition seam).
	 * @param IEventDispatcher $eventDispatcher Dispatches the completion event.
	 * @param ContainerInterface $container DI container, for the optional AI provider.
	 * @param LoggerInterface $logger Logger.
	 * @param IbanExtractor $ibanExtractor Pure IBAN extractor.
	 * @param KvkExtractor $kvkExtractor Pure KvK extractor.
	 * @param VatIdExtractor $vatIdExtractor Pure BTW-nummer extractor.
	 * @param DateExtractor $dateExtractor Pure date extractor.
	 * @param AmountExtractor $amountExtractor Pure amount extractor.
	 * @param TotalsReconciler $totalsReconciler Pure totals reconciler.
	 * @param UnattendedVerdict|null $unattendedVerdict Judges whether an extraction can be trusted without a person (REQ-ERP-003).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly OpenRegisterResolver $registerResolver,
		private readonly IUserSession $userSession,
		private readonly IRootFolder $rootFolder,
		private readonly OcrService $ocrService,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IbanExtractor $ibanExtractor,
		private readonly KvkExtractor $kvkExtractor,
		private readonly VatIdExtractor $vatIdExtractor,
		private readonly DateExtractor $dateExtractor,
		private readonly AmountExtractor $amountExtractor,
		private readonly TotalsReconciler $totalsReconciler,
		private readonly ?UnattendedVerdict $unattendedVerdict = null,
	) {

	}//end __construct()

	/**
	 * Run the full extraction pipeline for a request and persist the result.
	 *
	 * @param array<string, mixed> $data Request body: `fileId|documentUri`, `docType`, `callbackEvent`, and
	 *                                   `capturedFileId` when the receipt came in through the capture route.
	 * @param string $requestedBy Nextcloud user id that initiated the extraction.
	 *
	 * @return array<string, mixed> The persisted `financialExtraction` object.
	 *
	 * @throws RuntimeException (code 400) On missing file reference or invalid docType.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function extractFinancial(array $data, string $requestedBy): array {
		$request = $this->resolveRequestParams(data: $data);

		$textResult = $this->resolveText(fileId: $request['resolvedFileId']);

		$heuristic = $this->runExtraction(text: $textResult['text'], docType: $request['docType']);
		$pipeline  = $this->applyAiEnhancement(text: $textResult['text'], result: $heuristic, requestedBy: $requestedBy)
			+ $this->unsupportedField(textResult: $textResult);

		$payload = $this->extractionPayload(
			request: ($request + ['requestedBy' => $requestedBy, 'capturedFileId' => ($data['capturedFileId'] ?? null)]),
			pipeline: $pipeline
		);

		// The unattended verdict, judged once and stored with the threshold it
		// used, so it says what held when a consumer acted (REQ-ERP-003).
		$outcome = $this->unattendedOutcome(heuristic: $heuristic, pipeline: $pipeline);
		if ($outcome !== null) {
			$payload = $payload + $outcome->toStored();
		}

		$savedArray = $this->persistExtraction(payload: $payload);

		if ($request['callbackEvent'] === true) {
			$this->dispatchCompletionEvent(payload: $payload);
			if ($outcome !== null) {
				$this->dispatchVerdictEvent(saved: $savedArray, payload: $payload, outcome: $outcome);
			}
		}

		return $savedArray;
	}//end extractFinancial()

	/**
	 * The extraction object a run stores, before its unattended verdict.
	 *
	 * @param array<string, mixed> $request  The resolved request parameters, with the requesting user as `requestedBy` and the request's
	 *                                       `capturedFileId`.
	 * @param array<string, mixed> $pipeline The extraction result after any AI enhancement.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	private function extractionPayload(array $request, array $pipeline): array {
		return [
			'documentUri' => $request['effectiveDocumentUri'],
			'docType' => $request['docType'],
			'requestedBy' => $request['requestedBy'],
			'sourceApp' => $request['sourceApp'],
			'fields' => $pipeline['fields'],
			'fieldConfidence' => $this->storableConfidence(confidence: $pipeline['fieldConfidence']),
			'overallConfidence' => $pipeline['overallConfidence'],
			'corrections' => [],
		] + $this->capturedFileField(captured: $request['capturedFileId'])
			+ array_intersect_key($pipeline, ['unsupportedType' => true]);

	}//end extractionPayload()

	/**
	 * The type of a file with no text path, so the extraction says why it is empty.
	 *
	 * @param array<string, mixed> $textResult The text source's answer.
	 *
	 * @return array<string, string> `unsupportedType`, or nothing.
	 *
	 * @spec openspec/changes/plain-text-extraction/specs/financial-document-field-extraction/spec.md
	 */
	private function unsupportedField(array $textResult): array {
		if (isset($textResult['unsupportedType']) === true) {
			return ['unsupportedType' => (string)$textResult['unsupportedType']];
		}

		return [];
	}//end unsupportedField()

	/**
	 * The photo a captured receipt was read from (REQ-ERP-001), when the request names one.
	 *
	 * @param mixed $captured The request's `capturedFileId`.
	 *
	 * @return array<string, int> `capturedFileId`, or nothing.
	 */
	private function capturedFileField(mixed $captured): array {
		if (is_numeric($captured) === true && (int)$captured > 0) {
			return ['capturedFileId' => (int)$captured];
		}

		return [];

	}//end capturedFileField()

	/**
	 * Store a financial extraction in the configured register and schema.
	 *
	 * @param array<string, mixed> $payload The extraction object.
	 *
	 * @return array<string, mixed> The stored object.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	private function persistExtraction(array $payload): array {
		$objectService = $this->settingsService->getObjectService();
		// Fails closed when unbound. An administrator sets these in the admin
		// settings UI and nothing auto-provisions them; unbound, the write
		// below went to register '' / schema '' and the extraction — supplier,
		// IBAN, KvK, VAT id and amounts read off an invoice — was silently
		// lost. An explicit error is diagnosable; a silent empty register is
		// not.
		['register' => $register, 'schema' => $schema] = $this->registerResolver->getFinancialExtractionRegisterAndSchema();

		$saved = $objectService->saveObject(
			object: $payload,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		return $this->toArray(object: $saved);

	}//end persistExtraction()

	/**
	 * The unattended verdict of a pipeline result, or null when no verdict service is wired.
	 *
	 * @param array<string, mixed> $heuristic The result before the model step.
	 * @param array<string, mixed> $pipeline  The result after it.
	 *
	 * @return UnattendedOutcome|null The verdict.
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/specs/financial-document-field-extraction/spec.md#requirement-each-extraction-carries-an-unattended-verdict-with-its-reasons-req-erp-003
	 */
	private function unattendedOutcome(array $heuristic, array $pipeline): ?UnattendedOutcome {
		if ($this->unattendedVerdict === null) {
			return null;
		}

		return $this->unattendedVerdict->judge(
			result: $pipeline,
			modelFilled: self::modelFilledFields(heuristic: $heuristic['fields'], final: $pipeline['fields'])
		);
	}//end unattendedOutcome()

	/**
	 * The fields the model filled that the heuristics left empty.
	 *
	 * @param array<string, mixed> $heuristic The fields before the model step.
	 * @param array<string, mixed> $final     The fields after it.
	 *
	 * @return list<string> The field names.
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/specs/financial-document-field-extraction/spec.md#requirement-each-extraction-carries-an-unattended-verdict-with-its-reasons-req-erp-003
	 */
	public static function modelFilledFields(array $heuristic, array $final): array {
		$filled = [];
		foreach ($final as $field => $value) {
			$before = ($heuristic[$field] ?? null);
			$empty  = ($before === null || $before === '' || $before === []);
			if ($empty === true && $value !== null && $value !== '' && $value !== []) {
				$filled[] = (string)$field;
			}
		}

		return $filled;
	}//end modelFilledFields()

	/**
	 * Dispatch `nl.conduction.filinq.extraction.verdict` after the completed
	 * event. A failure is logged and never fails the extraction (REQ-ERP-004).
	 *
	 * @param array<string, mixed> $saved   The saved extraction.
	 * @param array<string, mixed> $payload The persisted payload.
	 * @param UnattendedOutcome    $outcome The verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/specs/financial-document-field-extraction/spec.md#requirement-the-verdict-is-sent-as-a-sibling-event-req-erp-004
	 */
	private function dispatchVerdictEvent(array $saved, array $payload, UnattendedOutcome $outcome): void {
		try {
			$meta = ($saved['@self'] ?? []);
			if (is_array($meta) === false) {
				$meta = [];
			}

			$id = (string)(($meta['id'] ?? null) ?? ($saved['id'] ?? null) ?? ($saved['uuid'] ?? ''));
			$this->eventDispatcher->dispatchTyped(
				new ExtractionVerdictEvent(
					extractionId: $id,
					documentUri: (string)$payload['documentUri'],
					sourceApp: (string)$payload['sourceApp'],
					docType: (string)$payload['docType'],
					outcome: $outcome,
				)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				'Filinq: financial extraction completed but the verdict event could not be dispatched: '.$e->getMessage(),
				['exception' => $e]
			);
		}
	}//end dispatchVerdictEvent()

	/**
	 * Validate and normalise the extraction request body: docType, the
	 * fileId/documentUri file reference (with a best-effort fallback that
	 * derives a fileId from a trailing numeric documentUri segment), and the
	 * provenance flags.
	 *
	 * @param array<string, mixed> $data Request body.
	 *
	 * @return array{docType: string, sourceApp: string, callbackEvent: bool, resolvedFileId: int|null, effectiveDocumentUri: string}
	 *
	 * @throws RuntimeException (code 400) On missing file reference or invalid docType.
	 */
	private function resolveRequestParams(array $data): array {
		$docType = (string)($data['docType'] ?? '');
		if (in_array($docType, self::VALID_DOC_TYPES, true) === false) {
			throw new RuntimeException('docType must be "receipt" or "supplier-invoice"', 400);
		}

		[$fileId, $documentUri] = $this->extractFileReference(data: $data);
		if ($fileId === null && $documentUri === null) {
			throw new RuntimeException('Either fileId or documentUri is required', 400);
		}

		$resolvedFileId = $this->resolveFileIdFallback(fileId: $fileId, documentUri: $documentUri);
		$effectiveDocumentUri = $documentUri ?? ('nc://file/' . $fileId);

		return [
			'docType' => $docType,
			'sourceApp' => (string)($data['sourceApp'] ?? ''),
			'callbackEvent' => (bool)($data['callbackEvent'] ?? false),
			'resolvedFileId' => $resolvedFileId,
			'effectiveDocumentUri' => $effectiveDocumentUri,
		];

	}//end resolveRequestParams()

	/**
	 * Read the `fileId`/`documentUri` file reference off the request body.
	 *
	 * @param array<string, mixed> $data Request body.
	 *
	 * @return array{0: int|null, 1: string|null} `[fileId, documentUri]`.
	 */
	private function extractFileReference(array $data): array {
		$fileId = null;
		if (empty($data['fileId']) === false) {
			$fileId = (int)$data['fileId'];
		}

		$documentUri = null;
		if (empty($data['documentUri']) === false) {
			$documentUri = (string)$data['documentUri'];
		}

		return [$fileId, $documentUri];
	}//end extractFileReference()

	/**
	 * Best-effort fallback: when only a documentUri was supplied, derive a
	 * fileId from its trailing numeric path segment.
	 *
	 * @param int|null $fileId The explicit fileId, if any.
	 * @param string|null $documentUri The explicit documentUri, if any.
	 *
	 * @return int|null The resolved fileId, or null when unresolvable.
	 */
	private function resolveFileIdFallback(?int $fileId, ?string $documentUri): ?int {
		if ($fileId !== null || $documentUri === null) {
			return $fileId;
		}

		if (preg_match('/(\d+)\s*$/', $documentUri, $trailingId) !== 1) {
			return null;
		}

		return (int)$trailingId[1];
	}//end resolveFileIdFallback()

	/**
	 * Store human-corrected field values against an existing extraction.
	 *
	 * Additive/non-destructive: the original `fields` object is never
	 * mutated, corrections are appended to `corrections[]` (REQ-FIN-07).
	 *
	 * @param string $id The `financialExtraction` object id.
	 * @param array<string, mixed> $correctedFields Map of field name to corrected value.
	 * @param string $correctedBy Nextcloud user id submitting the corrections.
	 *
	 * @return array<string, mixed> The updated `financialExtraction` object.
	 *
	 * @throws RuntimeException (code 404) When no extraction exists for the given id.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function addCorrection(string $id, array $correctedFields, string $correctedBy): array {
		$objectService = $this->settingsService->getObjectService();
		// Gate-50 did not flag this pair — the null-check below sits inside its
		// 10-line window — but it carries the same defect: find() against
		// register '' returns null and this reports 404 "not found", so an
		// unconfigured instance denied corrections for extractions that exist.
		['register' => $register, 'schema' => $schema] = $this->registerResolver->getFinancialExtractionRegisterAndSchema();

		$object = $objectService->find(id: $id, options: new ObjectFindOptions(register: $register, schema: $schema));
		if ($object === null) {
			throw new RuntimeException('Financial extraction not found: ' . $id, 404);
		}

		$data = $this->toArray(object: $object);
		$corrections = $this->withCorrections(data: $data, correction: ['fields' => $correctedFields, 'by' => $correctedBy]);

		// Additive only — the original extraction result (`fields`,
		// `fieldConfidence`, `overallConfidence`) is left untouched.
		$data['corrections'] = $corrections;

		$saved = $objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
		);

		return $this->toArray(object: $saved);
	}//end addCorrection()

	/**
	 * The stored corrections of an extraction with the new ones appended.
	 *
	 * @param array<string, mixed> $data            The stored extraction.
	 * @param array{fields: array<string, mixed>, by: string} $correction The corrected values by field name, and the correcting user.
	 *
	 * @return array<int, array<string, mixed>> The corrections.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	private function withCorrections(array $data, array $correction): array {
		$originalFields = (array)($data['fields'] ?? []);
		$corrections    = (array)($data['corrections'] ?? []);
		$now            = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		foreach ($correction['fields'] as $fieldName => $correctedValue) {
			$corrections[] = [
				'field' => (string)$fieldName,
				'original' => ($originalFields[$fieldName] ?? null),
				'corrected' => $correctedValue,
				'correctedBy' => $correction['by'],
				'correctedAt' => $now,
			];
		}

		return $corrections;

	}//end withCorrections()

	/**
	 * Run the deterministic heuristic pipeline against extracted text.
	 *
	 * Pure given its input (no I/O): shapes the full REQ-FIN-03 field set
	 * (missing fields null, never omitted), assigns per-field confidence,
	 * and reconciles totals.
	 *
	 * @param string $text The extracted document text.
	 * @param string $docType `receipt` or `supplier-invoice`; part of the
	 *                        REQ-FIN-01 pipeline signature and reserved for
	 *                        a future docType-specific heuristic tuning pass
	 *                        — the current heuristics apply uniformly.
	 *
	 * @return array{fields: array<string, mixed>, fieldConfidence: array<string, float>, overallConfidence: float, reconciled: bool}
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $docType reserved for future per-type heuristic tuning
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function runExtraction(string $text, string $docType): array {
		$found = array_filter($this->extractFields(text: $text), static fn (array $one): bool => $one['value'] !== null);
		$values = array_map(static fn (array $one): mixed => $one['value'], $found);
		$fields = array_merge(self::FIELD_DEFAULTS, $values, ['vatBreakdown' => $this->extractVatBreakdown(text: $text)]);
		$reconciled = $this->totalsReconciler->reconciles($fields['totalExcl'], $fields['totalVat'], $fields['totalIncl']);
		$confidence = $this->confidenceOf(found: $found, reconciled: $reconciled);

		return [
			'fields' => $fields,
			'fieldConfidence' => $confidence,
			'overallConfidence' => $this->aggregateConfidence(confidence: $confidence),
			'reconciled' => $reconciled,
		];

	}//end runExtraction()

	/**
	 * Run every field extractor over the text.
	 *
	 * @param string $text The extracted document text.
	 *
	 * @return array<string, array{value: mixed, confidence: float}> Extractor result per field.
	 */
	private function extractFields(string $text): array {
		return [
			'supplierIban' => $this->ibanExtractor->extract($text),
			'supplierKvk' => $this->kvkExtractor->extract($text),
			'supplierVatId' => $this->vatIdExtractor->extract($text),
			'invoiceNumber' => $this->extractInvoiceNumber(text: $text),
			'supplierName' => $this->extractSupplierName(text: $text),
			'currency' => $this->extractCurrency(text: $text),
			'issueDate' => $this->dateExtractor->extractLabelled($text, self::ISSUE_DATE_LABELS),
			'dueDate' => $this->dateExtractor->extractLabelled($text, self::DUE_DATE_LABELS),
			'totalExcl' => $this->amountExtractor->extractLabelled($text, self::TOTAL_EXCL_LABELS),
			'totalVat' => $this->amountExtractor->extractLabelled($text, self::TOTAL_VAT_LABELS),
			'totalIncl' => $this->amountExtractor->extractLabelled($text, self::TOTAL_INCL_LABELS),
		];
	}//end extractFields()

	/**
	 * The confidence per found field; the amount fields get a boost when the
	 * totals reconcile.
	 *
	 * @param array<string, array{value: mixed, confidence: float}> $found Extractor result per found field.
	 * @param bool $reconciled Whether the totals reconcile.
	 *
	 * @return array<string, float> Confidence per field.
	 */
	private function confidenceOf(array $found, bool $reconciled): array {
		$confidence = array_map(static fn (array $one): float => $one['confidence'], $found);
		if ($reconciled === false) {
			return $confidence;
		}

		foreach (['totalExcl', 'totalVat', 'totalIncl'] as $amountField) {
			if (isset($confidence[$amountField]) === true) {
				$confidence[$amountField] = min(1.0, $confidence[$amountField] + self::RECONCILIATION_BOOST);
			}
		}

		return $confidence;
	}//end confidenceOf()

	/**
	 * The confidences as the register stores them.
	 *
	 * `fieldConfidence` is a required object, and OpenRegister refuses an
	 * empty one. A read that found nothing (a photo without a text layer on a
	 * server without OCR, say) still names every field, each at 0.0, so the
	 * extraction is saved and answered instead of failing with a 500.
	 *
	 * @param array<string, float> $confidence Confidence per field that was read.
	 *
	 * @return array<string, float> The same, or every single-value field at 0.0 when none was read.
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/specs/receipt-photo-capture/spec.md#requirement-one-call-stores-a-photo-and-starts-the-read-req-erp-001
	 */
	private function storableConfidence(array $confidence): array {
		if ($confidence !== []) {
			return $confidence;
		}

		$singleValued = array_filter(self::FIELD_DEFAULTS, static fn (mixed $default): bool => $default === null);

		return array_fill_keys(array_keys($singleValued), 0.0);
	}//end storableConfidence()

	/**
	 * Apply an optional AI-backend enhancement pass to fill null/low-confidence
	 * fields (REQ-FIN-06). Absent-safe: returns the input unchanged when no
	 * provider is available or the AI call fails for any reason.
	 *
	 * @param string $text The extracted document text.
	 * @param array<string, mixed> $result The heuristic-only pipeline result
	 *                                     (`{fields, fieldConfidence,
	 *                                     overallConfidence, reconciled}`,
	 *                                     see {@see runExtraction()}).
	 * @param string $requestedBy Nextcloud user id (task quota attribution).
	 *
	 * @return array<string, mixed> The (possibly AI-enhanced) pipeline result, same shape as the input.
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function applyAiEnhancement(string $text, array $result, string $requestedBy): array {
		$fillable = $this->fillableFields(result: $result);
		if ($fillable === [] || trim($text) === '') {
			return $result;
		}

		$manager = $this->localAi()->manager();
		if ($manager === null) {
			return $result;
		}

		try {
			$prompt = new AiPrompt(text: $this->buildPrompt(text: $text, fillable: $fillable), requestedBy: $requestedBy);
			$decoded = json_decode($this->localAi()->stripCodeFences(text: $this->localAi()->run(manager: $manager, prompt: $prompt)), associative: true);
			if (is_array($decoded) === false) {
				return $result;
			}

			$result = $this->mergeAiFields(result: $result, values: $this->aiValues(fillable: $fillable, decoded: $decoded));
		} catch (Throwable $e) {
			$this->logger->warning(
				'Filinq: AI extraction enhancement failed, returning heuristic-only result: ' . $e->getMessage()
			);
		}//end try

		return $result;
	}//end applyAiEnhancement()

	/**
	 * The AI's decoded values for the fillable fields, in fillable order,
	 * leaving out null and empty values.
	 *
	 * @param array<int, string> $fillable Field names the AI was allowed to fill.
	 * @param array<string, mixed> $decoded Decoded AI JSON response.
	 *
	 * @return array<string, mixed> Value per field to fill.
	 */
	private function aiValues(array $fillable, array $decoded): array {
		$values = [];
		foreach ($fillable as $field) {
			$value = ($decoded[$field] ?? null);
			if ($value !== null && $value !== '') {
				$values[$field] = $value;
			}
		}

		return $values;
	}//end aiValues()

	/**
	 * Write the AI values onto the pipeline result, each at the fixed
	 * AI-fill confidence, and recompute the aggregate.
	 *
	 * @param array<string, mixed> $result Pipeline result to merge onto.
	 * @param array<string, mixed> $values Value per field to fill.
	 *
	 * @return array<string, mixed> The merged pipeline result.
	 */
	private function mergeAiFields(array $result, array $values): array {
		foreach ($values as $field => $value) {
			$result['fields'][$field] = $value;
			$result['fieldConfidence'][$field] = self::AI_FILL_CONFIDENCE;
		}

		$result['overallConfidence'] = $this->aggregateConfidence(confidence: $result['fieldConfidence']);

		return $result;
	}//end mergeAiFields()

	/**
	 * Heuristic supplier-name match: a capitalised phrase ending in a Dutch
	 * legal-entity suffix (B.V. / N.V.).
	 *
	 * @param string $text The text to search.
	 *
	 * @return array{value: string|null, confidence: float}
	 */
	private function extractSupplierName(string $text): array {
		$matched = preg_match(
			'/\b([A-Z][A-Za-z0-9&.,\'\- ]{1,58}?\s(?:B\.?V\.?|N\.?V\.?))/',
			$text,
			$matches
		);

		if ($matched === 1) {
			return [
				'value' => trim($matches[1]),
				'confidence' => self::SUPPLIER_NAME_CONFIDENCE,
			];
		}

		return ['value' => null, 'confidence' => 0.0];
	}//end extractSupplierName()

	/**
	 * Heuristic invoice-number match: a labelled alphanumeric token.
	 *
	 * @param string $text The text to search.
	 *
	 * @return array{value: string|null, confidence: float}
	 */
	private function extractInvoiceNumber(string $text): array {
		$labelPattern = implode(
			'|',
			array_map(static fn (string $label): string => preg_quote($label, '/'), self::INVOICE_NUMBER_LABELS)
		);

		$matched = preg_match(
			'/\b(?:' . $labelPattern . ')\b\.?\s*[:\-]?\s*([A-Za-z0-9\-\/]{3,30})/i',
			$text,
			$matches
		);

		if ($matched === 1) {
			return [
				'value' => $matches[1],
				'confidence' => self::INVOICE_NUMBER_CONFIDENCE,
			];
		}

		return ['value' => null, 'confidence' => 0.0];
	}//end extractInvoiceNumber()

	/**
	 * Heuristic currency marker: `€` or `EUR` anywhere in the text.
	 *
	 * @param string $text The text to search.
	 *
	 * @return array{value: string|null, confidence: float}
	 */
	private function extractCurrency(string $text): array {
		if (preg_match('/€|\bEUR\b/i', $text) === 1) {
			return [
				'value' => 'EUR',
				'confidence' => self::CURRENCY_CONFIDENCE,
			];
		}

		return ['value' => null, 'confidence' => 0.0];
	}//end extractCurrency()

	/**
	 * Extract a VAT breakdown (rate/base/amount) per distinct VAT rate
	 * mentioned in the text. For each `NN%` occurrence, the amount tokens on
	 * the same line are inspected: the larger is treated as the base, the
	 * smaller as the VAT amount (REQ-FIN-03).
	 *
	 * @param string $text The text to search.
	 *
	 * @return array<int, array{rate: int, base: float|null, amount: float|null}>
	 */
	private function extractVatBreakdown(string $text): array {
		$matchCount = preg_match_all('/([0-9]{1,2})\s?%/', $text, $rateMatches, PREG_OFFSET_CAPTURE);
		if ($matchCount === false || $matchCount === 0) {
			return [];
		}

		$breakdown = [];
		$seenRates = [];
		$lines = explode("\n", $text);

		foreach ($rateMatches[1] as $rateMatch) {
			$rate = (int)$rateMatch[0];
			if (isset($seenRates[$rate]) === true) {
				continue;
			}

			$seenRates[$rate] = true;
			$breakdown[]      = $this->vatEntry(rate: $rate, lineText: $this->lineContaining(lines: $lines, offset: $rateMatch[1]));
		}//end foreach

		return $breakdown;
	}//end extractVatBreakdown()

	/**
	 * One VAT rate with the base and amount read from its line.
	 *
	 * @param int    $rate     The VAT rate in percent.
	 * @param string $lineText The line the rate is on.
	 *
	 * @return array{rate: int, base: float|null, amount: float|null}
	 */
	private function vatEntry(int $rate, string $lineText): array {
		$values = array_column($this->amountExtractor->extractAll($lineText), 'value');

		[$base, $amount] = $this->splitBaseAndAmount(values: $values);

		return ['rate' => $rate, 'base' => $base, 'amount' => $amount];

	}//end vatEntry()

	/**
	 * Split VAT-line amount tokens into a (base, amount) pair: with two or
	 * more values the larger is the base and the smaller the VAT amount
	 * (valid for rates under 100%); with a single value it is treated as
	 * the VAT amount only.
	 *
	 * @param array<int, float> $values Amount values found on the VAT-rate line.
	 *
	 * @return array{0: float|null, 1: float|null} `[base, amount]`.
	 */
	private function splitBaseAndAmount(array $values): array {
		if (count($values) >= 2) {
			return [max($values), min($values)];
		}

		if (count($values) === 1) {
			return [null, $values[0]];
		}

		return [null, null];
	}//end splitBaseAndAmount()

	/**
	 * Find the line of text containing a given byte offset.
	 *
	 * @param array<int, string> $lines Pre-split lines of the full text.
	 * @param int $offset Byte offset within the original text.
	 *
	 * @return string The line containing the offset.
	 */
	private function lineContaining(array $lines, int $offset): string {
		$consumed = 0;
		foreach ($lines as $line) {
			$length = strlen($line) + 1;
			if ($offset < ($consumed + $length)) {
				return $line;
			}

			$consumed += $length;
		}

		$lastLine = end($lines);
		if ($lastLine === false) {
			return '';
		}

		return $lastLine;
	}//end lineContaining()

	/**
	 * Aggregate populated field confidences into a single overall score.
	 *
	 * @param array<string, float> $confidence Per-field confidence map.
	 *
	 * @return float The aggregate confidence (0..1), or 0 when empty.
	 */
	private function aggregateConfidence(array $confidence): float {
		if ($confidence === []) {
			return 0.0;
		}

		$average = (float)array_sum($confidence) / (float)count($confidence);

		return round(min(1.0, max(0.0, $average)), 2);
	}//end aggregateConfidence()

	/**
	 * Determine which scalar fields are eligible for AI enhancement: null or
	 * below the low-confidence threshold, and not checksum-locked.
	 *
	 * @param array{fields: array<string, mixed>, fieldConfidence: array<string, float>, reconciled: bool} $result Pipeline result.
	 *
	 * @return array<int, string> Fillable field names.
	 */
	private function fillableFields(array $result): array {
		$locked = $this->lockedFields(result: $result);
		$target = [];

		foreach ($result['fields'] as $field => $value) {
			if (in_array($field, ['vatBreakdown', 'lines'], true) === true) {
				// AI enhancement targets scalar fields only.
				continue;
			}

			if (in_array($field, $locked, true) === true) {
				continue;
			}

			$confidence = ($result['fieldConfidence'][$field] ?? 0.0);
			if ($value === null || $confidence < self::LOW_CONFIDENCE_THRESHOLD) {
				$target[] = $field;
			}
		}

		return $target;
	}//end fillableFields()

	/**
	 * Determine which fields are checksum-locked and must never be
	 * overwritten by the AI enhancement step (REQ-FIN-06).
	 *
	 * @param array{fields: array<string, mixed>, reconciled: bool} $result Pipeline result.
	 *
	 * @return array<int, string> Locked field names.
	 */
	private function lockedFields(array $result): array {
		$locked = [];
		if (($result['fields']['supplierIban'] ?? null) !== null) {
			$locked[] = 'supplierIban';
		}

		if ($result['reconciled'] === true) {
			$locked = array_merge($locked, ['totalExcl', 'totalVat', 'totalIncl']);
		}

		return $locked;
	}//end lockedFields()

	/**
	 * Build the structured-extraction prompt for the AI enhancement step.
	 *
	 * @param string $text Document text (truncated for prompt size).
	 * @param array<int, string> $fillable Field names the AI should attempt to fill.
	 *
	 * @return string The prompt.
	 */
	private function buildPrompt(string $text, array $fillable): string {
		$excerpt = mb_substr($text, 0, 4000);
		$fields = implode(', ', $fillable);

		return 'You extract structured fields from a Dutch/English financial document (receipt or '
			. 'supplier invoice). Return ONLY a strict JSON object (no markdown, no commentary) with '
			. 'exactly these keys: ' . $fields . '. Use null for a field you cannot determine with '
			. 'confidence. Do not invent values.' . "\n\nDocument text:\n" . $excerpt;

	}//end buildPrompt()

	/**
	 * Dispatch the canonical `nl.conduction.filinq.extraction.completed`
	 * event. Fail-soft: the already-persisted result is never rolled back on
	 * a dispatch failure (mirrors SigningService::emitConclusionIfDelegated).
	 *
	 * @param array<string, mixed> $payload The persisted extraction: document, requester,
	 *                                      app, type, fields and confidences.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	private function dispatchCompletionEvent(array $payload): void {
		try {
			$event = new FinancialExtractionCompletedEvent(
				origin: new RequestOrigin(requestedBy: $payload['requestedBy'], sourceApp: $payload['sourceApp']),
				documentUri: $payload['documentUri'],
				docType: $payload['docType'],
				fields: $payload['fields'],
				fieldConfidence: $payload['fieldConfidence'],
				overallConfidence: $payload['overallConfidence'],
			);

			$this->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $e) {
			$this->logger->error(
				'Filinq: financial extraction completed but event dispatch failed: ' . $e->getMessage(),
				['exception' => $e]
			);
		}

	}//end dispatchCompletionEvent()

	/**
	 * Resolve document text for a Nextcloud file id: embedded PDF text when
	 * present, otherwise OCR (REQ-FIN-01). Delegates to the shared text source.
	 *
	 * @param int|null $fileId The Nextcloud file id, or null when unresolvable.
	 *
	 * @return array{text: string, ocrConfidence: float, unsupportedType?: string}
	 */
	private function resolveText(?int $fileId): array {
		return (new DocumentTextSource(
			rootFolder: $this->rootFolder,
			userSession: $this->userSession,
			ocrService: $this->ocrService,
			logger: $this->logger
		))->resolveText(fileId: $fileId);

	}//end resolveText()

	/**
	 * The local AI manager access, over this service's container.
	 *
	 * @return LocalTextAi
	 */
	private function localAi(): LocalTextAi {
		return new LocalTextAi(container: $this->container);

	}//end localAi()

	/**
	 * Normalise an ObjectService result to an array (mirrors
	 * SigningService::toArray()).
	 *
	 * @param mixed $object The ObjectEntity (or array) to normalise.
	 *
	 * @return array<string, mixed> The serialized object.
	 */
	private function toArray(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return $object->jsonSerialize();
		}

		return (array)$object;
	}//end toArray()
}//end class
