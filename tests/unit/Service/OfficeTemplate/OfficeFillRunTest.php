<?php

/**
 * Unit tests for OfficeFillRun: a tag reads through the template's field map.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use OCA\Filinq\Service\OfficeTemplate\OfficeFillRun;
use PhpOffice\PhpWord\TemplateProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The alias a tag is filled from.
 */
#[CoversClass(OfficeFillRun::class)]
class OfficeFillRunTest extends TestCase {

	/**
	 * A mapped tag reads its trimmed alias; an unmapped, blank or non-text mapping leaves the tag.
	 *
	 * @return void
	 */
	public function testATagReadsThroughItsAlias(): void {
		$processor = $this->createMock(TemplateProcessor::class);
		$run = new OfficeFillRun(
			processor: $processor,
			data: ['zaak' => ['nummer' => 'Z-1']],
			fragments: [],
			fieldMap: ['nummer' => '  zaak.nummer ', 'blank' => '   ', 'list' => ['zaak.nummer']]
		);

		$this->assertSame('zaak.nummer', $run->aliased(tag: 'nummer'));
		$this->assertSame('blank', $run->aliased(tag: 'blank'));
		$this->assertSame('list', $run->aliased(tag: 'list'));
		$this->assertSame('other', $run->aliased(tag: 'other'));
		$this->assertSame($processor, $run->processor);
		$this->assertSame([], $run->warnings);
	}//end testATagReadsThroughItsAlias()
}//end class
