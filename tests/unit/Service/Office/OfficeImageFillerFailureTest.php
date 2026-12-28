<?php

/**
 * Unit tests for OfficeImageFiller: images that cannot be placed
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Office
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

namespace OCA\Filinq\Tests\Unit\Service\Office;

use OCA\Filinq\Service\Charts\TemplateImageResolver;
use OCA\Filinq\Service\Office\OfficeImageFiller;
use OCP\ITempManager;
use PhpOffice\PhpWord\TemplateProcessor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * An image that cannot be decoded or placed leaves a visible warning instead.
 */
#[CoversClass(OfficeImageFiller::class)]
class OfficeImageFillerFailureTest extends TestCase {

	/**
	 * Temp files made by the test.
	 *
	 * @var array<int, string>
	 */
	private array $temps = [];

	/**
	 * Remove the temp files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->temps as $temp) {
			@unlink($temp);
		}
	}//end tearDown()

	/**
	 * A malformed data URI, undecodable bytes and a refused placement each become a warning.
	 *
	 * @return void
	 */
	public function testUnplaceableImagesBecomeWarnings(): void {
		$resolver = $this->createMock(TemplateImageResolver::class);
		$resolver->method('resolve')->willReturnCallback(
			static fn (mixed $fileId): array => match ($fileId) {
				1 => ['src' => 'data:image/svg+xml;base64,PHN2Zy8+', 'reason' => null, 'parameters' => []],
				2 => ['src' => 'data:image/png;base64,!!!', 'reason' => null, 'parameters' => []],
				3 => ['src' => 'data:image/png;base64,' . base64_encode('png bytes'), 'reason' => null, 'parameters' => []],
			}
		);
		$temp = $this->createMock(ITempManager::class);
		$temp->method('getTemporaryFile')->willReturnCallback(
			function (): string {
				$path = (string) tempnam(sys_get_temp_dir(), 'fqimg');
				$this->temps[] = $path;
				return $path;
			}
		);
		$processor = $this->createMock(TemplateProcessor::class);
		$processor->method('getVariables')->willReturn(['image:svg', 'image:broken', 'image:logo', 'name']);
		$processor->method('setImageValue')->willThrowException(new RuntimeException('not an image'));
		$values = [];
		$processor->method('setValue')->willReturnCallback(
			static function (string $search, string $replace) use (&$values): void {
				$values[] = [$search, $replace];
			}
		);

		$warnings = (new OfficeImageFiller(resolver: $resolver, tempManager: $temp))->fill(processor: $processor, images: ['svg' => 1, 'broken' => ['fileId' => 2], 'logo' => ['fileId' => 3, 'width' => 120, 'height' => '']]);

		$this->assertSame(
			['image unavailable: not a raster image', 'image unavailable: not a raster image', 'image unavailable: the image could not be placed'],
			$warnings
		);
		$this->assertContains(['filinqImage0', '${image:logo}'], $values, 'a refused placement restores the original placeholder');
		$this->assertContains(['image:logo', '[image unavailable: the image could not be placed]'], $values);
	}//end testUnplaceableImagesBecomeWarnings()
}//end class
