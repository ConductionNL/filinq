<?php

/**
 * Signing Verification Service
 *
 * Verifies signatures embedded in PDF documents.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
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

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Kernel\Contracts\SigningVerificationServiceInterface;
use OCA\Filinq\Service\Signing\AssertionCanonicalizer;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use RuntimeException;

/**
 * Service for verifying document signatures
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/digital-signing-integration/tasks.md#5-1
 */
class SigningVerificationService implements SigningVerificationServiceInterface {

	/**
	 * The verdict for a token that resolves to nothing, in the shape of every other verdict.
	 *
	 * @var array<string, mixed>
	 */
	public const UNKNOWN_VERDICT = [
		'status' => 'unknown',
		'fileName' => '',
		'contentHash' => '',
		'recordedAt' => '',
		'signatures' => [],
		'audit' => ['signatureCount' => 0, 'verifiedCount' => 0],
		'seal' => null,
	];

	/**
	 * Constructor
	 *
	 * @param IRootFolder $rootFolder Root folder
	 * @param IAppConfig $config App config
	 * @param AssertionCanonicalizer $canonicalizer Canonical-JSON encoder shared with the writer
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IAppConfig $config,
		private readonly AssertionCanonicalizer $canonicalizer = new AssertionCanonicalizer(),
	) {

	}//end __construct()

	/**
	 * Verify all signatures in a document
	 *
	 * @param int $fileId The Nextcloud file ID
	 * @param string $userId The user ID requesting verification
	 *
	 * @return array<string, mixed> Verification result
	 *
	 * @throws RuntimeException If file cannot be accessed
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#5-1
	 */
	public function verifyDocument(int $fileId, string $userId): array {
		$userFolder = $this->rootFolder->getUserFolder($userId);
		$nodes = $userFolder->getById($fileId);

		if (empty($nodes) === true) {
			throw new RuntimeException('File not found: ' . $fileId, 404);
		}

		$file = $nodes[0];
		if (($file instanceof File) === false) {
			throw new RuntimeException('Node is not a file: ' . $fileId);
		}

		$content = $file->getContent();
		$signatures = $this->extractSignatures(pdfContent: $content);

		return [
			'fileId' => $fileId,
			'fileName' => $file->getName(),
			'signatures' => $signatures,
			'isValid' => $this->allSignaturesValid(signatures: $signatures),
			'verdict' => $this->computeVerdict(signatures: $signatures),
			'verifiedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
		];

	}//end verifyDocument()

	/**
	 * The per-signature outcome of a document's bytes, as a verification record keeps it.
	 *
	 * Runs the same fail-closed check as verifyDocument() over bytes the caller
	 * already holds, such as the artifact signing has just written, and keeps
	 * only what the public verification page may show: no key id, no IP.
	 * `identityBound` is true only for a `verified` signature, because only a
	 * v2 assertion verifies and its MAC covers the signer fields; anything
	 * else leaves the signer as asserted.
	 *
	 * @param string $pdfContent The document bytes.
	 *
	 * @return array<int, array<string, mixed>> One summary per signature.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.2
	 */
	public function summarise(string $pdfContent): array {
		return array_map(
			static fn (array $signature): array => [
				'status' => (string)$signature['status'],
				'level' => (string)$signature['level'],
				'method' => (string)$signature['method'],
				'signerAsserted' => (string)$signature['signer'],
				'signedAt' => (string)$signature['timestamp'],
				'integrityVerified' => ($signature['status'] === 'verified'),
				'identityBound' => ($signature['status'] === 'verified'),
			],
			array_values($this->extractSignatures(pdfContent: $pdfContent))
		);
	}//end summarise()

