<?php

/**
 * Prohibition Override Committer
 *
 * Commits the overrides the prohibition gate validated: for each released
 * override it writes the Filinq audit entry FIRST and only then PATCHes the
 * OpenRegister EntityRelation. AVG Art. 30 / 10-year archival means an override
 * released into OpenRegister without a Filinq audit record is a compliance
 * violation, so the audit write is fail-closed.
 *
 * Extracted verbatim from AnonymizationService.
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
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Writes the audit entry and the OpenRegister skip flag for released overrides.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
 */
class ProhibitionOverrideCommitter {
	/**
	 * Register slug for the prohibition override audit schema.
	 *
	 * `filinq`, not `consent`: this app declares ONE register holding all 23
	 * schemas. The five it used to declare are retired, and the objects were
	 * moved across by OCA\Filinq\Repair\ConsolidateRegisters.
	 *
	 * @var string
	 */
	private const OVERRIDE_AUDIT_REGISTER = 'filinq';

	/**
	 * Schema slug for the prohibition override audit entries.
	 *
	 * @var string
	 */
	private const OVERRIDE_AUDIT_SCHEMA = 'prohibitionOverrideAudit';

	/**
	 * Constructor for ProhibitionOverrideCommitter
	 *
	 * @param LoggerInterface $logger Logger for commit failures.
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services and mappers.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly OpenRegisterServiceLocator $locator,
	) {

	}//end __construct()

	/**
	 * Commit validated override entries: write audit + PATCH OR skip flag.
	 *
	 * Processes overrides sequentially. Writes the Filinq audit entry BEFORE
	 * the OR PATCH for each override. On OR PATCH failure, stops processing
	 * further overrides and throws RuntimeException (HTTP 500).
	 *
	 * @param array<string, array<string, mixed>> $released Validated overrides keyed by 'ruleId|entityId'.
	 * @param int $fileId Nextcloud file ID (for audit entry).
	 * @param string $userId UID of the acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the audit write or the OR PATCH fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	public function commit(array $released, int $fileId, string $userId): void {
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);

		$services = $this->openRegisterServices();
		if ($services === null) {
			return;
		}

		[$objectService, $entityRelationMapper] = $services;
		foreach ($released as $override) {
			$match = $override['match'];
			$relationId = (int)($match['entityRelationId'] ?? 0);

			$this->writeAudit(
				objectService: $objectService,
				auditEntry: $this->auditEntry(override: $override, acknowledged: ['fileId' => $fileId, 'by' => $userId, 'at' => $now])
			);

			$this->patchSkipFlag(
				entityRelationMapper: $entityRelationMapper,
				relationId: $relationId,
				ruleId: (string)$match['ruleId'],
				fileId: $fileId
			);
		}//end foreach

	}//end commit()

	/**
	 * The audit entry that records one acknowledged override.
	 *
	 * @param array{match: array<string, mixed>, reason: mixed} $override     The released override.
	 * @param array{fileId: int, by: string, at: string}        $acknowledged The file the override applies to, who acknowledged it and when.
	 *
	 * @return array<string, mixed>
	 */
	private function auditEntry(array $override, array $acknowledged): array {
		$match = $override['match'];
		return [
			'ruleId' => $match['ruleId'],
			'entityRelationId' => (int)($match['entityRelationId'] ?? 0),
			'fileId' => $acknowledged['fileId'],
			'reason' => $override['reason'],
			'acknowledgedBy' => $acknowledged['by'],
			'acknowledgedAt' => $acknowledged['at'],
		];

	}//end auditEntry()

	/**
	 * OpenRegister's object service and EntityRelation mapper, or null (logged) when OpenRegister is unavailable.
	 *
	 * @return array{0: mixed, 1: mixed}|null The two services.
	 */
	private function openRegisterServices(): ?array {
		try {
			return [
				$this->locator->get(className: 'OCA\OpenRegister\Service\ObjectService'),
				$this->locator->get(className: 'OCA\OpenRegister\Db\EntityRelationMapper'),
			];
		} catch (Throwable $e) {
			$this->logger->warning(
				'ProhibitionGate: OR services unavailable — skipping override commit',
				['error' => $e->getMessage()]
			);
			return null;
		}

	}//end openRegisterServices()

