<?php

/**
 * Unit tests for PdfUaReadinessCheck's fail-soft lookups
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Publication;

use OCA\Filinq\Kernel\Contracts\DocumentValidationServiceInterface;
use OCA\Filinq\Service\Publication\PdfUaReadinessCheck;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A profile or a node that cannot be read never blocks and never throws.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Publication
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(PdfUaReadinessCheck::class)]
class PdfUaReadinessCheckTest extends TestCase {

	/**
	 * An unresolvable profile makes an unchecked PDF a warning, not a block.
	 *
	 * @return void
	 */
	public function testAnUnresolvableProfileOnlyWarns(): void {
		$pdf = $this->createMock(File::class);
		$pdf->method('getMimetype')->willReturn('application/pdf');
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturn($pdf);
		$conformance = $this->createMock(AccessibilityConformanceService::class);
		$conformance->method('reportFor')->willReturn(null);
		$validation = $this->createMock(DocumentValidationServiceInterface::class);
		$validation->expects($this->once())->method('resolveProfile')->with('besluit')->willThrowException(new RuntimeException('bad profile json'));

		$result = (new PdfUaReadinessCheck($conformance, $root, $validation))->evaluate(fileIds: ['5'], documentType: 'besluit');

		$this->assertSame(['gate' => PdfUaReadinessCheck::GATE_WARNING, 'reasons' => ['PDF 5 has not been checked against PDF/UA']], $result);

	}//end testAnUnresolvableProfileOnlyWarns()

	/**
	 * A file whose node lookup throws is not treated as a PDF.
	 *
	 * @return void
	 */
	public function testANodeLookupFailureIsNotAPdf(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willThrowException(new NotFoundException('gone'));
		$conformance = $this->createMock(AccessibilityConformanceService::class);
		$conformance->expects($this->never())->method('reportFor');

		$result = (new PdfUaReadinessCheck($conformance, $root, $this->createMock(DocumentValidationServiceInterface::class)))
			->evaluate(fileIds: ['5', '0', ''], documentType: '');

		$this->assertSame(['gate' => PdfUaReadinessCheck::GATE_CLEAR, 'reasons' => []], $result);

	}//end testANodeLookupFailureIsNotAPdf()
}//end class
