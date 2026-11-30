<?php

/**
 * Workbench Engine Bridge
 *
 * The review workbench writes into OpenRegister, the engine that enforces it:
 * "mark as reviewed" becomes OpenRegister's review mark for the current
 * detection run, and the marks and the review requirement are read from it.
 * An include or a skip is OpenRegister's decision (EngineDecision). filinq
 * keeps no gate of its own.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\ConsentOfficers;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the workbench's review marks into OpenRegister and reads them back.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class WorkbenchEngineBridge implements WorkbenchEngineBridgeInterface {

	/**
	 * The endpoint behind POST /api/files/{fileId}/anonymisation/review-mark.
	 */
	private const MARK_ENDPOINT = 'OCA\OpenRegister\Controller\RedactionReviewMarkController';

	/**
	 * OpenRegister's review marks.
	 */
	private const MARK_MAPPER = 'OCA\OpenRegister\Db\RedactionReviewMarkMapper';

	/**
	 * OpenRegister's file settings, which hold `anonymisation.requireReview`.
	 */
	private const FILE_SETTINGS = 'OCA\OpenRegister\Service\Settings\FileSettingsHandler';

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterServiceLocator $locator     Resolver for OpenRegister services and mappers.
	 * @param LoggerInterface            $logger      Logger for an engine that cannot be reached.
	 * @param IUserSession               $userSession Who is marking.
	 * @param IGroupManager              $groups      Whether that person may mark a document checked.
	 */
	public function __construct(
		private readonly OpenRegisterServiceLocator $locator,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groups,
	) {

	}//end __construct()

	/**
	 * Mark a document reviewed in OpenRegister, for its current detection run.
	 *
	 * Goes through OpenRegister's own review-mark endpoint, so its rules hold:
	 * only a signed-in person who may open the file can check it. filinq's own
	 * rule stays on top: only a Woo officer, a policy administrator or an
	 * administrator may mark a document checked, as with filinq's earlier mark.
	 *
	 * @param int $fileId The document.
	 *
	 * @return array{status: int, body: array<string, mixed>} OpenRegister's answer.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function markReviewed(int $fileId): array {
		if ($this->mayMark() === false) {
			return ['status' => 403, 'body' => ['error' => 'forbidden', 'reason' => 'not_a_reviewer']];
		}

		try {
			$response = $this->locator->get(className: self::MARK_ENDPOINT)->create($fileId);
		} catch (Throwable $e) {
			$this->logger->error(
				'OpenRegister could not record the review mark',
				['fileId' => $fileId, 'exception' => $e]
			);
			return ['status' => 503, 'body' => ['error' => 'engine_unavailable']];
		}

		$body = $response->getData();
		if (is_array($body) === false) {
			$body = [];
		}

		return ['status' => (int)$response->getStatus(), 'body' => $body];

	}//end markReviewed()

	/**
	 * Whether the signed-in person may mark a document checked.
	 *
	 * @return bool True for a Woo officer, a policy administrator or an administrator.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	private function mayMark(): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$uid = $user->getUID();
		foreach ([...ConsentOfficers::GROUPS, 'admin'] as $group) {
			if ($this->groups->isInGroup($uid, $group) === true) {
				return true;
			}
		}

		return false;

	}//end mayMark()

	/**
	 * OpenRegister's latest review mark of each listed document.
	 *
	 * @param array<int, int> $fileIds The documents.
	 *
	 * @return array<int, array{checkedBy: string, checkedAt: string}> Marks keyed by file id; a document nobody checked is absent.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function marksFor(array $fileIds): array {
		if ($fileIds === []) {
			return [];
		}

		try {
			$mapper = $this->locator->get(className: self::MARK_MAPPER);
		} catch (Throwable $e) {
			$this->logger->warning('OpenRegister review marks unavailable', ['exception' => $e->getMessage()]);
			return [];
		}

		$marks = [];
		foreach ($fileIds as $fileId) {
			$mark = $mapper->findLatestForFile((int)$fileId);
			if ($mark === null) {
				continue;
			}

			$data = $mark->jsonSerialize();
			$marks[(int)$fileId] = [
				'checkedBy' => (string)($data['checkedBy'] ?? ''),
				'checkedAt' => (string)($data['checkedAt'] ?? ''),
			];
		}

		return $marks;

	}//end marksFor()

	/**
	 * Whether OpenRegister holds anonymised output until a person has checked it.
	 *
	 * @return bool True when OpenRegister's `anonymisation.requireReview` is on.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function reviewRequired(): bool {
		try {
			return ($this->locator->get(className: self::FILE_SETTINGS)->requireReview() === true);
		} catch (Throwable $e) {
			$this->logger->warning('OpenRegister review setting unreadable', ['exception' => $e->getMessage()]);
			return false;
		}

	}//end reviewRequired()
}//end class
