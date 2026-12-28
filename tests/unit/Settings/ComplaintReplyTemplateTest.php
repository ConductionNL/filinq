<?php

/**
 * Unit tests for the seeded complaint reply letter template
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/complaint-reply-template/spec.md
 * @spec openspec/changes/archive/2026-12-07-complaint-reply-template/specs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Settings;

use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\TableCellFormatter;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The seeded Antwoord op klacht renders, through the real sandbox, from
 * the complaint block dossiq sends: number, subject, the verdict in words,
 * the explanation and the ombudsman, and never a BSN.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(TemplateRenderer::class)]
#[UsesClass(ChartSvgRenderer::class)]
#[UsesClass(TableHtmlRenderer::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(CartesianFrame::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartLegendRenderer::class)]
#[UsesClass(PieChartRenderer::class)]
#[UsesClass(TableCellFormatter::class)]
class ComplaintReplyTemplateTest extends TestCase {

	/**
	 * The register's template objects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function templates(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);

		return array_values(
			array_filter(
				$register['components']['objects'],
				static fn (array $o): bool => ($o['@self']['schema'] ?? '') === 'template'
			)
		);

	}//end templates()

	/**
	 * The seeded template object.
	 *
	 * @return array<string, mixed>
	 */
	private function seed(): array {
		$matches = array_values(
			array_filter(
				self::templates(),
				static fn (array $o): bool => ($o['@self']['slug'] ?? '') === 'antwoord-op-klacht'
			)
		);
		$this->assertCount(1, $matches);

		return $matches[0];

	}//end seed()

	/**
	 * Render the seeded content with a complaint block.
	 *
	 * @param array<string, mixed> $complaint The complaint block.
	 *
	 * @return string The rendered HTML.
	 */
	private function render(array $complaint): string {
		$renderer = new TemplateRenderer($this->createMock(LoggerInterface::class), new ChartSvgRenderer(), new TableHtmlRenderer());

		return $renderer->renderTemplate($this->seed()['content'], ['complaint' => $complaint]);

	}//end render()

	/**
	 * A complaint as dossiq sends it once the verdict is approved.
	 *
	 * @param string $verdict The verdict key from findingVerdicts.
	 *
	 * @return array<string, mixed>
	 */
	private static function complaint(string $verdict): array {
		return [
			'number' => 'KL-2026-0042',
			'subject' => 'Wachttijd aan de balie',
			'receivedAt' => '2026-11-02',
			'date' => '2026-12-07',
			'complainantName' => 'mevrouw De Vries',
			'complainantBsn' => '123456782',
			'verdict' => $verdict,
			'verdictLabel' => 'Gegrond',
			'motivation' => "U heeft te lang gewacht.\nWij passen het rooster aan.",
			'organisation' => 'Gemeente Zuiddrecht',
			'signatory' => 'De klachtencoördinator',
		];

	}//end complaint()

	/**
	 * Exactly one template in namespace dossiq named Antwoord op klacht, versioned for in-place edits.
	 *
	 * @return void
	 */
	public function testDossiqFindsExactlyOneTemplate(): void {
		$hits = array_filter(
			self::templates(),
			static fn (array $o): bool => ($o['namespace'] ?? '') === 'dossiq' && (($o['name']['nl'] ?? $o['name']) === 'Antwoord op klacht')
		);

		$this->assertCount(1, $hits);
		$seed = $this->seed();
		$this->assertSame('1.0.0', $seed['@self']['version']);
		$this->assertSame(['A4', 'P', 'klachten'], [$seed['format'], $seed['orientation'], $seed['category']]);
		$this->assertSame(['nl' => 'Antwoord op klacht', 'en' => 'Reply to a complaint'], $seed['name']);
		$this->assertSame(['nl', 'en'], array_keys($seed['description']));

	}//end testDossiqFindsExactlyOneTemplate()

	/**
	 * An upheld complaint merges number, subject, dates, the verdict in words, the explanation and the ombudsman.
	 *
	 * @return void
	 */
	public function testAnUpheldComplaintMergesEverything(): void {
		$html = $this->render(self::complaint('upheld'));

		foreach (['07-12-2026', 'Klachtnummer: KL-2026-0042', 'Onderwerp: Wachttijd aan de balie', 'Geachte mevrouw De Vries,', 'Op 02-11-2026 hebben wij', 'Wij vinden uw klacht gegrond.', 'U heeft te lang gewacht.<br />', 'de Nationale ombudsman', 'De klachtencoördinator<br>Gemeente Zuiddrecht'] as $expected) {
			$this->assertStringContainsString($expected, $html);
		}

		$this->assertStringNotContainsString('niet opgegeven', $html);
		$this->assertStringNotContainsString('123456782', $html, 'the letter never carries a BSN');

	}//end testAnUpheldComplaintMergesEverything()

	/**
	 * Each verdict key reads as its own sentence; an inadmissible complaint is not judged.
	 *
	 * @return void
	 */
	public function testEachVerdictReadsInWords(): void {
		$this->assertStringContainsString('Wij vinden uw klacht deels gegrond.', $this->render(self::complaint('partly-upheld')));
		$this->assertStringContainsString('Wij vinden uw klacht ongegrond.', $this->render(self::complaint('dismissed')));

		$inadmissible = $this->render(self::complaint('inadmissible'));
		$this->assertStringContainsString('Uw klacht is niet-ontvankelijk.', $inadmissible);
		$this->assertStringNotContainsString('Wij vinden uw klacht', $inadmissible);

	}//end testEachVerdictReadsInWords()

	/**
	 * An unknown verdict key falls back to its label; a thin block still yields a letter.
	 *
	 * @return void
	 */
	public function testAThinComplaintStillReads(): void {
		$html = $this->render(['verdict' => 'other', 'verdictLabel' => 'Ingetrokken']);

		$this->assertStringContainsString('Ons oordeel: Ingetrokken.', $html);
		$this->assertStringContainsString('Geachte heer, mevrouw,', $html);
		$this->assertStringContainsString('Wij hebben uw klacht over "uw klacht" ontvangen.', $html);
		$this->assertStringContainsString('<p>niet opgegeven</p>', $html, 'a missing explanation is said, not left blank');

	}//end testAThinComplaintStillReads()

	/**
	 * Markup in the explanation is escaped, not rendered.
	 *
	 * @return void
	 */
	public function testTheExplanationIsEscaped(): void {
		$complaint = self::complaint('dismissed');
		$complaint['motivation'] = '<script>alert(1)</script>';

		$this->assertStringNotContainsString('<script>', $this->render($complaint));

	}//end testTheExplanationIsEscaped()
}//end class
