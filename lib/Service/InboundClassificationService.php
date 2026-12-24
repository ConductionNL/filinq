<?php

/**
 * Inbound classification: a suggested type, correspondent and dossier
 *
 * Runs where enrichment runs. For a document object that names a file and
 * has text, it asks DocumentTypeClassifier for an intake type, ranks the
 * entities OpenRegister already detected for a correspondent, looks for a
 * single dossier that matches exactly, and stores the lot as one
 * classificationResult in status `suggested`. It never writes onto the
 * document itself: the canonical type, correspondent and filing happen only
 * when a person confirms (ClassificationController).
 *
 * One active record per file: a document that already has a suggestion,
 * a confirmation or a rejection is left alone, except that a suggestion
 * still waiting for entity detection (correspondentPending) is superseded
 * once the entities are there.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\InboundClassificationServiceInterface;
use OCA\Filinq\Service\Classification\ClassificationResultRepository;
use OCA\Filinq\Service\Classification\ClassificationSources;
use OCA\Filinq\Service\Classification\CorrespondentRanker;
use OCA\Filinq\Service\Classification\DossierMatcher;
use OCA\Filinq\Service\Support\ClassificationMatchers;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates one classification suggestion per inbound file.
 *
 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-2
 */
class InboundClassificationService implements InboundClassificationServiceInterface {

	/**
	 * Picks a correspondent from detected entities.
	 *
	 * @var CorrespondentRanker
	 */
	private readonly CorrespondentRanker $ranker;

	/**
	 * Exact or prefix dossier match.
	 *
	 * @var DossierMatcher
	 */
	private readonly DossierMatcher $matcher;

	/**
	 * Constructor.
	 *
	 * @param DocumentTypeClassifier         $classifier The intake-type vocabularies.
	 * @param ClassificationMatchers $matchers The correspondent ranker and the dossier matcher.
	 * @param ClassificationResultRepository $results    The classificationResult records.
	 * @param ClassificationSources          $sources    Detected entities and dossiers.
	 * @param IAppConfig                     $appConfig  Holds the toggle.
	 * @param LoggerInterface                $logger     Logs a skipped document.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentTypeClassifier $classifier,
		ClassificationMatchers $matchers,
		private readonly ClassificationResultRepository $results,
		private readonly ClassificationSources $sources,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
		$this->ranker = $matchers->ranker;
		$this->matcher = $matchers->matcher;

	}//end __construct()

	/**
	 * Whether the admin toggle is on.
	 *
	 * @return bool True unless the setting is "0".
	 *
	 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-5
	 */
	public function isEnabled(): bool {
		return $this->appConfig->getValueString('filinq', self::TOGGLE, '1') !== '0';

	}//end isEnabled()

	/**
	 * Suggest a type, correspondent and dossier for one document object.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 * @param array<string, string> $objectRef  The object: id, register, schema.
	 *
	 * @return array{outcome: string, reason?: string, record?: array<string, mixed>}
	 *     `suggested` with the record, or `skipped` with the reason.
	 *
	 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-2
	 */
	public function classify(array $objectData, array $objectRef): array {
		$reason = $this->skipReason(objectData: $objectData);
		if ($reason !== null) {
			return ['outcome' => 'skipped', 'reason' => $reason];
		}

		$fileId = $this->fileIdOf(objectData: $objectData);
		$active = $this->results->activeFor(fileId: $fileId);
		$entities = $this->sources->entitiesFor(fileId: $fileId);
		if ($active !== null && $this->supersedes(active: $active, entities: $entities) === false) {
			return ['outcome' => 'skipped', 'reason' => 'already_classified'];
		}

		$text = $this->textOf(objectData: $objectData);
		if ($text === '') {
			$this->logger->info('[Classification] skipped a document without text', ['fileId' => $fileId, 'objectId' => ($objectRef['id'] ?? '')]);
			return ['outcome' => 'skipped', 'reason' => 'no_text'];
		}

		$record = $this->suggestion(objectData: $objectData, objectRef: $objectRef, entities: $entities);
		if ($active !== null) {
			$this->results->save(record: ['status' => 'superseded'] + $active, uuid: (string) $active['uuid']);
		}

		return ['outcome' => 'suggested', 'record' => $this->results->save(record: $record)];

	}//end classify()

	/**
	 * Why the object is not classified at all, before any lookup.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 *
	 * @return string|null `disabled`, `not_inbound` or `no_file`; null when it may be classified.
	 */
	private function skipReason(array $objectData): ?string {
		if ($this->isEnabled() === false) {
			return 'disabled';
		}

		// The enrichment path sees every object; only an intake document is inbound.
		if ($this->isInbound(objectData: $objectData) === false) {
			return 'not_inbound';
		}

		if ($this->fileIdOf(objectData: $objectData) === 0) {
			return 'no_file';
		}

		return null;

	}//end skipReason()

