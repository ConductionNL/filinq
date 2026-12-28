<?php

/**
 * Tests for AccessibilityConformanceService
 *
 * A document that cannot be read gives no verdict and stores nothing; a
 * report made earlier is stored as it is.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\VeraPdf
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\VeraPdf;

use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceReportRepository;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCA\Filinq\Service\VeraPdf\AccessibilityGuidance;
use OCA\Filinq\Service\VeraPdf\VeraPdfService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

#[CoversClass(AccessibilityConformanceService::class)]
#[UsesClass(VeraPdfException::class)]
class AccessibilityConformanceServiceTest extends TestCase {

	/**
	 * The validator.
	 *
	 * @var VeraPdfService&MockObject
	 */
	private VeraPdfService&MockObject $veraPdf;

	/**
	 * The report store.
	 *
	 * @var AccessibilityConformanceReportRepository&MockObject
	 */
	private AccessibilityConformanceReportRepository&MockObject $reports;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->veraPdf = $this->createMock(VeraPdfService::class);
		$this->reports = $this->createMock(AccessibilityConformanceReportRepository::class);

	}//end setUp()

	/**
	 * The service over the doubles.
	 *
	 * @return AccessibilityConformanceService
	 */
	private function service(): AccessibilityConformanceService {
		return new AccessibilityConformanceService(
			$this->veraPdf,
			$this->createMock(AccessibilityGuidance::class),
			$this->reports,
			$this->createMock(ITimeFactory::class)
		);

	}//end service()

	/**
	 * A document whose bytes cannot be read is a failed check: nothing is validated or stored.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsAFailedCheckThatStoresNothing(): void {
		$denied = new NotPermittedException('no read permission');
		$file = $this->createMock(File::class);
		$file->method('getContent')->willThrowException($denied);
		$this->veraPdf->expects($this->never())->method('validateUaBytes');
		$this->reports->expects($this->never())->method('save');

		try {
			$this->service()->checkFile(file: $file, trigger: 'manual');
			$this->fail('A VeraPdfException was expected.');
		} catch (VeraPdfException $e) {
			$this->assertSame(VeraPdfException::REASON_FAILED, $e->getReason());
			$this->assertSame('The document could not be read.', $e->getMessage());
			$this->assertSame($denied, $e->getPrevious());
		}

	}//end testAnUnreadableDocumentIsAFailedCheckThatStoresNothing()

	/**
	 * A report made earlier is stored as it is, and the stored row is returned.
	 *
	 * @return void
	 */
	public function testAReportIsStoredAsItIs(): void {
		$report = ['fileId' => 12, 'compliant' => true];
		$this->reports->expects($this->once())->method('save')->with($report)->willReturn($report + ['id' => 'r-1']);

		$this->assertSame(['fileId' => 12, 'compliant' => true, 'id' => 'r-1'], $this->service()->store(report: $report));

	}//end testAReportIsStoredAsItIs()

	/**
	 * A report carries the audit fields and references only: no document content.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfua-verapdf-matterhorn/spec.md#scenario-the-reports-fields-and-why-it-stands-apart
	 */
	public function testAReportCarriesTheAuditFieldsAndNoDocumentContent(): void {
		$this->veraPdf->method('validateUaBytes')->willReturn(
			[
				'compliant' => false,
				'failedRuleCount' => 1,
				'failedRules' => [['clause' => '7.1', 'testNumber' => 3, 'ruleId' => 'ISO14289-1_7.1-3', 'description' => 'Figure tags']],
				'validatorVersion' => 'veraPDF 1.30.2',
			]
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-23T10:00:00+00:00'));
		$service = new AccessibilityConformanceService($this->veraPdf, $this->createMock(AccessibilityGuidance::class), $this->reports, $time);

		$report = $service->checkBytes(bytes: '%PDF-1.7 Jan de Vries BSN 123', fileId: 12, trigger: AccessibilityConformanceService::TRIGGER_ATTACH);

		$this->assertSame('ua1', $report['flavour']);
		$this->assertFalse($report['compliant']);
		$this->assertSame(1, $report['failedCheckCount']);
		$this->assertSame([['clause' => '7.1', 'testNumber' => 3, 'checkpoint' => 'ISO14289-1_7.1-3']], $report['failedChecks']);
		$this->assertSame('veraPDF 1.30.2', $report['validatorVersion']);
		$this->assertSame('2026-12-23T10:00:00+00:00', $report['validatedAt']);
		$this->assertSame('attach', $report['trigger']);
		$this->assertStringNotContainsString('Jan de Vries', (string) json_encode($report));
		$this->assertStringNotContainsString('Figure tags', (string) json_encode($report));

	}//end testAReportCarriesTheAuditFieldsAndNoDocumentContent()
}//end class
