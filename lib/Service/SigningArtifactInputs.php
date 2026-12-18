<?php

/**
 * Signing Artifact Inputs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The two inputs a signed artifact is produced from: the document the request
 * names, as its initiator can open it, and the provider's evidence context.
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

use OCA\Filinq\Service\Signing\RecipientSplit;
use OCP\Files\File;
use RuntimeException;

/**
 * Resolves the request's document and builds the evidence context (used by
 * SignedArtifactProducer, whose `$rootFolder`, `$request` and `$userSession`
 * properties it reads).
 *
 * @spec openspec/specs/document-signing/spec.md
 */
trait SigningArtifactInputs
{

	/**
	 * Build the provider's evidence context.
	 *
	 * @param array<string, mixed> $request The completing signing-request array.
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, when portal-originated.
	 *
	 * @return array<string, mixed> The provider context.
	 */
	private function buildContext(array $request, ?array $verifiedActor): array {
		$context = [
			'signer' => $this->resolveSignerLabel(verifiedActor: $verifiedActor),
			// Signers and accept-only recipients apart (signing-accept-only-recipient D3).
			'signers' => (new RecipientSplit(request: $request))->signers(),
			'accepted' => (new RecipientSplit(request: $request))->accepted(),
			'timestamp' => date(DATE_ATOM),
			'ip' => $this->request->getRemoteAddress(),
			'level' => (string)($request['signatureLevel'] ?? 'SES'),
		];

		// Guardian consent (signer-identity-rails REQ-DDSIR-010): a signer who
		// signed under the age of consent, and the guardian who acted for them,
		// are recorded in the artifact itself. SigningService computed the basis
		// from the stored signer records; it never comes from request input.
		if (empty($request['consentBasis']) === false && is_array($request['consentBasis']) === true) {
			$context['consentBasis'] = $request['consentBasis'];
		}

		// Identity rails (signer-identity-rails REQ-DDSIR-004): each signer's
		// recorded identity evidence, from the stored signer records.
		if (empty($request['signerEvidence']) === false && is_array($request['signerEvidence']) === true) {
			$context['signerEvidence'] = $request['signerEvidence'];
		}

		// A provider that ran the signer flow itself (LibreSign) hands back
		// the file it signed for this request.
		if ((string)($request['externalId'] ?? '') !== '') {
			$context['externalId'] = (string)$request['externalId'];
		}

		if ($verifiedActor === null) {
			return $context;
		}

		// Portal-signature evidence binding (portal-signing-surface
		// REQ-DDPSS-004): fold the verified assertion's portal subject
		// claims into the provider context so they land inside the SAME
		// MAC as the rest of the assertion. Sourced ONLY from the
		// already-verified actor (never the request body).
		$portalFieldMap = [
			'subjectRef' => 'portalSubjectRef',
			'identityRef' => 'portalIdentityRef',
			'trust' => 'portalTrust',
			'jti' => 'portalJti',
		];

		foreach ($portalFieldMap as $actorKey => $contextKey) {
			if (empty($verifiedActor[$actorKey]) === false) {
				$context[$contextKey] = (string)$verifiedActor[$actorKey];
			}
		}

		return $context;
	}//end buildContext()

	/**
	 * Resolve the document File node for the signing request.
	 *
	 * Resolves through the initiator's user folder only. The signer's own
	 * folder is never consulted: a request names a file of its initiator, and
	 * resolving it anywhere else would sign and overwrite a file of the signer.
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param array<string, mixed> $request The signing-request array.
	 *
	 * @return File The resolved file node.
	 *
	 * @throws RuntimeException When the file cannot be resolved.
	 */
	private function resolveDocumentFile(int $fileId, array $request): File {
		try {
			return $this->initiatorDocument(fileId: $fileId, initiatorUserId: (string)($request['initiatorUserId'] ?? ''));
		} catch (RuntimeException $e) {
			throw new RuntimeException('Cannot resolve the document file to sign: ' . $fileId, 0, $e);
		}

	}//end resolveDocumentFile()

	/**
	 * The file a signing request names, as its initiator can open it.
	 *
	 * @param int|string $fileId          The Nextcloud file id the request names.
	 * @param string $initiatorUserId The user asking for the signatures.
	 *
	 * @return File The readable file in the initiator's folder.
	 *
	 * @throws RuntimeException With code 403 when the initiator cannot read a file with this id.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function initiatorDocument(int|string $fileId, string $initiatorUserId): File {
		$id = 0;
		if (is_numeric($fileId) === true) {
			$id = (int)$fileId;
		}

		if ($id > 0 && $initiatorUserId !== '') {
			try {
				$nodes = $this->rootFolder->getUserFolder($initiatorUserId)->getById($id);
			} catch (\Throwable $e) {
				$nodes = [];
			}

			foreach ($nodes as $node) {
				if ($node instanceof File) {
					return $node;
				}
			}
		}

		throw new RuntimeException('The document is not available to the initiator', 403);

	}//end initiatorDocument()

	/**
	 * Resolve a human label for the completing signer.
	 *
	 * @param array<string, mixed>|null $verifiedActor The verified external actor completing
	 *                                                 this act, when portal-originated.
	 *
	 * @return string The signer display name, verified portal email, UID, or 'Unknown'.
	 */
	private function resolveSignerLabel(?array $verifiedActor = null): string {
		if ($verifiedActor !== null) {
			$email = (string)($verifiedActor['email'] ?? '');
			if ($email !== '') {
				return $email;
			}

			return 'External signer';
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return 'Unknown';
		}

		// IUser::getDisplayName() is guaranteed non-empty by contract — it
		// falls back to the UID itself when no display name is set.
		return $user->getDisplayName();
	}//end resolveSignerLabel()
}//end trait
