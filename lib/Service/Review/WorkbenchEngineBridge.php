<?php

/**
 * The review workbench writes to the engine; the engine enforces.
 *
 * 🔴 ONE GATE, IN OPENREGISTER. Decision D2 moved "nothing is written until a
 * person has checked it" into OpenRegister's anonymise call, so every path that
 * writes a redacted copy meets it: filinq, another app, a batch. filinq used to
 * keep a gate of its own beside it, and two gates that can disagree are worse
 * than one. So the workbench no longer decides whether a copy may be written:
 * it writes what the reviewer did (each include or skip as OpenRegister's
 * `decision`, "mark as reviewed" as OpenRegister's review mark), and the
 * engine's refusal comes back through here with its own message.
 *
 * The workbench keeps its own record of who checked what (the
 * `redactionReviewMark` object, its run named by the engine's fingerprint), for
 * the status column and publication readiness; it is a record, not a gate.
 *
 * 🔴 MARKING REVIEWED CONFIRMS EVERY DETECTION. The workbench only PATCHes a
 * relation whose decision the reviewer changed, so a detection that was left
 * included keeps OpenRegister's `undecided` and the engine would refuse it. A
 * reviewer who marks the document as reviewed has looked at all of them, so
 * the mark writes the state they confirmed: included is `redact`, skipped is
 * `release`. A decision already taken is left as it is.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use DateTime;
use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Kernel\Contracts\WorkbenchEngineBridgeInterface;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\RedactionReviewMarkRepository;
use OCP\IL10N;
use ReflectionClass;
use RuntimeException;
use Throwable;

/**
 * Writes the workbench's decisions and review marks into OpenRegister.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class WorkbenchEngineBridge implements WorkbenchEngineBridgeInterface {

	/**
	 * OpenRegister's relation mapper.
	 *
	 * @var string
	 */
	public const RELATION_MAPPER = 'OCA\OpenRegister\Db\EntityRelationMapper';

	/**
	 * OpenRegister's review mark entity.
	 *
	 * @var string
	 */
	public const MARK_ENTITY = 'OCA\OpenRegister\Db\RedactionReviewMark';

	/**
	 * OpenRegister's review mark mapper.
	 *
	 * @var string
	 */
	public const MARK_MAPPER = 'OCA\OpenRegister\Db\RedactionReviewMarkMapper';

	/**
	 * OpenRegister's fingerprint of a detection run.
	 *
	 * @var string
	 */
	public const RUN_FINGERPRINT = 'OCA\OpenRegister\Service\Anonymisation\RedactionRunFingerprint';

	/**
	 * OpenRegister's refusal when its review gate stops an anonymise call.
	 *
	 * @var string
	 */
	public const ENGINE_REFUSAL = 'OCA\OpenRegister\Exception\ReviewRequiredException';

	/**
	 * OpenRegister's request object for one anonymise call.
	 *
	 * @var string
	 */
	public const DOCUMENT_ANONYMIZATION = 'OCA\OpenRegister\Service\File\DocumentAnonymization';

	/**
	 * The OpenRegister release that carries the review gate with four eyes.
	 *
	 * @var string
	 */
	public const REQUIRED_RELEASE = 'OpenRegister 2.2.0';

	/**
	 * The decision an included detection gets.
	 *
	 * @var string
	 */
	public const DECISION_REDACT = 'redact';

	/**
	 * The decision a skipped detection gets.
	 *
	 * @var string
	 */
	public const DECISION_RELEASE = 'release';

	/**
	 * A detection nobody has decided.
	 *
	 * @var string
	 */
	public const DECISION_UNDECIDED = 'undecided';

	/**
	 * The engine's reasons, in filinq's words for the screen.
	 *
	 * @var array<string, string>
	 */
	private const INSTRUCTIONS = [
		'undecided-entities' => 'Decide every detected item first',
		'no-mark' => 'Check the detected data first',
		'stale-mark' => 'The detected data changed after the check. Check them again before anonymising.',
		'four-eyes-same-person' => 'A colleague must anonymise this document',
		'four-eyes-anonymiser-unknown' => 'Sign in to anonymise this document',
	];

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterServiceLocator    $locator OpenRegister's services.
	 * @param RedactionReviewMarkRepository $records The workbench's own record of who checked what.
	 * @param IL10N|null                    $l10n    The acting user's language, when there is one.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OpenRegisterServiceLocator $locator,
		private readonly RedactionReviewMarkRepository $records,
		private readonly ?IL10N $l10n = null,
	) {

	}//end __construct()

	/**
	 * The decision fields of one include or skip.
	 *
	 * `skipAnonymization` stays for OpenRegisters that read the flag; the
	 * `decision` is what the engine's gate counts.
	 *
	 * @param bool                   $skip  True when the reviewer skips the detection.
	 * @param array<int, mixed>|null $bases The grounds, when given.
	 *
	 * @return array<string, mixed> The fields for OpenRegister's relation mapper.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public static function decisionFields(bool $skip, ?array $bases = null): array {
		$fields = [
			'skipAnonymization' => $skip,
			'decision' => self::decisionOf(skip: $skip),
		];
		if ($bases !== null) {
			$fields['bases'] = $bases;
		}

		return $fields;

	}//end decisionFields()

	/**
	 * Mark a document as reviewed in OpenRegister, confirming every detection.
	 *
	 * @param int    $fileId The document.
	 * @param mixed  $user   The reviewer (an IUser).
	 * @param string $note   What the reviewer wanted recorded.
	 *
	 * @return array{checkedBy: string, checkedAt: string, entityCount: int} The mark.
	 *
	 * @throws RuntimeException When the installed OpenRegister has no review mark.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function markReviewed(int $fileId, mixed $user, string $note = ''): array {
		$this->assertEngineHasReviewMarks();

		$relations = $this->locator->get(className: self::RELATION_MAPPER);
		foreach ($relations->findByFileId($fileId) as $relation) {
			$this->confirm(mapper: $relations, relation: $relation, user: $user);
		}

		$detections = $relations->findDetectionsForReview($fileId);
		$fingerprint = [self::RUN_FINGERPRINT, 'of'];
		$class = self::MARK_ENTITY;

		$runId = (string)$fingerprint(detections: $detections);

		$mark = new $class();
		$mark->setFileId($fileId);
		$mark->setRunFingerprint($runId);
		$mark->setCheckedBy((string)$user->getUID());
		$mark->setCheckedAt(new DateTime());
		$this->locator->get(className: self::MARK_MAPPER)->insert($mark);

		$record = [
			'document' => (string)$fileId,
			'detectionRun' => $runId,
			'checkedBy' => (string)$user->getUID(),
			'checkedAt' => gmdate(format: 'c'),
			'entityCount' => count($detections),
		];
		if (trim($note) !== '') {
			$record['note'] = trim($note);
		}

		$this->records->save(mark: $record);

		return [
			'checkedBy' => $record['checkedBy'],
			'checkedAt' => $record['checkedAt'],
			'entityCount' => $record['entityCount'],
		];

	}//end markReviewed()

	/**
	 * The latest record of each document, keyed by file id, for a status column.
	 *
	 * @param array<int, int> $fileIds The documents.
	 *
	 * @return array<int, array{checkedBy: string, checkedAt: string, entityCount: int}> The records found.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function marksFor(array $fileIds): array {
		$marks = [];
		foreach ($fileIds as $fileId) {
			$mark = $this->records->findFor(document: (string)$fileId);
			if ($mark === null) {
				continue;
			}

			$marks[$fileId] = [
				'checkedBy' => (string)($mark['checkedBy'] ?? ''),
				'checkedAt' => (string)($mark['checkedAt'] ?? ''),
				'entityCount' => (int)($mark['entityCount'] ?? 0),
			];
		}

		return $marks;

	}//end marksFor()

	/**
	 * The second argument of OpenRegister's anonymise call.
	 *
	 * A run that needs four eyes asks the engine for it on this run; the
	 * engine then refuses when the checker is the one anonymising. An
	 * OpenRegister that cannot be asked writes nothing for such a run rather
	 * than writing without the rule.
	 *
	 * @param array<int, mixed> $entities          The entities to replace.
	 * @param string            $scope             The placeholder scope.
	 * @param string|null       $fileKey           The dossier key.
	 * @param bool|null         $preserveStructure Keep the tag structure.
	 * @param bool              $fourEyes          Whether this run needs four eyes.
	 *
	 * @return mixed A DocumentAnonymization, or the entity list for a run without four eyes.
	 *
	 * @throws RedactionNotReviewedException When four eyes are needed and the engine cannot be asked.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The run either needs four eyes or does not.
	 */
	public function anonymization(
		array $entities,
		string $scope,
		?string $fileKey,
		?bool $preserveStructure,
		bool $fourEyes,
	): mixed {
		if ($fourEyes === false) {
			return $entities;
		}

		if ($this->engineTakesFourEyes() === false) {
			throw new RedactionNotReviewedException(
				reason: 'four-eyes-unsupported',
				message: $this->say(
					message: 'Four eyes are required for this document, and the installed OpenRegister cannot enforce '
						.'them. Update to %s or later.',
					parameters: [self::REQUIRED_RELEASE]
				),
				instruction: $this->say(message: 'Update OpenRegister to anonymise this document')
			);
		}

		$class = self::DOCUMENT_ANONYMIZATION;

		return new $class(
			entities: $entities,
			scope: $scope,
			fileKey: $fileKey,
			preserveStructure: $preserveStructure,
			fourEyes: true
		);

	}//end anonymization()

	/**
	 * The engine's refusal as filinq's, or null when the error is something else.
	 *
	 * The message is the engine's own, so the operator reads one account of why
	 * whichever path refused.
	 *
	 * @param Throwable $error  What the anonymise call threw.
	 * @param int       $fileId The document.
	 *
	 * @return RedactionNotReviewedException|null The refusal, or null.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function refusalOf(Throwable $error, int $fileId): ?RedactionNotReviewedException {
		if (is_a($error, self::ENGINE_REFUSAL) === false) {
			return null;
		}

		$reason = '';
		if (property_exists($error, 'reason') === true) {
			$reason = (string)$error->reason;
		}

		return new RedactionNotReviewedException(
			reason: $reason,
			message: $error->getMessage(),
			document: (string)$fileId,
			instruction: $this->say(message: (self::INSTRUCTIONS[$reason] ?? 'Check the detected data first'))
		);

	}//end refusalOf()

	/**
	 * Write the reviewer's confirmed state on a detection nobody decided yet.
	 *
	 * @param mixed $mapper   OpenRegister's relation mapper.
	 * @param mixed $relation The relation.
	 * @param mixed $user     The reviewer.
	 *
	 * @return void
	 */
	private function confirm(mixed $mapper, mixed $relation, mixed $user): void {
		$decision = self::DECISION_UNDECIDED;
		if (method_exists($relation, 'getRedactionDecision') === true) {
			$decision = (string)$relation->getRedactionDecision();
		}

		if ($decision !== self::DECISION_UNDECIDED) {
			return;
		}

		$skip = ($relation->getSkipAnonymization() === true);
		$mapper->updateDecisionMetadata($relation, ['decision' => self::decisionOf(skip: $skip)], $user);

	}//end confirm()

	/**
	 * Stop when the installed OpenRegister keeps no review marks.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the release that is needed.
	 */
	private function assertEngineHasReviewMarks(): void {
		if (class_exists(self::MARK_ENTITY) === true && class_exists(self::RUN_FINGERPRINT) === true) {
			return;
		}

		throw new RuntimeException(
			$this->say(
				message: 'The installed OpenRegister keeps no review marks. Update to %s or later to mark documents as reviewed.',
				parameters: [self::REQUIRED_RELEASE]
			)
		);

	}//end assertEngineHasReviewMarks()

	/**
	 * Whether OpenRegister's anonymise call can be asked for four eyes.
	 *
	 * @return bool True when its request object takes `fourEyes`.
	 */
	private function engineTakesFourEyes(): bool {
		if (class_exists(self::DOCUMENT_ANONYMIZATION) === false) {
			return false;
		}

		$constructor = (new ReflectionClass(self::DOCUMENT_ANONYMIZATION))->getConstructor();
		if ($constructor === null) {
			return false;
		}

		foreach ($constructor->getParameters() as $parameter) {
			if ($parameter->getName() === 'fourEyes') {
				return true;
			}
		}

		return false;

	}//end engineTakesFourEyes()

	/**
	 * The engine's word for an include or a skip.
	 *
	 * @param bool $skip True for a skip.
	 *
	 * @return string `release` or `redact`.
	 */
	private static function decisionOf(bool $skip): string {
		if ($skip === true) {
			return self::DECISION_RELEASE;
		}

		return self::DECISION_REDACT;

	}//end decisionOf()

	/**
	 * One message in the reader's language, or in English when there is none.
	 *
	 * @param string       $message    The English source string.
	 * @param list<string> $parameters The values for its `%s` placeholders, in order.
	 *
	 * @return string The message.
	 */
	private function say(string $message, array $parameters = []): string {
		if ($this->l10n === null) {
			return vsprintf($message, $parameters);
		}

		return $this->l10n->t($message, $parameters);

	}//end say()
}//end class
