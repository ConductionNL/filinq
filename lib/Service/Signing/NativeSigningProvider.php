<?php

/**
 * Native Signing Provider
 *
 * Implements Simple Electronic Signature (SES) signing locally.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Native signing provider for SES-level signatures
 *
 * Sessions are persisted as OpenRegister objects (register/schema configured
 * via `signingSession_register` / `signingSession_schema` in IAppConfig).
 * Previously they lived only in a per-request `$sessions` array, so the
 * `initiateSigning()` HTTP request created a record that `checkStatus()`,
 * `downloadSignedDocument()` and `cancelSigning()` in subsequent requests
 * could never see (issue #287).
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/digital-signing-integration/tasks.md#2-2
 */
class NativeSigningProvider implements SigningProviderInterface {

	/**
	 * A withdrawn signing session.
	 *
	 * @var string
	 */
	public const STATUS_CANCELLED = 'cancelled';

	/**
	 * A signing session every signatory has signed.
	 *
	 * @var string
	 */
	public const STATUS_COMPLETED = 'completed';

	/**
	 * Constructor
	 *
	 * @param LoggerInterface $logger Logger interface
	 * @param SettingsService $settingsService Settings service (provides OR ObjectService)
	 * @param IAppConfig $config App config (resolves session register/schema)
	 * @param AssertionCanonicalizer $canonicalizer Canonical-JSON encoder shared with the verifier
	 * @param FieldPlacementRenderer $placementRenderer Draws placed fields before the MAC is computed
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly SettingsService $settingsService,
		private readonly IAppConfig $config,
		private readonly AssertionCanonicalizer $canonicalizer = new AssertionCanonicalizer(),
		private readonly FieldPlacementRenderer $placementRenderer = new FieldPlacementRenderer(),
	) {

	}//end __construct()

	/**
	 * Get provider identifier
	 *
	 * @return string The provider identifier
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#2-2
	 */
	public function getIdentifier(): string {
		return 'native';
	}//end getIdentifier()

	/**
	 * Initiate a native SES signing flow
	 *
	 * @param string $documentPath Path to the document
	 * @param string $documentName Display name of the document
	 * @param array<string, mixed> $signers Signer data array
	 * @param string $level Signature level
	 * @param array<string, mixed> $options Additional options
	 *
	 * @return array<string, mixed> Result with signing session identifier
	 *
	 * @throws RuntimeException If the signature level is not supported
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface hands every provider its options; the native provider takes none.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#2-2
	 */
	public function initiateSigning(
		string $documentPath,
		string $documentName,
		array $signers,
		string $level,
		array $options = [],
	): array {
		// The native SES artifact writer is now wired (issue #304): the
		// completing signature produces a verifiable artifact via
		// produceSignedArtifact(). This session-oriented entry point creates the
		// persisted session used by the async status/download flow.
		$this->assertSupportsLevel(level: $level);

		$externalId = 'native-' . bin2hex(random_bytes(16));

		$session = $this->newSession(
			initiation: [
				'externalId' => $externalId,
				'documentPath' => $documentPath,
				'documentName' => $documentName,
				'signers' => $signers,
				'level' => $level
			]
		);

		$this->persistSession(session: $session);

		return $this->createdResult(externalId: $externalId);

	}//end initiateSigning()

	/**
	 * The result of a created signing session.
	 *
	 * @param string $externalId The session's identifier
	 *
	 * @return array<string, mixed> Result with signing session identifier
	 */
	private function createdResult(string $externalId): array {
		return [
			'success' => true,
			'externalId' => $externalId,
			'message' => 'Native SES signing session created',
		];

	}//end createdResult()

	/**
	 * Refuse a signature level the native provider cannot produce.
	 *
	 * @param string $level Signature level
	 *
	 * @return void
	 *
	 * @throws RuntimeException If the signature level is not supported
	 */
	private function assertSupportsLevel(string $level): void {
		if ($this->supportsLevel(level: $level) === false) {
			throw new RuntimeException(
				'Native provider only supports SES signature level, got: ' . $level
			);
		}

	}//end assertSupportsLevel()

