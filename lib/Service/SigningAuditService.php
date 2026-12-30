<?php

/**
 * Signing Audit Service
 *
 * Thin adapter that routes signing audit events through OR's native
 * audit trail (hash-chained, natively immutable) per ADR-022.
 * Complies with Archiefwet 1995 minimum 10-year retention.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-signing-audit-to-or-audit/tasks.md#D-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\SigningAuditServiceInterface;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Service for immutable signing audit trail via OR audit-trail-immutable.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-signing-audit-to-or-audit/tasks.md#D-1
 */
class SigningAuditService implements SigningAuditServiceInterface {

	/**
	 * Valid audit action types.
	 *
	 * @var array<string>
	 */
	private const VALID_ACTIONS = [
		'CREATED',
		'START',
		'SIGNED',
		'ACCEPTED',
		'DECLINED',
		'CANCELLED',
		'EXPIRED',
		'COMPLETED',
		'VIEWED',
	];

	/**
	 * Constructor.
	 *
	 * @param AuditTrailMapper $auditTrailMapper OR audit trail mapper.
	 * @param LoggerInterface $logger Logger.
	 * @param SettingsService $settingsService Settings service (resolves the real
	 *                                         signing-request ObjectEntity via OR's
	 *                                         ObjectService, signing-trust-rebuild
	 *                                         REQ-DDSTR-006).
	 * @param IAppConfig $config App config (resolves the signingRequest
	 *                           register/schema).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-migrate-signing-audit-to-or-audit/tasks.md#D-1.1
	 */
	public function __construct(
		private readonly AuditTrailMapper $auditTrailMapper,
		private readonly LoggerInterface $logger,
		private readonly SettingsService $settingsService,
		private readonly IAppConfig $config,
	) {

	}//end __construct()

