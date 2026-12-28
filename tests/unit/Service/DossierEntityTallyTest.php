<?php

/**
 * Unit tests for DossierEntityTally.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude Running totals of LegalBasesSummaryService's dossier summary.
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DossierEntityTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The same entity across files is summed into one row.
 */
#[CoversClass(DossierEntityTally::class)]
class DossierEntityTallyTest extends TestCase {

	/**
	 * Counts are summed, filenames and labels unioned, bases counted distinctly;
	 * a non-array baseLabels value is ignored.
	 *
	 * @return void
	 */
	public function testOccurrencesAreSummedAcrossFiles(): void {
		$tally = new DossierEntityTally();
		$tally->add(
			entity: ['entityType' => 'PERSON', 'entityId' => 7, 'placeholder' => '[P1]', 'count' => 2, 'bases' => ['5.1.2e'], 'baseLabels' => ['Privacy']],
			filename: 'a.pdf'
		);
		$tally->add(
			entity: ['entityType' => 'PERSON', 'entityId' => 7, 'count' => 3, 'bases' => ['5.1.2e', '5.1.1c'], 'baseLabels' => 'not-a-list'],
			filename: 'b.pdf'
		);
		$tally->add(entity: ['entityType' => 'PERSON', 'entityId' => 7, 'count' => 1], filename: '');

		$rows = $tally->grouped();
		$this->assertSame(['PERSON:7'], array_keys($rows));
		$this->assertSame(6, $rows['PERSON:7']['count']);
		$this->assertSame(['a.pdf' => true, 'b.pdf' => true], $rows['PERSON:7']['filenames']);
		$this->assertSame(['Privacy' => true], $rows['PERSON:7']['baseLabels']);
		$this->assertSame(6, $tally->occurrences());
		$this->assertSame(2, $tally->distinctBases());

	}//end testOccurrencesAreSummedAcrossFiles()
}//end class