	/**
	 * The record of a freshly created, still pending signing session.
	 *
	 * @param array<string, mixed> $initiation The session: externalId (its identifier), documentPath and documentName (the path and
	 *                                         display name of the document), signers (the signer data array) and level (the
	 *                                         signature level), all strings except signers.
	 *
	 * @return array<string, mixed> The session record
	 */
	private function newSession(array $initiation): array {
		return [
			'externalId' => $initiation['externalId'],
			'documentPath' => $initiation['documentPath'],
			'documentName' => $initiation['documentName'],
			'signers' => $initiation['signers'],
			'level' => $initiation['level'],
			'status' => 'pending',
			'signatures' => [],
			'createdAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			'completedAt' => null,
			'signedDocumentPath' => null,
			'markerEmbedded' => false,
		];

	}//end newSession()

	/**
	 * Check status of a native signing session
	 *
	 * Orphan-auth seam (hydra gate-6): a provider-contract status *read*, not
	 * an authorization guard. No native caller — the async status-poll leg is
	 * a pluggable extension point (see SigningProviderInterface::checkStatus);
	 * the live status surface is the signing request read via
	 * `SigningController::showRequest`. Classified as a legit plugin seam in
	 * openspec/changes/orphan-auth-remediation/design.md.
	 *
	 * @param string $externalId The signing session identifier
	 *
	 * @return array<string, mixed> The session status
	 *
	 * @throws RuntimeException If session not found
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#2-2
	 */
	public function checkStatus(string $externalId): array {
		$session = $this->loadSessionByExternalId(externalId: $externalId);

		return [
			'status' => $session['status'] ?? 'pending',
			'signers' => $session['signers'] ?? [],
			'signatures' => $session['signatures'] ?? [],
			'completedAt' => $session['completedAt'] ?? null,
		];

	}//end checkStatus()

	/**
	 * Download the signed document
	 *
	 * Fail-closed session download (signing-trust-rebuild REQ-DDSTR-004,
	 * closing issue #287's residual): returns the persisted
	 * `signedDocumentPath` ONLY when the session is `completed`, the path is
	 * non-empty, AND `markerEmbedded === true`. In every other case this
	 * throws — the unsigned original `documentPath` is NEVER returned as if
	 * it were the signed document. This extends the honest-completion gate
	 * (issue #304) to the pluggable session-download seam.
	 *
	 * @param string $externalId The signing session identifier
	 *
	 * @return string The signed document path
	 *
	 * @throws RuntimeException If the session is not found, not completed, or
	 *                          has no embedded, marker-verified artifact.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function downloadSignedDocument(string $externalId): string {
		$session = $this->loadSessionByExternalId(externalId: $externalId);

		if (($session['status'] ?? '') !== 'completed') {
			throw new RuntimeException('Signing session is not completed (pipeline not yet integrated — see issue #304)');
		}

		$signedPath = $session['signedDocumentPath'] ?? null;
		$markerEmbedded = ($session['markerEmbedded'] ?? false) === true;

		if (is_string($signedPath) === true && $signedPath !== '' && $markerEmbedded === true) {
			return $signedPath;
		}

		// Fail-closed (REQ-DDSTR-004): a completed session without a
		// produced, marker-embedded artifact must never serve the unsigned
		// original as if it were signed. Throw loudly instead.
		throw new RuntimeException(
			'Signing session ' . $externalId . ' is completed but has no verifiable signed artifact '
			. '(missing signedDocumentPath or markerEmbedded); the unsigned original is never served as signed.'
		);

	}//end downloadSignedDocument()

	/**
	 * Withdraw a native signing session.
	 *
	 * Idempotent on an already-cancelled session — a double-click, not an error.
	 * Refuses a COMPLETED one: the signatures exist and the process is over, so
	 * accepting it would let the UI show "cancelled" over a document that is in fact
	 * signed, which is a claim the system cannot make good on.
	 *
	 * @param string $externalId The signing session identifier.
	 *
	 * @return void
	 *
	 * @throws RuntimeException If the session is not found, or is already completed.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 */
	public function cancelSigning(string $externalId): void {
		$session = $this->loadSessionByExternalId(externalId: $externalId);

		// Already withdrawn: a double-click, not an error, and nothing to re-do.
		if (($session['status'] ?? '') === self::STATUS_CANCELLED) {
			return;
		}

		// A completed request cannot be withdrawn. The signatures exist and the
		// process is over; accepting this would let the UI show "cancelled" over a
		// document that is in fact signed — a claim the system cannot make good on.
		if (($session['status'] ?? '') === self::STATUS_COMPLETED) {
			throw new RuntimeException(
				'This signing request is already completed and cannot be withdrawn. '
				. 'Its existing signatures are unaffected.'
			);
		}

		$session['status'] = self::STATUS_CANCELLED;
		$this->persistSession(session: $session);
	}//end cancelSigning()

