<?php

/**
 * Policy Rule Shape: a rule payload's grondslagen and the schema check on a found rule.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use InvalidArgumentException;

/**
 * Normalises a rule's `bases` and checks a found rule's schema (used by PolicyCrudService,
 * whose `$container` property resolves OpenRegister's SchemaMapper).
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 */
trait PolicyRuleShape
{

	/**
	 * A rule payload with its `bases` as a list of grondslag slugs: trimmed,
	 * without blanks or repeats. A payload without `bases` is left as it is.
	 *
	 * @param array<string, mixed> $data The rule payload.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @throws InvalidArgumentException When `bases` is not a list of strings.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.2
	 */
	public static function withBases(array $data): array {
		if (array_key_exists('bases', $data) === false) {
			return $data;
		}

		$bases = $data['bases'];
		if ($bases === null) {
			$bases = [];
		}

		if (is_array($bases) === false || array_is_list($bases) === false) {
			throw new InvalidArgumentException('bases must be a list of grondslag slugs');
		}

		$slugs = [];
		foreach ($bases as $base) {
			if (is_string($base) === false) {
				throw new InvalidArgumentException('bases must be a list of grondslag slugs');
			}

			$slug = trim($base);
			if ($slug !== '' && in_array($slug, $slugs, true) === false) {
				$slugs[] = $slug;
			}
		}

		$data['bases'] = $slugs;
		return $data;
	}//end withBases()

	/**
	 * Whether a found object belongs to the schema it was looked up under.
	 *
	 * OpenRegister finds an object by UUID in any schema, so without this
	 * check GET /api/policy/prohibitions/{id} answered a standing consent's
	 * id with that consent, and the consent page then showed a standing
	 * consent as a locked prohibition.
	 *
	 * @param mixed  $object The found object.
	 * @param string $schema The schema slug it must belong to.
	 *
	 * @return bool False only when both schemas are known and differ.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function isOfSchema(mixed $object, string $schema): bool {
		if (is_object($object) === false || method_exists($object, 'getSchema') === false) {
			return true;
		}

		$found = (string) $object->getSchema();
		if ($found === '' || $found === $schema) {
			return true;
		}

		if ($this->container === null) {
			return true;
		}

		try {
			$wanted = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->find(id: $schema);
		} catch (\Throwable) {
			return true;
		}

		return in_array($found, [(string) $wanted->getId(), (string) $wanted->getUuid(), (string) $wanted->getSlug()], true);
	}//end isOfSchema()
}//end trait
