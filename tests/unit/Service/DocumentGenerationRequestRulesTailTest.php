<?php

/**
 * Unit tests for DocumentGenerationRequestRules::storesFile()
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentGenerationRequestRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * storeFile given as text is read as a switch.
 */
#[CoversClass(DocumentGenerationRequestRules::class)]
class DocumentGenerationRequestRulesTailTest extends TestCase {

	/**
	 * Off-words turn storing off; any other text keeps it on.
	 *
	 * @return void
	 */
	public function testStoreFileAsTextIsReadAsASwitch(): void {
		$rules = new DocumentGenerationRequestRules();
		$this->assertSame(
			[false, false, false, true, true],
			[
				$rules->storesFile(['storeFile' => ' False ']),
				$rules->storesFile(['storeFile' => 'off']),
				$rules->storesFile(['storeFile' => '']),
				$rules->storesFile(['storeFile' => 'yes']),
				$rules->storesFile([]),
			]
		);
	}//end testStoreFileAsTextIsReadAsASwitch()
}//end class
