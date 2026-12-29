<?php

/**
 * Registry Suggestion Decision
 *
 * A registrar's answer to one registry suggestion on an intake document:
 * accepted (as offered or corrected) or dismissed. Accepting writes the
 * fields the way an accepted party suggestion is written, through the party
 * decision record, and marks the suggestion written; dismissing marks it
 * dismissed. Both name the session user and are saved on the document, so
 * its audit trail carries them.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Intake
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-person-accepts-or-dismisses-a-registry-suggestion-req-ibr-004
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Intake;

use OCA\Filinq\Exception\IntakeRefusedException;
use OCA\Filinq\Kernel\Contracts\IntakeRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\PartySuggestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\RegistrySuggestionDecisionInterface;
use OCA\Filinq\Service\IntakeAuthorizationGate;
use OCA\Filinq\Service\IntakeRepository;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserSession;

/**
 * Accepts or dismisses one registry suggestion.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Intake
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-person-accepts-or-dismisses-a-registry-suggestion-req-ibr-004
 */
class RegistrySuggestionDecision implements RegistrySuggestionDecisionInterface {

	/**
	 * The decisions a registrar can take.
	 *
	 * @var list<string>
	 */
	public const DECISIONS = ['accepted', 'dismissed'];

	/**
	 * The fields a registrar may correct before accepting.
	 *
	 * @var list<string>
	 */
	public const CORRECTABLE = ['name', 'address', 'kvkNumber'];

	/**
	 * Constructor.
	 *
	 * @param IntakeRepositoryInterface $repository  The intake document store.
	 * @param IntakeAuthorizationGate   $gate        The write-rights gate.
	 * @param PartySuggestionServiceInterface $parties     Where an accepted party is written.
	 * @param IUserSession              $userSession The session user who decides.
	 * @param ITimeFactory              $clock       When they decided.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IntakeRepositoryInterface $repository,
		private readonly IntakeAuthorizationGate $gate,
		private readonly PartySuggestionServiceInterface $parties,
		private readonly IUserSession $userSession,
		private readonly ITimeFactory $clock,
	) {

	}//end __construct()

	/**
	 * Accept or dismiss the registry suggestion at one position of a document.
	 *
	 * @param string               $uuid     The intake document.
	 * @param int                  $index    The suggestion's position in `registrySuggestion`.
	 * @param string               $decision `accepted` or `dismissed`.
	 * @param array<string, mixed> $fields   Corrections to name, address or KvK number; others are ignored.
	 *
	 * @return array<string, mixed> The saved intake document.
	 *
	 * @throws IntakeRefusedException When the decision, document, suggestion or rights do not allow it.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) The method is a sequence of guard clauses, each
	 * refusing or answering early.
	 * @SuppressWarnings(PHPMD.NPathComplexity) The method is a sequence of guard clauses, each
	 * refusing or answering early.
	 *
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-person-accepts-or-dismisses-a-registry-suggestion-req-ibr-004
	 */
	public function decide(string $uuid, int $index, string $decision, array $fields = []): array {
		[$userId, $document] = $this->authorise(uuid: $uuid, decision: $decision);

		$suggestions = (array) $document['registrySuggestion'];
		$suggestion  = self::undecided(document: $document, index: $index);
		$suggestion['decidedBy'] = $userId;
		$suggestion['decidedAt'] = $this->clock->getDateTime()->format(DATE_ATOM);
		if ($decision === 'dismissed') {
			$suggestion['dismissed'] = true;
		}

		if ($decision === 'accepted') {
			$suggestion = $this->accept(document: $document, suggestion: $suggestion, fields: $fields, uuid: $uuid);
		}

		$suggestions[$index] = $suggestion;
		$document['registrySuggestion'] = array_values($suggestions);

		return $this->repository->save(document: $document, uuid: $uuid);

	}//end decide()

	/**
	 * Check the decision, the caller and the write right, and load the document.
	 *
	 * @param string $uuid     The intake document uuid.
	 * @param string $decision accepted or dismissed.
	 *
	 * @return array{0: string, 1: array<string, mixed>} The deciding user id and the document.
	 *
	 * @throws IntakeRefusedException When the decision, caller, document or write right is wrong.
	 */
	private function authorise(string $uuid, string $decision): array {
		$userId = $this->decider(decision: $decision);

		$document = $this->repository->findByUuid(uuid: $uuid);
		if ($document === null) {
			throw new IntakeRefusedException(message: 'This document is not in the intake inbox.', status: 404);
		}

		$this->assertMayWrite();

		return [$userId, $document];

	}//end authorise()

