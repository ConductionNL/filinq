<?php

/**
 * Unit tests for OfficeBlockItems
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\OfficeTemplate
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

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use OCA\Filinq\Service\OfficeTemplate\OfficeBlockItems;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateFiller;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for OfficeBlockItems
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\OfficeTemplate\OfficeBlockItems
 */
class OfficeBlockItemsTest extends TestCase {

	/**
	 * The block's own opening tag, closing tags and fragment tags are left out of its fields.
	 *
	 * @return void
	 */
	public function testTagsDropTheBlockItsClosingTagAndFragments(): void {
		$tags = ['items', 'name', '/items', OfficeTemplateFiller::FRAGMENT_PREFIX.'x', 'price'];

		$this->assertSame(['name', 'price'], (new OfficeBlockItems())->tags($tags, 'items'));

	}//end testTagsDropTheBlockItsClosingTagAndFragments()

	/**
	 * Values are XML-escaped and null values are dropped, keeping their keys.
	 *
	 * @return void
	 */
	public function testEscapedValuesEscapeXmlAndDropNulls(): void {
		$escaped = (new OfficeBlockItems())->escapedValues(['a' => 'x & <y> "z" \'w\'', 'b' => null, 'c' => 'plain']);

		$this->assertSame(['a' => 'x &amp; &lt;y&gt; &quot;z&quot; &apos;w&apos;', 'c' => 'plain'], $escaped);

	}//end testEscapedValuesEscapeXmlAndDropNulls()

	/**
	 * A tag is looked up as written, without the block name, and after its first dot.
	 *
	 * @return void
	 */
	public function testPathsOfListsTheLookupCandidates(): void {
		$items = new OfficeBlockItems();

		$this->assertSame(['name'], $items->pathsOf('name', 'rows'));
		$this->assertSame(['rows.name', 'name', 'name'], $items->pathsOf('rows.name', 'rows'));
		$this->assertSame(['a.b.c', 'b.c'], $items->pathsOf('a.b.c', 'rows'));

	}//end testPathsOfListsTheLookupCandidates()

	/**
	 * Only a list of records counts: a list whose items are all keyed arrays.
	 *
	 * @return void
	 */
	public function testIsListOfRecords(): void {
		$items = new OfficeBlockItems();

		$this->assertTrue($items->isListOfRecords([['a' => 1], ['b' => 2]]));
		$this->assertTrue($items->isListOfRecords([]));
		$this->assertTrue($items->isListOfRecords([[]]));
		$this->assertFalse($items->isListOfRecords(['a' => ['x' => 1]]));
		$this->assertFalse($items->isListOfRecords(['text', 'more']));
		$this->assertFalse($items->isListOfRecords([['a' => 1], 'text']));
		$this->assertFalse($items->isListOfRecords([[1, 2]]));
		$this->assertFalse($items->isListOfRecords('nope'));

	}//end testIsListOfRecords()
}//end class