	/**
	 * The public verdict of a stored verification record, without a user or a file.
	 *
	 * Fail-closed: a revoked record, or one without a signature list, answers
	 * exactly like an unknown token. Per signature the status is one of
	 * `verified`, `invalid` or `unverifiable` (anything else reads as
	 * `unverifiable`); content integrity counts only for a `verified`
	 * signature, and the signer is bound only when integrity is too. A record
	 * that claims a bound signer on an unverified signature is not believed.
	 *
	 * @param array<string, mixed> $record The stored signatureVerification fields.
	 *
	 * @return array<string, mixed> The verdict, in the shape unknownVerdict() also has.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.2
	 */
	public function verifyByRecord(array $record): array {
		$stored = ($record['signatures'] ?? null);
		if (($record['revoked'] ?? false) !== false || is_array($stored) === false) {
			return self::unknownVerdict();
		}

		$signatures = [];
		foreach ($stored as $entry) {
			if (is_array($entry) === true) {
				$signatures[] = $this->publicSignature(entry: $entry);
			}
		}

		$verdict = self::unknownVerdict();
		$verdict['status'] = $this->computeVerdict(signatures: $signatures);
		$verdict['fileName'] = (string)($record['fileName'] ?? '');
		$verdict['contentHash'] = (string)($record['contentHash'] ?? '');
		$verdict['recordedAt'] = (string)($record['createdAt'] ?? '');
		$verdict['signatures'] = $signatures;
		$verdict['audit'] = [
			'signatureCount' => count($signatures),
			'verifiedCount' => count(array_filter($signatures, static fn (array $one): bool => $one['status'] === 'verified')),
		];
		$verdict['seal'] = $this->sealStatus(waarmerkRef: $record['waarmerkRef'] ?? null);

		return $verdict;
	}//end verifyByRecord()

	/**
	 * The verdict for a token that resolves to nothing, in the shape of every other verdict.
	 *
	 * @return array<string, mixed> The neutral `unknown` verdict.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.3
	 */
	public static function unknownVerdict(): array {
		return self::UNKNOWN_VERDICT;
	}//end unknownVerdict()

	/**
	 * One stored signature summary, as the public page may show it.
	 *
	 * @param array<string, mixed> $entry The stored summary.
	 *
	 * @return array<string, mixed> Status, level, method, the signer as asserted and the two guarantees.
	 */
	private function publicSignature(array $entry): array {
		$status = (string)($entry['status'] ?? '');
		if (in_array($status, ['verified', 'invalid', 'unverifiable'], true) === false) {
			$status = 'unverifiable';
		}

		$integrity = ($status === 'verified' && ($entry['integrityVerified'] ?? false) === true);

		return [
			'status' => $status,
			'level' => (string)($entry['level'] ?? ''),
			'method' => (string)($entry['method'] ?? ''),
			'signerAsserted' => (string)($entry['signerAsserted'] ?? ''),
			'signedAt' => (string)($entry['signedAt'] ?? ''),
			'integrityVerified' => $integrity,
			'identityBound' => ($integrity === true && ($entry['identityBound'] ?? false) === true),
		];
	}//end publicSignature()

	/**
	 * The seal status for a record that names a seal.
	 *
	 * No seal verification exists in this app yet, so a named seal is reported
	 * as not checkable here rather than as sealed.
	 *
	 * @param mixed $waarmerkRef The record's seal reference.
	 *
	 * @return array<string, string>|null Null when the record names no seal.
	 */
	private function sealStatus(mixed $waarmerkRef): ?array {
		if (is_string($waarmerkRef) === false || $waarmerkRef === '') {
			return null;
		}

		return ['status' => 'unverifiable', 'reason' => 'seal-check-unavailable'];
	}//end sealStatus()

