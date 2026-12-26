<?php

/**
 * Unit tests for ObjectionTermCalculator
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ObjectionTermCalculator;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ObjectionTermCalculator
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\ObjectionTermCalculator
 */
class ObjectionTermCalculatorTest extends TestCase {

	/**
	 * Build a calculator whose app config holds the given term in weeks.
	 *
	 * @param int $weeks The configured weeks.
	 *
	 * @return ObjectionTermCalculator The calculator.
	 */
	private function calculator(int $weeks=6): ObjectionTermCalculator {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturn($weeks);

		return new ObjectionTermCalculator($config);

	}//end calculator()

	/**
	 * The term runs six weeks from the day after the decision.
	 *
	 * @return void
	 */
	public function testCalculateAddsTheConfiguredWeeks(): void {
		$term = $this->calculator()->calculate('2026-12-01');

		$this->assertSame(6, $term['termijnWeken']);
		$this->assertSame('02-12-2026', $term['vanaf']);
		$this->assertSame('12-01-2027', $term['uiterlijk']);
		$this->assertSame('2027-01-12', $term['uiterlijkIso']);

	}//end testCalculateAddsTheConfiguredWeeks()

	/**
	 * A deadline on a Saturday or a Sunday moves to the Monday.
	 *
	 * @return void
	 */
	public function testCalculateMovesAWeekendDeadlineToMonday(): void {
		$saturday = $this->calculator()->calculate('2026-12-05');
		$sunday   = $this->calculator()->calculate('2026-12-06');
		$friday   = $this->calculator()->calculate('2026-12-04');

		$this->assertSame('2027-01-18', $saturday['uiterlijkIso']);
		$this->assertSame('2027-01-18', $sunday['uiterlijkIso']);
		$this->assertSame('2027-01-15', $friday['uiterlijkIso']);

	}//end testCalculateMovesAWeekendDeadlineToMonday()

	/**
	 * A configured term replaces the default, and a term below one week does not.
	 *
	 * @return void
	 */
	public function testCalculateUsesConfiguredWeeksAndFallsBackBelowOne(): void {
		$short = $this->calculator(2)->calculate('2026-12-01');
		$zero  = $this->calculator(0)->calculate('2026-12-01');

		$this->assertSame(2, $short['termijnWeken']);
		$this->assertSame('2026-12-15', $short['uiterlijkIso']);
		$this->assertSame(ObjectionTermCalculator::DEFAULT_WEEKS, $zero['termijnWeken']);
		$this->assertSame('2027-01-12', $zero['uiterlijkIso']);

	}//end testCalculateUsesConfiguredWeeksAndFallsBackBelowOne()

	/**
	 * An empty or unreadable date gives no term.
	 *
	 * @return void
	 */
	public function testCalculateReturnsNullForAnUnusableDate(): void {
		$this->assertNull($this->calculator()->calculate(''));
		$this->assertNull($this->calculator()->calculate('   '));
		$this->assertNull($this->calculator()->calculate('not a date'));

	}//end testCalculateReturnsNullForAnUnusableDate()

	/**
	 * The decision date is found at the top level or one level down.
	 *
	 * @return void
	 */
	public function testFindDecisionDateLooksAtTheTopAndOneLevelDown(): void {
		$calculator = $this->calculator();

		$this->assertSame('2026-12-01', $calculator->findDecisionDate(['besluitDatum' => '2026-12-01']));
		$this->assertSame('2026-12-02', $calculator->findDecisionDate(['decisionDate' => '2026-12-02']));
		$this->assertSame('2026-12-03', $calculator->findDecisionDate(['besluit' => ['besluitDatum' => '2026-12-03']]));
		$this->assertSame(
			'2026-12-01',
			$calculator->findDecisionDate(['besluitDatum' => '2026-12-01', 'x' => ['decisionDate' => '2026-12-09']])
		);
		$this->assertNull($calculator->findDecisionDate(['besluitDatum' => '', 'name' => 'x']));
		$this->assertNull($calculator->findDecisionDate([]));

	}//end testFindDecisionDateLooksAtTheTopAndOneLevelDown()

	/**
	 * The context gains the bezwaar block and the grondslag alias.
	 *
	 * @return void
	 */
	public function testAddToContextAddsTheTermAndTheGrondslag(): void {
		$result = $this->calculator()->addToContext(
            ['besluitDatum' => '2026-12-01', 'base' => ['article' => '1']],
            '{bezwaar.uiterlijk}'
        );

		$this->assertSame([], $result['warnings']);
		$this->assertSame('2027-01-12', $result['data']['bezwaar']['uiterlijkIso']);
		$this->assertSame(['article' => '1'], $result['data']['grondslag']);

	}//end testAddToContextAddsTheTermAndTheGrondslag()

	/**
	 * A bezwaar block the caller supplied stays as it is.
	 *
	 * @return void
	 */
	public function testAddToContextKeepsAnExistingBezwaarBlock(): void {
		$result = $this->calculator()->addToContext(
            ['besluitDatum' => '2026-12-01', 'bezwaar' => ['own' => true]],
            '{bezwaar.uiterlijk}'
        );

		$this->assertSame(['own' => true], $result['data']['bezwaar']);
		$this->assertSame([], $result['warnings']);

	}//end testAddToContextKeepsAnExistingBezwaarBlock()

	/**
	 * No date warns only when the template mentions the objection term.
	 *
	 * @return void
	 */
	public function testAddToContextWarnsOnlyWhenTheTemplateNeedsTheTerm(): void {
		$needs   = $this->calculator()->addToContext([], 'Tot {bezwaar.uiterlijk}');
		$without = $this->calculator()->addToContext([], 'Dear {name}');

		$this->assertCount(1, $needs['warnings']);
		$this->assertStringContainsString('besluitDatum', $needs['warnings'][0]);
		$this->assertArrayNotHasKey('bezwaar', $needs['data']);
		$this->assertSame([], $without['warnings']);

	}//end testAddToContextWarnsOnlyWhenTheTemplateNeedsTheTerm()
}//end class