	/**
	 * Check the decision and return the signed-in user who makes it.
	 *
	 * @param string $decision accepted or dismissed.
	 *
	 * @return string The deciding user id.
	 *
	 * @throws IntakeRefusedException 400 for another decision, 401 when nobody is signed in.
	 */
	private function decider(string $decision): string {
		if (in_array($decision, self::DECISIONS, true) === false) {
			throw new IntakeRefusedException(message: 'A registry suggestion is accepted or dismissed.', status: 400);
		}

		$userId = (string)($this->userSession->getUser()?->getUID() ?? '');
		if ($userId === '') {
			throw new IntakeRefusedException(message: 'Only a signed-in person decides on a registry suggestion.', status: 401);
		}

		return $userId;

	}//end decider()

	/**
	 * Refuse a caller who may not write intake documents.
	 *
	 * @return void
	 *
	 * @throws IntakeRefusedException 403 without the write right.
	 */
	private function assertMayWrite(): void {
		if ($this->gate->mayWrite(register: IntakeRepository::REGISTER, schema: IntakeRepository::SCHEMA) === false) {
			throw new IntakeRefusedException(
				message: 'You may not write ' . IntakeRepository::SCHEMA . ' in ' . IntakeRepository::REGISTER . '.',
				status: 403
			);
		}

	}//end assertMayWrite()

	/**
	 * The document's registry suggestion at $index, while nobody has decided it.
	 *
	 * @param array<string, mixed> $document The intake document.
	 * @param int                  $index    The suggestion's position.
	 *
	 * @return array<string, mixed> The suggestion.
	 *
	 * @throws IntakeRefusedException 404 for no such suggestion, 409 when it was already decided.
	 */
	private static function undecided(array $document, int $index): array {
		$suggestions = $document['registrySuggestion'] ?? [];
		if (is_array($suggestions) === false || is_array($suggestions[$index] ?? null) === false) {
			throw new IntakeRefusedException(message: 'This document has no such registry suggestion.', status: 404);
		}

		$suggestion = $suggestions[$index];
		if (($suggestion['written'] ?? false) === true || ($suggestion['dismissed'] ?? false) === true) {
			throw new IntakeRefusedException(message: 'This registry suggestion was already decided.', status: 409);
		}

		return $suggestion;

	}//end undecided()

	/**
	 * Write the accepted fields as the document's party and mark the suggestion written.
	 *
	 * @param array<string, mixed> $document   The intake document.
	 * @param array<string, mixed> $suggestion The suggestion being accepted.
	 * @param array<string, mixed> $fields     The registrar's corrections.
	 * @param string               $uuid       The intake document's uuid.
	 *
	 * @return array<string, mixed> The suggestion, written.
	 */
	private function accept(array $document, array $suggestion, array $fields, string $uuid): array {
		$offered = [];
		if (is_array($suggestion['fields'] ?? null) === true) {
			$offered = $suggestion['fields'];
		}

		$accepted = $this->corrected(offered: $offered, fields: $fields);

		$decision = 'accepted';
		if ($accepted !== $offered) {
			$decision = 'edited';
		}

		$this->parties->recordDecision(
			sender: (string)($document['sender'] ?? ''),
			decision: $decision,
			suggested: $offered,
			accepted: $accepted,
			intakeDocument: $uuid
		);

		$suggestion['accepted'] = $accepted;
		$suggestion['written'] = true;

		return $suggestion;

	}//end accept()

	/**
	 * Overlay the registrar's non-empty corrections on the offered fields.
	 *
	 * @param array<string, mixed> $offered The suggested fields.
	 * @param array<string, mixed> $fields  The registrar's corrections.
	 *
	 * @return array<string, mixed> The accepted fields.
	 */
	private function corrected(array $offered, array $fields): array {
		$accepted = $offered;
		foreach (self::CORRECTABLE as $key) {
			if (is_string($fields[$key] ?? null) === true && trim($fields[$key]) !== '') {
				$accepted[$key] = trim($fields[$key]);
			}
		}

		return $accepted;

	}//end corrected()
}//end class
