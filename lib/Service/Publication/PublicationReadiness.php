<?php

/**
 * Publication readiness
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Publication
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

namespace OCA\Filinq\Service\Publication;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\RedactionAccessibilityService;
use OCA\Filinq\Service\Redaction\RedactionVerdictRecorder;

/**
 * The three checks a document passes before it may be handed off.
 *
 * Entities reviewed: a redacted copy exists and a person marked its
 * detected entities as checked. Consent clear: every consent request for
 * the document allows publication. Prohibitions clear: no active
 * publication prohibition matches anyone the consent requests name. Each
 * reason names record ids, never the person, so the verdict can be stored
 * and shown.
 *
 * Anything that cannot be read counts as not ready: an unconfigured
 * consent register or a missing review mark blocks, it does not wave the
 * document through.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Publication
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 */
class PublicationReadiness {

	/**
	 * Constructor
	 *
	 * @param ConsentService                 $consents      The consent records and their clearance
	 * @param ConsentCrudService             $consentConfig Where consent records are kept
	 * @param PolicyMatchService             $policies      The publication prohibitions
	 * @param WorkbenchEngineBridgeInterface $marks         Who checked the detected entities, in OpenRegister
	 * @param PublicationStore               $store         The redacted copy
	 * @param RedactionAccessibilityService|null $accessibility Whether the redacted copy kept its accessibility,
	 *                                                          and what that means for the hand-off
	 * @param PdfUaReadinessCheck|null      $pdfUa         Which PDFs of the record did not pass PDF/UA,
	 *                                                     and whether that blocks the hand-off
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ConsentService $consents,
		private readonly ConsentCrudService $consentConfig,
		private readonly PolicyMatchService $policies,
		private readonly WorkbenchEngineBridgeInterface $marks,
		private readonly PublicationStore $store,
		private readonly ?RedactionAccessibilityService $accessibility = null,
		private readonly ?PdfUaReadinessCheck $pdfUa = null,
	) {

	}//end __construct()

	/**
	 * Run the three checks and write the verdicts onto the record.
	 *
	 * @param array<string, mixed> $record The publication record
	 * @param DateTimeImmutable    $now    The moment
	 *
	 * @return array<string, mixed> The record with entitiesReviewed, consentClear,
	 *                              prohibitionsClear, readinessReasons, readinessEvaluatedAt
	 *                              and, when found, redactedFileRef.
	 *
	 * @spec openspec/changes/archive/2026-09-29-woo-publicatie-pipeline/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-2.3
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-publication-readiness-counts-a-pdfua-verdict-that-did-not-pass-req-ddpum-007
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	public function evaluate(array $record, DateTimeImmutable $now): array {
		$fileId = (string) ($record['documentFileRef'] ?? '');

		[$redacted, $reviewed, $reasons] = $this->reviewState(fileId: $fileId);
		[$consentClear, $prohibitionsClear, $more] = $this->consentAndProhibitions(fileId: $fileId, now: $now);
		$link = $this->linkOf(fileId: $fileId, redacted: $redacted);
		[$record, $warnings] = $this->withAccessibility(record: $record, redacted: $redacted, link: $link);
		[$record, $verdictReasons] = $this->withVerdict(record: $record, redacted: $redacted, link: $link);
		[$record, $pdfUaReasons] = $this->withPdfUa(record: $record, fileIds: [$redacted, $fileId]);
		[$record, $withheld] = $this->withWithheld(record: $record, fileId: $fileId);

		$record['redactedFileRef'] = $redacted;
		$record['entitiesReviewed'] = $redacted !== '' && $reviewed === true;
		$record['consentClear'] = $consentClear;
		$record['prohibitionsClear'] = $prohibitionsClear;
		$record['readinessReasons'] = array_merge($withheld, $reasons, $warnings, $verdictReasons, $pdfUaReasons, $more);
		$record['readinessEvaluatedAt'] = $now->format(DateTimeInterface::ATOM);

		return $record;

	}//end evaluate()

	/**
	 * Whether all three checks passed.
	 *
	 * @param array<string, mixed> $record An evaluated record
	 *
	 * @return bool True when the document may be handed off.
	 *
	 * @spec openspec/changes/archive/2026-09-29-woo-publicatie-pipeline/tasks.md#task-2.2
	 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-2.3
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-publication-readiness-counts-a-pdfua-verdict-that-did-not-pass-req-ddpum-007
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	public function isReady(array $record): bool {
		$accessible = $this->isAccessible(record: $record);

		return ($record['withheld'] ?? false) !== true
			&& self::checksPassed(record: $record) === true
			&& ($record['verificationVerdict'] ?? '') === RedactionVerdictRecorder::CLEAN
			&& $accessible === true
			&& PdfUaReadinessCheck::lets(gate: (string) ($record['pdfUaGate'] ?? PdfUaReadinessCheck::GATE_CLEAR)) === true;

	}//end isReady()

	/**
	 * Whether the review, consent and prohibition checks all passed.
	 *
	 * @param array<string, mixed> $record An evaluated record
	 *
	 * @return bool True when each of the three is true.
	 */
	private static function checksPassed(array $record): bool {
		foreach (['entitiesReviewed', 'consentClear', 'prohibitionsClear'] as $check) {
			if (($record[$check] ?? false) !== true) {
				return false;
			}
		}

		return true;

	}//end checksPassed()