	/**
	 * Check if this provider supports the given signature level
	 *
	 * @param string $level The signature level to check
	 *
	 * @return bool True if SES level
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#2-2
	 */
	public function supportsLevel(string $level): bool {
		return $level === 'SES';
	}//end supportsLevel()

	/**
	 * Produce a verifiable, identity-bound native SES signed artifact (v2).
	 *
	 * Embeds a `/DocuDesk-Signature(base64-json)` marker binding the signer
	 * identity, timestamp, level, method and IP. The assertion carries a
	 * version discriminator `v: 2` and a MAC computed as
	 * `HMAC-SHA256(secret, sha256(canonical-document) . "\n" .
	 * canonical-JSON(assertion-minus-mac))` — the identity fields are now
	 * INSIDE the MAC input, so rewriting any of them (signer name, level,
	 * timestamp, method) while keeping the original `mac` fails verification
	 * (signing-trust-rebuild REQ-DDSTR-001, closing the #284 residual where
	 * the v1 MAC covered only the content-hash and left every assertion
	 * field forgeable). `SigningVerificationService::verifyAssertion()`
	 * recomputes the identical value and validates the artifact.
	 *
	 * When the completing act is portal-originated (`portal-signing-actions` /
	 * `portal-signing-surface`), the receiver-resolved portal subject claims
	 * (`portalSubjectRef`, `portalIdentityRef`, `portalTrust`, `portalJti`) are
	 * threaded in via `$context` and folded into the SAME assertion — and
	 * therefore the SAME MAC — before it is computed, so the portal signer's
	 * identity is cryptographically bound too (portal-signing-surface
	 * REQ-DDPSS-004, closing the portaliq#3 forgeable-signer class for the
	 * portal seam). Those fields are present only when the caller (always
	 * `SigningService`, sourced only from the verified assertion — never
	 * client input) supplies them.
	 *
	 * Honest-completion gates: (1) an unset signing secret and (2) a
	 * requested level this provider does not support (`supportsLevel()`,
	 * REQ-DDSTR-002 point 3, defence in depth alongside the request-creation
	 * and completion-resolution gates in `SigningService`) both throw rather
	 * than emit an unverifiable or mislabelled artifact.
	 *
	 * @param string $documentContent The original document bytes.
	 * @param array<string, mixed> $context Signing context: signer,
	 *                                      signers, timestamp, ip,
	 *                                      level, and optionally the
	 *                                      portal* identity claims.
	 *
	 * @return string The signed document bytes.
	 *
	 * @throws RuntimeException When the signing secret is unset or the
	 *                          requested level is not SES.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.2
	 */
	public function produceSignedArtifact(string $documentContent, array $context): string {
		$secret = $this->signingSecret(level: (string)($context['level'] ?? 'SES'));
		$assertion = $this->assertionFor(context: $context);

		// Field placements (bulk-signing-field-builder REQ-DDBSF-003): the placed
		// fields are drawn into the pages BEFORE the canonical form is hashed, so
		// the visible blocks are inside the MAC-covered content and a moved or
		// altered block fails verification. They join the assertion as data too.
		// Without placements the document bytes are untouched.
		$placements = ($context['fieldPlacements'] ?? []);
		if (is_array($placements) === true && $placements !== []) {
			$documentContent = $this->placementRenderer->render(
				pdf: $documentContent,
				placements: $placements,
				signers: (array) ($context['signerLabels'] ?? []),
				timestamp: $assertion['timestamp']
			);
			$assertion['fieldPlacements'] = $placements;
		}

		// Build the canonical (unsigned-marker) form the verifier will recompute:
		// the produced document with an empty marker payload. The HMAC is taken
		// over the hash of that canonical form so the MAC cannot cover itself.
		$canonical = $this->assembleSignedBytes(documentContent: $documentContent, payload: '');
		$payloadCore = $this->canonicalizer->canonicalJson(data: $assertion);
		$assertion['mac'] = hash_hmac('sha256', hash('sha256', $canonical) . "\n" . $payloadCore, $secret);

		return $this->assembleSignedBytes(documentContent: $documentContent, payload: base64_encode((string)json_encode($assertion)));
	}//end produceSignedArtifact()

