<?php

/**
 * Signed Artifact Producer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Produces and stores the verifiable signed artifact for a completing signing
 * request, and resolves the two inputs it needs: the target document's `File`
 * node and a human label for the completing signer.
 *
 * Extracted verbatim from SigningService, which had grown past the
 * class-length threshold. The honesty rules it enforces are unchanged:
 *
 *  - A request with no document file id, an unreadable document, or a failed
 *    write throws — a request is never marked COMPLETED without a real signed
 *    document (signing-trust-rebuild REQ-DDSTR-002).
 *  - The request's named provider is resolved STRICTLY. An unknown provider
 *    name fails the completion loudly and is never silently substituted with
 *    `getActiveProvider()` / the native provider.
 *  - Portal evidence is sourced ONLY from the already-verified actor, never
 *    the request body, and is folded into the same MAC as the rest of the
 *    assertion (portal-signing-surface REQ-DDPSS-004).
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 * @spec openspec/specs/portal-signing-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\DocumentFinalException;
use OCA\Filinq\Service\Signing\NativeSigningProvider;
use OCA\Filinq\Service\Signing\SigningProviderFactory;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Produces and stores the signed artifact for a completing signing request.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is the sum of small independent
 * checks of the signing fields and their placement on one document.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SignedArtifactProducer {
	use SigningArtifactInputs;

	/**
	 * The provider identifier of LibreSign, the same value as LibreSignProvider::IDENTIFIER.
	 */
	private const LIBRESIGN_PROVIDER = 'libresign';

	/**
	 * Constructor.
	 *
	 * @param SigningProviderFactory $providerFactory Provider factory (strict resolution).
	 * @param IUserSession $userSession User session (signer label).
	 * @param IRequest $request HTTP request (client IP for the evidence context).
	 * @param IRootFolder $rootFolder Root folder (reads the document, stores the signed version).
	 * @param FinalDocumentService $finalDocuments The final-document guard.
	 * @param SignatureVerificationLinkService|null $verificationLinks Mints the public verification record.
	 * @param LoggerInterface|null $logger Logger for a verification record that could not be minted.
	 * @param VerificationQrPlacement|null $qrPlacement Puts the verification QR code on the document before it is signed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SigningProviderFactory $providerFactory,
		private readonly IUserSession $userSession,
		private readonly IRequest $request,
		private readonly IRootFolder $rootFolder,
		private readonly FinalDocumentService $finalDocuments,
		private readonly ?SignatureVerificationLinkService $verificationLinks = null,
		private readonly ?LoggerInterface $logger = null,
		private readonly ?VerificationQrPlacement $qrPlacement = null,
	) {

	}//end __construct()

	/**
	 * A token for the public verification record, taken before signing.
	 *
	 * Taking it first lets the QR code that links to the record go into the
	 * document before it is signed, so it is part of the signed bytes and the
	 * record's content hash, and adding it breaks no signature.
	 *
	 * @return string|null The token, or null when verification records are not available.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function newVerificationToken(): ?string {
		return $this->verificationLinks?->newToken();
	}//end newVerificationToken()

	/**
	 * Produce the signed artifact and store it as a new file version.
	 *
	 * @param array<string, mixed> $request The completing signing-request array.
	 * @param array<string, mixed>|null $verifiedActor The verified external actor completing
	 *                                                 this act, when portal-originated —
	 *                                                 folded into the produced artifact's
	 *                                                 evidence binding (portal-signing-surface
	 *                                                 REQ-DDPSS-004).
	 * @param array<string, array<string, mixed>> $signers The request's signer records, keyed by id
	 *                                                     (names for placed fields).
	 * @param string|null $verificationToken The token from newVerificationToken(); when given, a PDF
	 *                                       gets the QR code to its public verification page before signing.
	 *
	 * @return string The stored signed-artifact reference (file id + version).
	 *
	 * @throws DocumentFinalException When the document's current version is already final.
	 * @throws RuntimeException When no verifiable artifact can be produced/stored,
	 *                          or when the request names an unregistered provider.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 * @spec openspec/specs/portal-signing-surface/spec.md
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function produce(array $request, ?array $verifiedActor = null, array $signers = [], ?string $verificationToken = null): string {
		$fileId = $this->documentFileId(request: $request);

		// Signing writes the signed bytes over the document, so it is a write
		// path like the editors and it asks the same service. A signature is a
		// common reason a version becomes final; once it is, the next signature
		// goes on a new version rather than over the frozen one.
		$this->finalDocuments->assertWritable(
			fileId: $fileId,
			action: 'store a signed version of this document'
		);

		$file = $this->resolveDocumentFile(fileId: $fileId, request: $request);

		$originalContent = $this->contentToSign(file: $file);

		// Provider/level honesty (REQ-DDSTR-002 point 2): resolve the request's
		// named provider strictly. An unknown provider name MUST fail the
		// completion loudly — no fallback to getActiveProvider()/native. This
		// is the honest-completion gate closing the #304 residual where a
		// request naming a misconfigured/unregistered provider silently
		// completed with a substituted (native) artifact.
		$providerName = (string)($request['provider'] ?? 'native');
		$provider = $this->providerFactory->getProvider(identifier: $providerName);

		$context = $this->buildContext(request: $request, verifiedActor: $verifiedActor);
		$context += $this->placementContext(request: $request, signers: $signers);

		$qrToken = $verificationToken;
		if ($providerName === self::LIBRESIGN_PROVIDER) {
			$qrToken = null;
		}

		$originalContent = $this->withVerificationQr(content: $originalContent, document: [$qrToken, $fileId]);

		$signedBytes = $provider->produceSignedArtifact(documentContent: $originalContent, context: $context);

		// Writing new content to the existing file creates a new Nextcloud file
		// version of the prior (unsigned) content automatically (files_versions).
		$this->storeSigned(file: $file, signedBytes: $signedBytes);

		// The signed-artifact reference is the file id plus a content-derived
		// version tag identifying this specific signed version — never the bare
		// original file id.
		return $fileId . ':signed:' . substr(hash('sha256', $signedBytes), 0, 16);
	}//end produce()

	/**
	 * The id of the document file a request asks to sign.
	 *
	 * @param array<string, mixed> $request The signing request.
	 *
	 * @return int The file id.
	 *
	 * @throws RuntimeException When the request names no document file.
	 */
	private function documentFileId(array $request): int {
		$fileId = (int)($request['documentFileId'] ?? 0);
		if ($fileId <= 0) {
			throw new RuntimeException('Cannot produce a signed artifact: the request has no document file id');
		}

		return $fileId;
	}//end documentFileId()

	/**
	 * The content with the QR code to the public verification page, when there is a token and a placement.
	 *
	 * Without a token, or without a QR placement wired in, the document is signed as it is.
	 *
	 * @param string                  $content  The bytes about to be signed.
	 * @param array{0: ?string, 1: int} $document The verification token (null for none) and the document file id.
	 *
	 * @return string The content to sign.
	 */
	private function withVerificationQr(string $content, array $document): string {
		if ($document[0] === null) {
			return $content;
		}

		return ($this->qrPlacement?->apply(content: $content, document: $document) ?? $content);
	}//end withVerificationQr()

	/**
	 * The bytes of the document that is about to be signed.
	 *
	 * @param \OCP\Files\File $file The document file.
	 *
	 * @return string The content.
	 *
	 * @throws RuntimeException When the file cannot be read.
	 */
	private function contentToSign($file): string {
		try {
			return $file->getContent();
		} catch (\Throwable $e) {
			throw new RuntimeException('Cannot read the document to sign: ' . $e->getMessage());
		}

	}//end contentToSign()

	/**
	 * Write the signed bytes over the document; Nextcloud keeps the unsigned content as a file version.
	 *
	 * @param \OCP\Files\File $file        The document file.
	 * @param string           $signedBytes The signed artifact.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the file cannot be written.
	 */
	private function storeSigned($file, string $signedBytes): void {
		try {
			$file->putContent($signedBytes);
		} catch (\Throwable $e) {
			throw new RuntimeException('Cannot store the signed artifact as a new file version: ' . $e->getMessage());
		}

	}//end storeSigned()

	/**
	 * Refuse a signature whose completion could never produce the artifact,
	 * before the signer is recorded as signed. Without this a native request
	 * on a server with no signing secret stored the signature and its SIGNED
	 * audit entry, then failed at completion: the request stayed in progress
	 * and the signer could not sign again.
	 *
	 * @param array<string, mixed> $request The signing request.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the request's provider cannot produce an artifact.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function assertCanProduce(array $request): void {
		$provider = $this->providerFactory->getProvider(identifier: (string)($request['provider'] ?? 'native'));
		if ($provider instanceof NativeSigningProvider) {
			$provider->assertCanProduce(level: (string)($request['signatureLevel'] ?? 'SES'));
		}
	}//end assertCanProduce()

	/**
	 * Mint the public verification record for a request's stored signed artifact.
	 *
	 * Reads the signed version back as the initiator, so the record's content
	 * hash and signature outcome are those of the bytes actually stored. The
	 * signature itself is already complete: a record that cannot be minted is
	 * logged and leaves the request without a verification token, it does not
	 * undo the signing.
	 *
	 * @param array<string, mixed> $request The completing signing-request array.
	 * @param string $signedDocumentRef The reference produce() returned.
	 * @param string|null $token The token produce() stamped as a QR code; a new one when null.
	 *
	 * @return string|null The verification token, or null when none was minted.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function recordVerification(array $request, string $signedDocumentRef, ?string $token = null): ?string {
		if ($this->verificationLinks === null) {
			return null;
		}

		try {
			$file = $this->resolveDocumentFile(fileId: (int)($request['documentFileId'] ?? 0), request: $request);
			$record = $this->verificationLinks->mint(
				signedBytes: $file->getContent(),
				fileRef: $signedDocumentRef,
				fileName: $file->getName(),
				token: $token
			);
		} catch (\Throwable $e) {
			$this->logger?->warning(
				'SignedArtifactProducer: the signature verification record could not be minted',
				['signedDocumentRef' => $signedDocumentRef, 'error' => $e->getMessage()]
			);
			return null;
		}

		return (string)$record['token'];

	}//end recordVerification()

	/**
	 * Hand a new request to a provider that runs the signer flow itself.
	 *
	 * Only LibreSign does today: it gets the document's bytes and the
	 * signers, notifies them, and its request uuid becomes the request's
	 * `externalId`. Other providers sign inside Filinq and get the request
	 * unchanged. Runs before the request is stored, so a LibreSign that
	 * refuses leaves nothing behind.
	 *
	 * @param array<string, mixed>     $request The request about to be stored
	 * @param array<string, mixed>     $signers The signers as the caller sent them (the provider contract's type)
	 *
	 * @return array<string, mixed> The request, with externalId when delegated.
	 *
	 * @throws RuntimeException When the document cannot be read or LibreSign refuses.
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 */
	public function delegate(array $request, array $signers): array {
		if (($request['provider'] ?? '') !== self::LIBRESIGN_PROVIDER) {
			return $request;
		}

		$file = $this->resolveDocumentFile(fileId: (int)($request['documentFileId'] ?? 0), request: $request);
		$result = $this->providerFactory->getProvider(identifier: self::LIBRESIGN_PROVIDER)->initiateSigning(
			documentPath: '',
			documentName: (string)($request['documentName'] ?? ''),
			signers: $signers,
			level: (string)($request['signatureLevel'] ?? 'SES'),
			options: ['content' => $file->getContent()]
		);
		$request['externalId'] = (string)$result['externalId'];

		return $request;

	}//end delegate()

	/**
	 * The bytes of the document a request is for, read with the access check signing uses.
	 *
	 * Field placement reads the page count from them before the request is stored.
	 *
	 * @param array<string, mixed> $request The request (documentFileId, initiatorUserId).
	 *
	 * @return string The document's bytes.
	 *
	 * @throws RuntimeException When the document cannot be resolved for the initiator or the session user.
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function documentContent(array $request): string {
		return $this->resolveDocumentFile(fileId: (int) ($request['documentFileId'] ?? 0), request: $request)->getContent();

	}//end documentContent()

	/**
	 * The placements and signer names a provider draws, when the request has placements.
	 *
	 * A placement names its signer by position in `signerIds`; the name is the
	 * signer record's display name, else its e-mail address, else its user id.
	 *
	 * @param array<string, mixed>                $request The completing request.
	 * @param array<string, array<string, mixed>> $signers The signer records, keyed by id.
	 *
	 * @return array<string, mixed> `fieldPlacements` and `signerLabels`, or nothing.
	 */
	private function placementContext(array $request, array $signers): array {
		$placements = ($request['fieldPlacements'] ?? []);
		if (is_array($placements) === false || $placements === []) {
			return [];
		}

		$labels = [];
		$values = [];
		foreach (array_values((array) ($request['signerIds'] ?? [])) as $index => $signerId) {
			$record = ($signers[(string) $signerId] ?? []);
			$names = array_filter([(string) ($record['displayName'] ?? ''), (string) ($record['email'] ?? ''), (string) ($record['userId'] ?? '')]);
			$labels[] = (string) (reset($names) ?? '');
			$values += $this->typedValues(record: $record, signerIndex: $index, placements: $placements);
		}

		// What a signer typed is drawn in its own field block, so it sits
		// inside the sealed content (signing-field-validation REQ-SFV-004).
		foreach ($values as $position => $value) {
			$placements[$position]['value'] = $value;
		}

		return ['fieldPlacements' => $placements, 'signerLabels' => $labels];

	}//end placementContext()

	/**
	 * The values one signer typed, keyed by placement position.
	 *
	 * Only a value for a text field placed for this signer counts.
	 *
	 * @param array<string, mixed>             $record      The signer record.
	 * @param int                              $signerIndex The signer's position in `signerIds`.
	 * @param array<int, array<string, mixed>> $placements  The request's placements.
	 *
	 * @return array<int, string> The values.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.4
	 */
	private function typedValues(array $record, int $signerIndex, array $placements): array {
		$values = [];
		foreach ((array) ($record['fieldValues'] ?? []) as $entry) {
			if (is_array($entry) === false || is_int($entry['placement'] ?? null) === false || is_string($entry['value'] ?? null) === false) {
				continue;
			}

			if ($this->isTextFieldOf(placement: ($placements[$entry['placement']] ?? null), signerIndex: $signerIndex) === true) {
				$values[$entry['placement']] = $entry['value'];
			}
		}

		return $values;

	}//end typedValues()

	/**
	 * Whether a placement is a text field that belongs to one signer.
	 *
	 * @param mixed $placement   The placement, when there is one.
	 * @param int   $signerIndex The signer's index.
	 *
	 * @return bool True for a text placement of that signer.
	 */
	private function isTextFieldOf(mixed $placement, int $signerIndex): bool {
		return is_array($placement) === true
			&& ($placement['type'] ?? null) === 'text'
			&& (int) ($placement['signerIndex'] ?? -1) === $signerIndex;

	}//end isTextFieldOf()
}//end class
