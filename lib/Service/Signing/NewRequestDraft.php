<?php

/**
 * Drafts a new signing request: its own fields from the caller and the defaults, then its document, provenance and attribution.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;

/**
 * The request fields SigningService::createRequest() stores, before any signer is written.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class NewRequestDraft {

	/**
	 * Constructor
	 *
	 * @param SettingsService $settingsService The signing defaults
	 * @param SigningGuards   $guards          The request validator, guardian consent rule and identity gate
	 * @param SigningOutputs  $outputs         The signed artifact producer
	 * @param NewRequestParts $parts           The request's document and provenance
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly SigningGuards $guards,
		private readonly SigningOutputs $outputs,
		private readonly NewRequestParts $parts,
	) {
	}//end __construct()

	/**
	 * Draft a new signing request from the caller's data and the app defaults, and validate it.
	 *
	 * Provider/level honesty at creation time (signing-trust-rebuild
	 * REQ-DDSTR-002 point 1): an unsupported provider/level pair is rejected
	 * with 400 BEFORE any object is persisted, so a QES request can never be
	 * routed to a provider that will later silently complete it with a
	 * lower-assurance (e.g. native SES) artifact.
	 *
	 * Guardian consent (signer-identity-rails REQ-DDSIR-008/009): every request
	 * records the age of consent that governs it; the required assurance is
	 * never below the level's floor (REQ-DDSIR-002).
	 *
	 * @param array<string, mixed> $data            The caller's request data
	 * @param string               $initiatorUserId The initiating user
	 *
	 * @return array<string, mixed> The validated draft request
	 *
	 * @throws \InvalidArgumentException When the data or the provider/level pair is invalid.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	public function draft(array $data, string $initiatorUserId): array {
		// SettingsService owns these keys and defaults ('30', 'SES', 'native'); getFeatureToggles()
		// is the cheap accessor (plain IAppConfig reads, no register discovery), safe on a write path.
		$request = $this->draftRequest(
			data: $data,
			defaults: ['initiatorUserId' => $initiatorUserId, 'toggles' => $this->settingsService->getFeatureToggles()]
		);

		$this->guards->validator->validateRequestData(data: $request);
		$this->guards->validator->validateProviderLevelPair(provider: (string)$request['provider'], level: (string)$request['signatureLevel']);

		$request['guardianConsentAge'] = $this->guards->consentGuard->appliedAge(data: $data);

		return $this->guards->assuranceGate->applyToRequest(request: $request, data: $data);
	}//end draft()

	/**
	 * The pending request the caller's data and the signing defaults describe, before it is validated.
	 *
	 * @param array<string, mixed>                                         $data     The caller's request data
	 * @param array{initiatorUserId: string, toggles: array<string, mixed>} $defaults The initiating user and the feature toggles that default what
	 *                                                                                the caller left out
	 *
	 * @return array<string, mixed> The draft request
	 */
	private function draftRequest(array $data, array $defaults): array {
		$toggles  = $defaults['toggles'];
		$deadline = (new DateTimeImmutable())->modify('+' . (int)$toggles['signing_request_expiry_days'] . ' days');

		return [
			'documentFileId' => $data['documentFileId'] ?? '',
			'documentName' => $data['documentName'] ?? '',
			'initiatorUserId' => $defaults['initiatorUserId'],
			'signatureLevel' => $data['signatureLevel'] ?? (string)$toggles['signing_default_level'],
			'signingMode' => $data['signingMode'] ?? 'sequential',
			'status' => 'PENDING',
			'provider' => $data['provider'] ?? (string)$toggles['signing_provider'],
			'deadline' => $data['deadline'] ?? $deadline->format(DateTimeInterface::ATOM),
			'signerIds' => [],
		];

	}//end draftRequest()

	/**
	 * Add the document, provenance, placements, delegation and attribution to a validated request.
	 *
	 * Cross-app delegated-signing contract (filinq-signing-events): when a
	 * consumer raised this request through DocumentSigningRequestedEvent it
	 * carries provenance fields, persisted onto the signing-request object
	 * (additive/optional) so the terminal SigningConcludedEvent can correlate
	 * back to the originating consumer. Internal requests omit these.
	 *
	 * @param array<string, mixed>                                                     $request The validated draft request
	 * @param array{data: array<string, mixed>, signers: array<string, mixed>, via: string} $context The caller's request data, the signer entries
	 *                                                                                               and the channel the request came in through
	 *
	 * @return array<string, mixed> The request ready to store
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#3-2
	 */
	public function complete(array $request, array $context): array {
		$data    = $context['data'];
		$request = $this->parts->withInitiatorDocument(request: $request);
		$request = $this->parts->withProvenance(request: $request, data: $data);
		$request = $this->guards->validator->withPlacements(request: $request, data: $data, producer: $this->outputs->artifactProducer);
		$request = $this->outputs->artifactProducer->delegate(request: $request, signers: $context['signers']);

		return (new SigningAttribution(via: $context['via']))->onto(request: $request);
	}//end complete()

}//end class