	/**
	 * Compute the document-level tri-state verdict from per-signature status.
	 *
	 * `isValid` keeps its strict pre-existing meaning (at least one signature,
	 * all `verified`); `verdict` additionally distinguishes tampering from
	 * mere inability to verify (signing-trust-rebuild REQ-DDSTR-005): all
	 * signatures `verified` -> `verified`; all `invalid` -> `tampered`; all
	 * `unverifiable` -> `unverifiable`; any other combination -> `mixed`.
	 *
	 * @param array<int, array<string, mixed>> $signatures The per-signature results.
	 *
	 * @return string One of verified|tampered|unverifiable|mixed.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function computeVerdict(array $signatures): string {
		if (count($signatures) === 0) {
			return 'unverifiable';
		}

		$statuses = array_values(array_unique(array_column($signatures, 'status')));

		if (count($statuses) === 1) {
			return match ($statuses[0]) {
				'verified' => 'verified',
				'invalid' => 'tampered',
				default => 'unverifiable',
			};
		}

		return 'mixed';
	}//end computeVerdict()

	/**
	 * Extract signature information from a PDF document
	 *
	 * Security note (finding #284 / signing-trust-rebuild REQ-DDSTR-005): the
	 * embedded `/DocuDesk-Signature(...)` blob is entirely attacker-controlled
	 * (anyone can append it to a PDF), so its mere presence proves nothing.
	 * This verifier is therefore FAIL-CLOSED and reports one of three honest
	 * states per signature: `verified` (v2 MAC recomputed and matches),
	 * `invalid` (a v2 marker whose MAC fails — tamper evidence), or
	 * `unverifiable` (a legacy v1 marker, or a genuine external `/Type /Sig`
	 * signature Filinq cannot yet cryptographically validate). `valid` is
	 * retained as the derived boolean `status === 'verified'` for
	 * response-shape backward compatibility.
	 *
	 * @param string $pdfContent The PDF file content
	 *
	 * @return array<int, array<string, mixed>> List of signature records
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function extractSignatures(string $pdfContent): array {
		$pattern = '/\/Type\s*\/Sig/';
		$matches = preg_match_all($pattern, $pdfContent);

		if ($matches === false || $matches === 0) {
			return [];
		}

		$signatures = $this->markedSignatures(pdfContent: $pdfContent);
		if (empty($signatures) === true) {
			// A `/Type /Sig` entry with no Filinq marker is a genuine
			// external signature Filinq cannot yet validate — honestly
			// `unverifiable`, never `invalid` (that would mislabel an
			// inability to verify as tampering, REQ-DDSTR-005).
			return $this->externalSignatures(count: $matches);
		}

		return $signatures;
	}//end extractSignatures()

	/**
	 * The records of every Filinq signature marker in the PDF, each verified.
	 *
	 * @param string $pdfContent The PDF file content
	 *
	 * @return array<int, array<string, mixed>> List of signature records
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function markedSignatures(string $pdfContent): array {
		// ⚠️ THE MARKER NAME STAYS `/DocuDesk-Signature` ACROSS THE FILINQ
		// RENAME. It is not source text: it is a byte sequence written into
		// every PDF this app has ever signed, and this regex is what reads it
		// back out. Rename the reader and every already-signed document stops
		// being recognised — each one silently degrades to `unverifiable`, i.e.
		// the whole existing signature corpus loses its verification. Rename
		// reader and writer together and old documents break instead of new
		// ones. Either way it is an evidence-destroying change, so the literal
		// is pinned here, in NativeSigningProvider::produceSignedArtifact() and
		// in SigningProviderInterface's contract. A future marker migration has
		// to read BOTH spellings, not swap one for the other.
		$dataPattern = '/\/DocuDesk-Signature\s*\(([^)]+)\)/';
		preg_match_all($dataPattern, $pdfContent, $dataMatches);

		$signatures = [];
		foreach ($dataMatches[1] as $encoded) {
			$decoded = json_decode(base64_decode($encoded), true);
			if (is_array($decoded) === true) {
				$signatures[] = $this->signatureRecord(decoded: $decoded, pdfContent: $pdfContent);
			}
		}

		return $signatures;
	}//end markedSignatures()

	/**
	 * One marker's decoded assertion with its verification.
	 *
	 * @param array<string, mixed> $decoded    The decoded assertion.
	 * @param string               $pdfContent The PDF file content.
	 *
	 * @return array<string, mixed> The signature record.
	 */
	private function signatureRecord(array $decoded, string $pdfContent): array {
		$verification = $this->verifyAssertion(assertion: $decoded, pdfContent: $pdfContent);

		return self::assertionFields(decoded: $decoded) + [
			'status' => $verification['status'],
			'reason' => $verification['reason'],
			// What was checked, against which key, and what the
			// verdict proves, so a result on a screen is readable
			// by the person it is shown to.
			'checked' => $verification['checked'],
			'keyId' => $verification['keyId'],
			'means' => $verification['means'],
			// Derived boolean kept for response-shape
			// compatibility (REQ-DDSTR-005).
			'valid' => ($verification['status'] === 'verified'),
		];

	}//end signatureRecord()

