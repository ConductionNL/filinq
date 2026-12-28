<?php

/**
 * Tests for the AnonymizationLinkShape trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizationLinkShape;
use OCA\Filinq\Service\ObjectResultExtractor;
use OCA\Filinq\Service\SavedObjectReader;
use OCA\Filinq\Service\SlugSearch;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The anonymizationLink record a run writes: reused by file id, run count raised, run result and verdict applied.
 */
#[CoversTrait(AnonymizationLinkShape::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(ObjectResultExtractor::class)]
#[UsesClass(SavedObjectReader::class)]
class AnonymizationLinkShapeTest extends TestCase {

	/**
	 * A file without a stored link gets a new link at run count 1 in the filinq register.
	 *
	 * @return void
	 */
	public function testAFileWithoutALinkStartsAtRunOne(): void {
		$link = $this->host()->call(method: 'linkForRun', arguments: [7, []]);

		$this->assertSame(
			expected: ['@self' => ['register' => 'filinq', 'schema' => 'anonymizationLink'], 'sourceFileId' => 7, 'runCount' => 1],
			actual: $link
		);
	}//end testAFileWithoutALinkStartsAtRunOne()

	/**
	 * A stored link of another file is never reused.
	 *
	 * @return void
	 */
	public function testALinkOfAnotherFileIsNotReused(): void {
		$link = $this->host()->call(method: 'linkForRun', arguments: [7, ['sourceFileId' => 8, 'runCount' => 4]]);

		$this->assertSame(expected: 1, actual: $link['runCount']);
		$this->assertSame(expected: 7, actual: $link['sourceFileId']);
	}//end testALinkOfAnotherFileIsNotReused()

	/**
	 * The stored link of the same file keeps its fields and has its run count raised by one.
	 *
	 * @return void
	 */
	public function testTheStoredLinkOfTheFileIsRaised(): void {
		$link = $this->host()->call(method: 'linkForRun', arguments: [7, ['sourceFileId' => '7', 'runCount' => 2, 'note' => 'kept']]);

		$this->assertSame(expected: 3, actual: $link['runCount']);
		$this->assertSame(expected: 'kept', actual: $link['note']);
	}//end testTheStoredLinkOfTheFileIsRaised()

	/**
	 * The run result sets the file metadata, the status and the output format of a known extension.
	 *
	 * @return void
	 */
	public function testTheRunResultIsApplied(): void {
		$result = ['anonymizedFileId' => '42', 'anonymizedFileName' => 'A.DOCX', 'anonymizedFilePath' => '/x/A.DOCX', 'replacementCount' => '5'];

		$link = $this->host()->call(method: 'applyRunResult', arguments: [['runCount' => 1], $result]);

		$this->assertSame(expected: 42, actual: $link['anonymizedFileId']);
		$this->assertSame(expected: 'A.DOCX', actual: $link['anonymizedFileName']);
		$this->assertSame(expected: '/x/A.DOCX', actual: $link['anonymizedFilePath']);
		$this->assertSame(expected: 'anonymized', actual: $link['status']);
		$this->assertSame(expected: 5, actual: $link['replacementCount']);
		$this->assertSame(expected: 'docx', actual: $link['outputFormat']);
		$this->assertNotFalse(condition: strtotime($link['anonymizedAt']));
	}//end testTheRunResultIsApplied()

	/**
	 * An unknown extension sets no output format.
	 *
	 * @return void
	 */
	public function testAnUnknownExtensionSetsNoOutputFormat(): void {
		$link = $this->host()->call(method: 'applyRunResult', arguments: [[], ['anonymizedFileId' => 1, 'anonymizedFileName' => 'a.xyz']]);

		$this->assertArrayNotHasKey(key: 'outputFormat', array: $link);
		$this->assertSame(expected: 0, actual: $link['replacementCount']);
		$this->assertSame(expected: '', actual: $link['anonymizedFilePath']);
	}//end testAnUnknownExtensionSetsNoOutputFormat()

	/**
	 * A run without a verification leaves the link as it was.
	 *
	 * @return void
	 */
	public function testNoVerificationLeavesTheLinkUntouched(): void {
		$this->assertSame(expected: ['a' => 1], actual: $this->host()->call(method: 'applyVerification', arguments: [['a' => 1], null]));
	}//end testNoVerificationLeavesTheLinkUntouched()

	/**
	 * An unverifiable verdict is written too, with routes and leaking routes joined.
	 *
	 * @return void
	 */
	public function testAnUnverifiableVerdictIsStillWritten(): void {
		$verification = [
			'verdict' => 'unverifiable',
			'outputMode' => 'redact',
			'routesChecked' => ['text', 'meta'],
			'findings' => [['route' => 'meta'], ['route' => 'xmp']],
		];

		$link = $this->host()->call(method: 'applyVerification', arguments: [[], $verification]);

		$this->assertSame(expected: 'unverifiable', actual: $link['verificationVerdict']);
		$this->assertSame(expected: 'redact', actual: $link['verificationOutputMode']);
		$this->assertSame(expected: 'text,meta', actual: $link['verificationRoutes']);
		$this->assertSame(expected: 'meta,xmp', actual: $link['verificationLeakRoutes']);
		$this->assertNotFalse(condition: strtotime($link['verifiedAt']));
	}//end testAnUnverifiableVerdictIsStillWritten()

