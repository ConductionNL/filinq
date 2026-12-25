<?php

/**
 * EML PDF Assembly Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Assembles a single PDF/A-3b document from OpenRegister's *redacted*
 * anonymise-EML result (an {@see \OCA\OpenRegister\Service\File\AnonymisedEmlStructure}).
 *
 * Architecture: OpenRegister redacts every component (headers, body,
 * attachment bytes, inline images); this service ONLY assembles the
 * already-redacted result into a PDF. It performs NO redaction itself,
 * embeds NO original bytes, and embeds NO redacted bytes as PDF/A-3 file
 * attachments — renderable redacted attachments are rendered as appended
 * pages via the existing conversion cascade, and un-anonymisable /
 * non-renderable / oversize attachments become placeholder pages only.
 *
 * This class orchestrates; the work is split across three collaborators in
 * the same namespace: {@see EmlEnvelopeRenderer} (headers + body),
 * {@see EmlAttachmentRenderer} (dividers + attachment pages) and, beneath
 * them, {@see EmlStructureReader} / {@see EmlTemplateLoader}.
 *
 * See openspec/changes/eml-pdf-assembly/design.md (D1–D11).
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\ConversionFailedException;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds a PDF/A-3b from a redacted EML structure.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 */
class EmlPdfAssemblyService {

	/**
	 * App identifier used for IAppConfig reads.
	 */
	private const APP_ID = 'filinq';

	/**
	 * Config key: when false, only the redacted envelope renders; renderable
	 * attachments are not appended as pages. Default true.
	 */
	private const KEY_APPEND_PAGES = 'filinq.conversion.eml.append_attachment_pages';

	/**
	 * Config key: redacted attachments larger than this (bytes) get a
	 * placeholder page. Default 26214400 (25 MB).
	 */
	private const KEY_MAX_SIZE = 'filinq.conversion.eml.max_attachment_render_size_bytes';

	/**
	 * Default value for the max-render-size config key (25 MB).
	 */
	private const DEFAULT_MAX_SIZE = 26214400;

	/**
	 * Renders the redacted envelope (headers + body) of a structure.
	 *
	 * @var EmlEnvelopeRenderer
	 */
	private readonly EmlEnvelopeRenderer $envelopeRenderer;

	/**
	 * Renders dividers and redacted attachment pages.
	 *
	 * @var EmlAttachmentRenderer
	 */
	private readonly EmlAttachmentRenderer $attachmentRenderer;

	/**
	 * Constructor.
	 *
	 * Renderable redacted attachment bytes are rendered within the shared mPDF
	 * instance: PDF via FPDI import, images inline as data URIs, text in a
	 * `<pre>` block, Word-family via PhpWord's HTML writer (the same engine
	 * `PhpWordBackend` uses), and nested EML by recursion. The cascade
	 * backends are NOT injected here — they operate on `OCP\Files\File` nodes,
	 * not the raw redacted bytes this service holds, so reusing the PhpWord
	 * engine directly is the clean path (see DEFERRED_QUESTIONS).
	 *
	 * The two renderers are injected; the null defaults keep the historical
	 * four-argument signature usable, in which case equivalent renderers are
	 * built from the same dependencies.
	 *
	 * @param PdfService $pdfService Shared mPDF/PDF-A configuration.
	 * @param TemplateRenderer $templateRenderer Sandboxed Twig renderer.
	 * @param IAppConfig $appConfig Tenant configuration provider.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param EmlEnvelopeRenderer|null $envelopeRenderer Envelope renderer; built from the above when null.
	 * @param EmlAttachmentRenderer|null $attachmentRenderer Attachment renderer; built from the above when null.
	 */
	public function __construct(
		private readonly PdfService $pdfService,
		TemplateRenderer $templateRenderer,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		?EmlEnvelopeRenderer $envelopeRenderer = null,
		?EmlAttachmentRenderer $attachmentRenderer = null,
	) {
		$this->envelopeRenderer = ($envelopeRenderer ?? new EmlEnvelopeRenderer(
			$pdfService,
			$templateRenderer,
			$logger
		));

		$this->attachmentRenderer = ($attachmentRenderer ?? new EmlAttachmentRenderer(
			$pdfService,
			$templateRenderer,
			$appConfig,
			$logger
		));

	}//end __construct()