	/**
	 * What the signature assertion itself says, with the defaults for what it leaves out.
	 *
	 * @param array<string, mixed> $decoded The decoded assertion.
	 *
	 * @return array{signer: mixed, timestamp: mixed, level: mixed, method: mixed, ip: mixed} The assertion's fields.
	 */
	private static function assertionFields(array $decoded): array {
		return [
			'signer' => $decoded['signer'] ?? 'Unknown',
			'timestamp' => $decoded['timestamp'] ?? '',
			'level' => $decoded['level'] ?? 'SES',
			'method' => $decoded['method'] ?? 'unknown',
			'ip' => $decoded['ip'] ?? '',
		];

	}//end assertionFields()

	/**
	 * One unverifiable record per signature entry Filinq did not write.
	 *
	 * @param int $count The number of `/Type /Sig` entries.
	 *
	 * @return array<int, array<string, mixed>> List of signature records
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function externalSignatures(int $count): array {
		$signatures = [];
		for ($i = 0; $i < $count; $i++) {
			$signatures[] = [
				'signer' => 'External signer',
				'timestamp' => '',
				'level' => 'unknown',
				'method' => 'external',
				'ip' => '',
				'status' => 'unverifiable',
				'reason' => 'external-signature-unsupported',
				'checked' => 'nothing',
				'keyId' => null,
				'means' => 'A signature this instance did not produce. Check it with the tool that '
					. 'made it; nothing here says whether it is good.',
				'valid' => false,
			];
		}

		return $signatures;
	}//end externalSignatures()

	/**
	 * Cryptographically verify a self-asserted Filinq signature blob (v2)
	 *
	 * V2 assertions carry `v: 2` and a MAC computed as `HMAC-SHA256(secret,
	 * sha256(canonical-document) . "\n" . canonical-JSON(assertion-minus-mac))`
	 * — the identity fields (`signer`, `timestamp`, `level`, `method`, `ip`,
	 * and any bound portal-identity claims) are inside the MAC input, so
	 * rewriting any of them while keeping the original `mac` recomputes to a
	 * DIFFERENT value and reports `invalid` (closes the #284 residual /
	 * portaliq#3 forgeable-signer class, signing-trust-rebuild REQ-DDSTR-001).
	 * An assertion without `v: 2` or without `mac` is a legacy v1 artifact (or
	 * malformed) and reports `unverifiable`/`legacy-assertion-v1` — it MUST
	 * NEVER be reported `verified` (fail-closed).
	 *
	 * @param array<string, mixed> $assertion The decoded signature blob
	 * @param string $pdfContent The full PDF content
	 *
	 * @return array{status: string, reason: string, checked: string, keyId: ?string, means: string} The result and its account of itself.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	private function verifyAssertion(array $assertion, string $pdfContent): array {
		if ($this->isCurrentAssertion(assertion: $assertion) === false) {
			return $this->account(status: 'unverifiable', reason: 'legacy-assertion-v1', checked: 'nothing');
		}

		$secret = $this->getSigningSecret();
		if ($secret === null) {
			// No server secret configured: nothing can be verified.
			return $this->account(status: 'unverifiable', reason: 'signing-secret-not-configured', checked: 'nothing');
		}

		$expected = hash_hmac('sha256', $this->macInput(assertion: $assertion, pdfContent: $pdfContent), $secret);

		$checked = 'the document bytes and the assertion fields';
		if (hash_equals($expected, $assertion['mac']) === false) {
			return $this->account(status: 'invalid', reason: 'mac-mismatch', checked: $checked, secret: $secret);
		}

		return $this->account(status: 'verified', reason: 'ok', checked: $checked, secret: $secret);
	}//end verifyAssertion()

	/**
	 * Whether an assertion carries a server-issued MAC over its v2 fields.
	 *
	 * Without a MAC it is legacy or malformed and never trusted.
	 * A pre-rebuild (v1) assertion carried a MAC over the content-hash
	 * ONLY — its identity fields were never covered. Reporting it
	 * `verified` would resurrect the #284 forgery for old artifacts;
	 * reporting it `invalid` would mislabel a merely-unverifiable
	 * legacy artifact as tampered. Fail-closed to `unverifiable`.
	 *
	 * @param array<string, mixed> $assertion The decoded assertion.
	 *
	 * @return bool True for a non-empty string MAC on a v2 assertion.
	 */
	private function isCurrentAssertion(array $assertion): bool {
		$mac = ($assertion['mac'] ?? '');
		return is_string($mac) === true && $mac !== '' && (int)($assertion['v'] ?? 0) === 2;
	}//end isCurrentAssertion()

