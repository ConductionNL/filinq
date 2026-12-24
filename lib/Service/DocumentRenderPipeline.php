<?php

/**
 * Document Render Pipeline
 *
 * Owns the "template content in, output bytes out" half of document generation:
 * loading the huisstijl, assembling the page options, rendering the Twig
 * template with optional header/footer, and producing the final PDF / ODF / HTML
 * bytes. Extracted from `DocumentService`.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Service\Charts\SvgRasterizer;
use OCA\Filinq\Service\Conversion\HtmlToOfficeConverter;
use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\Support\HuisstijlReader;
use OCA\Filinq\Service\Support\PdfRendering;
use Psr\Log\LoggerInterface;
use setasign\Fpdi\Fpdi;

/**
 * Renders template content and produces the requested output format.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * The house style default (templates-house-style-from-thematiq) adds the
 * profile sync and its mapper to the classes the pipeline touches.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The pipeline meets every rendering collaborator
 *     (templates, PDF, charts, office conversion, the organisation's huisstijl) at one seam.
 */
class DocumentRenderPipeline {
	/**
	 * Warnings raised by the most recent {@see produceOutput()} call, such as
	 * a chart that could not be carried into an ODF file. Reset on every call.
	 *
	 * @var string[]
	 */
	private array $lastOutputWarnings = [];

	/**
	 * Service for Twig rendering.
	 *
	 * @var TemplateRenderer
	 */
	private readonly TemplateRenderer $templateRenderer;

	/**
	 * Service for PDF generation.
	 *
	 * @var PdfService
	 */
	private readonly PdfService $pdfService;

	/**
	 * Constructor.
	 *
	 * @param PdfRendering $rendering The template renderer and the PDF generator.
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param SvgRasterizer $svgRasterizer Turns chart SVG into PNG before an ODF conversion
	 * @param ObjectionTermCalculator|null $objectionTerm Adds the legal basis and the objection deadline of a decision letter
	 * @param HtmlToOfficeConverter|null $officeConverter Makes DOCX and ODT; without it both answer 503
	 * @param EffectiveSettings|null $effective The organisation's default huisstijl (multi-tenant-hardening REQ-DDMTH-004).
	 * @param HuisstijlProfileSync|null $profileSync The managed house style used when a request names none
	 *
	 * @return void
	 */
	public function __construct(
		PdfRendering $rendering,
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
		private readonly SvgRasterizer $svgRasterizer,
		private readonly ?ObjectionTermCalculator $objectionTerm = null,
		private readonly ?HtmlToOfficeConverter $officeConverter = null,
		private readonly ?EffectiveSettings $effective = null,
		private readonly ?HuisstijlProfileSync $profileSync = null,
	) {
		$this->templateRenderer = $rendering->renderer;
		$this->pdfService = $rendering->pdf;

	}//end __construct()

