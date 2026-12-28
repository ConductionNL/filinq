<?php

/**
 * Unit tests for RedactionMatchSet: hunks that match no entity.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Comparison
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Comparison;

use OCA\Filinq\Service\Comparison\RedactionMatchSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A hunk naming no entity stays unannotated and leaves the entity unmatched.
 */
#[CoversClass(RedactionMatchSet::class)]
class RedactionMatchSetTest extends TestCase {

	/**
	 * A match set with one entity: replacement [PERSOON-1], value Jan.
	 *
	 * @return RedactionMatchSet
	 */
	private function set(): RedactionMatchSet {
		return new RedactionMatchSet(
			anonymiseSet: [7 => ['replacement' => '[PERSOON-1]', 'matched' => false]],
			entityMeta: [7 => ['entityType' => 'PERSON', 'entityName' => 'Jan', 'value' => 'Jan']]
		);
	}

	/**
	 * Changed hunks that carry neither the key nor the value are returned as-is.
	 *
	 * @return void
	 */
	public function testHunksWithoutKeyOrValueStayUnannotated(): void {
		$set = $this->set();
		$hunks = [
			['type' => 'insert', 'rightText' => 'iets anders', 'leftText' => ''],
			['type' => 'delete', 'rightText' => '', 'leftText' => 'Piet'],
			['type' => 'replace', 'rightText' => 'Klaas', 'leftText' => 'Piet'],
		];

		$this->assertSame($hunks, $set->annotateHunks(hunks: $hunks));
		$this->assertSame([['entityId' => 7, 'entityName' => 'Jan']], $set->unmatchedEntities());
	}

	/**
	 * A removed span carrying the value matches by value.
	 *
	 * @return void
	 */
	public function testRemovedValueMatchesByValue(): void {
		$set = $this->set();
		$out = $set->annotateHunks(hunks: [['type' => 'delete', 'rightText' => 'X', 'leftText' => 'meneer Jan']]);

		$this->assertSame(['entityId' => 7, 'entityType' => 'PERSON', 'matchedBy' => 'value'], $out[0]['redaction']);
		$this->assertSame([], $set->unmatchedEntities());
	}
}