	/**
	 * What the MAC of an assertion is computed over: the canonical document hash and the assertion fields.
	 *
	 * @param array<string, mixed> $assertion The decoded assertion, with its `mac`.
	 * @param string $pdfContent The document bytes.
	 *
	 * @return string The content hash and the canonical JSON of the fields other than `mac`, on two lines.
	 */
	private function macInput(array $assertion, string $pdfContent): string {
		// Recompute the MAC over the *canonical* form of the document — the
		// bytes with every `/DocuDesk-Signature(...)` marker payload blanked —
		// so the self-asserted blob (which carries the mac) cannot cover
		// itself. The writer (NativeSigningProvider::produceSignedArtifact)
		// computes the HMAC over the identical canonical form, so a genuine
		// artifact matches. Stripping only the literal mac substring (its
		// previous behaviour) could never work: the mac lives base64-encoded
		// inside the marker payload, so it never appears literally and the hash
		// stayed self-referential — no writer could satisfy it.
		$canonical = $this->canonicaliseForAssertion(pdfContent: $pdfContent);

		// V2: the MAC covers the content-hash AND the canonical-JSON of the
		// assertion fields (minus `mac` itself) — recompute over BOTH parts so
		// any rewritten identity field (signer, timestamp, level, method, ip,
		// or a bound portal-identity claim) invalidates the MAC.
		$assertionWithoutMac = $assertion;
		unset($assertionWithoutMac['mac']);

		return hash('sha256', $canonical) . "\n" . $this->canonicalizer->canonicalJson(data: $assertionWithoutMac);
	}//end macInput()

