<?php

/**
 * PortalConsentActs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use InvalidArgumentException;
use OCA\Filinq\Exception\PortalConsentRefused;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConsentServiceInterface;
use OCA\Filinq\Kernel\Contracts\PortalConsentActsInterface;
use OCP\AppFramework\Http;
use Throwable;

/**
 * The acts of a data subject answering their own publication consent from the portal.
 *
 * The consent is found and changed across organisations, because the portal
 * request has no signed-in user. The subject is bound to the consent by the
 * verified `contactId` claim against the record's `contactRef`; anything else
 * answers the same 403, so a caller cannot tell a foreign consent from a
 * missing one. The change itself goes through the update path a staff member's
 * change takes, so its status event, evidence and `objectionReceivedAt` are
 * recorded the same way.
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */
class PortalConsentActs implements PortalConsentActsInterface {
	/**
	 * Why these acts may see every organisation; logged with each run.
	 */
	private const REASON = 'portal consent: the assertion-verified data subject answers their own publication consent';

	/**
	 * Who the status event names as the actor, ahead of the contact reference.
	 */
	private const ACTOR_PREFIX = 'portal:';

	/**
	 * How the status event says the change reached the organisation.
	 */
	private const VIA = 'portal';

	/**
	 * Constructor.
	 *
	 * @param ConsentServiceInterface     $consents The consent service whose update path a staff change takes.
	 * @param ConsentCrudServiceInterface $crud     Reads the consent and its register configuration.
	 * @param DocumentObjectServiceResolver $objects Runs an operation across organisations, through the logged seam.
	 */
	public function __construct(
		private readonly ConsentServiceInterface $consents,
		private readonly ConsentCrudServiceInterface $crud,
		private readonly DocumentObjectServiceResolver $objects,
	) {
	}//end __construct()

	/**
	 * Record the data subject's consent on their own consent.
	 *
	 * @param string $contactId The verified `contactId` claim.
	 * @param string $consentId The consent the subject answers.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function consent(string $contactId, string $consentId): array {
		return $this->asSystem(
			act: fn (): array => $this->answer(
				contactId: $contactId,
				consentId: $consentId,
				change: [
					'consentStatus' => 'consent_given',
					'evidence'      => 'Consent given by the data subject on the portal.',
				],
				closesAtDeadline: false
			)
		);
	}//end consent()

	/**
	 * Record the data subject's objection, with its reason, on their own consent.
	 *
	 * @param string $contactId The verified `contactId` claim.
	 * @param string $consentId The consent the subject objects to.
	 * @param string $reason    The reason for the objection.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function object(string $contactId, string $consentId, string $reason): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new PortalConsentRefused(message: 'An objection needs a reason.', code: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $this->asSystem(
			act: fn (): array => $this->answer(
				contactId: $contactId,
				consentId: $consentId,
				change: [
					'consentStatus'   => 'objection_received',
					'objectionReason' => $reason,
					'evidence'        => 'Objection made by the data subject on the portal.',
				],
				closesAtDeadline: true
			)
		);
	}//end object()

	/**
	 * Bind the subject to the consent, check the deadline when it applies, and record the change.
	 *
	 * @param string               $contactId        The verified `contactId` claim.
	 * @param string               $consentId        The consent id.
	 * @param array<string, mixed> $change           The consent fields the answer sets.
	 * @param boolean              $closesAtDeadline Whether the objection deadline refuses this act.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 */
	private function answer(string $contactId, string $consentId, array $change, bool $closesAtDeadline): array {
		$config = $this->crud->getConsentConfig();
		if ($config === null || $contactId === '') {
			throw $this->forbidden();
		}

		$existing = $this->crud->getConsent(consentId: $consentId, register: $config['register'], schema: $config['schema']);
		if ($existing === null || (string)($existing['contactRef'] ?? '') !== $contactId) {
			throw $this->forbidden();
		}

		if ($closesAtDeadline === true && $this->deadlinePassed(consentId: $consentId, config: $config) === true) {
			throw new PortalConsentRefused(
				message: 'The objection period of this consent has ended.',
				code: Http::STATUS_CONFLICT
			);
		}

		return $this->record(consentId: $consentId, config: $config, change: $change, contactId: $contactId);
	}//end answer()

	/**
	 * Whether the consent's objection deadline has passed.
	 *
	 * @param string                                $consentId The consent id.
	 * @param array{register: string, schema: string} $config    The consent register and schema.
	 *
	 * @return boolean True when the deadline has passed.
	 */
	private function deadlinePassed(string $consentId, array $config): bool {
		try {
			return $this->consents->checkObjectionDeadline(consentId: $consentId, register: $config['register'], schema: $config['schema']);
		} catch (Throwable $e) {
			throw new PortalConsentRefused(message: 'The consent could not be checked.', code: Http::STATUS_BAD_GATEWAY, previous: $e);
		}
	}//end deadlinePassed()

	/**
	 * Save the change through the consent update path.
	 *
	 * @param string                                $consentId The consent id.
	 * @param array{register: string, schema: string} $config    The consent register and schema.
	 * @param array<string, mixed>                  $change    The change.
	 * @param string                                $contactId The verified contact, recorded as the actor.
	 *
	 * @return array<string, mixed> The saved consent.
	 *
	 * @throws PortalConsentRefused 422 for a move the consent does not allow, 502 for a failed write.
	 */
	private function record(string $consentId, array $config, array $change, string $contactId): array {
		try {
			return $this->consents->updateConsentStatus(
				consentId: $consentId,
				register: $config['register'],
				schema: $config['schema'],
				data: $change,
				actor: self::ACTOR_PREFIX . $contactId,
				via: self::VIA
			);
		} catch (InvalidArgumentException $e) {
			throw new PortalConsentRefused(message: $e->getMessage(), code: Http::STATUS_UNPROCESSABLE_ENTITY, previous: $e);
		} catch (Throwable $e) {
			throw new PortalConsentRefused(message: 'The consent could not be saved.', code: Http::STATUS_BAD_GATEWAY, previous: $e);
		}
	}//end record()

	/**
	 * The uniform refusal for a consent that is not the subject's or does not exist.
	 *
	 * @return PortalConsentRefused The refusal, 403.
	 */
	private function forbidden(): PortalConsentRefused {
		return new PortalConsentRefused(message: 'forbidden', code: Http::STATUS_FORBIDDEN);
	}//end forbidden()

	/**
	 * Run an act across organisations, with the reason logged.
	 *
	 * @param callable(): array<string, mixed> $act The act.
	 *
	 * @return array<string, mixed> What the act answered.
	 */
	private function asSystem(callable $act): array {
		return $this->objects->acrossOrganisations(reason: self::REASON, operation: $act);
	}//end asSystem()
}//end class
