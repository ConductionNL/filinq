<?php

/**
 * Skip-marked relation consent gate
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
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Finds the consent records that keep a file's skip-marked relations from being anonymised yet.
 *
 * Reads the file's relations from OpenRegister and its consent records from
 * the consent register, then lets SkipRelationConsentClassifier judge them.
 * A skipped value with no record is logged and let through (the operator's
 * skip stands; the missing record is a bug to look into separately).
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
 */
class SkipRelationConsentGate {

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterServiceLocator $locator       Resolves OpenRegister's EntityRelationMapper.
	 * @param ConsentCrudService         $consentConfig Where consent records are kept.
	 * @param ConsentService             $consents      Reads a document's consent records.
	 * @param LoggerInterface            $logger        Logs a skipped value with no consent record.
	 */
	public function __construct(
		private readonly OpenRegisterServiceLocator $locator,
		private readonly ConsentCrudService $consentConfig,
		private readonly ConsentService $consents,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The consent records that block anonymising the file now.
	 *
	 * @param int               $fileId The Nextcloud file id.
	 * @param DateTimeImmutable $now    The moment deadlines are judged at.
	 *
	 * @return list<array<string, mixed>> The blocking records, empty when the call may go on.
	 *
	 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
	 */
	public function blockingConsents(int $fileId, DateTimeImmutable $now): array {
		$skipped = $this->skippedValues(fileId: $fileId);
		$config = $this->consentConfig->getConsentConfig();
		if ($skipped === [] || $config === null) {
			return [];
		}

		$records = $this->consents->getConsentsByDocument(documentId: (string) $fileId, register: $config['register'], schema: $config['schema']);
		$verdict = (new SkipRelationConsentClassifier(now: $now))->classify(skippedValues: $skipped, consents: $records);
		if ($verdict['missing'] !== []) {
			$this->logger->warning('Skip-marked relations have no consent record', ['fileId' => $fileId, 'count' => count($verdict['missing'])]);
		}

		return $verdict['blocking'];

	}//end blockingConsents()

	/**
	 * The 422 answer for a file that is blocked, or null when the call may go on.
	 *
	 * @param int   $fileId The Nextcloud file id.
	 * @param IL10N $l10n   Translates the error text.
	 *
	 * @return array{status: int, body: array<string, mixed>}|null The payload with `blockingConsents`, or null.
	 *
	 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
	 */
	public function refusal(int $fileId, IL10N $l10n): ?array {
		$blocking = $this->blockingConsents(fileId: $fileId, now: new DateTimeImmutable());
		if ($blocking === []) {
			return null;
		}

		return ['status' => 422, 'body' => ['error' => $this->errorText(l10n: $l10n), 'blockingConsents' => $blocking]];

	}//end refusal()

	/**
	 * The translated error of a blocked call.
	 *
	 * @param IL10N $l10n Translates the text.
	 *
	 * @return string
	 */
	private function errorText(IL10N $l10n): string {
		return $l10n->t(
			'A relation marked to skip still has an open consent request. '
			. 'Wait for the objection window to close or for the objection to be decided.'
		);

	}//end errorText()

	/**
	 * The entity text of every relation of the file that is marked skip.
	 *
	 * A relation that is detected for the file but absent from the anonymise
	 * set is skipped (the same reading the prohibition backstop uses).
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return list<string> The entity texts.
	 */
	private function skippedValues(int $fileId): array {
		$reads = EntityRelationReads::fromLocator(locator: $this->locator);
		if (method_exists($reads, 'findSkippedEntityValuesForFile') === true) {
			$values = array_map('trim', array_map('strval', $reads->findSkippedEntityValuesForFile($fileId)));

			return array_values(array_filter($values, static fn (string $value): bool => $value !== ''));
		}

		return $this->skippedValuesFromRows(mapper: $this->locator->get(className: EntityRelationReads::MAPPER_NAME), fileId: $fileId);

	}//end skippedValues()

	/**
	 * The skipped entity texts, read as the rows of the file less the rows to redact.
	 *
	 * The fallback for an OpenRegister whose reads have no skipped-values read.
	 *
	 * @param mixed $mapper OpenRegister's EntityRelationMapper.
	 * @param int   $fileId The Nextcloud file id.
	 *
	 * @return list<string> The entity texts.
	 */
	private function skippedValuesFromRows(mixed $mapper, int $fileId): array {
		$redacted = [];
		foreach ($mapper->findEntitiesForAnonymization($fileId) as $row) {
			$redacted[(int) ($row['relation_id'] ?? 0)] = true;
		}

		$values = [];
		foreach ($mapper->findEntitiesForFile($fileId) as $row) {
			$value = trim((string) ($row['entity_value'] ?? ''));
			if ($value !== '' && isset($redacted[(int) ($row['relation_id'] ?? 0)]) === false) {
				$values[] = $value;
			}
		}

		return $values;
	}//end skippedValuesFromRows()
}//end class