	/**
	 * Load the huisstijl configuration from OpenRegister.
	 *
	 * A named id always wins. Without one the organisation's default
	 * huisstijl applies, then the managed house style of the user's thematiq
	 * token set, then the organisation's only huisstijl.
	 *
	 * @param string|null $huisstijlId UUID of the huisstijl object, or null for the default
	 * @param string|null $uid The requesting user; null for the signed-in user
	 *
	 * @return array|null The huisstijl configuration or null if not configured
	 *
	 * @spec openspec/specs/document-register/spec.md
	 * @spec openspec/changes/multi-tenant-hardening/tasks.md#task-3.1
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	public function loadHuisstijl(?string $huisstijlId, ?string $uid = null): ?array {
		// A request that names no huisstijl uses its organisation's default (REQ-DDMTH-004).
		if (empty($huisstijlId) === true) {
			$huisstijlId = $this->effective?->defaultHuisstijl();
		}

		if (empty($huisstijlId) === true) {
			return $this->profileSync?->syncFor(uid: $uid) ?? $this->soleOrganisationHuisstijl();
		}

		return (new HuisstijlReader(objectResolver: $this->objectResolver, logger: $this->logger))->byId(huisstijlId: (string) $huisstijlId);

	}//end loadHuisstijl()

	/**
	 * The organisation's only huisstijl, when it has exactly one (REQ-DDMTH-004).
	 *
	 * Read under OpenRegister's enforcement, so only the active organisation's
	 * huisstijl objects count. None, more than one, or an unreadable store
	 * means neutral styling: never another organisation's branding.
	 *
	 * @return array|null The huisstijl, or null for neutral styling.
	 *
	 * @spec openspec/changes/multi-tenant-hardening/specs/multi-tenant-hardening/spec.md#requirement-per-organisation-template-library-and-branding-req-ddmth-004
	 */
	private function soleOrganisationHuisstijl(): ?array {
		try {
			$rows = $this->objectResolver->slugSearch()->search(
				register: 'filinq',
				schema: 'huisstijl',
				filters: []
			);
		} catch (Exception $e) {
			$this->logger->warning(message: 'The organisation huisstijl objects could not be read: ' . $e->getMessage());
			return null;
		}

		$rows = array_values((array)$rows);
		if (count($rows) !== 1) {
			return null;
		}

		$row = $rows[0];
		if (is_object($row) === true && method_exists(object_or_class: $row, method: 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false || $row === []) {
			return null;
		}

		return $row;

	}//end soleOrganisationHuisstijl()

	/**
	 * Build PDF generation options from template and huisstijl config.
	 *
	 * @param array $template The template object
	 * @param array|null $huisstijl The huisstijl configuration
	 * @param array $options The request options
	 *
	 * @return array The merged PDF options
	 *
	 * @spec openspec/changes/archive/2026-09-29-pdfua-accessible-output/tasks.md#task-1.3
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	public function buildPdfOptions(array $template, ?array $huisstijl, array $options): array {
		$pdfOptions = [
			'format' => $template['format'] ?? 'A4',
			'orientation' => $template['orientation'] ?? 'P',
		];

		if ($huisstijl !== null && isset($huisstijl['defaultMargins']) === true) {
			$pdfOptions['margin'] = $huisstijl['defaultMargins'];
		}

		$pdfOptions = array_merge($pdfOptions, (new HuisstijlProfileMapper())->pdfAssets(template: $template, huisstijl: $huisstijl));

		// What accessible output needs from the template: its name as the
		// fallback title, its language when it has one. The caller's own
		// title and lang (below) win.
		if (is_string($template['name'] ?? null) === true && $template['name'] !== '') {
			$pdfOptions['templateName'] = $template['name'];
		}

		if (is_string($template['language'] ?? null) === true && $template['language'] !== '') {
			$pdfOptions['templateLanguage'] = $template['language'];
		}

		if (isset($options['pdfOptions']) === true) {
			$pdfOptions = array_merge($pdfOptions, $options['pdfOptions']);
		}

		return $pdfOptions;
	}//end buildPdfOptions()

	/**
	 * Render template content with optional huisstijl header and footer.
	 *
	 * @param string $templateContent The Twig template content
	 * @param array $data The data context
	 * @param array|null $huisstijl The huisstijl configuration
	 *
	 * @return array{html: string, warnings: string[]} The rendered HTML plus
	 *                                                 any generation warnings raised by chart()/data_table() calls
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-002
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function renderWithHuisstijl(
		string $templateContent,
		array $data,
		?array $huisstijl,
	): array {
		$decision = $this->withObjectionTerm(data: $data, templateContent: $templateContent);
		$data     = $decision['data'];

		[$header, $headerWarnings] = $this->huisstijlPart(huisstijl: $huisstijl, part: 'headerHtml', data: $data);
		$body = $this->templateRenderer->renderTemplate(templateContent: $templateContent, data: $data, huisstijl: $huisstijl);
		$bodyWarnings = $this->templateRenderer->getLastRenderWarnings();
		[$footer, $footerWarnings] = $this->huisstijlPart(huisstijl: $huisstijl, part: 'footerHtml', data: $data);

		return [
			'html' => $header . $body . $footer,
			'warnings' => array_merge($decision['warnings'], $headerWarnings, $bodyWarnings, $footerWarnings),
		];

	}//end renderWithHuisstijl()

	/**
	 * Add the objection term to the data when the template asks for it.
	 *
	 * @param array<string, mixed> $data            The template data.
	 * @param string               $templateContent The template.
	 *
	 * @return array{data: array<string, mixed>, warnings: array<int, string>} The data and the warnings.
	 */
	private function withObjectionTerm(array $data, string $templateContent): array {
		if ($this->objectionTerm === null) {
			return ['data' => $data, 'warnings' => []];
		}

		return $this->objectionTerm->addToContext(data: $data, templateContent: $templateContent);

	}//end withObjectionTerm()

	/**
	 * Render the house style's header or footer, with the house style in the data.
	 *
	 * @param array<string, mixed>|null $huisstijl The house style, or null for none.
	 * @param string                    $part      `headerHtml` or `footerHtml`.
	 * @param array<string, mixed>      $data      The template data.
	 *
	 * @return array{0: string, 1: string[]} The HTML (empty when the house style has none) and its warnings.
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	private function huisstijlPart(?array $huisstijl, string $part, array $data): array {
		if ($huisstijl === null || empty($huisstijl[$part]) === true) {
			return ['', []];
		}

		$html = $this->templateRenderer->renderTemplate(
			templateContent: $huisstijl[$part],
			data: array_merge($data, ['huisstijl' => $huisstijl]),
			huisstijl: $huisstijl
		);

		return [$html, $this->templateRenderer->getLastRenderWarnings()];

	}//end huisstijlPart()

	/**
	 * Produce output in the requested format.
	 *
	 * @param string $htmlContent The rendered HTML content
	 * @param string $format The output format (pdf, odf, docx, html)
	 * @param array $pdfOptions The PDF generation options
	 *
	 * @return string The generated content (binary for pdf/odf/docx, string for html)
	 *
	 * @throws Exception If output generation fails
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-007
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.5
	 */
	public function produceOutput(string $htmlContent, string $format, array $pdfOptions): string {
		$this->lastOutputWarnings = [];

		switch ($format) {
			case 'html':
				return $htmlContent;
			case 'odf':
			case 'docx':
				return $this->convertToOffice(htmlContent: $htmlContent, format: $format);
			case 'pdf':
			default:
				return $this->pdfService->renderPdf(
					templateContent: $htmlContent,
					data: [],
					options: $pdfOptions
				);
		}//end switch

	}//end produceOutput()

	/**
	 * What a caller needs to know about produced bytes without reading them again.
	 *
	 * A SHA-256 over the bytes always, and the page count for a PDF. DOCX, ODT
	 * and HTML have no page structure filinq can count, so they carry no
	 * `pageCount` at all rather than a zero that reads as an empty document. A
	 * PDF the parser cannot read (a compressed cross-reference table) carries
	 * none either, for the same reason.
	 *
	 * @param string $content The produced bytes
	 * @param string $format  The format they were produced in
	 *
	 * @return array{sha256: string, pageCount?: int}
	 *
	 * @spec openspec/changes/archive/2026-11-20-generated-document-names-its-template-version/specs/template-version-provenance/spec.md#requirement-the-generation-result-reports-the-bytes-filinq-produced-req-ddtvp-005
	 */
	public function describeOutput(string $content, string $format): array {
		$described = ['sha256' => hash('sha256', $content)];
		if ($format !== 'pdf') {
			return $described;
		}

		$stream = fopen('php://memory', 'r+');
		try {
			fwrite($stream, $content);
			rewind($stream);
			$described['pageCount'] = (new Fpdi())->setSourceFile($stream);
		} catch (\Throwable $e) {
			$this->logger->warning(message: 'Could not count the pages of a generated PDF: ' . $e->getMessage());
		} finally {
			fclose($stream);
		}

		return $described;

	}//end describeOutput()

	/**
	 * Warnings raised by the most recent {@see produceOutput()} call.
	 *
	 * @return string[]
	 *
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-007
	 */
	public function getLastOutputWarnings(): array {
		return $this->lastOutputWarnings;

	}//end getLastOutputWarnings()

	/**
	 * Convert HTML to DOCX or ODT through the shared LibreOffice converter.
	 *
	 * Charts arrive as inline SVG, which an office file cannot carry, so they
	 * are rasterised first; the warnings name what could not be.
	 *
	 * @param string $htmlContent The rendered HTML.
	 * @param string $format      odf or docx.
	 *
	 * @return string The file's bytes.
	 *
	 * @throws Exception 503 with the matrix's reason when LibreOffice is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.5
	 */
	private function convertToOffice(string $htmlContent, string $format): string {
		if ($this->officeConverter === null || $this->officeConverter->isAvailable() === false) {
			throw new Exception(message: LibreOfficeHeadlessBackend::UNAVAILABLE_REASON, code: 503);
		}

		$rasterized = $this->svgRasterizer->rasterizeInlineSvg(html: $htmlContent, format: $format);
		$this->lastOutputWarnings = $rasterized['warnings'];

		if ($format === 'docx') {
			return $this->officeConverter->toDocx(html: $rasterized['html']);
		}

		return $this->officeConverter->toOdt(html: $rasterized['html']);

	}//end convertToOffice()
}//end class
