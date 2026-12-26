<?php

/**
 * The parts of a new signing request: provenance, the initiator's document and the CREATED audit entry.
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

use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\Support\SigningOutputs;
use RuntimeException;

/**
 * Builds the pieces of a new signing request that read nothing from the settings.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class NewRequestParts {

	/**
	 * Provenance keys threaded from a cross-app DocumentSigningRequestedEvent
	 * onto the persisted signing-request object so the terminal
	 * SigningConcludedEvent can correlate back to the originating consumer.
	 *
	 * @var list<string>
	 */
	public const PROVENANCE_FIELDS = [
		'sourceApp',
		'subjectRegister',
		'subjectSchema',
		'subjectId',
		'subjectLabel',
		'subjectNoun',
		'externalReference',
		'correlationId',
	];


	/**
	 * Write the CREATED audit entry of a new request, with how it was started.
	 *
	 * @param array<string, mixed> $request The created request.
	 * @param array<string, mixed> $by      Its id ('requestId'), the initiator's user id and display name ('initiator')
	 *                                      and how the request was started ('via', see SigningAttribution).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function logCreated(array $request, array $by): void {
		$initiator = $by['initiator'];
		$this->outputs->auditService->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: $by['requestId'], signatureLevel: $request['signatureLevel'], provider: $request['provider']),
				action: 'CREATED',
				actor: new SigningAuditActor(
					userId: $initiator[0],
					displayName: $initiator[1],
					ipAddress: $this->actorResolver->getClientIp()
				),
				metadata: (new SigningAttribution(via: $by['via']))->auditMetadata()
			)
		);

	}//end logCreated()


	/**
	 * Copy the provenance a consuming app sent onto the request.
	 *
	 * @param array<string, mixed> $request The request being created.
	 * @param array<string, mixed> $data    What the consumer sent.
	 *
	 * @return array<string, mixed> The request with any provenance fields set.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-signing-events/specs/filinq-signing-events/spec.md
	 */
	public function withProvenance(array $request, array $data): array {
		foreach ([...self::PROVENANCE_FIELDS, 'envelopeRef'] as $field) {
			if (empty($data[$field]) === false) {
				$request[$field] = $data[$field];
			}
		}

		return $request;

	}//end withProvenance()


	/**
	 * Point the request at the file as its initiator sees it.
	 *
	 * The file is resolved in the initiator's own folder and its name taken
	 * from the node: a request may only name a file its initiator can read.
	 *
	 * @param array<string, mixed> $request The request being created.
	 *
	 * @return array<string, mixed> The request with the file's own id and name.
	 *
	 * @throws RuntimeException With code 403 when the initiator cannot read the file.
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function withInitiatorDocument(array $request): array {
		$document = $this->outputs->artifactProducer->initiatorDocument(
			fileId: (string)$request['documentFileId'],
			initiatorUserId: (string)$request['initiatorUserId']
		);
		$request['documentFileId'] = (string)$document->getId();
		$request['documentName'] = $document->getName();

		return $request;

	}//end withInitiatorDocument()

	/**
	 * Constructor.
	 *
	 * @param SigningOutputs       $outputs       The audit trail and the signed artifact producer.
	 * @param SigningActorResolver $actorResolver The client address for the audit entry.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SigningOutputs $outputs,
		private readonly SigningActorResolver $actorResolver,
	) {

	}//end __construct()

}//end class
