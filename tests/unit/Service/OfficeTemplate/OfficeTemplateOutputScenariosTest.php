<?php

/**
 * The ODF and HTML outputs of an office template are LibreOffice conversions
 * of the filled DOCX, so the resolved data is in the bytes that get converted.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\OfficeTemplate\MergeTagReader;
use OCA\Filinq\Service\OfficeTemplate\OfficeBlockItems;
use OCA\Filinq\Service\OfficeTemplate\OfficeFillRun;
use OCA\Filinq\Service\OfficeTemplate\OfficeSourceStore;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateFiller;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateRenderer;
use OCA\Filinq\Service\OfficeTemplate\TextFragmentService;
use OCA\Filinq\Service\PdfConversionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/OfficeFixtures.php';

#[CoversClass(OfficeTemplateRenderer::class)]
#[UsesClass(OfficeTemplateFiller::class)]
#[UsesClass(OfficeFillRun::class)]
#[UsesClass(OfficeBlockItems::class)]
#[UsesClass(MergeTagReader::class)]
class OfficeTemplateOutputScenariosTest extends TestCase {

	/**
	 * The stored sources.
	 *
	 * @var OfficeSourceStore&MockObject
	 */
	private OfficeSourceStore&MockObject $store;

	/**
	 * LibreOffice.
	 *
	 * @var LibreOfficeHeadlessBackend&MockObject
	 */
	private LibreOfficeHeadlessBackend&MockObject $libreOffice;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = $this->createMock(OfficeSourceStore::class);
		$this->store->method('read')->willReturn(OfficeFixtures::docx(paragraphs: ['Geachte ${aanvrager.naam},']));
		$this->libreOffice = $this->createMock(LibreOfficeHeadlessBackend::class);
	}//end setUp()

	/**
	 * ODF output converts the filled DOCX (data resolved) to an .odt.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-odf-output
	 */
	public function testOdfIsTheFilledDocxConvertedToOdt(): void {
		$seen = [];
		$this->libreOffice->method('convertDocument')->willReturnCallback(
			static function (string $bytes, string $fromExtension, string $toExtension) use (&$seen): string {
				$seen = [(new MergeTagReader())->text(docx: $bytes), $fromExtension, $toExtension];
				return 'ODT-BYTES';
			}
		);

		$out = $this->render(format: 'odf');

		$this->assertSame('ODT-BYTES', $out['content']);
		$this->assertSame(['Geachte Piet,', 'docx', 'odt'], $seen);
	}//end testOdfIsTheFilledDocxConvertedToOdt()

	/**
	 * HTML output converts the filled DOCX, so the resolved data is in the input.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-office-template-delivers-html-via-docxhtml
	 */
	public function testHtmlIsDerivedFromTheFilledDocxWithTheResolvedData(): void {
		$seen = [];
		$this->libreOffice->method('convertDocument')->willReturnCallback(
			static function (string $bytes, string $fromExtension, string $toExtension) use (&$seen): string {
				$seen = [(new MergeTagReader())->text(docx: $bytes), $fromExtension, $toExtension];
				return '<html>Geachte Piet,</html>';
			}
		);

		$out = $this->render(format: 'html');

		$this->assertSame('<html>Geachte Piet,</html>', $out['content']);
		$this->assertSame(['Geachte Piet,', 'docx', 'html'], $seen);
	}//end testHtmlIsDerivedFromTheFilledDocxWithTheResolvedData()

	/**
	 * Render the template with one applicant.
	 *
	 * @param string $format The output format.
	 *
	 * @return array<string, mixed> The render result.
	 */
	private function render(string $format): array {
		$renderer = new OfficeTemplateRenderer(
			store: $this->store,
			filler: new OfficeTemplateFiller(),
			fragments: $this->createMock(TextFragmentService::class),
			reader: new MergeTagReader(),
			pdf: $this->createMock(PdfConversionService::class),
			libreOffice: $this->libreOffice
		);
		return $renderer->render(template: ['templateType' => 'office', 'sourceFileId' => 1], data: ['aanvrager' => ['naam' => 'Piet']], format: $format);
	}//end render()
}//end class
