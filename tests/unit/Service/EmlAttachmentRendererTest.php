<?php

/**
 * Unit tests for EmlAttachmentRenderer::isRenderable: which attachments become appended pages.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\EmlAttachmentRenderer;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\TemplateRenderer;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * PDFs, images, word-processor files and text render; other types do not.
 */
#[CoversClass(EmlAttachmentRenderer::class)]
class EmlAttachmentRendererTest extends TestCase {

	/**
	 * MIME types and whether they render.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function mimes(): array {
		return [
			'pdf' => ['application/pdf', true],
			'png' => ['image/png', true],
			'webp' => ['image/webp', true],
			'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', true],
			'odt' => ['application/vnd.oasis.opendocument.text', true],
			'rtf' => ['text/rtf', true],
			'plain text' => ['text/plain', true],
			'zip' => ['application/zip', false],
			'svg' => ['image/svg+xml', false],
		];
	}//end mimes()

	/**
	 * Whether a MIME type renders as appended pages.
	 *
	 * @param string $mime       The MIME type.
	 * @param bool   $renderable Whether it renders.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('mimes')]
	public function testWhichAttachmentsRender(string $mime, bool $renderable): void {
		$renderer = new EmlAttachmentRenderer(
			$this->createMock(PdfService::class),
			$this->createMock(TemplateRenderer::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame($renderable, $renderer->isRenderable(mimeType: $mime));
	}//end testWhichAttachmentsRender()
}//end class