	/**
	 * Refuse, before anything is written, a signature this provider could
	 * never complete: an unsupported level or no signing secret. The same
	 * checks run again when the artifact is produced.
	 *
	 * @param string $level The request's signature level.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When no artifact could be produced.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function assertCanProduce(string $level): void {
		$this->signingSecret(level: $level);
	}//end assertCanProduce()

	/**
	 * The signing secret, after refusing a level this provider cannot sign at.
	 *
	 * @param string $level The requested signature level.
	 *
	 * @return string The configured signing_verification_secret.
	 *
	 * @throws RuntimeException When the level is not SES, or when no secret is configured.
	 */
	private function signingSecret(string $level): string {
		$this->assertSupportedLevel(level: $level);
		$secret = $this->config->getValueString('filinq', 'signing_verification_secret', '');
		if ($secret === '') {
			throw new RuntimeException(
				'Cannot produce a native SES artifact: signing_verification_secret is unset. '
				. 'Configure the signing secret in Filinq admin settings before enabling signing.'
			);
		}

		return $secret;
	}//end signingSecret()

	/**
	 * Refuse a level the native provider cannot produce.
	 *
	 * @param string $level The requested level.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the level is not SES.
	 */
	private function assertSupportedLevel(string $level): void {
		if ($this->supportsLevel(level: $level) === false) {
			throw new RuntimeException(
				'Native provider cannot produce a signed artifact for unsupported level "' . $level . '": '
				. 'the native provider only supports SES (REQ-DDSTR-002).'
			);
		}

	}//end assertSupportedLevel()