	/**
	 * The consent and prohibition verdicts.
	 *
	 * @param string            $fileId The document
	 * @param DateTimeImmutable $now    The moment
	 *
	 * @return array{0: bool, 1: bool, 2: list<string>} Consent clear, prohibitions clear, reasons.
	 */
	private function consentAndProhibitions(string $fileId, DateTimeImmutable $now): array {
		$config = $this->consentConfig->getConsentConfig();
		if ($config === null) {
			return [false, false, ['The consent register is not configured, so consent and prohibitions cannot be checked']];
		}

		$clearance = $this->consents->isDocumentConsentClear(
			documentId: $fileId,
			register: $config['register'],
			schema: $config['schema'],
			now: $now
		);
		$prohibited = $this->prohibitionReasons(fileId: $fileId, config: $config);

		return [$clearance['clear'], $prohibited === [], array_merge($clearance['reasons'], array_values($prohibited))];

	}//end consentAndProhibitions()

	/**
	 * The redacted copy, whether its detected entities were checked, and the reasons when not.
	 *
	 * The redacted copy is always derived from the anonymisation link, never
	 * taken from the stored record: the published file is the redacted copy
	 * of this document.
	 *
	 * @param string $fileId The document
	 *
	 * @return array{0: string, 1: bool, 2: list<string>} The redacted copy, reviewed, reasons.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function reviewState(string $fileId): array {
		$redacted = (string) $this->store->findRedactedCopy(fileId: $fileId);
		$reasons = [];
		if ($redacted === '') {
			$reasons[] = 'Document ' . $fileId . ' has no redacted copy yet';
		}

		$reviewed = isset($this->marks->marksFor(fileIds: [(int)$fileId])[(int)$fileId]);
		if ($reviewed === false) {
			$reasons[] = 'Nobody has checked the detected entities of document ' . $fileId;
		}

		return [$redacted, $reviewed, $reasons];

	}//end reviewState()

	/**
	 * Record the redacted copy's accessibility state and the gate's warning when it does not clear.
	 *
	 * Only asked when there is a redacted copy and the accessibility service is available.
	 *
	 * @param array<string, mixed>      $record   The publication record
	 * @param string                    $redacted The redacted copy, '' when there is none
	 * @param array<string, mixed>|null $link     The anonymisation link of the document
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The record and the warnings.
	 */
	private function withAccessibility(array $record, string $redacted, ?array $link): array {
		if ($redacted === '' || $this->accessibility === null) {
			return [$record, []];
		}

		$record['accessibilityState'] = (string) ($link['structurePreservation']['state'] ?? 'unknown');
		$gate = $this->accessibility->gate(
			state: $record['accessibilityState'],
			overrideReason: (string) ($record['accessibilityOverrideReason'] ?? '')
		);
		if ($gate['clear'] === false) {
			return [$record, [(string) $gate['warning']]];
		}

		return [$record, []];

	}//end withAccessibility()

	/**
	 * The document's anonymisation link, read once, only when there is a redacted copy.
	 *
	 * @param string $fileId   The document
	 * @param string $redacted The redacted copy, '' when there is none
	 *
	 * @return array<string, mixed>|null The link.
	 */
	private function linkOf(string $fileId, string $redacted): ?array {
		if ($redacted === '') {
			return null;
		}

		return $this->store->findRedactionLink(fileId: $fileId);

	}//end linkOf()

