<?php

/**
 * Unit tests for CaseSystemDestinationMatch: which destination a template maps to, and the metadata sent.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\CaseSystemDestinationMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Destination matching and the delivery metadata.
 */
#[CoversClass(CaseSystemDestinationMatch::class)]
class CaseSystemDestinationMatchTest extends TestCase {

	/**
	 * An inline destination gets a stable UUID-shaped id that ignores its own id.
	 *
	 * @return void
	 */
	public function testInlineDestinationIdIsStableAndUuidShaped(): void {
		$match = new CaseSystemDestinationMatch();
		$first = $match->inlineDestinationId(destination: ['templateId' => 't1', 'bronorganisatie' => '123']);
		$again = $match->inlineDestinationId(destination: ['bronorganisatie' => '123', 'templateId' => 't1', 'id' => 'x']);

		self::assertSame($first, $again);
		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $first);
	}//end testInlineDestinationIdIsStableAndUuidShaped()

	/**
	 * A template id matches its own destination; a namespace only a destination without a template.
	 *
	 * @return void
	 */
	public function testFirstMatchByTemplateAndByNamespace(): void {
		$match        = new CaseSystemDestinationMatch();
		$destinations = [
			['id' => 'ns', 'templateNamespace' => 'hr'],
			['id' => 'tpl', 'templateId' => 't1', 'templateNamespace' => 'hr'],
		];

		self::assertSame('tpl', $match->firstMatch(destinations: $destinations, template: ['id' => 't1', 'namespace' => 'hr'], byTemplate: true)['id']);
		self::assertSame('ns', $match->firstMatch(destinations: $destinations, template: ['id' => 't1', 'namespace' => 'hr'], byTemplate: false)['id']);
		self::assertNull($match->firstMatch(destinations: $destinations, template: ['id' => 't2'], byTemplate: true));
		self::assertNull($match->firstMatch(destinations: $destinations, template: [], byTemplate: false));
		self::assertNull($match->firstMatch(destinations: $destinations, template: ['namespace' => 'finance'], byTemplate: false));
	}//end testFirstMatchByTemplateAndByNamespace()

	/**
	 * Two destinations cover the same documents when they name the same template, or the same namespace without one.
	 *
	 * @return void
	 */
	public function testCoverSame(): void {
		$match = new CaseSystemDestinationMatch();

		self::assertTrue($match->coverSame(first: ['templateId' => 't1'], second: ['templateId' => 't1']));
		self::assertFalse($match->coverSame(first: ['templateId' => 't1'], second: ['templateId' => 't2']));
		self::assertTrue($match->coverSame(first: ['templateNamespace' => 'hr'], second: ['templateNamespace' => 'hr']));
		self::assertFalse($match->coverSame(first: ['templateNamespace' => 'hr'], second: ['templateId' => 't1', 'templateNamespace' => 'hr']));
		self::assertFalse($match->coverSame(first: [], second: []));
	}//end testCoverSame()

	/**
	 * A stored entry becomes a row with its id, from an array or a serialisable object.
	 *
	 * @return void
	 */
	public function testRowOf(): void {
		$match  = new CaseSystemDestinationMatch();
		$object = new class implements \JsonSerializable {
			/**
			 * The row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'abc'], 'name' => 'x'];
			}//end jsonSerialize()
		};

		self::assertSame('abc', $match->rowOf(entry: $object)['id']);
		self::assertSame('own', $match->rowOf(entry: ['id' => 'own'])['id']);
		self::assertNull($match->rowOf(entry: 'not a row'));
	}//end testRowOf()

	/**
	 * The metadata names the file, its format, the context and the destination's fields.
	 *
	 * @return void
	 */
	public function testMetadata(): void {
		$metadata = (new CaseSystemDestinationMatch())->metadata(
			document: ['filePath' => '/admin/files/Brief 1.pdf'],
			destination: ['informatieobjecttype' => 'https://ztc/iot/1', 'bronorganisatie' => '123'],
			context: ['mimeType' => 'application/pdf', 'createdAt' => '2026-12-18', 'author' => 'admin']
		);

		self::assertSame('Brief 1', $metadata['titel']);
		self::assertSame('Brief 1.pdf', $metadata['bestandsnaam']);
		self::assertSame('application/pdf', $metadata['formaat']);
		self::assertSame('dut', $metadata['taal']);
		self::assertSame('2026-12-18', $metadata['creatiedatum']);
		self::assertSame('admin', $metadata['auteur']);
		self::assertSame('https://ztc/iot/1', $metadata['informatieobjecttype']);
		self::assertSame('', $metadata['vertrouwelijkheidaanduiding']);
		self::assertSame('123', $metadata['bronorganisatie']);
	}//end testMetadata()
}//end class