	/**
	 * The assertion the MAC covers: the signer fields, the portal claims and the non-empty consent and evidence lists.
	 *
	 * @param array<string, mixed> $context The signing context.
	 *
	 * @return array<string, mixed> The assertion, without placements and without its MAC.
	 */
	private function assertionFor(array $context): array {
		$assertion = [
			'v' => 2,
			'signer' => (string)($context['signer'] ?? 'Unknown'),
			'signers' => ($context['signers'] ?? []),
			'timestamp' => (string)($context['timestamp'] ?? (new DateTimeImmutable())->format(DateTimeInterface::ATOM)),
			'level' => (string)($context['level'] ?? 'SES'),
			'method' => 'native',
			'ip' => (string)($context['ip'] ?? ''),
		];

		// Portal-signature evidence binding (portal-signing-surface
		// REQ-DDPSS-004): fold the verified-assertion-derived portal subject
		// claims into the SAME assertion object BEFORE the MAC is computed,
		// so they are covered by it exactly like the in-app signer fields.
		// Only ever populated by SigningService from a resolved, verified
		// portal actor — never from raw request input.
		foreach (['portalSubjectRef', 'portalIdentityRef', 'portalTrust', 'portalJti'] as $portalField) {
			if (($context[$portalField] ?? '') !== '') {
				$assertion[$portalField] = (string)$context[$portalField];
			}
		}

		// Guardian consent (signer-identity-rails REQ-DDSIR-010): the consent
		// basis of a minor's signature joins the assertion BEFORE the MAC, so a
		// rewritten basis fails verification like a rewritten signer. Absent for
		// a request between adults, whose assertion keeps its old shape.
		// Identity rails (signer-identity-rails REQ-DDSIR-004) likewise: each
		// signer's identity evidence (provider, means, assurance, pseudonym,
		// moment and token hash). Only non-empty lists join; an empty or
		// non-list value is left out, so an adults-only, pre-rails request keeps
		// its old assertion shape.
		$boundLists = array_intersect_key($context, array_flip(['consentBasis', 'signerEvidence']));
		return $assertion + array_filter(array_filter($boundLists, 'is_array'));
	}//end assertionFor()

	/**
	 * Assemble the signed document bytes with the given marker payload.
	 *
	 * Appending the marker as a trailing PDF object keeps the original bytes
	 * intact and lets the verifier recover the canonical form by blanking the
	 * marker payload. An empty payload yields the canonical (hashed) form.
	 *
	 * @param string $documentContent The original document bytes.
	 * @param string $payload The base64 marker payload ('' for canonical).
	 *
	 * @return string The assembled bytes.
	 */
	private function assembleSignedBytes(string $documentContent, string $payload): string {
		// ⚠️ `/DocuDesk.SES` AND `/DocuDesk-Signature` STAY ON THE PRE-RENAME
		// SPELLING. These are on-disk PDF tokens, not source text:
		// SigningVerificationService greps for exactly this marker to recover
		// and re-MAC a signature. Renaming the writer alone makes every newly
		// signed document unverifiable; renaming writer and reader together
		// does the same to every document already signed. Both directions
		// destroy signature evidence silently — a verify just reports
		// `unverifiable`. Migrating the marker means teaching the READER both
		// spellings first, then changing the writer.
		return $documentContent
			. "\n1 0 obj\n<< /Type /Sig /SubFilter /DocuDesk.SES >>\n/DocuDesk-Signature(" . $payload . ")\nendobj\n";

	}//end assembleSignedBytes()

	/**
	 * Persist a signing session as an OpenRegister object
	 *
	 * Honours `externalId` as the natural key — when a session with the
	 * same externalId already exists its `id`/`uuid` is preserved so OR
	 * updates the existing row instead of creating a duplicate. Uses the
	 * canonical OR ObjectService surface (`saveObject(object, extend,
	 * register, schema, uuid)`).
	 *
	 * @param array<string, mixed> $session The session data
	 *
	 * @return void
	 *
	 * @throws RuntimeException If OR is unavailable
	 */
	private function persistSession(array $session): void {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			throw new RuntimeException('OpenRegister is not available; cannot persist signing session');
		}

		[$register, $schema] = $this->resolveSessionRegisterSchema();

		$uuid = $this->existingSessionUuid(session: $session);

		// When updating an existing session row, embed the OR uuid in the
		// object data so the canonical ObjectService::saveObject(object:,
		// register:, schema:) can detect and update the existing record
		// rather than creating a duplicate.
		if ($uuid !== null) {
			$session['id'] = $uuid;
		}

