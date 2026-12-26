<?php

/**
 * Report Render Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Implements the external, slug-addressed render contract
 * (`POST /api/v1/documents/render` and `.../render/batch`) that other
 * Conduction apps call to turn ad-hoc data into a stored, school-styled
 * PDF, without needing to know filinq's internal template UUIDs,
 * registers, or schemas. Composes the existing `TemplateSlugResolver` (slug
 * resolution), `DocumentRenderPipeline` (huisstijl + Twig render),
 * `Pdfa3ConversionService` (print-quality output), and
 * `DocumentStorageService` (Files storage) — no new rendering engine.
 *
 * learniq's `ReportCardPdfDelegationService` already POSTs this exact
 * contract (`templateSlug`, ad-hoc data, expects `{documentRef}` back);
 * this service is the filinq-side implementation of what it calls a
 * "proposed, not-yet-verified" endpoint.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Kernel\Contracts\ReportRenderServiceInterface;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

/**
 * Resolves a template by slug, renders ad-hoc data through the existing
 * huisstijl/PDF pipeline, and stores the result (single document or a
 * ZIP of a batch).
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 */
class ReportRenderService implements ReportRenderServiceInterface {

	/**
	 * App-config key for the fallback Files-storage owner used when a
	 * request omits `userId`.
	 *
	 * @var string
	 */
	private const CFG_STORAGE_USER = 'report_render_storage_user';

	/**
	 * Base folder (within the storage user's Files) that rendered reports
	 * and batch ZIPs are stored under.
	 *
	 * @var string
	 */
	private const STORAGE_FOLDER = 'DocuDesk/Rendered Reports';

	/**
	 * The log line of a batch item that failed to render.
	 *
	 * @var string
	 */
	private const BATCH_ITEM_FAILED = '[ReportRenderService] Batch item {index} failed to render: {msg}';

	/**
	 * Constructor for ReportRenderService.
	 *
	 * @param TemplateSlugResolver $slugResolver Slug resolution.
	 * @param DocumentRenderPipeline $renderPipeline Huisstijl + Twig rendering and screen-quality output.
	 * @param Pdfa3ConversionService $pdfa3Service Print-quality (PDF/A-3) conversion.
	 * @param DocumentStorageService $storageService Files storage for the rendered output.
	 * @param IAppConfig $appConfig App-config reader for the storage-user fallback.
	 * @param LoggerInterface $logger Logger for per-item batch failures.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TemplateSlugResolver $slugResolver,
		private readonly DocumentRenderPipeline $renderPipeline,
		private readonly Pdfa3ConversionService $pdfa3Service,
		private readonly DocumentStorageService $storageService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Render one document from ad-hoc data against a slug-resolved template.
	 *
	 * @param string $templateSlug The template's stable slug.
	 * @param string|null $tenantId Optional tenant (e.g. school) to prefer.
	 * @param array<string,mixed> $data Ad-hoc Twig data context.
	 * @param array<string,mixed> $options {huisstijlId?, outputQuality?
	 *                                     (screen|print), userId?, output?
	 *                                     ("pdf" adds the PDF itself)}.
	 *
	 * @return array{documentRef: string, templateSlug: string, renderedAt: string, content?: string}
	 *
	 * @throws Exception Code 404 if the slug cannot be resolved, 400 for a
	 *                   missing storage user, or whatever the render/store
	 *                   layers raise.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-single-document-render-by-template-slug-req-rra-01
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-print-quality-output-option-req-rra-02
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#requirement-the-caller-can-ask-for-the-pdf-itself-req-rra-04
	 */
	public function render(string $templateSlug, ?string $tenantId, array $data, array $options = []): array {
		$userId = $this->resolveStorageUser(options: $options);
		$template = $this->templateFor(slug: $templateSlug, tenantId: $tenantId);

		$pdfBytes = $this->renderOne(job: ['template' => $template, 'options' => $options], data: $data);

		$result = [
			'documentRef' => $this->keep(userId: $userId, file: ['slug' => $templateSlug, 'extension' => 'pdf', 'content' => $pdfBytes]),
			'templateSlug' => $templateSlug,
			'renderedAt' => date('c'),
		];
		if (($options['output'] ?? null) === self::OUTPUT_PDF) {
			$result['content'] = base64_encode($pdfBytes);
		}

		return $result;
	}//end render()

