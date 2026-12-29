<?php

/**
 * The certificate of a subject erasure.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\SubjectErasure
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-4.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\SubjectErasure;

use DateTimeInterface;
use OCA\Filinq\Exception\SubjectErasureRefusedException;
use OCA\Filinq\Service\Publication\PublicationStore;
use OCP\AppFramework\Utility\ITimeFactory;
use Throwable;

/**
 * Names the refusals as prominently as the erasures, and a document that
 * failed as a refusal the privacy officer must handle: a certificate that
 * lists only what was erased reads as a completed request.
 */
class SubjectErasureCertifier {

	/**
	 * Publication states whose published copy still carries the person.
	 *
	 * @var string[]
	 */
	public const PUBLISHED = ['handed_off', 'published', 'depublication_requested'];

	/**
	 * Constructor.
	 *
	 * @param SubjectErasureStore $store        The certificates.
	 * @param SubjectErasureRules $rules        Whether the result is complete.
	 * @param PublicationStore    $publications What was published.
	 * @param SubjectErasureAudit $audit        The audit trail.
	 * @param ITimeFactory        $time         The clock.
	 */
	public function __construct(
		private readonly SubjectErasureStore $store,
		private readonly SubjectErasureRules $rules,
		private readonly PublicationStore $publications,
		private readonly SubjectErasureAudit $audit,
		private readonly ITimeFactory $time,
	) {

	}//end __construct()

	/**
	 * Write the certificate of a finished run.
	 *
	 * @param array<string, mixed>             $request The request.
	 * @param array<int, array<string, mixed>> $results The per-document results.
	 * @param string                           $userId  The caller.
	 *
	 * @return array<string, mixed> The stored certificate.
	 *
	 * @throws SubjectErasureRefusedException When the audit trail refuses the entry.
	 *
	 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-4.2
	 */
	public function issue(array $request, array $results, string $userId): array {
		[$erased, $refused, $destroyed] = $this->tally(results: $results);

		$republish = $this->needsRepublishing(documents: array_column($erased, 'document'));
		$verdict = $this->rules->certificate(request: $request, erased: $erased, refused: $refused, republish: $republish);

		$certificate = $this->saveCertificate(
			request: $request,
			outcome: [
				'erased' => $erased,
				'refused' => $refused,
				'destroyed' => $destroyed,
				'republish' => $republish,
				'complete' => $verdict['complete'],
				'userId' => $userId
			]
		);

		$this->recordCertified(
			request: $request,
			certificate: $certificate,
			outcome: ['erased' => $erased, 'refused' => $refused, 'complete' => $verdict['complete'], 'userId' => $userId]
		);

		return $certificate;

	}//end issue()

	/**
	 * Store the certificate row of a finished run.
	 *
	 * @param array<string, mixed> $request The erasure request.
	 * @param array<string, mixed> $outcome The erased, refused and destroyed rows, republishing, completeness and the acting user.
	 *
	 * @return array<string, mixed> The stored certificate.
	 */
	private function saveCertificate(array $request, array $outcome): array {
		return $this->store->save(
			schema: SubjectErasureStore::CERTIFICATE,
			row: $this->certificateRow(request: $request, outcome: $outcome)
		);

	}//end saveCertificate()

	/**
	 * Note in the audit trail that a certificate was issued.
	 *
	 * @param array<string, mixed> $request     The erasure request.
	 * @param array<string, mixed> $certificate The certificate row just saved.
	 * @param array<string, mixed> $outcome     The erased and refused rows, completeness and the acting user (userId).
	 *
	 * @return void
	 *
	 * @throws SubjectErasureRefusedException When the audit trail refuses the entry.
	 */
	private function recordCertified(array $request, array $certificate, array $outcome): void {
		$this->audit->record(
			requestUuid: (string) $request['uuid'],
			action: SubjectErasureAudit::ACTION_CERTIFIED,
			userId: $outcome['userId'],
			details: [
				'certificate' => $certificate['uuid'],
				'erased' => count($outcome['erased']),
				'refused' => count($outcome['refused']),
				'complete' => $outcome['complete'],
			]
		);

	}//end recordCertified()

