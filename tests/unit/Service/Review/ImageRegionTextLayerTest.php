<?php

/**
 * A burned region's text leaves the output too: a text finding the seam
 * located on an image keeps its value when it becomes an image row, so the
 * anonymise call still asks OpenRegister to replace that value in the PDF's
 * text layer (the OCR layer of a scan) before the pixels are burned.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.4
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\AnonymizationResultParser;
use OCA\Filinq\Service\EntityDetectionService;
use OCA\Filinq\Service\Review\ImageRedactionService;
use OCA\Filinq\Service\Review\ImageSeamGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ImageRedactionService::class)]
#[CoversClass(EntityDetectionService::class)]
class ImageRegionTextLayerTest extends TestCase {

	/**
	 * The rows an anonymise call sends for these entity rows and seam regions.
	 *
	 * @param list<array<string, mixed>> $entities The entity rows.
	 * @param list<array<string, mixed>> $regions  The seam's regions.
	 *
	 * @return list<array<string, mixed>> What the anonymise call is asked to replace.
	 */
	private function sentForReplacement(array $entities, array $regions): array {
		$images = new ImageRedactionService(seam: $this->createMock(originalClassName: ImageSeamGateway::class));
		$detection = new EntityDetectionService(resultParser: $this->createMock(originalClassName: AnonymizationResultParser::class));

		return $detection->mapEntitiesForAnonymization(
			entities: $images->attachRegions(entities: $entities, regions: $regions)
		);

	}//end sentForReplacement()

	/**
	 * A BSN found in a scan's OCR words and located on its page image is still
	 * replaced as text, so the text layer under the burned block does not keep it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.4
	 */
	public function testATextFindingOnABurnedRegionIsStillReplacedAsText(): void {
		$sent = $this->sentForReplacement(
			entities: [['type' => 'BSN', 'value' => '111222333', 'relationId' => 'r1']],
			regions: [['relationId' => 'r1', 'entityType' => 'BSN', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.05]]]
		);

		$this->assertCount(expectedCount: 1, haystack: $sent);
		$this->assertSame(expected: '111222333', actual: $sent[0]['text']);
		$this->assertSame(expected: 'BSN', actual: $sent[0]['entityType']);

	}//end testATextFindingOnABurnedRegionIsStillReplacedAsText()

	/**
	 * A region no text finding matched (a signature) has no text to replace:
	 * it is burned only, and no empty needle reaches the text replacement.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.4
	 */
	public function testADetectorOnlyRegionIsBurnedNotReplacedAsText(): void {
		$sent = $this->sentForReplacement(
			entities: [['type' => 'PERSON', 'value' => 'Jan Jansen', 'relationId' => 'r1']],
			regions: [['relationId' => 'r9', 'entityType' => 'SIGNATURE', 'page' => 2, 'box' => ['x' => 0.5, 'y' => 0.8, 'w' => 0.2, 'h' => 0.1]]]
		);

		$this->assertSame(expected: ['Jan Jansen'], actual: array_column($sent, 'text'));

	}//end testADetectorOnlyRegionIsBurnedNotReplacedAsText()
}//end class