	/**
	 * Say what was checked, against which key, and what that proves.
	 *
	 * 🔴 `reason` IS A SLUG, AND A SLUG IS NOT AN ANSWER. `mac-mismatch` on a
	 * screen tells a person nothing they can act on, and the one thing they
	 * actually need to know is what a green tick does NOT mean. A verified MAC
	 * proves this server produced the artifact and that nobody has changed the
	 * bytes since. It does not prove who the signer is, and it is not a
	 * qualified electronic signature.
	 *
	 * 🔴 THE KEY IS NAMED, NEVER SHOWN. "Verified" is meaningless without
	 * saying against WHAT — an instance whose secret was rotated will report
	 * `invalid` for every older artifact, and without a key id that reads as
	 * mass tampering. The id is an HMAC of a fixed label under the secret,
	 * truncated: it changes when the secret changes, identifies nothing else,
	 * and cannot be turned back into the secret.
	 *
	 * @param string      $status  The tri-state status.
	 * @param string      $reason  The machine-readable reason slug.
	 * @param string      $checked What was covered by the check.
	 * @param string|null $secret  The signing secret, when there was one.
	 *
	 * @return array{status: string, reason: string, checked: string, keyId: ?string, means: string} The account.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function account(string $status, string $reason, string $checked, ?string $secret = null): array {
		$means = match ($reason) {
			'ok' => 'This server produced the document and its bytes have not changed since. '
				. 'It does not prove who the signer is, and it is not a qualified electronic signature.',
			'mac-mismatch' => 'The document or its signature block changed after this server signed it, '
				. 'or it was signed by a server holding a different key.',
			'signing-secret-not-configured' => 'This instance holds no signing key, so nothing about this '
				. 'signature can be checked here. It is not evidence that anything is wrong.',
			'legacy-assertion-v1' => 'This signature predates the current format, whose guarantee covers the '
				. 'signer fields as well. It cannot be checked, which is not the same as being wrong.',
			'external-signature-unsupported' => 'A signature this instance did not produce. Check it with the '
				. 'tool that made it; nothing here says whether it is good.',
			default => 'Nothing about this signature could be established.',
		};

		return [
			'status' => $status,
			'reason' => $reason,
			'checked' => $checked,
			'keyId' => $this->keyId(secret: $secret),
			'means' => $means,
		];
	}//end account()

	/**
	 * A stable, non-reversible name for the key a check ran against.
	 *
	 * @param string|null $secret The signing secret, or null when there is none.
	 *
	 * @return string|null The key id, or null when no key was involved.
	 */
	private function keyId(?string $secret): ?string {
		if ($secret === null || $secret === '') {
			return null;
		}

		// A MAC of a FIXED label under the secret, truncated. Hashing the
		// secret directly would still be a hash of the secret; this is a value
		// derived with it, which is the same thing every key-id scheme does and
		// the reason it can be shown on a screen.
		return substr(hash_hmac('sha256', 'filinq:signing-key-id:v1', $secret), 0, 16);
	}//end keyId()

	/**
	 * Blank every Filinq signature marker payload to recover the canonical form
	 *
	 * The signed artifact is the original document plus a
	 * `/DocuDesk-Signature(base64-json)` marker. The marker's own `mac` field
	 * cannot be part of the hashed content, so verification (and the writer)
	 * hash the document with every marker payload emptied. This yields the exact
	 * bytes the writer hashed before it knew the mac, making writer and verifier
	 * symmetric.
	 *
	 * @param string $pdfContent The full PDF content
	 *
	 * @return string The content with all marker payloads blanked
	 */
	private function canonicaliseForAssertion(string $pdfContent): string {
		return preg_replace(
			'/\/DocuDesk-Signature\s*\([^)]*\)/',
			'/DocuDesk-Signature()',
			$pdfContent
		) ?? $pdfContent;

	}//end canonicaliseForAssertion()

	/**
	 * Get the server-held signing secret used to verify assertions.
	 *
	 * Returns null — not '' — when the secret is unset, so "not configured" is
	 * representable in the type rather than being a magic empty string that
	 * happens to be falsy. The single caller already fails closed on it, but an
	 * empty string is a VALID HMAC key: `hash_hmac('sha256', $payload, '')`
	 * computes a perfectly well-formed MAC that any attacker can also compute.
	 * A future caller that forgets the check would therefore not crash — it
	 * would verify signatures against a publicly-derivable key and report them
	 * genuine. A null cannot be passed to hash_hmac() by accident.
	 *
	 * @return string|null The configured secret, or null when unset.
	 */
	private function getSigningSecret(): ?string {
		$secret = $this->config->getValueString('filinq', 'signing_verification_secret', '');
		if ($secret === '') {
			return null;
		}

		return $secret;
	}//end getSigningSecret()

	/**
	 * Check if all signatures are valid
	 *
	 * @param array<int, array<string, mixed>> $signatures The signatures
	 *
	 * @return bool True if all valid
	 */
	private function allSignaturesValid(array $signatures): bool {
		// An empty signatures array means nothing was verified — treat as invalid.
		if (count($signatures) === 0) {
			return false;
		}

		foreach ($signatures as $signature) {
			if ($signature['valid'] === false) {
				return false;
			}
		}//end foreach

		return true;
	}//end allSignaturesValid()
}//end class
