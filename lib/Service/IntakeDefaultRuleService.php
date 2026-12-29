<?php

/**
 * Intake Default Rule Service
 *
 * Stamps an arriving document with the metadata somebody declared for its
 * channel or its sender, BEFORE any classifier has looked at it. Nothing
 * arrives unclassified, and every stamped value names the rule that chose it,
 * so a wrong value is traced to a rule rather than argued about.
 *
 * A classifier that disagrees later offers a suggestion beside the stamped
 * value. It never overwrites it: the rule is a decision somebody made, the
 * classification is a guess.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\IntakeDefaultRuleServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the default rule that matches an arrival, and applies it.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 */
class IntakeDefaultRuleService implements IntakeDefaultRuleServiceInterface {

	/**
	 * The schema holding the rules.
	 *
	 * @var string
	 */
	public const SCHEMA = 'intakeDefaultRule';

	/**
	 * A document counts as handled once it is assigned to a record.
	 *
	 * @var string
	 */
	public const HANDLED_ASSIGNED = 'assigned';

	/**
	 * A document counts as handled once an outgoing letter answers it.
	 *
	 * @var string
	 */
	public const HANDLED_ANSWERED = 'answered';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The rule that stamps this arrival, or null when none matches.
	 *
	 * A rule with an empty channel matches every channel and a rule with an
	 * empty sender pattern matches every sender, so "everything from the
	 * scanner" and "everything from this supplier" are both one rule. When
	 * several match, the lowest `order` wins, which is the only reason `order`
	 * exists.
	 *
	 * @param string $channel The channel the document came through.
	 * @param string $sender The sender, as the channel reported it.
	 *
	 * @return array<string, mixed>|null The winning rule, or null.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function match(string $channel, string $sender): ?array {
		$candidates = array_values(
			array_filter(
				$this->rules(),
				fn (array $rule): bool => $this->appliesTo(rule: $rule, arrival: ['channel' => $channel, 'sender' => $sender])
			)
		);

		if ($candidates === []) {
			return null;
		}

		usort(
			$candidates,
			static fn (array $left, array $right): int => ((int)($left['order'] ?? 100) <=> (int)($right['order'] ?? 100))
		);

		return $candidates[0];

	}//end match()

	/**
	 * Whether a rule is active and its channel and sender pattern accept this document.
	 *
	 * @param array<string, mixed>                   $rule    The rule under test.
	 * @param array{channel: string, sender: string} $arrival The channel the document came through and the sender, as the
	 *                                                        channel reported it.
	 *
	 * @return bool True when the rule is a candidate for the document.
	 */
	private function appliesTo(array $rule, array $arrival): bool {
		$ruleChannel = trim((string)($rule['channel'] ?? ''));
		$pattern = trim((string)($rule['senderPattern'] ?? ''));

		return ($rule['active'] ?? true) !== false
			&& ($ruleChannel === '' || $ruleChannel === $arrival['channel'])
			&& ($pattern === '' || stripos($arrival['sender'], $pattern) !== false);
	}//end appliesTo()

