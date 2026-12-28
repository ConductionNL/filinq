<?php

/**
 * On a bare install, which backend of the real cascade order takes an ODT or an HTML input.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Conversion
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pdf-conversion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Conversion;

use OCA\Filinq\Service\Conversion\ConversionBackendInterface;
use OCA\Filinq\Service\Conversion\EmlBackend;
use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\Conversion\MpdfBackend;
use OCA\Filinq\Service\Conversion\OfficeAppBackend;
use OCA\Filinq\Service\Conversion\PhpWordBackend;
use OCA\Filinq\Service\Conversion\TcLibPdfBackend;
use OCA\Filinq\Service\PdfService;
use OCP\IAppConfig;
use OCP\ITempManager;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * With no Office app and no LibreOffice, the first backend in cascade order that is available and
 * can handle the input takes it.
 */
#[CoversNothing]
class BareInstallCascadeOrderTest extends TestCase {

	/**
	 * The cascade in registration order, with the Office app and LibreOffice absent.
	 *
	 * @return array<int, ConversionBackendInterface>
	 */
	private function bareInstallCascade(): array {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);
		$config->method('getValueBool')->willReturnArgument(2);
		$pdf = $this->createMock(PdfService::class);
		$logger = $this->createMock(LoggerInterface::class);

		$office = $this->createMock(OfficeAppBackend::class);
		$office->method('isAvailable')->willReturn(false);
		$libre = $this->createMock(LibreOfficeHeadlessBackend::class);
		$libre->method('isAvailable')->willReturn(false);
		$eml = $this->createMock(EmlBackend::class);
		$eml->method('canHandle')->willReturn(false);

		return [
			$office,
			$libre,
			new PhpWordBackend(appConfig: $config, tempManager: $this->createMock(ITempManager::class), pdfService: $pdf, logger: $logger),
			new TcLibPdfBackend(pdfService: $pdf, appConfig: $config, logger: $logger),
			new MpdfBackend(pdfService: $pdf, appConfig: $config, logger: $logger),
			$eml,
		];
	}//end bareInstallCascade()

	/**
	 * The name of the first backend that would convert the input.
	 *
	 * @param string $mime      MIME type.
	 * @param string $extension Extension.
	 *
	 * @return string|null The backend class, or null when none takes it.
	 */
	private function firstHandler(string $mime, string $extension): ?string {
		foreach ($this->bareInstallCascade() as $backend) {
			if ($backend->isAvailable() === true && $backend->canHandle($mime, $extension) === true) {
				return $backend::class;
			}
		}

		return null;
	}//end firstHandler()

	/**
	 * An ODT on a bare install is converted by PhpWord and mPDF.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-phpword-wins-for-odt-on-bare-install
	 */
	public function testAnOdtOnABareInstallGoesToPhpWord(): void {
		$this->assertSame(
			expected: PhpWordBackend::class,
			actual: $this->firstHandler(mime: 'application/vnd.oasis.opendocument.text', extension: 'odt')
		);
	}//end testAnOdtOnABareInstallGoesToPhpWord()

	/**
	 * HTML on a bare install is taken by PhpWord (earlier in the order), which can also read it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md#scenario-mpdf-handles-html-directly
	 */
	public function testHtmlOnABareInstallIsTakenByTheEarliestCapableBackend(): void {
		$this->assertContains(
			needle: $this->firstHandler(mime: 'text/html', extension: 'html'),
			haystack: [PhpWordBackend::class, MpdfBackend::class, TcLibPdfBackend::class]
		);
		$this->assertSame(
			expected: PhpWordBackend::class,
			actual: $this->firstHandler(mime: 'text/html', extension: 'html'),
			message: 'PhpWord appears earlier in the cascade than the direct mPDF backends.'
		);
	}//end testHtmlOnABareInstallIsTakenByTheEarliestCapableBackend()
}//end class
