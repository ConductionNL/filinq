<?php

/**
 * Attached PDF/UA Check Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\BackgroundJob
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\BackgroundJob;

use OCA\Filinq\BackgroundJob\AttachedPdfUaCheck;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The attach check runs the conformance check across organisations with the attach trigger.
 */
#[CoversClass(AttachedPdfUaCheck::class)]
class AttachedPdfUaCheckTest extends TestCase {

	/**
	 * Availability is the conformance service's own.
	 *
	 * @return void
	 */
	public function testAvailabilityIsTheConformanceServices(): void {
		$conformance = $this->createMock(AccessibilityConformanceService::class);
		$conformance->method('isAvailable')->willReturn(false);

		$check = new AttachedPdfUaCheck(conformance: $conformance, objects: $this->createMock(DocumentObjectServiceResolver::class));

		self::assertFalse($check->isAvailable());
	}//end testAvailabilityIsTheConformanceServices()

	/**
	 * The file is checked inside the across-organisations seam, with the attach trigger, and its report returned.
	 *
	 * @return void
	 */
	public function testTheFileIsCheckedAcrossOrganisations(): void {
		$file = $this->createMock(File::class);
		$conformance = $this->createMock(AccessibilityConformanceService::class);
		$conformance->expects(self::once())->method('checkFile')
			->with($file, AccessibilityConformanceService::TRIGGER_ATTACH)
			->willReturn(['status' => 'pass']);

		$reasons = [];
		$objects = $this->createMock(DocumentObjectServiceResolver::class);
		$objects->method('acrossOrganisations')->willReturnCallback(
			static function (string $reason, callable $operation) use (&$reasons): mixed {
				$reasons[] = $reason;

				return $operation();
			}
		);

		$report = (new AttachedPdfUaCheck(conformance: $conformance, objects: $objects))->check(file: $file);

		self::assertSame(['status' => 'pass'], $report);
		self::assertCount(1, $reasons);
		self::assertStringContainsString('PDF/UA', $reasons[0]);
	}//end testTheFileIsCheckedAcrossOrganisations()
}//end class