	/**
	 * Record OpenRegister's verdict on the redacted copy, and the reason when it is not `clean`.
	 *
	 * Only `clean` lets the document through (REQ-RWB-01). A link without a
	 * verdict counts as `unverifiable`: nobody checked that copy.
	 *
	 * @param array<string, mixed>      $record   The publication record
	 * @param string                    $redacted The redacted copy, '' when there is none
	 * @param array<string, mixed>|null $link     The anonymisation link of the document
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The record and the reason.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	private function withVerdict(array $record, string $redacted, ?array $link): array {
		unset($record['verificationVerdict']);
		if ($redacted === '') {
			return [$record, []];
		}

		$verdict = (string) ($link['verificationVerdict'] ?? '');
		if (in_array($verdict, RedactionVerdictRecorder::VERDICTS, true) === false) {
			$verdict = RedactionVerdictRecorder::UNVERIFIABLE;
		}

		$record['verificationVerdict'] = $verdict;
		if ($verdict === RedactionVerdictRecorder::CLEAN) {
			return [$record, []];
		}

		$fileId = (string) ($record['documentFileRef'] ?? '');

		return [$record, ['OpenRegister found the redacted copy of document ' . $fileId . ' ' . $verdict . ', so it may not be published']];

	}//end withVerdict()

	/**
	 * Mark a document withheld in full, with the reason it is then not for publication.
	 *
	 * @param array<string, mixed> $record The publication record
	 * @param string               $fileId The document
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The record and the reason.
	 *
	 * @spec openspec/changes/image-redaction/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
	 */
	private function withWithheld(array $record, string $fileId): array {
		$link = $this->store->findWithheldLink(fileId: $fileId);
		if ($link === null) {
			return [$record, []];
		}

		$record['withheld'] = true;

		$bases = array_map('strval', array_filter((array) ($link['withheldBases'] ?? []), 'is_scalar'));

		return [$record, ['Document ' . $fileId . ' is withheld in full on ' . implode(', ', $bases) . ', so it is not for publication']];

	}//end withWithheld()

	/**
	 * Record the PDF/UA gate of the record's PDFs and its reasons.
	 *
	 * Only asked when the PDF/UA check is available; without it the record
	 * keeps no `pdfUaGate` and the hand-off is not held on it.
	 *
	 * @param array<string, mixed> $record  The publication record
	 * @param array<int, string>   $fileIds The redacted copy and the document
	 *
	 * @return array{0: array<string, mixed>, 1: list<string>} The record and the reasons.
	 */
	private function withPdfUa(array $record, array $fileIds): array {
		if ($this->pdfUa === null) {
			return [$record, []];
		}

		$verdict = $this->pdfUa->evaluate(fileIds: $fileIds, documentType: (string) ($record['documentType'] ?? ''));
		$record['pdfUaGate'] = $verdict['gate'];

		return [$record, $verdict['reasons']];

	}//end withPdfUa()

	/**
	 * Whether the recorded accessibility state lets the document through.
	 *
	 * @param array<string, mixed> $record An evaluated record
	 *
	 * @return bool True when no state is recorded, the service is absent, or the gate clears.
	 */
	private function isAccessible(array $record): bool {
		if ($this->accessibility === null || isset($record['accessibilityState']) === false) {
			return true;
		}

		return $this->accessibility->gate(
			state: (string) $record['accessibilityState'],
			overrideReason: (string) ($record['accessibilityOverrideReason'] ?? '')
		)['clear'];

	}//end isAccessible()

	/**
	 * The prohibitions that apply to someone the document's consent requests name, by prohibition.
	 *
	 * @param string                $fileId The document
	 * @param array<string, string> $config Where consent records are kept
	 *
	 * @return array<string, string> The reason per matching prohibition uuid.
	 */
	private function prohibitionReasons(string $fileId, array $config): array {
		$prohibited = [];
		$records = $this->consents->getConsentsByDocument(documentId: $fileId, register: $config['register'], schema: $config['schema']);
		foreach ($records as $consent) {
			$match = $this->prohibitionFor(consent: $consent);
			if ($match !== null) {
				$prohibited[$match['uuid']] = 'Publication prohibition ' . $match['uuid'] . ' applies to someone in the document';
			}
		}

		return $prohibited;

	}//end prohibitionReasons()

	/**
	 * The publication prohibition matching the person a document-scope consent request names.
	 *
	 * @param array<string, mixed> $consent The consent record
	 *
	 * @return array<string, mixed>|null The prohibition, or null for an entity-scope or nameless request.
	 */
	private function prohibitionFor(array $consent): ?array {
		$text = (string) ($consent['entityText'] ?? '');
		if (($consent['scope'] ?? 'document') === 'entity' || $text === '') {
			return null;
		}

		return $this->policies->matchProhibition(entityText: $text, entityType: (string) ($consent['entityType'] ?? 'PERSON'));

	}//end prohibitionFor()
}//end class
