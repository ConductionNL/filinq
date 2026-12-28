<?php

/**
 * The single-file anonymise request reads an absent appendBasisSummary as false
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
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#scenario-flag-default-is-false
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizeRequestValidator;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;

/**
 * The summary flag of the single-file anonymise body.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\AnonymizeRequestValidator
 * @uses   \OCA\Filinq\Service\AnonymizeRequestRules
 * @uses   \OCA\Filinq\Service\UnredactedEntitiesValidator
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#scenario-flag-default-is-false
 */
class AnonymizeRequestSummaryFlagTest extends TestCase {

	/**
	 * A body without the flag asks for no summary; true is kept; anything else is refused.
	 *
	 * @return void
	 */
	public function testAnAbsentFlagMeansNoSummary(): void {
		$entities = [['text' => 'Jan Jansen', 'type' => 'PERSON']];

		$absent = $this->validator()->validateBody(params: ['entities' => $entities]);
		$asked  = $this->validator()->validateBody(params: ['entities' => $entities, 'appendBasisSummary' => true]);
		$wrong  = $this->validator()->validateBody(params: ['entities' => $entities, 'appendBasisSummary' => 'yes']);

		$this->assertNull(actual: $absent['error']);
		$this->assertFalse(condition: $absent['request']['appendBasisSummary']);
		$this->assertTrue(condition: $asked['request']['appendBasisSummary']);
		$this->assertNotNull(actual: $wrong['error']);

	}//end testAnAbsentFlagMeansNoSummary()

	/**
	 * The validator with an identity translator.
	 *
	 * @return AnonymizeRequestValidator
	 */
	private function validator(): AnonymizeRequestValidator {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AnonymizeRequestValidator(l10n: $l10n);

	}//end validator()
}//end class
