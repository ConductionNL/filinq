<?php

/**
 * Anonymisation refusal responses
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCA\Filinq\Exception\DetectionUnavailableException;
use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCP\AppFramework\Http;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Maps the refusals an anonymisation run can end in onto their response payloads.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */
final class AnonymizeRefusals {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger for refusal reporting.
	 * @param IL10N           $l10n   The localization service.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Map a refused run with no live detector onto its response payload.
	 *
	 * 503: the instance cannot anonymise until an admin turns a detector on or
	 * brings it back. No file was written.
	 *
	 * @param DetectionUnavailableException $refusal The refusal.
	 * @param int $fileId The Nextcloud file ID (for the log context).
	 *
	 * @return array{status: int, body: array<string, mixed>} The response payload.
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-2
	 */
	public function detectionUnavailable(DetectionUnavailableException $refusal, int $fileId): array {
		$this->logger->warning(
			$refusal->getMessage(),
			['fileId' => $fileId, 'reason' => $refusal->getReason()]
		);

		return [
			'status' => Http::STATUS_SERVICE_UNAVAILABLE,
			'body' => [
				'error' => $this->detectionMessage(refusal: $refusal),
				'detectionUnavailable' => $refusal->getReason(),
				'detectionBackend' => $refusal->getBackend(),
			],
		];

	}//end detectionUnavailable()

	/**
	 * The message for a refused run with no live detector.
	 *
	 * @param DetectionUnavailableException $refusal The refusal.
	 *
	 * @return string The message, by the refusal's reason.
	 */
	private function detectionMessage(DetectionUnavailableException $refusal): string {
		$messages = [
			DetectionUnavailableException::REASON_DISABLED => $this->l10n->t(
				'Anonymisation refused: entity detection is disabled on this instance, so nothing would be found. No file was written.'
			),
			DetectionUnavailableException::REASON_UNAVAILABLE => $this->l10n->t(
				'Anonymisation refused: the entity detector %s is unavailable. No file was written.',
				[$refusal->getBackend()]
			),
		];

		return ($messages[$refusal->getReason()] ?? $this->l10n->t(
			'Anonymisation refused: filinq could not read which entity detector is live. No file was written.'
		));

	}//end detectionMessage()
	/**
	 * Map the engine gate's refusal onto its response payload.
	 *
	 * 503: the instance cannot anonymise until an admin installs the
	 * OpenRegister release that verifies redacted copies. No file was written.
	 *
	 * @param EngineVerificationMissingException $refusal The refusal.
	 * @param int                                $fileId  The Nextcloud file ID (for the log context).
	 *
	 * @return array{status: int, body: array<string, mixed>} The response payload.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function engineMissing(EngineVerificationMissingException $refusal, int $fileId): array {
		$this->logger->warning($refusal->getMessage(), ['fileId' => $fileId, 'release' => $refusal->getRelease()]);

		return [
			'status' => Http::STATUS_SERVICE_UNAVAILABLE,
			'body' => [
				'error' => $this->l10n->t(
					'Anonymisation refused: filinq needs OpenRegister %s or later, which verifies every redacted copy. No file was written.',
					[$refusal->getRelease()]
				),
				'engineRelease' => $refusal->getRelease(),
			],
		];

	}//end engineMissing()
	/**
	 * The 422 payload when an absolute-tier prohibition entity would be left un-redacted, or null.
	 *
	 * @param array<int|string, mixed> $violations The violations found for the file.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null The refusal, or null when nothing is violated.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-4
	 */
	public function absoluteProhibition(array $violations): ?array {
		if (empty($violations) === true) {
			return null;
		}

		return $this->unprocessable(
			error: $this->l10n->t('Anonymisation blocked: prohibition-listed entities would be left un-redacted.'),
			details: ['missingProhibitionMatches' => $violations]
		);

	}//end absoluteProhibition()

	/**
	 * A 422 payload: the error message first, then the structured details.
	 *
	 * @param string               $error   The translated message.
	 * @param array<string, mixed> $details The structured details the UI prompts from.
	 *
	 * @return array{status: int, body: array<string, mixed>} The response payload.
	 */
	private function unprocessable(string $error, array $details): array {
		return ['status' => 422, 'body' => ['error' => $error] + $details];

	}//end unprocessable()

	/**
	 * Map a ProhibitionGateException onto its response payload.
	 *
	 * Fail-closed (backend outage) → 503 so clients can retry; rule-match block
	 * → 422 with a structured missing/rejected body so the UI can prompt for
	 * overrides.
	 *
	 * @param ProhibitionGateException $gateError The exception raised by the gate.
	 * @param int $fileId The Nextcloud file ID (for the log context).
	 *
	 * @return array{status: int, body: array<string, mixed>} The response payload.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-11
	 */
	public function prohibitionGate(ProhibitionGateException $gateError, int $fileId): array {
		$backendReason = $gateError->getBackendUnavailable();
		if ($backendReason !== null) {
			$this->logger->warning(
				'ProhibitionGate failed closed: ' . $backendReason,
				['fileId' => $fileId]
			);

			return $this->gateUnavailable(backendReason: $backendReason);
		}

		// phpcs:ignore Generic.Files.LineLength.MaxExceeded -- one translatable string, it cannot be split.
		$error = $this->l10n->t('Anonymisation blocked: one or more prohibition-listed entities are missing from the to-be-anonymised set or an override was rejected.');

		return $this->unprocessable(
			error: $error,
			details: ['missingProhibitionMatches' => $gateError->getMissingProhibitionMatches(), 'rejectedOverrides' => $gateError->getRejectedOverrides()]
		);

	}//end prohibitionGate()

	/**
	 * The 503 payload for a prohibition gate that failed closed.
	 *
	 * @param string $backendReason Why the backend was unavailable.
	 *
	 * @return array{status: int, body: array<string, mixed>} The response payload.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-11
	 */
	private function gateUnavailable(string $backendReason): array {
		return [
			'status' => 503,
			'body' => [
				'error' => $this->l10n->t(
					'Anonymisation temporarily unavailable: the prohibition gate could not '
					. 'verify the document. Please retry shortly.'
				),
				'backendUnavailable' => $backendReason,
			],
		];

	}//end gateUnavailable()
}//end class