	/**
	 * The certificate row for one request and its outcome.
	 *
	 * @param array<string, mixed> $request The erasure request.
	 * @param array<string, mixed> $outcome The erased and refused rows, the entries destroyed, republishing, completeness and the acting user (userId).
	 *
	 * @return array<string, mixed>
	 */
	private function certificateRow(array $request, array $outcome): array {
		return [
			'request' => (string) $request['uuid'],
			'issuedAt' => $this->time->getDateTime()->format(format: DateTimeInterface::ATOM),
			'actor' => mb_substr((string) $outcome['userId'], 0, 255),
			'ground' => (string) ($request['ground'] ?? ''),
			'erased' => $outcome['erased'],
			'refused' => $outcome['refused'],
			'excluded' => array_values((array) ($request['excluded'] ?? [])),
			'needsRepublishing' => $outcome['republish'],
			'mappingEntriesDestroyed' => $outcome['destroyed'],
			'documentRecordsDeleted' => 0,
			'complete' => $outcome['complete'],
		];

	}//end certificateRow()

	/**
	 * The erased documents, the refused rows and the mapping entries destroyed over every result.
	 *
	 * @param array<int, array<string, mixed>> $results The per-document results.
	 *
	 * @return array{0: array<int, array{document: mixed, occurrences: int}>, 1: array<int, array<string, string>>, 2: int}
	 */
	private function tally(array $results): array {
		$erased = [];
		$refused = [];
		$destroyed = 0;
		foreach ($results as $result) {
			$destroyed += (int) ($result['mappingEntriesDestroyed'] ?? 0);
			if ($result['outcome'] === SubjectErasureDocumentStep::ERASED) {
				$erased[] = ['document' => $result['document'], 'occurrences' => (int) $result['occurrences']];
			}

			$refused = array_merge($refused, $this->refusedRows(result: $result));
		}

		return [$erased, $refused, $destroyed];
	}//end tally()

	/**
	 * The certificate rows for one refused or failed document.
	 *
	 * @param array<string, mixed> $result The result.
	 *
	 * @return array<int, array<string, string>> The rows.
	 */
	private function refusedRows(array $result): array {
		if ($result['outcome'] === SubjectErasureDocumentStep::FAILED) {
			return [[
				'document' => $result['document'],
				'obligation' => 'not_processable',
				'reason' => (string) $result['reason'],
				'decidedBy' => 'the privacy officer, by hand',
			],
			];
		}

		$rows = [];
		if ($result['outcome'] === SubjectErasureDocumentStep::REFUSED) {
			foreach ((array) $result['obligations'] as $obligation) {
				$rows[] = [
					'document' => $result['document'],
					'obligation' => (string) $obligation['obligation'],
					'reason' => (string) $obligation['reason'],
					'decidedBy' => (string) $obligation['decidedBy'],
				];
			}
		}

		return $rows;

	}//end refusedRows()

	/**
	 * The erased documents a published copy was made of. When the publication
	 * register cannot be read, every erased document is listed: an unverified
	 * "nothing to republish" is the answer that leaves the person online.
	 *
	 * @param array<int, string> $documents The erased document ids.
	 *
	 * @return array<int, string> The ids.
	 */
	private function needsRepublishing(array $documents): array {
		if ($documents === []) {
			return [];
		}

		try {
			$republish = [];
			foreach ($documents as $document) {
				foreach ($this->publications->listRecords(filters: ['documentFileRef' => $document]) as $record) {
					if ((string) ($record['documentFileRef'] ?? '') === $document && in_array((string) ($record['status'] ?? ''), self::PUBLISHED, true) === true) {
						$republish[] = $document;
						break;
					}
				}
			}
		} catch (Throwable) {
			return $documents;
		}

		return $republish;

	}//end needsRepublishing()
}//end class