	/**
	 * Build the suggestion record. Minimal by design: no document text and
	 * no entity other than the one suggested correspondent's name. The file
	 * id and the text are read from the object's fields.
	 *
	 * @param array<string, mixed>                  $objectData The object's fields.
	 * @param array<string, string>                 $objectRef  The object: id, register, schema.
	 * @param array<int, array<string, mixed>>|null $entities   The detected entities, null when not known yet.
	 *
	 * @return array<string, mixed> The record.
	 */
	private function suggestion(array $objectData, array $objectRef, ?array $entities): array {
		$text = $this->textOf(objectData: $objectData);
		$type = $this->classifier->classify(text: $text);
		$correspondent = $this->correspondentOf(entities: $entities);

		$method = 'rules';
		if ($correspondent !== null) {
			$method = 'mixed';
		}

		return [
			'fileId' => $this->fileIdOf(objectData: $objectData),
			'fileName' => (string) ($objectData['fileName'] ?? ($objectData['name'] ?? '')),
			'objectId' => (string) ($objectRef['id'] ?? ''),
			'objectRegister' => (string) ($objectRef['register'] ?? ''),
			'objectSchema' => (string) ($objectRef['schema'] ?? ''),
			'suggestedDocumentType' => $type['type'],
			'documentTypeConfidence' => $type['confidence'],
			'method' => $method,
			'suggestedCorrespondent' => $correspondent,
			'correspondentPending' => $entities === null,
			'suggestedDossier' => $this->dossierFor(correspondent: $correspondent, referenceText: $this->referenceText(objectData: $objectData, text: $text)),
			'status' => 'suggested',
		];

	}//end suggestion()

	/**
	 * The correspondent ranked from the detected entities, null while detection is pending.
	 *
	 * @param array<int, array<string, mixed>>|null $entities The detected entities, null while pending.
	 *
	 * @return array<string, mixed>|null The top correspondent.
	 */
	private function correspondentOf(?array $entities): ?array {
		if ($entities === null) {
			return null;
		}

		return $this->ranker->rank(rows: $entities);

	}//end correspondentOf()

	/**
	 * The dossier a document is suggested into.
	 *
	 * @param array<string, mixed>|null $correspondent The ranked correspondent, if any.
	 * @param string                    $referenceText The text a dossier reference is matched in.
	 *
	 * @return mixed The matcher's suggestion.
	 */
	private function dossierFor(?array $correspondent, string $referenceText): mixed {
		return $this->matcher->match(
			dossiers: $this->sources->dossiers(),
			correspondent: $correspondent['name'] ?? null,
			text: $referenceText
		);

	}//end dossierFor()

	/**
	 * Whether a new suggestion replaces the active record: only a suggestion
	 * still waiting for entity detection, once the entities are there.
	 *
	 * @param array<string, mixed>                  $active   The active record.
	 * @param array<int, array<string, mixed>>|null $entities The detected entities now.
	 *
	 * @return bool True to supersede.
	 */
	private function supersedes(array $active, ?array $entities): bool {
		return ($active['status'] ?? '') === 'suggested'
			&& ($active['correspondentPending'] ?? false) === true
			&& $entities !== null;

	}//end supersedes()

	/**
	 * The text a case reference is looked for in: the subject first, then the
	 * document text. An email names its case in the subject far more often
	 * than in the body, and the body is what the type is read from.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 * @param string               $text       The document text.
	 *
	 * @return string The subject and the text.
	 */
	private function referenceText(array $objectData, string $text): string {
		$subject = ($objectData['subject'] ?? '');
		if (is_string($subject) === false || trim($subject) === '' || str_contains($text, $subject) === true) {
			return $text;
		}

		return trim($subject) . "\n" . $text;

	}//end referenceText()

	/**
	 * Whether the object is an inbound document: an intakeDocument, which
	 * alone carries the channel it arrived through. A conformance report or
	 * an archive job also has a file and a subject, and is not classified.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 *
	 * @return bool True for an intake document.
	 */
	private function isInbound(array $objectData): bool {
		$channel = ($objectData['channel'] ?? null);

		return is_string($channel) === true && $channel !== '';

	}//end isInbound()

	/**
	 * The file id an object names: `file` on an intake document, `fileId` elsewhere.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 *
	 * @return int The file id, 0 when there is none.
	 */
	private function fileIdOf(array $objectData): int {
		$value = ($objectData['file'] ?? ($objectData['fileId'] ?? 0));
		if (is_int($value) === true || (is_string($value) === true && ctype_digit($value) === true)) {
			return (int) $value;
		}

		return 0;

	}//end fileIdOf()

	/**
	 * The text to classify: the OCR text of an intake document, else the
	 * enrichment text fields (content, text, description), else the subject.
	 *
	 * @param array<string, mixed> $objectData The object's fields.
	 *
	 * @return string The text, '' when there is none.
	 */
	private function textOf(array $objectData): string {
		foreach (['contentText', 'content', 'text', 'description', 'subject'] as $field) {
			$raw = ($objectData[$field] ?? null);
			if (is_scalar($raw) === true && trim((string) $raw) !== '') {
				return trim((string) $raw);
			}
		}

		return '';

	}//end textOf()
}//end class