	/**
	 * Render a list of ad-hoc payloads against one shared template slug and
	 * package the results into a single ZIP archive.
	 *
	 * @param string $templateSlug The template's stable slug.
	 * @param string|null $tenantId Optional tenant (e.g. school) to prefer.
	 * @param array<int,array{data?: array<string,mixed>}> $items One entry per document to render.
	 * @param array<string,mixed> $options {huisstijlId?, outputQuality?, userId?}.
	 *
	 * @return array{documentRef: string, count: int, failures: array<int,array{index:int,error:string}>}
	 *
	 * @throws Exception Code 404 if the slug cannot be resolved, 400 for
	 *                   empty items or a missing storage user.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-batch-render-and-zip-req-rra-03
	 */
	public function renderBatch(string $templateSlug, ?string $tenantId, array $items, array $options = []): array {
		if (empty($items) === true) {
			throw new Exception(message: 'items is required and must be a non-empty array', code: 400);
		}

		$userId = $this->resolveStorageUser(options: $options);
		$template = $this->templateFor(slug: $templateSlug, tenantId: $tenantId);

		$batch = $this->zipBatch(
			job: ['template' => $template, 'templateSlug' => $templateSlug, 'items' => $items, 'options' => $options]
		);

		return [
			'documentRef' => $this->keep(userId: $userId, file: ['slug' => $templateSlug, 'extension' => 'zip', 'content' => $batch['content']]),
			'count' => $batch['count'],
			'failures' => $batch['failures'],
		];
	}//end renderBatch()

	/**
	 * Render every batch item into one ZIP archive and read it back.
	 *
	 * @param array<string,mixed> $job The batch: template, templateSlug, items, options.
	 *
	 * @return array{content: string, count: int, failures: array<int,array{index:int,error:string}>} The archive and what went into it.
	 *
	 * @throws Exception Code 500 when the archive cannot be created or read.
	 */
	private function zipBatch(array $job): array {
		$tempZipPath = sys_get_temp_dir() . '/' . uniqid('filinq_report_batch_', true) . '.zip';
		$zip = new ZipArchive();
		if ($zip->open($tempZipPath, ZipArchive::CREATE) !== true) {
			throw new Exception(message: 'Could not create batch ZIP archive', code: 500);
		}

		try {
			$batch = $this->addBatchItems(zip: $zip, job: $job);
		} finally {
			$zip->close();
		}

		return ['content' => $this->readAndRemove(path: $tempZipPath)] + $batch;
	}//end zipBatch()

	/**
	 * Read the assembled archive and delete its temporary file.
	 *
	 * @param string $path The temporary archive.
	 *
	 * @return string The archive's bytes.
	 *
	 * @throws Exception Code 500 when the archive cannot be read.
	 */
	private function readAndRemove(string $path): string {
		$zipContent = file_get_contents($path);
		unlink($path);
		if ($zipContent === false) {
			throw new Exception(message: 'Could not read the assembled batch ZIP archive', code: 500);
		}

		return $zipContent;
	}//end readAndRemove()

	/**
	 * Render each batch item into the archive; a failing item is logged and reported, not thrown.
	 *
	 * @param ZipArchive          $zip The open archive.
	 * @param array<string,mixed> $job The batch: template, templateSlug, items, options.
	 *
	 * @return array{count: int, failures: array<int,array{index:int,error:string}>} How many rendered, and what failed.
	 */
	private function addBatchItems(ZipArchive $zip, array $job): array {
		$failures = [];
		foreach ($job['items'] as $index => $item) {
			try {
				$this->addItem(zip: $zip, entry: ['job' => $job, 'index' => (int) $index, 'item' => (array) $item]);
			} catch (Throwable $e) {
				$this->logger->warning(message: self::BATCH_ITEM_FAILED, context: ['index' => $index, 'msg' => $e->getMessage()]);
				$failures[] = ['index' => $index, 'error' => $e->getMessage()];
			}//end try
		}//end foreach

		return ['count' => (count($job['items']) - count($failures)), 'failures' => $failures];
	}//end addBatchItems()

	/**
	 * Render one batch item and add its PDF to the archive.
	 *
	 * @param ZipArchive                                                     $zip   The open archive.
	 * @param array{job: array<string,mixed>, index: int, item: array<string,mixed>} $entry The batch (template, templateSlug, items, options),
	 *                                                                                      the item's position from 0, and the item (data?).
	 *
	 * @return void
	 */
	private function addItem(ZipArchive $zip, array $entry): void {
		$job       = $entry['job'];
		$pdfBytes  = $this->renderOne(job: $job, data: (array)($entry['item']['data'] ?? []));
		$entryName = $this->buildFilename(templateSlug: $job['templateSlug'], extension: 'pdf', suffix: (string)($entry['index'] + 1));
		$zip->addFromString($entryName, $pdfBytes);
	}//end addItem()

