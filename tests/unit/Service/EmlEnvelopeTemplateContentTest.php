<?php

/**
 * Content tests for the bundled EML envelope template.
 *
 * Renders the real eml/email_envelope.twig through the real renderer and
 * asserts what a reader of the assembled PDF page would see: the header
 * block, the body in its preferred form and the empty-body notice.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/pdf-conversion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\TableCellFormatter;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\EmlEnvelopeRenderer;
use OCA\Filinq\Service\EmlStructureReader;
use OCA\Filinq\Service\EmlTemplateLoader;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The envelope HTML for a redacted structure, from the real template.
 */
#[CoversClass(EmlEnvelopeRenderer::class)]
#[UsesClass(EmlTemplateLoader::class)]
#[UsesClass(EmlStructureReader::class)]
#[UsesClass(PdfService::class)]
#[UsesClass(TemplateRenderer::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(CartesianFrame::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartLegendRenderer::class)]
#[UsesClass(ChartSvgRenderer::class)]
#[UsesClass(PieChartRenderer::class)]
#[UsesClass(TableCellFormatter::class)]
#[UsesClass(TableHtmlRenderer::class)]
class EmlEnvelopeTemplateContentTest extends TestCase {

	/**
	 * Render a structure through the real template.
	 *
	 * @param array<string, mixed> $headers      The redacted headers.
	 * @param array<string, mixed> $body         The redacted body parts.
	 * @param array<string, string> $inlineImages The inline-image map.
	 *
	 * @return string The envelope HTML.
	 */
	private function render(array $headers, array $body, array $inlineImages = []): string {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$templates = new TemplateRenderer($logger, new ChartSvgRenderer(), new TableHtmlRenderer());
		$renderer = new EmlEnvelopeRenderer(new PdfService($logger, $templates), $templates, $logger);

		return $renderer->render(
			result: (object)['headers' => $headers, 'body' => (object)$body, 'inlineImages' => $inlineImages],
			options: ['pdfa' => true, 'format' => 'A4']
		);

	}//end render()

	/**
	 * The standard headers, with a Reply-To and a Cc.
	 *
	 * @return array<string, mixed>
	 */
	private function fullHeaders(): array {
		return [
			'from' => '[PERSOON: 1]',
			'replyTo' => '[PERSOON: 4]',
			'to' => ['[PERSOON: 2]', '[PERSOON: 3]'],
			'cc' => ['[PERSOON: 5]'],
			'subject' => 'Bezwaarschrift [PERSOON: 1]',
			'date' => '2026-01-15T09:30:45+00:00',
		];

	}//end fullHeaders()

	/**
	 * The header block lists the Dutch labels in order, with the redacted values and a minute-precision date.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-standard-eml-produces-full-redacted-header-block
	 */
	public function testTheHeaderBlockHasTheLabelsInOrderWithTheRedactedValues(): void {
		$html = $this->render(headers: $this->fullHeaders(), body: ['plain' => 'x', 'html' => null]);

		$positions = [];
		foreach (['Van:', 'Antwoord aan:', 'Aan:', 'Cc:', 'Onderwerp:', 'Datum:'] as $label) {
			$position = strpos($html, '>' . $label . '<');
			$this->assertNotFalse($position, 'Missing label ' . $label);
			$positions[] = $position;
		}

		$sorted = $positions;
		sort($sorted);
		$this->assertSame($sorted, $positions, 'The labels are not in the documented order.');

		$this->assertStringContainsString('<td>[PERSOON: 1]</td>', $html);
		$this->assertStringContainsString('<td>[PERSOON: 4]</td>', $html);
		$this->assertStringContainsString('<td>[PERSOON: 2], [PERSOON: 3]</td>', $html);
		$this->assertStringContainsString('<td>[PERSOON: 5]</td>', $html);
		$this->assertStringContainsString('<td>Bezwaarschrift [PERSOON: 1]</td>', $html);
		$this->assertMatchesRegularExpression('/<td>\d{4}-\d{2}-\d{2} \d{2}:\d{2}<\/td>/', $html);
		$this->assertStringNotContainsString('09:30:45', $html);

	}//end testTheHeaderBlockHasTheLabelsInOrderWithTheRedactedValues()