	/**
	 * Log a signing audit event via OR's native audit trail.
	 *
	 * Binds the entry to the REAL signing-request object (register `signing`,
	 * schema `signingRequest`) so its register/schema/object-id linkage is
	 * real and the hash chain anchors to an actual row — closing the #289
	 * residual where every entry was created from a uuid-only `ObjectEntity`
	 * stub (signing-trust-rebuild REQ-DDSTR-006). Fail-soft: when the request
	 * no longer resolves (deleted mid-flight) the entry is still written with
	 * the uuid-only fallback and a warning is logged — an unlinked audit entry
	 * is acceptable, a dropped one is not.
	 *
	 * @param SigningAuditEvent $event The request, action, actor and metadata.
	 *
	 * @return array<string, mixed> The created audit entry serialised.
	 *
	 * @throws RuntimeException If the action is not valid.
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md
	 */
	public function logEvent(SigningAuditEvent $event): array {
		if (in_array($event->action, self::VALID_ACTIONS, true) === false) {
			throw new RuntimeException('Invalid audit action: ' . $event->action);
		}

		// ⚠️ THE `docudesk.signing.` PREFIX STAYS ACROSS THE FILINQ RENAME. It
		// is not a label: it is the `action` value PERSISTED on every
		// openregister_audit_trails row this app has ever written, and
		// getAuditTrail() below filters by exactly these strings. Rename it and
		// new entries stop matching old ones — every historical signing audit
		// entry drops out of the trail a user or auditor is shown, silently and
		// with no error, because "no rows matched" is indistinguishable from
		// "nothing happened". This is the evidential record of a legal
		// signature process. Moving the prefix requires a data migration over
		// the stored rows, or a reader that accepts both.
		$actionType = 'docudesk.signing.' . $event->action;

		$context = $this->contextOf(event: $event);

		$entry = $this->auditTrailMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $this->resolveSigningRequestObject(signingRequestId: $event->request->id),
				action: $actionType,
				context: $context
			)
		);

		return $entry->jsonSerialize();
	}//end logEvent()

	/**
	 * The context persisted with an audit entry, in the `changed` JSON column of openregister_audit_trails.
	 *
	 * @param SigningAuditEvent $event The request, action, actor and metadata.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function contextOf(SigningAuditEvent $event): array {
		return [
			'signRequestId' => $event->request->id,
			'actorUserId' => $event->actor->userId,
			'actorDisplayName' => $event->actor->displayName,
			'ipAddress' => $event->actor->ipAddress,
			'signatureLevel' => $event->request->signatureLevel,
			'provider' => $event->request->provider,
			'extra' => $event->metadata,
		];
	}//end contextOf()

	/**
	 * Resolve the real signing-request ObjectEntity for audit binding.
	 *
	 * Uses OR's ObjectService so the returned entity carries a real
	 * register/schema/object-id triple (`AuditTrailMapper::recordObjectEvent()`
	 * reads `getId()`/`getRegister()`/`getSchema()`/`getUuid()` off it). Falls
	 * back to a uuid-only stub — WITH a logged warning — when the request has
	 * vanished mid-flight, so an audit entry is still written (fail-soft: an
	 * unlinked entry is acceptable, a dropped one is not).
	 *
	 * @param string $signingRequestId The signing request UUID.
	 *
	 * @return ObjectEntity The resolved entity, or a uuid-only fallback stub.
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md
	 */
	private function resolveSigningRequestObject(string $signingRequestId): ObjectEntity {
		try {
			$objectService = $this->settingsService->getObjectService();
			if ($objectService === null) {
				throw new RuntimeException('OpenRegister is not available');
			}

			$register = $this->config->getValueString('filinq', 'signingRequest_register', '');
			$schema = $this->config->getValueString('filinq', 'signingRequest_schema', '');

			$object = $objectService->find(id: $signingRequestId, options: new ObjectFindOptions(register: $register, schema: $schema), _rbac: false);
			if ($object instanceof ObjectEntity) {
				return $object;
			}

			throw new RuntimeException('Signing request did not resolve to an ObjectEntity');
		} catch (Throwable $e) {
			$this->logger->warning(
				'Filinq: signing audit entry for ' . $signingRequestId . ' could not resolve the real '
				. 'signing-request object; falling back to a uuid-only stub (unlinked but not dropped): '
				. $e->getMessage()
			);

			$objectStub = new ObjectEntity();
			$objectStub->setUuid($signingRequestId);

			return $objectStub;
		}//end try

	}//end resolveSigningRequestObject()

	/**
	 * Get all audit entries for a signing request from OR's audit trail.
	 *
	 * Queries OR's audit trail scoped to the request's object identity
	 * (`object_uuid` filter, pushed into `AuditTrailMapper::findAll()`)
	 * instead of fetching every `docudesk.signing.*` entry fleet-wide and
	 * filtering in PHP — closing the #289 residual (signing-trust-rebuild
	 * REQ-DDSTR-007). The action-type filter is retained alongside it so a
	 * non-signing entry that happened to share an objectUuid (should not
	 * occur, but costs nothing to exclude) can never leak in.
	 *
	 * @param string $signingRequestId The signing request UUID.
	 *
	 * @return array<int, array<string, mixed>> Audit entries in chronological order.
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md
	 */
	public function getAuditTrail(string $signingRequestId): array {
		$actionFilter = implode(
			',',
			array_map(
				fn (string $a): string => 'docudesk.signing.' . $a,
				self::VALID_ACTIONS
			)
		);

		$entries = $this->auditTrailMapper->findAll(
			filters: [
				'object_uuid' => $signingRequestId,
				'action' => $actionFilter,
			]
		);

		usort(
			$entries,
			fn (AuditTrail $a, AuditTrail $b): int => $this->createdAt(entry: $a) <=> $this->createdAt(entry: $b)
		);

		return array_values(
			array_map(
				fn (AuditTrail $e): array => $e->jsonSerialize(),
				$entries
			)
		);

	}//end getAuditTrail()

	/**
	 * When an audit entry was written, as a timestamp; 0 when it carries no moment.
	 *
	 * @param AuditTrail $entry The audit entry.
	 *
	 * @return int The creation timestamp.
	 */
	private function createdAt(AuditTrail $entry): int {
		if ($entry->getCreated() === null) {
			return 0;
		}

		return $entry->getCreated()->getTimestamp();

	}//end createdAt()
}//end class
