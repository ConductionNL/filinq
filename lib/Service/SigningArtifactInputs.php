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
		return [
			'signer' => $this->resolveSignerLabel(verifiedActor: $verifiedActor),
			// Signers and accept-only recipients apart (signing-accept-only-recipient D3).
			'signers' => (new RecipientSplit(request: $request))->signers(),
			'accepted' => (new RecipientSplit(request: $request))->accepted(),
			'timestamp' => date(DATE_ATOM),
			'ip' => $this->request->getRemoteAddress(),
			'level' => (string)($request['signatureLevel'] ?? 'SES'),
		] + $this->recordedEvidence(request: $request) + $this->portalEvidence(verifiedActor: $verifiedActor);
	}//end buildContext()

	/**
	 * The evidence the stored signer records and the provider put on the request.
	 *
	 * Guardian consent (signer-identity-rails REQ-DDSIR-010) and each signer's
	 * identity evidence (REQ-DDSIR-004) come from the stored signer records,
	 * never from request input. A provider that ran the signer flow itself
	 * (LibreSign) hands back the file it signed as `externalId`.
	 *
	 * @param array<string, mixed> $request The completing signing-request array.
	 *
	 * @return array<string, mixed> The consentBasis, signerEvidence and externalId that are set.
	 */
	private function recordedEvidence(array $request): array {
		$evidence = [];
		foreach (['consentBasis', 'signerEvidence'] as $key) {
			if (empty($request[$key]) === false && is_array($request[$key]) === true) {
				$evidence[$key] = $request[$key];
			}
		}

		if ((string)($request['externalId'] ?? '') !== '') {
			$evidence['externalId'] = (string)$request['externalId'];
		}

		return $evidence;
	}//end recordedEvidence()

	/**
	 * The verified portal subject claims, folded into the same MAC as the rest of the assertion.
	 *
	 * Portal-signature evidence binding (portal-signing-surface REQ-DDPSS-004):
	 * sourced ONLY from the already-verified actor, never the request body.
	 *
	 * @param array<string, mixed>|null $verifiedActor The verified external actor, when portal-originated.
	 *
	 * @return array<string, string> The portal fields that are set.
	 */
	private function portalEvidence(?array $verifiedActor): array {
		$portalFieldMap = [
			'subjectRef' => 'portalSubjectRef',
			'identityRef' => 'portalIdentityRef',
			'trust' => 'portalTrust',
			'jti' => 'portalJti',
		];

		$evidence = [];
		foreach ($portalFieldMap as $actorKey => $contextKey) {
			if (empty($verifiedActor[$actorKey]) === false) {
				$evidence[$contextKey] = (string)$verifiedActor[$actorKey];
			}
		}

		return $evidence;
	}//end portalEvidence()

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

		foreach ($this->initiatorNodes(id: $id, initiatorUserId: $initiatorUserId) as $node) {
			if ($node instanceof File) {
				return $node;
			}
		}

		throw new RuntimeException('The document is not available to the initiator', 403);

	}//end initiatorDocument()

	/**
	 * The nodes with this id in the initiator's folder; none for a missing id or user, or a folder that cannot be read.
	 *
	 * @param int    $id              The Nextcloud file id, 0 when the request named none.
	 * @param string $initiatorUserId The user asking for the signatures.
	 *
	 * @return array<int, mixed> The nodes.
	 */
	private function initiatorNodes(int $id, string $initiatorUserId): array {
		if ($id <= 0 || $initiatorUserId === '') {
			return [];
		}

		try {
			return $this->rootFolder->getUserFolder($initiatorUserId)->getById($id);
		} catch (\Throwable $e) {
			return [];
		}

	}//end initiatorNodes()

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