	/**
	 * Render one template + data pair to PDF bytes, honouring `outputQuality`.
	 *
	 * $job carries the resolved template object (`template`) and the render
	 * options (`options`: huisstijlId?, outputQuality?).
	 *
	 * @param array{template: array<string,mixed>, options: array<string,mixed>} $job  The template and options.
	 * @param array<string,mixed>                                                 $data Twig data context.
	 *
	 * @return string PDF binary content (PDF/A-3 when outputQuality is "print").
	 *
	 * @throws Exception If rendering fails.
	 */
	private function renderOne(array $job, array $data): string {
		$huisstijl = $this->renderPipeline->loadHuisstijl(huisstijlId: ($job['options']['huisstijlId'] ?? null));
		$content      = (string)($job['template']['content'] ?? '');
		$renderResult = $this->renderPipeline->renderWithHuisstijl(templateContent: $content, data: $data, huisstijl: $huisstijl);
		if ((string)($job['options']['outputQuality'] ?? 'screen') === 'print') {
			return $this->renderPrintPdf(job: $job, html: $renderResult['html']);
		}

		$pdfOptions = $this->renderPipeline->buildPdfOptions(template: $job['template'], huisstijl: $huisstijl, options: $job['options']);

		return $this->renderPipeline->produceOutput(htmlContent: $renderResult['html'], format: 'pdf', pdfOptions: $pdfOptions);
	}//end renderOne()

	/**
	 * Convert rendered HTML to a PDF/A-3 document for the "print" output quality.
	 *
	 * @param array{template: array<string,mixed>, options: array<string,mixed>} $job  The template and options.
	 * @param string                                                              $html Rendered HTML.
	 *
	 * @return string PDF/A-3 binary content.
	 *
	 * @throws Exception If conversion fails.
	 */
	private function renderPrintPdf(array $job, string $html): string {
		$converted = $this->pdfa3Service->convertHtml(
			html: $html,
			metadata: ['title' => (string)($job['template']['name'] ?? 'Report')],
			attachments: [],
			options: [
				'format' => $job['template']['format'] ?? 'A4',
				'orientation' => $job['template']['orientation'] ?? 'P',
			]
		);

		return $converted['content'];
	}//end renderPrintPdf()

	/**
	 * Resolve which Nextcloud user's Files area stores the rendered output.
	 *
	 * @param array<string,mixed> $options {userId?}.
	 *
	 * @return string The resolved user id.
	 *
	 * @throws Exception Code 400 when neither the request nor app config names one.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-no-storage-user-available-is-rejected
	 */
	private function resolveStorageUser(array $options): string {
		$userId = (string)($options['userId'] ?? '');
		if ($userId !== '') {
			return $userId;
		}

		$default = $this->appConfig->getValueString(app: 'filinq', key: self::CFG_STORAGE_USER, default: '');
		if ($default !== '') {
			return $default;
		}

		throw new Exception(message: 'userId is required (no filinq.report_render_storage_user default is configured)', code: 400);
	}//end resolveStorageUser()

	/**
	 * Resolve the template of a slug for the render endpoint.
	 *
	 * @param string      $slug     The template's stable slug.
	 * @param string|null $tenantId Optional tenant (e.g. school) to prefer.
	 *
	 * @return array<string,mixed> The template.
	 *
	 * @throws Exception Code 404 if the slug cannot be resolved.
	 */
	private function templateFor(string $slug, ?string $tenantId): array {
		return $this->slugResolver->resolveForRenderEndpoint(namespace: self::NAMESPACE, slug: $slug, tenantId: $tenantId);
	}//end templateFor()

	/**
	 * Store a rendered file in the render folder of a user.
	 *
	 * @param string                                                $userId The storage user.
	 * @param array{slug: string, extension: string, content: string} $file   The template slug (the file's basename),
	 *                                                                        the extension without the leading dot, and the content.
	 *
	 * @return string The stored file's id.
	 */
	private function keep(string $userId, array $file): string {
		$filename = $this->buildFilename(templateSlug: $file['slug'], extension: $file['extension']);
		$stored   = $this->storageService->store(userId: $userId, targetPath: self::STORAGE_FOLDER, filename: $filename, content: $file['content']);

		return (string)$stored['fileId'];
	}//end keep()

	/**
	 * Build a collision-resistant filename for a rendered document.
	 *
	 * @param string $templateSlug The template slug (used as the basename).
	 * @param string $extension File extension without the leading dot.
	 * @param string|null $suffix Optional extra suffix (e.g. a batch item index).
	 *
	 * @return string The filename.
	 */
	private function buildFilename(string $templateSlug, string $extension, ?string $suffix = null): string {
		$safeSlug = preg_replace('/[^A-Za-z0-9_-]+/', '-', $templateSlug) ?? 'report';
		$parts = [$safeSlug];
		if ($suffix !== null) {
			$parts[] = $suffix;
		}

		$parts[] = uniqid();

		return implode('-', $parts) . '.' . $extension;
	}//end buildFilename()
}//end class
