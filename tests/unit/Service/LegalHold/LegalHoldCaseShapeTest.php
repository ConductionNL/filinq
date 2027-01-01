<?php

/**
 * Unit tests for LegalHoldCaseShape: which cases cover a reference, and how references are read.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\LegalHold
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\LegalHold;

use OCA\Filinq\Exception\LegalHoldRefusedException;
use OCA\Filinq\Service\LegalHold\LegalHoldCaseShape;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The shape of a legal hold case.
 */
#[CoversClass(LegalHoldCaseShape::class)]
#[UsesClass(LegalHoldRefusedException::class)]
class LegalHoldCaseShapeTest extends TestCase {

	/**
	 * Only other, active cases whose scope names the reference cover it.
	 *
	 * @return void
	 */
	public function testOnlyOtherActiveCasesInScopeCover(): void {
		$cases = [
			['uuid' => 'self', 'status' => 'active', 'scopeDocuments' => ['doc-1']],
			['uuid' => 'released', 'status' => 'released', 'scopeDocuments' => ['doc-1']],
			['uuid' => 'elsewhere', 'status' => 'active', 'scopeDocuments' => ['doc-2']],
			['uuid' => 'dossier', 'status' => 'active', 'scopeDossiers' => ['doc-1']],
		];

		$covering = (new LegalHoldCaseShape())->covering(ref: 'doc-1', exceptUuid: 'self', activeCases: $cases);

		$this->assertSame(['dossier'], array_column($covering, 'uuid'));
	}//end testOnlyOtherActiveCasesInScopeCover()

	/**
	 * References are trimmed, deduplicated and kept to scalars of at most 64 characters.
	 *
	 * @return void
	 */
	public function testReferencesAreCleaned(): void {
		$shape = new LegalHoldCaseShape();

		$this->assertSame(['doc-1'], $shape->refs(value: 'doc-1'));
		$this->assertSame(
			['doc-1', 'doc-2', 'dossier-3'],
			$shape->refs(value: " doc-1\r\ndoc-2,\n\ndoc-1; dossier-3 ")
		);
		$this->assertSame([], $shape->refs(value: "  \n "));
		$this->assertSame([], $shape->refs(value: 7));
		$this->assertSame(
			['doc-1', '42'],
			$shape->refs(value: [' doc-1 ', ['nested'], 'doc-1', '', 42, str_repeat('x', 65), null])
		);
	}//end testReferencesAreCleaned()

	/**
	 * A required field is trimmed and capped; an empty one is refused.
	 *
	 * @return void
	 */
	public function testARequiredFieldIsTrimmedCappedOrRefused(): void {
		$shape = new LegalHoldCaseShape();

		$this->assertSame('Zaak', $shape->required(input: ['title' => '  Zaak 12  '], field: 'title', max: 4));

		$this->expectException(LegalHoldRefusedException::class);
		$this->expectExceptionMessage('A hold needs a title.');
		$shape->required(input: ['title' => '  '], field: 'title', max: 4);
	}//end testARequiredFieldIsTrimmedCappedOrRefused()
}//end class
