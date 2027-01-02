<?php

/**
 * A document with an embedded chart renders larger than the same document without it.
 *
 * Change: openspec/changes/archive/2026-11-30-document-chart-embedding.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Editing;

use OCA\Filinq\Service\Editing\ChartCodec;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Renders one document through a real office suite with and without a chart and compares the PDFs.
 *
 * A conversion that succeeds proves nothing about the chart, because a suite that skips an
 * unparseable part still writes output. So the test compares the two renderings, and it fails
 * outright when the suite reports an error or writes no file. It is skipped when no suite is installed.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 *
 * @spec openspec/specs/document-chart-embedding/spec.md#scenario-the-rendered-output-grows-because-the-chart-is-drawn
 */
#[CoversClass(ChartCodec::class)]
final class ChartRenderedOutputTest extends TestCase {

	/**
	 * The chart that is embedded.
	 */
	private const CHART = [
		'type' => 'bar',
		'title' => 'Toekenning per programma',
		'categories' => ['Zorg', 'Onderwijs', 'Wonen', 'Cultuur', 'Sport'],
		'series' => [['name' => 'Bedrag', 'values' => [120, 90, 45, 70, 30]]],
	];

	/**
	 * The office suite binary, or an empty string when none is installed.
	 *
	 * @var string
	 */
	private string $suite = '';

	/**
	 * The directory the test writes into.
	 *
	 * @var string
	 */
	private string $workDir = '';

	/**
	 * Find the suite and make the work directory.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		foreach (['soffice', 'libreoffice'] as $binary) {
			$found = trim((string) shell_exec('command -v ' . $binary . ' 2>/dev/null'));
			if ($found !== '') {
				$this->suite = $found;
				break;
			}
		}

		if ($this->suite === '') {
			$this->markTestSkipped(message: 'No office suite (soffice) is installed, so nothing can be rendered.');
		}

		$this->workDir = sys_get_temp_dir() . '/chart-render-' . bin2hex(random_bytes(6));
		mkdir($this->workDir);

	}//end setUp()

	/**
	 * Remove the work directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->workDir !== '') {
			$entries = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($this->workDir, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			foreach ($entries as $entry) {
				if ($entry->isDir() === true) {
					rmdir($entry->getPathname());
					continue;
				}

				unlink($entry->getPathname());
			}

			rmdir($this->workDir);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * The output that carries the chart is materially larger, and a suite error fails the run.
	 *
	 * @return void
	 */
	public function testTheRenderedOutputGrowsBecauseTheChartIsDrawn(): void {
		$plain = $this->docx();
		$charted = (new ChartCodec())->embedChart($plain, 'docx', self::CHART)['bytes'];

		$plainSize = $this->render(name: 'plain', bytes: $plain);
		$chartedSize = $this->render(name: 'charted', bytes: $charted);

		$this->assertGreaterThan(
			minimum: ($plainSize * 1.05),
			actual: $chartedSize,
			message: 'the output carrying the chart must be materially larger than the one without it'
		);

	}//end testTheRenderedOutputGrowsBecauseTheChartIsDrawn()

	/**
	 * Render a document to PDF and return the size of the output.
	 *
	 * @param string $name  The file name stem.
	 * @param string $bytes The docx bytes.
	 *
	 * @return int The PDF size in bytes.
	 */
	private function render(string $name, string $bytes): int {
		$source = $this->workDir . '/' . $name . '.docx';
		file_put_contents($source, $bytes);

		$command = sprintf(
			'%s -env:UserInstallation=file://%s/profile --headless --convert-to pdf --outdir %s %s 2>&1',
			escapeshellarg($this->suite),
			escapeshellarg($this->workDir),
			escapeshellarg($this->workDir),
			escapeshellarg($source)
		);
		$output = [];
		$status = 0;
		exec($command, $output, $status);

		$this->assertSame(expected: 0, actual: $status, message: 'the suite must not report an error: ' . implode(' ', $output));

		$pdf = $this->workDir . '/' . $name . '.pdf';
		$this->assertFileExists(filename: $pdf, message: 'the suite must write the rendering: ' . implode(' ', $output));

		return (int) filesize($pdf);

	}//end render()

	/**
	 * Build a minimal docx package the suite can open.
	 *
	 * @return string The package bytes.
	 */
	private function docx(): string {
		$entries = [
			'[Content_Types].xml' => '<?xml version="1.0"?><Types '
				. 'xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
				. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
				. '<Default Extension="xml" ContentType="application/xml"/>'
				. '<Override PartName="/word/document.xml" '
				. 'ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
				. '</Types>',
			'_rels/.rels' => '<?xml version="1.0"?><Relationships '
				. 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
				. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" '
				. 'Target="word/document.xml"/></Relationships>',
			'word/document.xml' => '<?xml version="1.0"?><w:document '
				. 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
				. '<w:p><w:r><w:t>Intro paragraph</w:t></w:r></w:p>'
				. '<w:p><w:r><w:t>Second paragraph</w:t></w:r></w:p>'
				. '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/></w:sectPr></w:body></w:document>',
			'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships '
				. 'xmlns="http://schemas.openxmlformats.org/package/2006/relationships"></Relationships>',
		];

		$path = $this->workDir . '/fixture.docx';
		$zip = new ZipArchive();
		$zip->open($path, ZipArchive::CREATE);
		foreach ($entries as $name => $contents) {
			$zip->addFromString($name, $contents);
		}

		$zip->close();

		$bytes = (string) file_get_contents($path);
		unlink($path);

		return $bytes;

	}//end docx()
}//end class
