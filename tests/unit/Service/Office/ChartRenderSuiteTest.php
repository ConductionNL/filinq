<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Office;

use OCA\Filinq\Service\Editing\ChartCodec;
use PHPUnit\Framework\TestCase;

/**
 * An embedded chart renders through a real office suite, measured against a control.
 *
 * The same document is rendered to PDF twice, once WITHOUT the chart (the control)
 * and once with it. A conversion that answers success is not evidence on its own:
 * a suite that skips a part it cannot parse still emits a PDF. Only a difference
 * against the control shows the chart was drawn.
 *
 * Three outcomes, as in AnchorRoundTripTest:
 *  - no suite configured: skipped, and the message says NOT MEASURED;
 *  - the suite refuses or errors: a FAILURE, never a warning or a skip;
 *  - both render: the chart run must be clearly larger than the control.
 *
 * Run it with FILINQ_OFFICE_CONVERT_URL, FILINQ_OFFICE_FIXTURE_DIR and
 * FILINQ_OFFICE_FIXTURE_URL set (see docs/office-suites/onlyoffice.md).
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Office
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-30-document-chart-embedding/tasks.md#4-verify-against-a-real-suite
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ChartRenderSuiteTest extends TestCase {

	/**
	 * The chart drawn in the measured run.
	 *
	 * @var array<string, mixed>
	 */
	private const CHART = [
		'type' => 'bar',
		'title' => 'Toekenning per programma',
		'categories' => ['Zorg', 'Onderwijs', 'Wonen'],
		'series' => [['name' => 'Bedrag', 'values' => [120, 90, 45]]],
	];

	/**
	 * The suite's conversion endpoint.
	 *
	 * @var string
	 */
	private string $serviceUrl = '';

	/**
	 * Resolve the suite endpoint, or declare the measurement not run.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->serviceUrl = (string)getenv('FILINQ_OFFICE_CONVERT_URL');
		if ($this->serviceUrl === '') {
			$this->markTestSkipped(
				message: 'NOT MEASURED: no office suite reachable. '
				. 'Set FILINQ_OFFICE_CONVERT_URL (see docs/office-suites/onlyoffice.md) to run it. '
				. 'This is NOT a pass: whether a suite draws the chart is unanswered in this run.'
			);
		}
	}//end setUp()

	/**
	 * The chart run differs from the control run; a suite error fails the test.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-30-document-chart-embedding/tasks.md#4-verify-against-a-real-suite
	 */
	public function testAnEmbeddedChartRendersAgainstAControl(): void {
		$control = $this->fixtureBytes();
		$embedded = (new ChartCodec())->embedChart(packageBytes: $control, extension: 'docx', chart: self::CHART);

		$without = $this->convert(bytes: $control, label: 'control');
		$with = $this->convert(bytes: $embedded['bytes'], label: 'chart');

		$this->assertStringStartsWith(prefix: '%PDF', string: $without, message: 'the control run did not answer a PDF');
		$this->assertStringStartsWith(prefix: '%PDF', string: $with, message: 'the chart run did not answer a PDF');

		// Measured 30 Nov 2026 on ONLYOFFICE 10.0.0-169 (the PR names the bytes).
		// The margin is deliberately loose: a drawn chart adds its paths and its
		// labels' glyphs, a skipped part adds nothing.
		$this->assertGreaterThan(
			expected: (int)(strlen($without) * 1.2),
			actual: strlen($with),
			message: sprintf(
				'the chart run (%d B) is not clearly larger than the control (%d B): the suite may have skipped the chart part',
				strlen($with),
				strlen($without)
			)
		);
	}//end testAnEmbeddedChartRendersAgainstAControl()

	/**
	 * The control document: a few paragraphs, no chart.
	 *
	 * @return string The package bytes.
	 */
	private function fixtureBytes(): string {
		$word = new \PhpOffice\PhpWord\PhpWord();
		$section = $word->addSection();
		$section->addTitle('Subsidieverdeling 2026', 1);
		$section->addText('The amounts per programme are shown below.');
		$section->addText('Kind regards,');

		$tmp = tempnam(sys_get_temp_dir(), 'chartfx') . '.docx';
		\PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($tmp);
		$bytes = (string)file_get_contents($tmp);
		unlink($tmp);

		return $bytes;
	}//end fixtureBytes()

	/**
	 * Render a .docx to PDF through the suite; any refusal fails the test.
	 *
	 * @param string $bytes The package bytes.
	 * @param string $label Which run this is, for the failure message.
	 *
	 * @return string The PDF bytes.
	 */
	private function convert(string $bytes, string $label): string {
		$hosted = $this->publish(bytes: $bytes);

		$payload = json_encode(
			$this->signed(
				payload: [
					'async' => false,
					'filetype' => 'docx',
					'key' => substr(sha1($bytes . 'pdf'), 0, 16),
					'outputtype' => 'pdf',
					'title' => $label . '.docx',
					'url' => $hosted,
				]
			)
		);

		$context = stream_context_create(
			[
				'http' => [
					'method' => 'POST',
					'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
					'content' => $payload,
					'timeout' => 90,
					'ignore_errors' => true,
				],
			]
		);

		$raw = file_get_contents($this->serviceUrl, false, $context);
		$this->assertIsString(actual: $raw, message: 'the conversion service did not answer the ' . $label . ' run');

		$decoded = json_decode((string)$raw, true);
		$this->assertIsArray(actual: $decoded, message: 'the ' . $label . ' run returned a non-JSON body: ' . (string)$raw);
		$this->assertArrayNotHasKey(key: 'error', array: $decoded, message: 'the suite refused the ' . $label . ' run: ' . (string)$raw);
		$this->assertTrue(condition: ($decoded['endConvert'] ?? false) === true, message: 'the ' . $label . ' run did not finish: ' . (string)$raw);

		$pdf = file_get_contents((string)($decoded['fileUrl'] ?? ''));
		$this->assertIsString(actual: $pdf, message: 'the ' . $label . ' PDF could not be fetched');

		return $pdf;
	}//end convert()

	/**
	 * Add the HS256 token a suite with JWT enabled requires, when FILINQ_OFFICE_JWT_SECRET is set.
	 *
	 * @param array<string, mixed> $payload The conversion request.
	 *
	 * @return array<string, mixed> The request, with a `token` when a secret is configured.
	 */
	private function signed(array $payload): array {
		$secret = (string)getenv('FILINQ_OFFICE_JWT_SECRET');
		if ($secret === '') {
			return $payload;
		}

		$encode = static fn (string $part): string => rtrim(strtr(base64_encode($part), '+/', '-_'), '=');
		$unsigned = $encode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT'])) . '.' . $encode((string)json_encode($payload));

		return $payload + ['token' => $unsigned . '.' . $encode(hash_hmac('sha256', $unsigned, $secret, true))];
	}//end signed()

	/**
	 * Publish bytes at a URL the suite can fetch.
	 *
	 * @param string $bytes The package bytes.
	 *
	 * @return string The URL.
	 */
	private function publish(string $bytes): string {
		$dir = (string)getenv('FILINQ_OFFICE_FIXTURE_DIR');
		$url = (string)getenv('FILINQ_OFFICE_FIXTURE_URL');

		if ($dir === '' || $url === '') {
			$this->markTestSkipped(
				message: 'NOT MEASURED: FILINQ_OFFICE_FIXTURE_DIR / _URL are unset, so the suite '
				. 'has no way to fetch the document. This is NOT a pass.'
			);
		}

		$name = 'chart-' . substr(sha1($bytes), 0, 12) . '.docx';
		file_put_contents(rtrim($dir, '/') . '/' . $name, $bytes);

		return rtrim($url, '/') . '/' . $name;
	}//end publish()
}//end class
