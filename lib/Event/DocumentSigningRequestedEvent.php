<?php

/**
 * Filinq DocumentSigningRequestedEvent
 *
 * Public cross-app event a consumer fleet app dispatches to ask Filinq to
 * raise a document signing request for one of its objects. The in-process,
 * autoloaded replacement for the broken
 * `$registry->call('filinq','createSigningRequest',…)` delegation path:
 * dispatched via Nextcloud's IEventDispatcher and handled synchronously by
 * DocumentSigningRequestedListener, so the dispatching producer can read the
 * resolved signingRequestId back off the same instance.
 *
 * @category  Event
 * @package   OCA\Filinq\Event
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-signing-events/specs/filinq-signing-events/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Event;

use OCP\EventDispatcher\Event;

/**
 * Cross-app request event: a consumer app asks Filinq to raise a signing request.
 *
 * All request fields are immutable (constructor-injected getters). Nextcloud
 * typed dispatch is synchronous, so the single result slot (signingRequestId +
 * handled) is written by Filinq's listener and read by the producer right
 * after dispatch — the standard NC request/response-over-the-bus pattern.
 *
 * @category Event
 * @package  OCA\Filinq\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-signing-events/specs/filinq-signing-events/spec.md
 */
class DocumentSigningRequestedEvent extends Event {

	/**
	 * The id of the signing request Filinq created (result slot).
	 *
	 * @var string|null
	 */
	private ?string $signingRequestId = null;

	/**
	 * Whether Filinq's listener handled this request (result slot).
	 *
	 * @var boolean
	 */
	private bool $handled = false;

	/**
	 * Why Filinq refused the request, when it did (result slot).
	 *
	 * @var string|null
	 */
	private ?string $refusal = null;

	/**
	 * Construct the request event.
	 *
	 * The six provenance fields (sourceApp, subjectRegister, subjectSchema,
	 * subjectId, externalReference, correlationId) are grouped into
	 * {@see SigningProvenance} — the same value object its sibling
	 * {@see SigningConcludedEvent} already takes. The two events describe the
	 * two ends of one exchange, so they now carry provenance the same way.
	 *
	 * The READ surface is unchanged: every flat accessor below still exists and
	 * still returns what it did, so listeners and consumers that only read the
	 * event need no change. Only construction moved.
	 *
	 * @param SigningProvenance $provenance Who asked, and about which object.
	 * @param string $subjectLabel Human display label for the subject
	 * @param string $documentReference NC Files file id / path or document content reference
	 * @param array<int, mixed> $signers Ordered signers list (userId/displayName/email/order).
	 *                                   A learner-facing consumer (learniq OPP and POK,
	 *                                   portaliq toestemmingsformulieren) may add, per
	 *                                   entry: `birthDate` (YYYY-MM-DD), `role`
	 *                                   (signer|guardian), `guardianFor` (the userId or
	 *                                   email of another entry), `guardianAct`
	 *                                   (co-sign|consent), `consentStatement` and
	 *                                   `guardianRef`. A signer under the guardian consent
	 *                                   age then signs only with a guardian beside them
	 *                                   (signer-identity-rails REQ-DDSIR-008 to 011).
	 *                                   Any entry may add `portalUrl`: the absolute
	 *                                   http(s) address of the portal page where a
	 *                                   signer without an account signs; their turn
	 *                                   mail carries it (signing-turn-mail-carries-a-link).
	 * @param string $signatureLevel Signature level (SES|AdES|QES)
	 * @param string $signingMode Signing mode (sequential|parallel)
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function __construct(
		private readonly SigningProvenance $provenance,
		private readonly string $subjectLabel = '',
		private readonly string $documentReference = '',
		private readonly array $signers = [],
		private readonly string $signatureLevel = 'SES',
		private readonly string $signingMode = 'sequential',
	) {
		parent::__construct();

	}//end __construct()

	/**
	 * Get the provenance block.
	 *
	 * @return SigningProvenance The provenance.
	 */
	public function getProvenance(): SigningProvenance {
		return $this->provenance;
	}//end getProvenance()

	/**
	 * Get the consumer app that requested the signature.
	 *
	 * @return string The source app id.
	 */
	public function getSourceApp(): string {
		return $this->provenance->getSourceApp();
	}//end getSourceApp()

	/**
	 * Get the OpenRegister register of the originating object.
	 *
	 * @return string The subject register.
	 */
	public function getSubjectRegister(): string {
		return (string)$this->provenance->getSubjectRegister();
	}//end getSubjectRegister()