	/**
	 * Record one release made outside the anonymise call, before it is applied.
	 *
	 * @param string $ruleId     The prohibition rule released.
	 * @param int    $relationId The EntityRelation released.
	 * @param int    $fileId     The document.
	 * @param string $reason     Why it was released.
	 * @param string $userId     Who released it.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister is unavailable or the write fails: no release without its audit.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	public function recordRelease(string $ruleId, int $relationId, int $fileId, string $reason, string $userId): void {
		try {
			$objectService = $this->locator->get(className: 'OCA\OpenRegister\Service\ObjectService');
		} catch (Throwable $e) {
			throw new RuntimeException('The override could not be recorded, so it was not applied.', 500, $e);
		}

		if (is_object($objectService) === false) {
			throw new RuntimeException('The override could not be recorded, so it was not applied.', 500);
		}

		$this->writeAudit(
			objectService: $objectService,
			auditEntry: [
				'ruleId' => $ruleId,
				'entityRelationId' => $relationId,
				'fileId' => $fileId,
				'reason' => $reason,
				'acknowledgedBy' => $userId,
				'acknowledgedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
			]
		);

	}//end recordRelease()

	/**
	 * Write the Filinq audit entry for one released override.
	 *
	 * If the audit write fails we MUST NOT proceed to the OR PATCH — fail-closed.
	 *
	 * @param mixed $objectService OpenRegister ObjectService.
	 * @param array<string, mixed> $auditEntry The audit record to persist.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the audit write fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function writeAudit(mixed $objectService, array $auditEntry): void {
		try {
			$objectService->saveObject(object: $auditEntry, options: $this->auditSaveOptions(), _rbac: false);
		} catch (Throwable $e) {
			throw $this->auditRefusal(auditEntry: $auditEntry, failure: $e);
		}//end try

	}//end writeAudit()

	/**
	 * Where and as whom an override audit entry is saved: its own register and schema, unowned.
	 *
	 * @return ObjectSaveOptions The save options.
	 */
	private function auditSaveOptions(): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: self::OVERRIDE_AUDIT_REGISTER, schema: self::OVERRIDE_AUDIT_SCHEMA),
			actor: new SaveActor(unowned: true)
		);

	}//end auditSaveOptions()

	/**
	 * Log a failed audit write and build the refusal that aborts the override commit.
	 *
	 * @param array<string, mixed> $auditEntry The audit record that could not be written.
	 * @param Throwable            $failure    The write failure.
	 *
	 * @return RuntimeException The refusal to throw.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function auditRefusal(array $auditEntry, Throwable $failure): RuntimeException {
		$this->logAuditFailure(auditEntry: $auditEntry, failure: $failure);

		return new RuntimeException(
			'ProhibitionGate: refusing to commit override without audit entry: ' . $failure->getMessage(),
			500,
			$failure
		);
	}//end auditRefusal()

	/**
	 * Log an audit entry that could not be written.
	 *
	 * @param array<string, mixed> $auditEntry The audit record that could not be written.
	 * @param Throwable            $failure    The write failure.
	 *
	 * @return void
	 */
	private function logAuditFailure(array $auditEntry, Throwable $failure): void {
		$this->logger->error(
			'ProhibitionGate: failed to write audit entry — aborting override commit',
			[
				'ruleId' => $auditEntry['ruleId'],
				'relationId' => $auditEntry['entityRelationId'],
				'fileId' => $auditEntry['fileId'],
				'error' => $failure->getMessage(),
			]
		);

	}//end logAuditFailure()

	/**
	 * PATCH the OpenRegister EntityRelation with skipAnonymization=true.
	 *
	 * @param mixed $entityRelationMapper OpenRegister EntityRelationMapper.
	 * @param int $relationId The relation to patch; ignored when not positive.
	 * @param string $ruleId The rule id (for the log context).
	 * @param int $fileId The file id (for the log context).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the OR PATCH fails.
	 *
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-prohibition-gate/tasks.md#task-6
	 */
	private function patchSkipFlag(
		mixed $entityRelationMapper,
		int $relationId,
		string $ruleId,
		int $fileId,
	): void {
		if ($relationId <= 0) {
			return;
		}

		try {
			$entityRelationMapper->updateDecisionMetadata(
				$relationId,
				['skipAnonymization' => true]
			);
		} catch (Throwable $e) {
			throw $this->skipFlagFailure(failure: $e, context: ['ruleId' => $ruleId, 'relationId' => $relationId, 'fileId' => $fileId]);
		}//end try

	}//end patchSkipFlag()

	/**
	 * Log a failed skip-flag PATCH and build the exception that stops override processing.
	 *
	 * @param Throwable            $failure The PATCH failure.
	 * @param array<string, mixed> $context The rule, relation and file ids for the log.
	 *
	 * @return RuntimeException
	 */
	private function skipFlagFailure(Throwable $failure, array $context): RuntimeException {
		$this->logger->error(
			'ProhibitionGate: OR PATCH failed — stopping override processing',
			($context + ['error' => $failure->getMessage()])
		);
		return new RuntimeException(
			'ProhibitionGate: failed to update EntityRelation skip flag: ' . $failure->getMessage(),
			500,
			$failure
		);

	}//end skipFlagFailure()
}//end class