		$objectService->saveObject(
			object: $session,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), actor: new SaveActor(unowned: true)),
			_rbac: false
		);

	}//end persistSession()

	/**
	 * The OR uuid of the stored row for a session, so a save updates it.
	 *
	 * @param array<string, mixed> $session The session data
	 *
	 * @return string|null The uuid (or id) of the existing row; null for a new session
	 */
	private function existingSessionUuid(array $session): ?string {
		if (isset($session['externalId']) === false) {
			return null;
		}

		$existing = $this->loadRawSessionByExternalId(externalId: (string)$session['externalId']);
		if ($existing === null) {
			return null;
		}

		$uuid = $existing['uuid'] ?? $existing['id'] ?? null;
		if ($uuid === null) {
			return null;
		}

		return (string)$uuid;

	}//end existingSessionUuid()

	/**
	 * Load a session by externalId, throwing if missing
	 *
	 * @param string $externalId The externalId to look up
	 *
	 * @return array<string, mixed> The session row
	 *
	 * @throws RuntimeException If the session is not found
	 */
	private function loadSessionByExternalId(string $externalId): array {
		$session = $this->loadRawSessionByExternalId(externalId: $externalId);
		if ($session === null) {
			throw new RuntimeException('Native signing session not found: ' . $externalId);
		}

		return $session;
	}//end loadSessionByExternalId()

	/**
	 * Load a session by externalId, returning null if missing
	 *
	 * Uses OR's findAll(config) facade with a filter on externalId so the
	 * call goes through the canonical zoeken-filteren pipeline rather than
	 * a non-existent `getObjects($register, $schema)` shortcut.
	 *
	 * @param string $externalId The externalId to look up
	 *
	 * @return array<string, mixed>|null The session row or null
	 */
	private function loadRawSessionByExternalId(string $externalId): ?array {
		try {
			$results = $this->findSessionRows(externalId: $externalId);

			return (new SessionRowMatcher())->matching(results: $results, externalId: $externalId);
		} catch (Throwable $e) {
			$this->logger->error(
				'Failed to load signing session ' . $externalId . ': ' . $e->getMessage(),
				['exception' => $e]
			);
			return null;
		}//end try

	}//end loadRawSessionByExternalId()

	/**
	 * Ask the session register for the rows carrying an externalId
	 *
	 * @param string $externalId The externalId to look up
	 *
	 * @return iterable<mixed> The raw entries, or nothing when OpenRegister is missing or the answer is not iterable
	 */
	private function findSessionRows(string $externalId): iterable {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$results = $objectService->findAll($this->sessionQuery(externalId: $externalId), _rbac: false);
		if (is_iterable($results) === false) {
			return [];
		}

		return $results;
	}//end findSessionRows()

	/**
	 * The findAll() configuration that filters the session register on an externalId
	 *
	 * @param string $externalId The externalId to look up
	 *
	 * @return array{filters: array{register: string, schema: string, externalId: string}} The configuration
	 */
	private function sessionQuery(string $externalId): array {
		[$register, $schema] = $this->resolveSessionRegisterSchema();

		return [
			'filters' => [
				'register' => $register,
				'schema' => $schema,
				'externalId' => $externalId,
			],
		];
	}//end sessionQuery()


	/**
	 * Resolve the OR register/schema pair used to persist sessions
	 *
	 * The fallback is `filinq`, not `signing`. It is reached whenever the
	 * app-config key is absent — a fresh install before the import has run, or
	 * an install where it was never written — and a default is exactly where a
	 * stale register slug survives a sweep: it never appears in a call, it just
	 * quietly sends the write to a register nothing reads.
	 *
	 * @return array{0:string,1:string} [register, schema]
	 */
	private function resolveSessionRegisterSchema(): array {
		$register = $this->config->getValueString('filinq', 'signingSession_register', 'filinq');
		$schema = $this->config->getValueString('filinq', 'signingSession_schema', 'signingSession');

		return [$register, $schema];
	}//end resolveSessionRegisterSchema()
}//end class