	/**
	 * Get the OpenRegister schema of the originating object.
	 *
	 * @return string The subject schema.
	 */
	public function getSubjectSchema(): string {
		return (string)$this->provenance->getSubjectSchema();
	}//end getSubjectSchema()

	/**
	 * Get the OpenRegister id of the originating object.
	 *
	 * @return string The subject id.
	 */
	public function getSubjectId(): string {
		return (string)$this->provenance->getSubjectId();
	}//end getSubjectId()

	/**
	 * Get the human display label for the subject.
	 *
	 * @return string The subject label.
	 */
	public function getSubjectLabel(): string {
		return $this->subjectLabel;
	}//end getSubjectLabel()

	/**
	 * Get the document reference (NC Files ref or content reference).
	 *
	 * @return string The document reference.
	 */
	public function getDocumentReference(): string {
		return $this->documentReference;
	}//end getDocumentReference()

	/**
	 * Get the ordered signers list.
	 *
	 * @return array<int, mixed> The signers.
	 */
	public function getSigners(): array {
		return $this->signers;
	}//end getSigners()

	/**
	 * Get the requested signature level (SES|AdES|QES).
	 *
	 * @return string The signature level.
	 */
	public function getSignatureLevel(): string {
		return $this->signatureLevel;
	}//end getSignatureLevel()

	/**
	 * Get the requested signing mode (sequential|parallel).
	 *
	 * @return string The signing mode.
	 */
	public function getSigningMode(): string {
		return $this->signingMode;
	}//end getSigningMode()

	/**
	 * Get the consumer's own external reference.
	 *
	 * @return string The external reference.
	 */
	public function getExternalReference(): string {
		return $this->provenance->getExternalReference();
	}//end getExternalReference()

	/**
	 * Get the correlation id echoed on the conclusion event.
	 *
	 * @return string The correlation id.
	 */
	public function getCorrelationId(): string {
		return $this->provenance->getCorrelationId();
	}//end getCorrelationId()

	/**
	 * Get the id of the signing request Filinq created (result slot).
	 *
	 * @return string|null Null until Filinq's listener has handled the event.
	 */
	public function getSigningRequestId(): ?string {
		return $this->signingRequestId;
	}//end getSigningRequestId()

	/**
	 * Set the resolved signing-request id (written by Filinq's listener).
	 *
	 * @param string $signingRequestId The created signing-request id.
	 *
	 * @return void
	 */
	public function setSigningRequestId(string $signingRequestId): void {
		$this->signingRequestId = $signingRequestId;

	}//end setSigningRequestId()

	/**
	 * Whether Filinq's listener handled this request.
	 *
	 * @return bool True when Filinq created a signing request.
	 */
	public function isHandled(): bool {
		return $this->handled;
	}//end isHandled()

	/**
	 * Mark whether Filinq's listener handled this request.
	 *
	 * @param bool $handled True when Filinq created a signing request.
	 *
	 * @return void
	 */
	public function setHandled(bool $handled): void {
		$this->handled = $handled;

	}//end setHandled()

	/**
	 * The noun the request signs, derived from the subject schema.
	 *
	 * @return string The subject noun, empty without a subject schema.
	 *
	 * @spec openspec/changes/archive/2026-11-26-one-signing-rail-for-the-fleet/specs/signing-rail-consolidation/spec.md#requirement-a-signing-request-records-the-noun-it-signs-req-ddsrc-002
	 */
	public function getSubjectNoun(): string {
		return $this->provenance->getSubjectNoun();
	}//end getSubjectNoun()

	/**
	 * Why Filinq refused the request, or null when it did not.
	 *
	 * @return string|null The refusal, naming what was missing.
	 *
	 * @spec openspec/changes/archive/2026-11-26-one-signing-rail-for-the-fleet/specs/signing-rail-consolidation/spec.md#requirement-an-unattributed-delegated-request-is-refused-req-ddsrc-003
	 */
	public function getRefusal(): ?string {
		return $this->refusal;
	}//end getRefusal()

	/**
	 * Record why Filinq refused the request (written by Filinq's listener).
	 *
	 * @param string $refusal The refusal.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-26-one-signing-rail-for-the-fleet/specs/signing-rail-consolidation/spec.md#requirement-an-unattributed-delegated-request-is-refused-req-ddsrc-003
	 */
	public function setRefusal(string $refusal): void {
		$this->refusal = $refusal;
	}//end setRefusal()
}//end class