	/**
	 * Without a Reply-To and a Cc the header block has neither line.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-reply-to-and-cc-omitted-from-rendering-when-empty
	 */
	public function testAnEmptyReplyToAndCcAreLeftOut(): void {
		$headers = ($this->fullHeaders() + []);
		$headers['replyTo'] = '';
		$headers['cc'] = [];

		$html = $this->render(headers: $headers, body: ['plain' => 'x', 'html' => null]);

		$this->assertStringNotContainsString('Antwoord aan:', $html);
		$this->assertStringNotContainsString('>Cc:<', $html);
		$this->assertStringContainsString('>Van:<', $html);
		$this->assertStringContainsString('>Aan:<', $html);

	}//end testAnEmptyReplyToAndCcAreLeftOut()

	/**
	 * Given both parts, the redacted HTML is rendered with its markup and the plain part is not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-redacted-html-body-rendered-when-present
	 */
	public function testTheRedactedHtmlBodyIsPreferredAndKeepsItsMarkup(): void {
		$html = $this->render(
			headers: $this->fullHeaders(),
			body: ['plain' => 'PLAIN-ONLY-TEXT', 'html' => '<p>Beste <b>[PERSOON: 1]</b></p>']
		);

		$this->assertStringContainsString('<p>Beste <b>[PERSOON: 1]</b></p>', $html);
		$this->assertStringNotContainsString('PLAIN-ONLY-TEXT', $html);
		$this->assertStringNotContainsString('<pre>', $html);

	}//end testTheRedactedHtmlBodyIsPreferredAndKeepsItsMarkup()

	/**
	 * With only a plain part, the body is one pre block that keeps the line breaks and escapes markup.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-redacted-plain-text-fallback-when-only-plain-exists
	 */
	public function testAPlainOnlyBodyIsAPreBlockThatKeepsItsLineBreaks(): void {
		$html = $this->render(
			headers: $this->fullHeaders(),
			body: ['plain' => "Beste [PERSOON: 1],\n\nGroet <b>[PERSOON: 2]</b>", 'html' => null]
		);

		$this->assertStringContainsString("<pre>Beste [PERSOON: 1],\n\nGroet &lt;b&gt;[PERSOON: 2]&lt;/b&gt;</pre>", $html);

	}//end testAPlainOnlyBodyIsAPreBlockThatKeepsItsLineBreaks()

	/**
	 * With no body at all, the notice that the message has no body is shown.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-empty-body-result-shows-a-placeholder
	 */
	public function testAnEmptyBodyShowsTheNoBodyNotice(): void {
		$html = $this->render(headers: $this->fullHeaders(), body: ['plain' => null, 'html' => '  ']);

		$this->assertStringContainsString('(Bericht zonder body', $html);
		$this->assertStringContainsString('eml-empty-body', $html);
		$this->assertStringNotContainsString('<pre>', $html);

	}//end testAnEmptyBodyShowsTheNoBodyNotice()

	/**
	 * An inline image is inlined from the redacted map as a data URI of its sniffed type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-inline-image-resolved-from-the-redacted-map
	 */
	public function testAnInlineImageSrcBecomesADataUriFromTheRedactedMap(): void {
		$png = base64_decode(
			'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
		);
		$html = $this->render(
			headers: $this->fullHeaders(),
			body: ['plain' => null, 'html' => '<p>Logo: <img src="cid:logo@example"></p>'],
			inlineImages: ['logo@example' => $png]
		);

		$this->assertStringContainsString('src="data:image/png;base64,' . base64_encode($png) . '"', $html);
		$this->assertStringNotContainsString('cid:logo@example', $html);

	}//end testAnInlineImageSrcBecomesADataUriFromTheRedactedMap()
}//end class
