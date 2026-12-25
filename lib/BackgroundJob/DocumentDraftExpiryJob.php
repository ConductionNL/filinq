<?php

/**
 * Removes document drafts past their expiry.
 *
 * @category BackgroundJob
 * @package  OCA\Filinq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use OCA\Filinq\Kernel\Contracts\DocumentDraftServiceInterface;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Daily: deletes every documentDraft whose `expiresAt` has passed.
 *
 * A draft gets `expiresAt` 30 days after each save, so only drafts left
 * untouched for 30 days go. No file is made from a deleted draft. The sweep
 * runs without a user, so it reads and deletes with RBAC off; it touches the
 * documentDraft schema only.
 *
 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
 */
class DocumentDraftExpiryJob extends TimedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory             $clock    The clock.
	 * @param SettingsServiceInterface $settings Hands out OpenRegister's object service.
	 * @param LoggerInterface          $logger   The logger.
	 */
	public function __construct(
		private readonly ITimeFactory $clock,
		private readonly SettingsServiceInterface $settings,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $clock);
		$this->setInterval(seconds: 86400);
	}//end __construct()

	/**
	 * Delete the expired drafts.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) TimedJob::run() passes the job argument; this sweep takes none.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
	 */
	protected function run(mixed $argument): void {
		$this->sweep();
	}//end run()

	/**
	 * Delete the drafts past their expiry now.
	 *
	 * @return int The number deleted.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
	 */
	public function sweep(): int {
		$objectService = $this->settings->getObjectService();
		if ($objectService === null) {
			$this->logger->warning('[DocumentDraftExpiryJob] OpenRegister not available, skipping');
			return 0;
		}

		$drafts = $this->listDrafts(objectService: $objectService);
		if ($drafts === null) {
			return 0;
		}

		return $this->deleteExpired(objectService: $objectService, drafts: $drafts);
	}//end sweep()

	/**
	 * Delete every listed draft that is past its expiry and log the count.
	 *
	 * @param mixed $objectService OpenRegister's object service.
	 * @param array $drafts        The stored drafts.
	 *
	 * @return int The number deleted.
	 *
	 * @spec exclude Helper of sweep(); the behaviour is specified there.
	 */
	private function deleteExpired(mixed $objectService, array $drafts): int {
		$now     = $this->clock->now();
		$deleted = 0;
		foreach ($drafts as $draft) {
			$uuid = $this->expiredUuid(fields: $this->toArray(result: $draft), now: $now);
			if ($uuid !== '') {
				$deleted += (int) $this->deleteDraft(objectService: $objectService, uuid: $uuid);
			}
		}

		if ($deleted > 0) {
			$this->logger->info('[DocumentDraftExpiryJob] Deleted ' . $deleted . ' expired draft(s).');
		}

		return $deleted;
	}//end deleteExpired()

	/**
	 * The id of a stored draft that is past its expiry; empty for a live draft or one without an id.
	 *
	 * @param array             $fields The stored draft as an array.
	 * @param DateTimeInterface $now    The moment of the sweep.
	 *
	 * @return string The draft's id, or '' when it is not to be deleted.
	 *
	 * @spec exclude Helper of sweep(); the behaviour is specified there.
	 */
	private function expiredUuid(array $fields, DateTimeInterface $now): string {
		$uuid = (string) ($fields['@self']['id'] ?? ($fields['id'] ?? ''));
		if ($uuid === '' || $this->isExpired(draft: $fields, now: $now) === false) {
			return '';
		}

		return $uuid;

	}//end expiredUuid()

	/**
	 * Every stored draft, across users: the sweep runs as the system.
	 *
	 * @param mixed $objectService OpenRegister's object service.
	 *
	 * @return array|null The drafts, or null when they cannot be listed.
	 */
	private function listDrafts(mixed $objectService): ?array {
		try {
			return $objectService->findAll(
				['filters' => ['register' => DocumentDraftServiceInterface::REGISTER, 'schema' => DocumentDraftServiceInterface::SCHEMA]],
				_rbac: false
			);
		} catch (Exception $e) {
			$this->logger->error('[DocumentDraftExpiryJob] Could not list drafts: ' . $e->getMessage(), ['exception' => $e]);
			return null;
		}

	}//end listDrafts()

	/**
	 * Delete one expired draft; a failure is logged and the sweep goes on.
	 *
	 * @param object $objectService OpenRegister's ObjectService.
	 * @param string $uuid          The draft.
	 *
	 * @return bool Whether it was deleted.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
	 */
	private function deleteDraft(object $objectService, string $uuid): bool {
		try {
			$objectService->deleteObject(
				new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(register: DocumentDraftServiceInterface::REGISTER, schema: DocumentDraftServiceInterface::SCHEMA)
				),
				_rbac: false
			);
			return true;
		} catch (Exception $e) {
			$this->logger->error('[DocumentDraftExpiryJob] Could not delete draft ' . $uuid . ': ' . $e->getMessage(), ['exception' => $e]);
			return false;
		}

	}//end deleteDraft()

	/**
	 * Whether a draft is past its expiry at a moment.
	 *
	 * @param array<string, mixed> $draft The draft.
	 * @param DateTimeInterface    $now   The moment.
	 *
	 * @return bool True when `expiresAt` is set, readable and before the moment.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.5
	 */
	private function isExpired(array $draft, DateTimeInterface $now): bool {
		$expiresAt = (string) ($draft['expiresAt'] ?? '');
		if ($expiresAt === '') {
			return false;
		}

		try {
			return new DateTimeImmutable($expiresAt) < $now;
		} catch (Exception) {
			return false;
		}
	}//end isExpired()

	/**
	 * An object as an array.
	 *
	 * @param mixed $result What OpenRegister returned.
	 *
	 * @return array<string, mixed> The object, or [].
	 */
	private function toArray(mixed $result): array {
		if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
			$result = $result->jsonSerialize();
		}

		if (is_array($result) === false) {
			return [];
		}

		return $result;
	}//end toArray()
}//end class
