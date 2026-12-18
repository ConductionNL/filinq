<?php

/**
 * Writes the audit entries of a document copy.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Records one entry in a record's audit trail; a failure is logged, never thrown.
 *
 * @spec exclude audit entry writer with no decision of its own
 */
class DocumentCopyAudit {
	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param AuditTrailMapper              $auditTrail     OpenRegister's audit trail.
	 * @param LoggerInterface               $logger         Logger.
	 *
	 * @return void
	 *
	 * @spec exclude audit entry writer with no decision of its own
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly AuditTrailMapper $auditTrail,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Write one entry in a record's audit trail; a failure is logged, never thrown.
	 *
	 * @param array<string, string> $record The record.
	 * @param array<string, mixed>  $entry  The action ('action') and what happened, naming the other record ('context').
	 *
	 * @return void
	 *
	 * @spec exclude audit entry writer with no decision of its own
	 */
	public function write(array $record, array $entry): void {
		['action' => $action, 'context' => $context] = $entry;
		try {
			$this->auditTrail->recordObjectEvent(
				event: new ObjectAuditEvent(object: $this->auditedObject(record: $record), action: $action, context: $context)
			);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[DocumentCopyService] the copy is done but its audit entry could not be written',
				context: ['record' => $record, 'action' => $action, 'error' => $e->getMessage()]
			);
		}

	}//end write()

	/**
	 * The record's object as OpenRegister holds it, or a bare one with its uuid.
	 *
	 * @param array<string, mixed> $record The copied record: id, register and schema.
	 *
	 * @return ObjectEntity The object the audit entry is about.
	 */
	private function auditedObject(array $record): ObjectEntity {
		$object = $this->objectResolver->resolve()->find(
			id: $record['id'],
			options: new ObjectFindOptions(register: $record['register'], schema: $record['schema']),
			_rbac: false
		);
		if (($object instanceof ObjectEntity) === false) {
			$object = new ObjectEntity();
			$object->setUuid($record['id']);
		}

		return $object;

	}//end auditedObject()
}//end class
