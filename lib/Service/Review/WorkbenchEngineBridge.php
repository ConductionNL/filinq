<?php

/**
 * Workbench Engine Bridge
 *
 * The review workbench writes into OpenRegister, the engine that enforces it:
 * an include or a skip becomes OpenRegister's decision on the detection, and
 * "mark as reviewed" becomes OpenRegister's review mark for the current
 * detection run. filinq keeps no gate of its own.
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

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\ConsentOfficers;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Writes the workbench's decisions and review marks into OpenRegister.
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
	 * OpenRegister's decision for a detection that is blacked out.
	 */
	public const DECISION_REDACT = 'redact';

	/**
	 * OpenRegister's decision for a detection that is left in.
	 */
	public const DECISION_RELEASE = 'release';

	/**
	 * OpenRegister's refusal when a document has not been checked (REQ-RRS-002).
	 */
	public const ENGINE_REFUSAL = 'OCA\OpenRegister\Exception\ReviewRequiredException';

	/**
	 * OpenRegister's review gate, asked directly on a path its own write does not pass.
	 */
	public const ENGINE_GATE = 'OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate';

	/**
	 * The endpoint behind POST /api/files/{fileId}/anonymisation/review-mark.
	 */
	private const MARK_ENDPOINT = 'OCA\OpenRegister\Controller\RedactionReviewMarkController';

	/**
	 * OpenRegister's review marks.
	 */
	private const MARK_MAPPER = 'OCA\OpenRegister\Db\RedactionReviewMarkMapper';

	/**
	 * OpenRegister's detections and their decisions.
	 */
	private const RELATION_MAPPER = 'OCA\OpenRegister\Db\EntityRelationMapper';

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
	 * OpenRegister's decision word for an include or a skip.
	 *
	 * @param bool $skip True for a skip.
	 *
	 * @return string `release` for a skip, `redact` for an include.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function decisionOf(bool $skip): string {
		if ($skip === true) {
			return self::DECISION_RELEASE;
		}

		return self::DECISION_REDACT;

	}//end decisionOf()

	/**
	 * Write an include or a skip as OpenRegister's decision on one detection.
	 *
	 * The decision is written explicitly, so an include on a detection that was
	 * never skipped still leaves `undecided`: OpenRegister's gate counts it decided.
	 *
	 * @param object                  $relation The OpenRegister entity relation.
	 * @param bool                    $skip     True for a skip (`release`), false for an include (`redact`).
	 * @param array<int, string>|null $bases    The grounds to store with it, null to leave them.
	 * @param object|null             $actor    The person deciding.
	 *
	 * @return object The relation as OpenRegister stored it.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function decide(object $relation, bool $skip, ?array $bases = null, ?object $actor = null): object {
		$fields = [
			'skipAnonymization' => $skip,
			'decision' => self::decisionOf(skip: $skip),
		];
		if ($bases !== null) {
			$fields['bases'] = $bases;
		}

		return $this->locator->get(className: self::RELATION_MAPPER)->updateDecisionMetadata($relation, $fields, $actor);

	}//end decide()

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

	/**
	 * Ask OpenRegister's review gate directly, for a write path that does not pass it.
	 *
	 * OpenRegister's EML API writes no copy through `FileService::anonymizeDocument()`,
	 * so the EML path asks the same gate before it, and meets the same refusal.
	 *
	 * @param OpenRegisterServiceLocator $locator  Resolver for OpenRegister services.
	 * @param int                        $fileId   The document about to be written.
	 * @param bool|null                  $fourEyes True to require four eyes on this run.
	 *
	 * @return void
	 *
	 * @throws RedactionNotReviewedException When OpenRegister refuses.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function assertEngineReview(OpenRegisterServiceLocator $locator, int $fileId, ?bool $fourEyes = null): void {
		try {
			$locator->get(className: self::ENGINE_GATE)->assertMayAnonymise(fileId: $fileId, fourEyes: $fourEyes);
		} catch (Throwable $e) {
			$refusal = self::refusalOf(error: $e, fileId: $fileId);
			if ($refusal !== null) {
				throw $refusal;
			}

			throw $e;
		}

	}//end assertEngineReview()

	/**
	 * OpenRegister's review refusal as filinq's, so every path answers it the same way.
	 *
	 * @param Throwable $error  What OpenRegister threw.
	 * @param int       $fileId The document it refused.
	 *
	 * @return RedactionNotReviewedException|null The refusal, or null when it is another error.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function refusalOf(Throwable $error, int $fileId): ?RedactionNotReviewedException {
		if ($error instanceof RedactionNotReviewedException) {
			return $error;
		}

		if (is_a($error, self::ENGINE_REFUSAL) === false || method_exists($error, 'toRefusal') === false) {
			$previous = $error->getPrevious();
			if ($previous === null) {
				return null;
			}

			return self::refusalOf(error: $previous, fileId: $fileId);
		}

		$refusal = $error->toRefusal();

		return new RedactionNotReviewedException(
			reason: (string)($refusal['reason'] ?? 'review-required'),
			message: (string)($refusal['message'] ?? $error->getMessage()),
			document: (string)$fileId,
			instruction: (string)($refusal['message'] ?? $error->getMessage())
		);

	}//end refusalOf()
}//end class