	/**
	 * Stamp one arriving document with the rule that matches it.
	 *
	 * A document nothing matches is stamped with nothing and SAYS SO: it
	 * carries an empty `stampedDefaults` and an empty `defaultRule`, rather
	 * than failing or silently looking like a document nobody has looked at.
	 *
	 * @param array<string, mixed> $document The document being created.
	 * @param string $channel The channel it came through.
	 * @param string $sender The sender.
	 *
	 * @return array<string, mixed> The document, with its stamp.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function stamp(array $document, string $channel, string $sender): array {
		$rule = $this->match(channel: $channel, sender: $sender);
		if ($rule === null) {
			$document['stampedDefaults'] = [];
			$document['defaultRule'] = '';

			return $document;
		}

		$stamps = [];
		if (isset($rule['stamps']) === true && is_array($rule['stamps']) === true) {
			$stamps = $rule['stamps'];
		}

		$document['stampedDefaults'] = $stamps;
		$document['defaultRule'] = (string)($rule['uuid'] ?? '');

		return $document;

	}//end stamp()

	/**
	 * When a document counts as handled, per rule uuid.
	 *
	 * `assigned` unless a rule says `answered`; an unreadable rule set answers
	 * no rules, so every document falls back to `assigned`.
	 *
	 * @return array<string, string> Rule uuid => `assigned` or `answered`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-the-worklist-shows-what-is-overdue-req-iws-002
	 */
	public function handledWhenByRule(): array {
		$handledWhen = [];
		foreach ($this->rules() as $rule) {
			$uuid = (string)($rule['uuid'] ?? '');
			if ($uuid === '') {
				continue;
			}

			$handledWhen[$uuid] = self::HANDLED_ASSIGNED;
			if (($rule['handledWhen'] ?? null) === self::HANDLED_ANSWERED) {
				$handledWhen[$uuid] = self::HANDLED_ANSWERED;
			}
		}

		return $handledWhen;

	}//end handledWhenByRule()

	/**
	 * One rule by its uuid, as match() reads the rule set.
	 *
	 * The registry lookup reads the rule an intake document was stamped with,
	 * so the purpose it declares for a BRP lookup is the one the organisation
	 * wrote down for that channel and sender.
	 *
	 * @param string $uuid The rule's uuid, as `defaultRule` names it on a document.
	 *
	 * @return array<string, mixed>|null The rule, or null when none has that uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-the-brp-is-asked-only-under-a-declared-purpose-req-ibr-002
	 */
	public function findRule(string $uuid): ?array {
		$uuid = trim($uuid);
		if ($uuid === '') {
			return null;
		}

		foreach ($this->rules() as $rule) {
			if (($rule['uuid'] ?? '') === $uuid) {
				return $rule;
			}
		}

		return null;

	}//end findRule()

	/**
	 * Every rule in the register.
	 *
	 * @return array<int, array<string, mixed>> The rules, or an empty list when the register cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	private function rules(): array {
		$results = $this->readRuleRows();
		if (is_array($results) === false) {
			return [];
		}

		$rules = [];
		foreach ($results as $result) {
			$rule = $this->ruleOf(result: $result);
			if ($rule !== null) {
				$rules[] = $rule;
			}
		}

		return $rules;

	}//end rules()

	/**
	 * The raw search rows of the rule register; null when the register cannot be read.
	 *
	 * @return mixed The search rows, or null.
	 */
	private function readRuleRows(): mixed {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// match() never matched and every inbound document arrived
			// unstamped, indistinguishable from an instance with no rules.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: []
			);
		} catch (Throwable $e) {
			// An unreadable rule set stamps NOTHING rather than failing the
			// arrival: a document that never reached the inbox is worse than a
			// document that reached it unstamped, and the empty stamp says
			// which happened.
			$this->logger->warning(
				message: '[IntakeDefaultRuleService] could not read the default rules, stamping nothing',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);

			return null;
		}

		return $results;

	}//end readRuleRows()

	/**
	 * One rule's fields from a search row, with its uuid; null when the row is no object.
	 *
	 * @param mixed $result A search row: an entity or an array, the fields bare or under `object`.
	 *
	 * @return array<string, mixed>|null The rule's fields.
	 */
	private function ruleOf(mixed $result): ?array {
		$data = $result;
		if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
			$data = $result->jsonSerialize();
		}

		if (is_array($data) === false) {
			return null;
		}

		$fields = $this->fieldsOf(data: $data);
		$fields['uuid'] = (string)($fields['uuid'] ?? ($data['uuid'] ?? ($data['@self']['id'] ?? ($data['id'] ?? ''))));

		return $fields;

	}//end ruleOf()

	/**
	 * A row's own fields: those under `object` when the row wraps them, else the row.
	 *
	 * @param array<string, mixed> $data The row.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function fieldsOf(array $data): array {
		if (isset($data['object']) === true && is_array($data['object']) === true) {
			return $data['object'];
		}

		return $data;

	}//end fieldsOf()
}//end class