	/**
	 * Assemble a PDF/A-3b from a redacted EML structure and return its bytes.
	 *
	 * The caller writes the returned bytes to Nextcloud Files (mirroring the
	 * cascade's `_anonymized` naming). Returning bytes — rather than a File —
	 * keeps this service free of filesystem coupling and lets nested EML
	 * attachments be rendered inline within the same mPDF document.
	 *
	 * @param object $result OR's AnonymisedEmlStructure (redacted).
	 * @param string|null $sourceFilename Original .eml filename, for the PDF title.
	 *
	 * @return string PDF/A-3b binary content.
	 *
	 * @throws ConversionFailedException When no output can be produced.
	 *
	 * @spec openspec/changes/archive/2026-06-14-eml-pdf-assembly/tasks.md
	 */
	public function assemble(object $result, ?string $sourceFilename = null): string {
		$options = [
			'pdfa' => true,
			'format' => 'A4',
			'title' => $this->deriveTitle(result: $result, sourceFilename: $sourceFilename),
		];

		$mpdf = $this->createEngine(options: $options);

		$this->renderStructure(
			run: new EmlRenderRun(
				mpdf: $mpdf,
				options: $options,
				appendPages: $this->shouldAppendPages(),
				maxSize: $this->maxAttachmentSize(),
				isRoot: true
			),
			result: $result
		);

		return $this->emit(mpdf: $mpdf);
	}//end assemble()

	/**
	 * Create the mPDF instance the whole structure renders into.
	 *
	 * @param array<string, mixed> $options PDF/A, page format and title.
	 *
	 * @return \Mpdf\Mpdf The engine.
	 *
	 * @throws ConversionFailedException When the engine cannot be created.
	 *
	 * @spec openspec/changes/archive/2026-06-14-eml-pdf-assembly/tasks.md
	 */
	private function createEngine(array $options): \Mpdf\Mpdf {
		try {
			return $this->pdfService->createMpdfInstance(options: $options);
		} catch (Throwable $e) {
			throw $this->assemblyFailure(
				text: [
					'log' => '[EmlPdfAssemblyService] Failed to create mPDF instance',
					'message' => 'EML assembly could not initialise the PDF engine: ' . $e->getMessage(),
					'reason' => 'mPDF init failed: ' . $e->getMessage(),
				],
				previous: $e
			);
		}
	}//end createEngine()

	/**
	 * The assembled PDF bytes.
	 *
	 * @param \Mpdf\Mpdf $mpdf The engine holding the rendered structure.
	 *
	 * @return string PDF/A-3b binary content.
	 *
	 * @throws ConversionFailedException When the output fails or is empty.
	 *
	 * @spec openspec/changes/archive/2026-06-14-eml-pdf-assembly/tasks.md
	 */
	private function emit(\Mpdf\Mpdf $mpdf): string {
		try {
			$bytes = $mpdf->Output(name: '', dest: \Mpdf\Output\Destination::STRING_RETURN);
		} catch (Throwable $e) {
			throw $this->assemblyFailure(
				text: [
					'log' => '[EmlPdfAssemblyService] mPDF Output failed',
					'message' => 'EML assembly failed to emit the PDF: ' . $e->getMessage(),
					'reason' => 'mPDF Output failed: ' . $e->getMessage(),
				],
				previous: $e
			);
		}

		if (is_string($bytes) === false || $bytes === '') {
			throw $this->assemblyFailure(
				text: ['message' => 'EML assembly produced empty PDF output.', 'reason' => 'mPDF Output returned empty']
			);
		}

		return $bytes;
	}//end emit()

	/**
	 * The failure of the one eml attempt, logged when it has a cause.
	 *
	 * @param array{message: string, reason: string, log?: string} $text     The exception message, the
	 *                                                                       attempt reason and the log line.
	 * @param Throwable|null                                         $previous The cause, if any.
	 *
	 * @return ConversionFailedException The exception to throw.
	 *
	 * @spec openspec/changes/archive/2026-06-14-eml-pdf-assembly/tasks.md
	 */
	private function assemblyFailure(array $text, ?Throwable $previous = null): ConversionFailedException {
		if ($previous !== null) {
			$this->logger->error(
				(string)($text['log'] ?? ''),
				['exception' => get_class($previous), 'message' => $previous->getMessage()]
			);
		}

		return new ConversionFailedException(
			message: $text['message'],
			attempts: [['name' => 'eml', 'available' => true, 'supports' => true, 'reason' => $text['reason']]],
			previous: $previous
		);
	}//end assemblyFailure()

