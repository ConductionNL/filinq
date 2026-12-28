<?php

/**
 * Template Leaf Row Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Integration
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Integration;

use OCA\Filinq\Integration\TemplateLeafRow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A template becomes a four-field leaf row.
 */
#[CoversClass(TemplateLeafRow::class)]
class TemplateLeafRowTest extends TestCase {

	/**
	 * An array template keeps only id, name, format and description.
	 *
	 * @return void
	 */
	public function testAnArrayTemplateKeepsFourFields(): void {
		$row = (new TemplateLeafRow())->fromTemplate(template: ['id' => 7, 'name' => 'Brief', 'format' => 'docx', 'description' => 'D', 'secret' => 'x']);

		self::assertSame(expected: ['id' => '7', 'name' => 'Brief', 'format' => 'docx', 'description' => 'D'], actual: $row);
	}//end testAnArrayTemplateKeepsFourFields()

	/**
	 * An object template falls back to its uuid and empty strings.
	 *
	 * @return void
	 */
	public function testAnObjectTemplateFallsBackToUuid(): void {
		$template = new \stdClass();
		$template->uuid = 'u-1';

		self::assertSame(expected: ['id' => 'u-1', 'name' => '', 'format' => '', 'description' => ''], actual: (new TemplateLeafRow())->fromTemplate(template: $template));
	}//end testAnObjectTemplateFallsBackToUuid()
}//end class
