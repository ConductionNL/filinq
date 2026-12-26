<?php

/**
 * What a redaction did to the tag structure, and what publication does about it.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-4.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Service\RedactionAccessibilityService;
use OCA\Filinq\Service\VeraPdf\VeraPdfService;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;

/**
 * The mapping, the veraPDF check and the gate.
 */
class RedactionAccessibilityServiceTest extends TestCase {

	/**
	 * The service with the given settings and validator.
	 *
	 * @param array<string, string> $config  App config values by key.
	 * @param VeraPdfService|null   $veraPdf The validator.
	 *
	 * @return RedactionAccessibilityService
	 */
	private function service(array $config = [], ?VeraPdfService $veraPdf = null): RedactionAccessibilityService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);

		return new RedactionAccessibilityService($appConfig, $veraPdf);
	}

	/**
	 * A validator that answers the given verdict, or throws.
	 *
	 * @param bool|null $compliant The verdict; null throws a timeout.
	 *
	 * @return VeraPdfService
	 */
	private function veraPdf(?bool $compliant): VeraPdfService {
		$veraPdf = $this->createMock(VeraPdfService::class);
		$veraPdf->method('isAvailable')->willReturn(true);
		if ($compliant === null) {
			$veraPdf->method('validateBytes')->willThrowException(new VeraPdfException(reason: VeraPdfException::REASON_TIMEOUT, message: 'slow'));
			return $veraPdf;
		}

		$veraPdf->expects($this->once())->method('validateBytes')->with($this->anything(), 'ua1')->willReturn(['compliant' => $compliant]);
		return $veraPdf;
	}

	public function testPreservationIsRequestedByDefaultAndCanBeSwitchedOff(): void {
		$this->assertTrue($this->service()->preserveRequested());
		$this->assertFalse($this->service([RedactionAccessibilityService::CFG_PRESERVE_DEFAULT => 'false'])->preserveRequested());
	}

	public function testTheMappingMatrix(): void {
		$service = $this->service();

		$preserved = $service->assess(['requested' => true, 'preserved' => true, 'tagCountBefore' => 96, 'tagCountAfter' => 96, 'lossReasons' => []]);
		$this->assertSame(['state' => 'preserved', 'requested' => true, 'preserved' => true, 'tagCountBefore' => 96, 'tagCountAfter' => 96, 'lossReasons' => []], $preserved);

		$degraded = $service->assess(['requested' => true, 'preserved' => false, 'tagCountBefore' => 96, 'tagCountAfter' => 0, 'lossReasons' => ['engine-cannot-reauthor-structtree']]);
		$this->assertSame('degraded', $degraded['state']);
		$this->assertSame(['engine-cannot-reauthor-structtree'], $degraded['lossReasons']);

		$untagged = $service->assess(['requested' => true, 'preserved' => false, 'tagCountBefore' => 0, 'tagCountAfter' => 0, 'lossReasons' => ['input-not-tagged']]);
		$this->assertSame('not-applicable', $untagged['state']);
	}

	/**
	 * Absent block is unknown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessible-redaction-output/spec.md#scenario-absent-block-is-reported-as-unknown-never-false-preserved
	 */
	public function testAbsentBlockIsUnknown(): void {
		$this->assertSame(['state' => 'unknown'], $this->service()->assess(null));
		$this->assertSame(['state' => 'unknown'], $this->service()->assess(['requested' => true]), 'No preserved flag is no claim.');
	}

	/**
	 * veraPDF confirms a preserved claim.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessible-redaction-output/spec.md#scenario-verapdf-confirms-a-preserved-redaction
	 */
	public function testVeraPdfConfirmsAPreservedClaim(): void {
		$outcome = $this->service([], $this->veraPdf(true))->assess(['requested' => true, 'preserved' => true, 'tagCountBefore' => 5, 'tagCountAfter' => 5], '%PDF <pdfuaid:part>1</pdfuaid:part>');

		$this->assertSame('preserved', $outcome['state']);
		$this->assertTrue($outcome['veraPdfVerified']);
	}

	/**
	 * A veraPDF contradiction downgrades a self-reported outcome.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessible-redaction-output/spec.md#scenario-verapdf-contradiction-downgrades-a-self-reported-outcome
	 */
	public function testVeraPdfContradictionDowngrades(): void {
		$outcome = $this->service([], $this->veraPdf(false))->assess(['requested' => true, 'preserved' => true, 'tagCountBefore' => 5, 'tagCountAfter' => 5], '%PDF <pdfuaid:part>1</pdfuaid:part>');

		$this->assertSame('degraded', $outcome['state']);
		$this->assertFalse($outcome['veraPdfVerified']);
		$this->assertSame([RedactionAccessibilityService::REASON_VERAPDF], $outcome['lossReasons']);
	}

	/**
	 * Without veraPDF or a PDF/UA claim the engine outcome stands.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/accessible-redaction-output/spec.md#scenario-absent-verapdf-validation-leaves-the-engine-outcome-standing
	 */
	public function testWithoutVeraPdfOrAPdfUaClaimTheEngineOutcomeStands(): void {
		$report = ['requested' => true, 'preserved' => true, 'tagCountBefore' => 5, 'tagCountAfter' => 5];

		$this->assertArrayNotHasKey('veraPdfVerified', $this->service()->assess($report, '%PDF <pdfuaid:part>1</pdfuaid:part>'));
		$this->assertArrayNotHasKey('veraPdfVerified', $this->service([], $this->veraPdf(null))->assess($report, '%PDF <pdfuaid:part>1</pdfuaid:part>'), 'A veraPDF that cannot run proves nothing.');

		$notClaimed = $this->createMock(VeraPdfService::class);
		$notClaimed->method('isAvailable')->willReturn(true);
		$notClaimed->expects($this->never())->method('validateBytes');
		$this->assertSame('preserved', $this->service([], $notClaimed)->assess($report, '%PDF tagged, no PDF/UA claim')['state']);
	}

	public function testTheGateWarnsByDefault(): void {
		$gate = $this->service()->gate('degraded');

		$this->assertTrue($gate['clear']);
		$this->assertStringContainsString('lost its accessibility', (string) $gate['warning']);
		$this->assertSame(['clear' => true, 'warning' => null], $this->service()->gate('preserved'));
		$this->assertSame(['clear' => true, 'warning' => null], $this->service()->gate('not-applicable'));
	}

	public function testBlockModeStopsUntilAReasonIsRecorded(): void {
		$service = $this->service([RedactionAccessibilityService::CFG_GATE => 'block']);

		$this->assertFalse($service->gate('degraded')['clear']);
		$this->assertFalse($service->gate('unknown')['clear'], 'Unknown counts as degraded.');
		$this->assertFalse($service->gate(null, '   ')['clear']);
		$this->assertTrue($service->gate('degraded', 'Het origineel was al ontoegankelijk; toegankelijke versie volgt.')['clear']);
	}

	public function testOffRecordsOnly(): void {
		$this->assertSame(['clear' => true, 'warning' => null], $this->service([RedactionAccessibilityService::CFG_GATE => 'off'])->gate('degraded'));
	}

	public function testTheReportIsNormalised(): void {
		$outcome = $this->service()->assess(['requested' => 'yes', 'preserved' => false, 'tagCountBefore' => '-4', 'tagCountAfter' => 3, 'lossReasons' => 7]);
		$expected = ['state' => 'not-applicable', 'requested' => false, 'preserved' => false, 'tagCountBefore' => 0, 'tagCountAfter' => 3, 'lossReasons' => ['7']];
		$this->assertSame($expected, $outcome);

		$minimal = $this->service()->assess(['preserved' => false, 'tagCountBefore' => 2]);
		$this->assertSame(['state' => 'degraded', 'requested' => false, 'preserved' => false, 'tagCountBefore' => 2, 'tagCountAfter' => 0, 'lossReasons' => []], $minimal);

		$keyed = $this->service()->assess(['preserved' => false, 'tagCountBefore' => 2, 'lossReasons' => ['a' => 'x', 'b' => 'input-not-tagged']]);
		$this->assertSame('not-applicable', $keyed['state']);
		$this->assertSame(['x', 'input-not-tagged'], $keyed['lossReasons']);
		$this->assertSame(['state' => 'unknown'], $this->service()->assess(['preserved' => 1]));
	}

	public function testAnUnavailableVeraPdfOrNoBytesLeaveTheClaim(): void {
		$veraPdf = $this->createMock(VeraPdfService::class);
		$veraPdf->method('isAvailable')->willReturn(false);
		$veraPdf->expects($this->never())->method('validateBytes');
		$report = ['preserved' => true, 'tagCountBefore' => 5, 'tagCountAfter' => 5];

		$this->assertSame('preserved', $this->service([], $veraPdf)->assess($report, '%PDF <pdfuaid:part>1</pdfuaid:part>')['state']);
		$this->assertArrayNotHasKey('veraPdfVerified', $this->service([], $veraPdf)->assess($report));
	}

	public function testAssessOutputReadsOnlyAPdfNode(): void {
		$report = ['preserved' => true, 'tagCountBefore' => 5, 'tagCountAfter' => 5];
		$pdf = new class {
			public function getName(): string {
				return 'Besluit.PDF';
			}

			public function getContent(): string {
				return '%PDF <pdfuaid:part>1</pdfuaid:part>';
			}
		};
		$outcome = $this->service([], $this->veraPdf(false))->assessOutput($report, $pdf);
		$this->assertSame('degraded', $outcome['state']);
		$this->assertFalse($outcome['veraPdfVerified']);

		$docx = new class {
			public function getName(): string {
				return 'Besluit.docx';
			}

			public function getContent(): string {
				throw new \RuntimeException('not read');
			}
		};
		$throws = new class {
			public function getName(): string {
				return 'a.pdf';
			}

			public function getContent(): string {
				throw new \RuntimeException('gone');
			}
		};
		$nameless = new class {
			public function getContent(): string {
				return '%PDF <pdfuaid:part>1</pdfuaid:part>';
			}
		};
		$untouched = $this->createMock(VeraPdfService::class);
		$untouched->method('isAvailable')->willReturn(true);
		$untouched->expects($this->never())->method('validateBytes');
		foreach ([$docx, $throws, $nameless, 'a.pdf', null] as $output) {
			$this->assertSame('preserved', $this->service([], $untouched)->assessOutput($report, $output)['state']);
		}

		$this->assertSame(['state' => 'unknown'], $this->service()->assessOutput(null, $pdf));
	}

	public function testTheGateWarningTexts(): void {
		$warn = 'The redacted copy lost its accessibility (unknown): screen readers may not read it';
		$this->assertSame(['clear' => true, 'warning' => $warn], $this->service()->gate(null));
		$this->assertSame(['clear' => true, 'warning' => $warn], $this->service()->gate('unknown', ''));

		$block = $this->service([RedactionAccessibilityService::CFG_GATE => 'block']);
		$blocked = 'The redacted copy lost its accessibility (degraded): screen readers may not read it. Record a reason to publish it anyway';
		$this->assertSame(['clear' => false, 'warning' => $blocked], $block->gate('degraded'));
		$this->assertSame(
			['clear' => true, 'warning' => 'The redacted copy lost its accessibility (degraded): screen readers may not read it'],
			$block->gate('degraded', 'reden')
		);
		$this->assertSame(['clear' => true, 'warning' => null], $block->gate('preserved'));
		$this->assertSame(['clear' => true, 'warning' => null], $this->service([RedactionAccessibilityService::CFG_GATE => 'off'])->gate(null));
		$this->assertSame(['clear' => true, 'warning' => $warn], $this->service([RedactionAccessibilityService::CFG_GATE => 'other'])->gate(null));
	}
}//end class