	/**
	 * An existing link is read by slug: an array row as it is, an object through its payload, none as an empty link.
	 *
	 * @return void
	 */
	public function testTheExistingLinkIsReadBySlug(): void {
		$objects = new LinkShapeObjects(rows: [['sourceFileId' => 7, 'runCount' => 2]]);

		$link = $this->host()->call(method: 'existingLink', arguments: [$objects, 7]);

		$this->assertSame(expected: ['sourceFileId' => 7, 'runCount' => 2], actual: $link);
		$this->assertSame(expected: ['filinq', 'anonymizationLink', ['sourceFileId' => 7]], actual: $objects->searched);
		$this->assertSame(expected: [], actual: $this->host()->call(method: 'existingLink', arguments: [new LinkShapeObjects(rows: []), 7]));
	}//end testTheExistingLinkIsReadBySlug()

	/**
	 * An object row is read through its payload.
	 *
	 * @return void
	 */
	public function testAnObjectRowIsReadThroughItsPayload(): void {
		$row = new class {
			/** @return array<string, mixed> */
			public function jsonSerialize(): array {
				return ['sourceFileId' => 9];
			}
		};

		$link = $this->host()->call(method: 'existingLink', arguments: [new LinkShapeObjects(rows: [$row]), 9]);

		$this->assertSame(expected: 9, actual: $link['sourceFileId']);
	}//end testAnObjectRowIsReadThroughItsPayload()

	/**
	 * The built link raises a stored link, applies the result and verdict, and keeps only the recorded optional fields.
	 *
	 * @return void
	 */
	public function testTheBuiltLinkCarriesTheRecordedFieldsOnly(): void {
		$objects = new LinkShapeObjects(rows: [['sourceFileId' => 7, 'runCount' => 1]]);
		$result  = [
			'anonymizedFileId' => 3,
			'anonymizedFileName' => 'b.pdf',
			'entityTypeCounts' => ['PERSON' => 2],
			'structurePreservation' => true,
			'secretEntityValue' => 'Jan Jansen',
		];

		$link = $this->host()->call(method: 'buildLinkObject', arguments: [$objects, 7, $result]);

		$this->assertSame(expected: 2, actual: $link['runCount']);
		$this->assertSame(expected: 'pdf', actual: $link['outputFormat']);
		$this->assertSame(expected: ['PERSON' => 2], actual: $link['entityTypeCounts']);
		$this->assertTrue(condition: $link['structurePreservation']);
		$this->assertArrayNotHasKey(key: 'secretEntityValue', array: $link);
		$this->assertArrayNotHasKey(key: 'verificationVerdict', array: $link);
	}//end testTheBuiltLinkCarriesTheRecordedFieldsOnly()

	/**
	 * Source node metadata takes the name, path and owner where the node offers them.
	 *
	 * @return void
	 */
	public function testSourceNodeMetadataIsApplied(): void {
		$owner = new class {
			/** @return string */
			public function getUID(): string {
				return 'alice';
			}
		};
		$node  = new class ($owner) {
			/** @param object $owner The owner. */
			public function __construct(private object $owner) {
			}

			/** @return string */
			public function getName(): string {
				return 'src.pdf';
			}

			/** @return string */
			public function getPath(): string {
				return '/alice/files/src.pdf';
			}

			/** @return object */
			public function getOwner(): object {
				return $this->owner;
			}
		};

		$link = $this->host()->call(method: 'applySourceNodeMetadata', arguments: [['a' => 1], $node]);

		$expected = ['a' => 1, 'sourceFileName' => 'src.pdf', 'sourceFilePath' => '/alice/files/src.pdf', 'anonymizedBy' => 'alice'];
		$this->assertSame(expected: $expected, actual: $link);
	}//end testSourceNodeMetadataIsApplied()

	/**
	 * A node without accessors, and a non-object, add nothing.
	 *
	 * @return void
	 */
	public function testANodeWithoutAccessorsAddsNothing(): void {
		$this->assertSame(expected: ['a' => 1], actual: $this->host()->call(method: 'applySourceNodeMetadata', arguments: [['a' => 1], new \stdClass()]));
		$this->assertSame(expected: ['a' => 1], actual: $this->host()->call(method: 'applySourceNodeMetadata', arguments: [['a' => 1], 'no node']));
	}//end testANodeWithoutAccessorsAddsNothing()

	/**
	 * The saved id is the object's `@self` id, and none when the save returned nothing usable.
	 *
	 * @return void
	 */
	public function testTheSavedIdIsRead(): void {
		$this->assertSame(expected: 'u-1', actual: $this->host()->call(method: 'extractSavedObjectId', arguments: [['@self' => ['id' => 'u-1']]]));
		$this->assertNull(actual: $this->host()->call(method: 'extractSavedObjectId', arguments: [null]));
	}//end testTheSavedIdIsRead()

	/**
	 * A host using the trait, calling its private methods by name.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class {
			use AnonymizationLinkShape;

			/**
			 * @param string       $method    The trait method.
			 * @param array<mixed> $arguments Its arguments.
			 *
			 * @return mixed The method's answer.
			 */
			public function call(string $method, array $arguments): mixed {
				return $this->$method(...$arguments);
			}
		};
	}//end host()
}//end class

/**
 * An object service answering `searchObjectsBySlug` with fixed rows and recording the search.
 */
class LinkShapeObjects {

	/**
	 * What the last search asked.
	 *
	 * @var array<int, mixed>
	 */
	public array $searched = [];

	/**
	 * @param array<int, mixed> $rows The rows answered.
	 */
	public function __construct(private array $rows) {
	}//end __construct()

	/**
	 * @param string                    $registerSlug The register slug.
	 * @param string                    $schemaSlug   The schema slug.
	 * @param array<string, mixed>|null $filters      The filters.
	 *
	 * @return array<int, mixed> The rows.
	 */
	public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, ?array $filters=null): array {
		$this->searched = [$registerSlug, $schemaSlug, $filters];
		return $this->rows;
	}//end searchObjectsBySlug()
}//end class