	/**
	 * Render one EML structure (envelope + attachments) into the shared mPDF
	 * instance. Recurses for nested EML attachments.
	 *
	 * @param EmlRenderRun $run The engine, options and attachment settings, and whether this is the outermost message.
	 * @param object $result AnonymisedEmlStructure to render.
	 *
	 * @return void
	 */
	private function renderStructure(EmlRenderRun $run, object $result): void {
		$mpdf = $run->mpdf;
		$envelopeHtml = $this->envelopeRenderer->render(result: $result, options: $run->options);

		try {
			if ($run->isRoot === false) {
				$mpdf->AddPage();
			}

			$mpdf->WriteHTML(html: $envelopeHtml);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[EmlPdfAssemblyService] Envelope WriteHTML failed; rendering minimal envelope',
				['exception' => get_class($e), 'message' => $e->getMessage()]
			);
			$this->envelopeRenderer->writeMinimal(mpdf: $mpdf, result: $result, options: $run->options, addPage: false);
		}

		$index = 0;
		foreach ($this->attachmentRenderer->attachmentsOf(result: $result) as $attachment) {
			$index++;
			$this->renderAttachment(
				run: $run,
				meta: ($this->attachmentRenderer->metaOf(attachment: $attachment) + ['index' => $index])
			);
		}

	}//end renderStructure()

	/**
	 * Render a single redacted attachment: either appended rendered pages
	 * (renderable + within cap + append enabled) or a placeholder page.
	 *
	 * The guards below are ordered exactly as the decision table in
	 * design.md D6: "no anonymiser" wins over "nested EML", which wins over
	 * "no redacted bytes".
	 *
	 * @param EmlRenderRun $run The engine, options and attachment settings.
	 * @param array<string, mixed> $meta Attachment metadata from `EmlAttachmentRenderer::metaOf()`
	 *                                   plus its 1-based `index`.
	 *
	 * @return void
	 */
	private function renderAttachment(EmlRenderRun $run, array $meta): void {
		// Unsupported (no anonymiser) → placeholder, no content.
		if ($meta['unsupported'] === true && $meta['nestedEml'] === null) {
			$this->writePlaceholder(run: $run, divider: ['size' => null, 'variant' => 'unsupported'] + $meta);
			return;
		}

		// Nested EML: recurse on the redacted nested result when present;
		// otherwise (depth cap reached / no nested result) a placeholder.
		if ($meta['mimeType'] === 'message/rfc822') {
			$this->renderNestedEml(run: $run, meta: $meta);
			return;
		}

		// No redacted bytes available → placeholder (unsupported-shaped).
		if (is_string($meta['redacted']) === false) {
			$this->writePlaceholder(run: $run, divider: ['size' => null, 'variant' => 'unsupported'] + $meta);
			return;
		}

		$this->renderRedactedBytes(run: $run, meta: $meta);

	}//end renderAttachment()

	/**
	 * Render a nested `message/rfc822` attachment: divider plus the recursed
	 * redacted structure, or a depth-limit placeholder when OR supplied none.
	 *
	 * @param EmlRenderRun $run The engine, options and attachment settings.
	 * @param array<string, mixed> $meta Attachment metadata plus its 1-based `index`.
	 *
	 * @return void
	 */
	private function renderNestedEml(EmlRenderRun $run, array $meta): void {
		if (is_object($meta['nestedEml']) === false) {
			$this->writePlaceholder(run: $run, divider: ['size' => null, 'variant' => 'depth_limit'] + $meta);
			return;
		}

		$this->writePlaceholder(run: $run, divider: ['size' => null, 'variant' => 'default'] + $meta);
		$this->renderStructure(run: $run->nested(), result: $meta['nestedEml']);

	}//end renderNestedEml()

	/**
	 * Render an attachment that carries redacted bytes: a placeholder when it
	 * is oversize or non-renderable, otherwise a divider plus its pages.
	 *
	 * @param EmlRenderRun $run The engine, options and attachment settings.
	 * @param array<string, mixed> $meta Attachment metadata plus its 1-based `index`.
	 *
	 * @return void
	 */
	private function renderRedactedBytes(EmlRenderRun $run, array $meta): void {
		$size = strlen((string)$meta['redacted']);

		// Append disabled → render nothing for renderable attachments.
		// Placeholders above still appear because they carry no content.
		if ($run->appendPages === false) {
			return;
		}

		// Oversize or non-renderable → a placeholder only; renderable → a
		// divider, then the rendered pages from the REDACTED bytes.
		$variant = $this->dividerVariant(run: $run, meta: $meta);
		$this->writePlaceholder(run: $run, divider: ['size' => $size, 'variant' => $variant] + $meta);
		if ($variant !== 'default') {
			return;
		}

		$this->renderPages(run: $run, meta: $meta);

	}//end renderRedactedBytes()

	/**
	 * Render the pages of a renderable attachment from its redacted bytes; a failed render becomes a placeholder.
	 *
	 * @param EmlRenderRun         $run  The render run.
	 * @param array<string, mixed> $meta The attachment, its redacted bytes under `redacted`.
	 *
	 * @return void
	 */
	private function renderPages(EmlRenderRun $run, array $meta): void {
		try {
			$this->attachmentRenderer->renderBytes(
				mpdf: $run->mpdf,
				attachment: ['bytes' => (string)$meta['redacted'], 'mimeType' => $meta['mimeType'], 'filename' => $meta['filename']],
				options: $run->options
			);
		} catch (Throwable $e) {
			$this->logRenderFailure(meta: $meta, failure: $e);
			$this->writePlaceholder(run: $run, divider: ['size' => strlen((string)$meta['redacted']), 'variant' => 'render_failed'] + $meta);
		}//end try

	}//end renderPages()

	/**
	 * Log that an attachment could not be rendered and a placeholder is used instead.
	 *
	 * @param array<string, mixed> $meta    The attachment.
	 * @param Throwable            $failure What went wrong.
	 *
	 * @return void
	 */
	private function logRenderFailure(array $meta, Throwable $failure): void {
		$this->logger->warning(
			'[EmlPdfAssemblyService] Attachment render failed; placeholder used',
			[
				'index' => $meta['index'],
				'mimeType' => $meta['mimeType'],
				'exception' => get_class($failure),
				'message' => $failure->getMessage(),
			]
		);

	}//end logRenderFailure()

	/**
	 * Which divider an attachment with redacted bytes gets: too_large, non_renderable, or default (rendered).
	 *
	 * @param EmlRenderRun         $run  The attachment settings (maxSize).
	 * @param array<string, mixed> $meta The attachment: redacted bytes and mimeType.
	 *
	 * @return string The divider variant.
	 */
	private function dividerVariant(EmlRenderRun $run, array $meta): string {
		if (strlen((string)$meta['redacted']) > $run->maxSize) {
			return 'too_large';
		}

		if ($this->attachmentRenderer->isRenderable(mimeType: $meta['mimeType']) === false) {
			return 'non_renderable';
		}

		return 'default';

	}//end dividerVariant()

	/**
	 * Write one divider/placeholder page for an attachment.
	 *
	 * @param EmlRenderRun $run The run whose engine the page is written to.
	 * @param array<string, mixed> $divider Attachment metadata with its `index`, the `size`
	 *                                      in bytes (or null) and the divider `variant`.
	 *
	 * @return void
	 */
	private function writePlaceholder(EmlRenderRun $run, array $divider): void {
		$this->attachmentRenderer->writeDivider(mpdf: $run->mpdf, divider: $divider);

	}//end writePlaceholder()

	/**
	 * Derive the PDF title from the source filename or the redacted subject.
	 *
	 * @param object $result AnonymisedEmlStructure.
	 * @param string|null $sourceFilename Original .eml filename.
	 *
	 * @return string PDF title.
	 */
	private function deriveTitle(object $result, ?string $sourceFilename): string {
		if ($sourceFilename !== null && trim($sourceFilename) !== '') {
			$dot = strrpos($sourceFilename, '.');
			if ($dot === false) {
				return $sourceFilename;
			}

			return substr($sourceFilename, 0, $dot);
		}

		$subject = $this->envelopeRenderer->subjectOf(result: $result);
		if ($subject !== '') {
			return $subject;
		}

		return 'E-mail';
	}//end deriveTitle()

	/**
	 * Whether renderable attachments should be appended (config-driven).
	 *
	 * @return bool
	 */
	private function shouldAppendPages(): bool {
		$value = $this->appConfig->getValueString(self::APP_ID, self::KEY_APPEND_PAGES, 'true');
		return $value !== 'false';
	}//end shouldAppendPages()

	/**
	 * Resolve the max-attachment-render-size config (positive integer).
	 *
	 * @return int Size in bytes.
	 */
	private function maxAttachmentSize(): int {
		$value = (int)$this->appConfig->getValueString(
			self::APP_ID,
			self::KEY_MAX_SIZE,
			(string)self::DEFAULT_MAX_SIZE
		);
		if ($value <= 0) {
			return self::DEFAULT_MAX_SIZE;
		}

		return $value;
	}//end maxAttachmentSize()
}//end class
