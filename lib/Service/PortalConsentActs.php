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
use OCA\Filinq\Kernel\PortalConsentTarget;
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
	 * @param PortalConsentTarget $target The verified subject and the consent they answer.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function consent(PortalConsentTarget $target): array {
		$change = ['consentStatus' => 'consent_given', 'evidence' => 'Consent given by the data subject on the portal.'];
		return $this->asSystem(act: fn (): array => $this->answer(target: $target, change: $change));
	}//end consent()

	/**
	 * Record the data subject's objection, with its reason, on their own consent.
	 *
	 * @param PortalConsentTarget $target The verified subject and the consent they object to.
	 * @param string              $reason The reason for the objection.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	public function object(PortalConsentTarget $target, string $reason): array {
		$reason = trim($reason);
		if ($reason === '') {
			throw new PortalConsentRefused(message: 'An objection needs a reason.', code: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		$change = [
			'consentStatus'   => 'objection_received',
			'objectionReason' => $reason,
			'evidence'        => 'Objection made by the data subject on the portal.',
		];
		return $this->asSystem(act: fn (): array => $this->answer(target: $target, change: $change));
	}//end object()

	/**
	 * Bind the subject to the consent, check the deadline for an objection, and record the change.
	 *
	 * @param PortalConsentTarget  $target The verified subject and the consent.
	 * @param array<string, mixed> $change The consent fields the answer sets.
	 *
	 * @return array<string, mixed> The consent after the act.
	 *
	 * @throws PortalConsentRefused With the HTTP status as its code.
	 */
	private function answer(PortalConsentTarget $target, array $change): array {
		$this->bind(target: $target);
		if (($change['consentStatus'] ?? '') === 'objection_received') {
			$this->requireOpenPeriod(target: $target);
		}

		return $this->record(target: $target, change: $change);
	}//end answer()

	/**
	 * The consent register and schema, or the uniform refusal when they are not configured.
	 *
	 * @return array{register: string, schema: string} The register and schema.
	 *
	 * @throws PortalConsentRefused 403 when the consent register is not configured.
	 */
	private function config(): array {
		return ($this->crud->getConsentConfig() ?? throw $this->forbidden());
	}//end config()

	/**
	 * Require the consent to exist and to be the subject's own, else the uniform 403.
	 *
	 * @param PortalConsentTarget $target The verified subject and the consent.
	 *
	 * @return void
	 *
	 * @throws PortalConsentRefused 403 for a foreign or missing consent.
	 */
	private function bind(PortalConsentTarget $target): void {
		$config   = $this->config();
		$existing = $this->crud->getConsent(consentId: $target->consentId, register: $config['register'], schema: $config['schema']);
		if ($target->contactId === '' || (string)($existing['contactRef'] ?? '') !== $target->contactId) {
			throw $this->forbidden();
		}
	}//end bind()

	/**
	 * Refuse with 409 when the consent's objection deadline has passed.
	 *
	 * @param PortalConsentTarget $target The verified subject and the consent.
	 *
	 * @return void
	 *
	 * @throws PortalConsentRefused 409 after the deadline, 502 when it cannot be checked.
	 */
	private function requireOpenPeriod(PortalConsentTarget $target): void {
		$config = $this->config();
		try {
			$passed = $this->consents->checkObjectionDeadline(consentId: $target->consentId, register: $config['register'], schema: $config['schema']);
		} catch (Throwable $e) {
			throw new PortalConsentRefused(message: 'The consent could not be checked.', code: Http::STATUS_BAD_GATEWAY, previous: $e);
		}

		if ($passed === true) {
			throw new PortalConsentRefused(message: 'The objection period of this consent has ended.', code: Http::STATUS_CONFLICT);
		}
	}//end requireOpenPeriod()

	/**
	 * Save the change through the consent update path.
	 *
	 * @param PortalConsentTarget  $target The verified subject, recorded as the actor, and the consent.
	 * @param array<string, mixed> $change The change.
	 *
	 * @return array<string, mixed> The saved consent.
	 *
	 * @throws PortalConsentRefused 422 for a move the consent does not allow, 502 for a failed write.
	 */
	private function record(PortalConsentTarget $target, array $change): array {
		$config = $this->config();
		try {
			return $this->consents->updateConsentStatus(
				consentId: $target->consentId,
				register: $config['register'],
				schema: $config['schema'],
				data: $change,
				actor: self::ACTOR_PREFIX . $target->contactId,
				via: self::VIA
			);
		} catch (Throwable $e) {
			throw $this->saveRefusal(failure: $e);
		}
	}//end record()

	/**
	 * The refusal for a failed save: 422 with the message for a move the consent does not allow, else 502.
	 *
	 * @param Throwable $failure What the update threw.
	 *
	 * @return PortalConsentRefused The refusal.
	 */
	private function saveRefusal(Throwable $failure): PortalConsentRefused {
		if ($failure instanceof InvalidArgumentException) {
			return new PortalConsentRefused(message: $failure->getMessage(), code: Http::STATUS_UNPROCESSABLE_ENTITY, previous: $failure);
		}

		return new PortalConsentRefused(message: 'The consent could not be saved.', code: Http::STATUS_BAD_GATEWAY, previous: $failure);
	}//end saveRefusal()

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
