<?php

/**
 * Document Service
 *
 * Orchestrates end-to-end document creation from templates: resolve data from
 * OpenRegister objects, merge into Twig/HTML templates, enforce huisstijl, and
 * produce output in PDF, ODF (.odt) or HTML format. Extends the lower-level
 * pdf-generation and template-management building blocks with a higher-level
 * workflow suitable for formal government documents (beschikkingen, brieven, etc.)
 *
 * Supports single generation, HTML preview, and bulk generation with async
 * processing for large batches (>10 objects).
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Kernel\Contracts\DocumentServiceInterface;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateRenderer;
use OCA\Filinq\Service\Support\DocumentOutput;
use OCA\Filinq\Service\Support\DocumentProduction;
use OCA\Filinq\Service\Support\TemplateSources;
use OCA\Filinq\Service\Wizard\WizardGenerationGate;

/**
 * Service for generating formal documents from templates and OpenRegister data
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) generateFromHtml() has to live here: it shares
 *   the private produce, file and log steps with generateFromTemplate(), so a finished
 *   draft and a direct generation cannot drift apart (generate-draft-and-attended-edit D3).
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Same reason.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Same reason.
 */
class DocumentService implements DocumentServiceInterface {

	/**
	 * Maximum number of objects for synchronous bulk processing.
	 *
	 * @var int
	 */
	private const SYNC_BATCH_LIMIT = 10;

	/**
	 * Default output format.
	 *
	 * @var string
	 */
	public const DEFAULT_FORMAT = 'pdf';

	/**
	 * Valid output formats.
	 *
	 * @var string[]
	 */
	private const VALID_FORMATS = ['pdf', 'odf', 'html', 'docx'];

	/**
	 * Default output destination mode.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTPUT_MODE = 'return';

	/**
	 * Valid output destination modes.
	 *
	 * @var string[]
	 */
	private const VALID_OUTPUT_MODES = ['return', 'files', 'both'];

	/**
	 * Default storage folder prefix (a template's namespace is appended).
	 *
	 * @var string
	 *
	 * ⚠️ STILL `DocuDesk`, DELIBERATELY, ACROSS THE FILINQ RENAME. This is a
	 * real FOLDER NAME in the user's Nextcloud Files tree — every document this
	 * app has ever generated or stored lives under `<user>/files/DocuDesk/…`.
	 * Renaming the constant does not move a single file: the app simply starts
	 * writing into a new, empty `Filinq/` folder while every existing document
	 * is orphaned where nothing looks for it any more. Same class of failure as
	 * renaming an OpenRegister register slug, and equally invisible — there is
	 * no error, the folder is just empty. Moving the folder needs its own
	 * repair step that renames the node per user.
	 */
	private const DEFAULT_OUTPUT_FOLDER_PREFIX = 'DocuDesk';

	/**
	 * Constructor for DocumentService.
	 *
	 * @param TemplateSources $sources The template and data sources
	 * @param DocumentProduction $production The render pipeline and the job store
	 * @param DocumentOutput $output Where generated documents are stored and logged
	 * @param PlainLanguageRenditionService|null $plainRendition The plain-language counterpart, when a template declares one
	 * @param WizardGenerationGate|null $wizardGate Checks a wizard run before it renders (options.wizardContext)
	 * @param TemplateMergeFieldService|null $mergeFields Names the fields a template fills, for the merge preview
	 * @param CaseSystemDeliveryService|null $caseSystem Records a stored document's delivery to the case system
	 * @param OfficeTemplateRenderer|null $officeRenderer Fills office templates and resolves text fragments
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TemplateSources $sources,
		private readonly DocumentProduction $production,
		private readonly DocumentOutput $output,
		private readonly ?PlainLanguageRenditionService $plainRendition = null,
		private readonly ?WizardGenerationGate $wizardGate = null,
		private readonly ?TemplateMergeFieldService $mergeFields = null,
		private readonly ?CaseSystemDeliveryService $caseSystem = null,
		private readonly ?OfficeTemplateRenderer $officeRenderer = null,
	) {

	}//end __construct()

	/**
	 * Generate a single document from a template and data references.
	 *
	 * Resolves data from OpenRegister objects, applies huisstijl, renders
	 * the Twig template, and produces output in the requested format.
	 * Generated document metadata is stored in the document register for
	 * audit trail (DCS-072).
	 *
	 * @param string $templateId The UUID of the template to use
	 * @param array $dataRefs Data references: [{register, schema, id}, ...]
	 * @param array $options Options: format (pdf|odf|html|docx), huisstijlId,
	 *                       zaakId, adHocData, listRefs, pdfOptions, userId,
	 *                       filename, output, templateVersion (render that stored version, not the head),
	 *                       engine (absent or `filinq`: this app renders; `vendor:<sourceSlug>`: the
	 *                       integriq source of that slug renders and the answer is a `pending` entry).
	 *                       listRefs: [{register, schema, filter?, limit?,
	 *                       order?, as?}, ...] — each resolves to an array
	 *                       of objects under the Twig context key 'as'
	 *                       (default: schema + '_list')
	 *                       output: {mode?: return|files|both, targetPath?, caseSystem?}
	 *                       — caseSystem names a case-system destination for the
	 *                       stored document and needs mode files or both
	 *                       — defaults to mode 'return' (byte-identical to
	 *                       this method's behaviour before output support
	 *                       existed)
	 * @param array $recordFields Extra fields for the generatedDocument entry, such as the
	 *                            view a periodic run rendered over. A PHP-only parameter:
	 *                            no HTTP route passes it, so a request cannot write into
	 *                            its own audit entry. Canonical fields always win.
	 *
	 * @return array{content: string, format: string, metadata: array, warnings: string[], output: array,
	 *     templateVersion: int|null, sha256: string, pageCount?: int}
	 *
	 * @throws Exception If generation fails
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-render-names-its-engine-req-tev-001
	 */
	public function generateDocument(
		string $templateId,
		array $dataRefs,
		array $options = [],
		array $recordFields = [],
	): array {
		[$format, $vendorSlug] = $this->preflight(options: $options);

		$template = $this->publishedTemplateFor(templateId: $templateId, options: $options);

		$recordFields = $this->withWizardFields(run: compact('templateId', 'dataRefs', 'options', 'recordFields'));

		if ($vendorSlug !== null) {
			$run = self::runOf(parts: compact('templateId', 'template', 'dataRefs', 'options', 'recordFields', 'format'));

			return $this->renderThroughVendor(slug: $vendorSlug, run: $run);
		}

		return $this->generateFromTemplate(
			templateId: $templateId,
			template: $template,
			dataRefs: $dataRefs,
			options: $options,
			recordFields: $recordFields
		);

	}//end generateDocument()

	/**
	 * Refuse options a single generation cannot take and read its format and vendor.
	 *
	 * @param array<string, mixed> $options The generation options.
	 *
	 * @return array{0: string, 1: string|null} The format and the vendor slug.
	 *
	 * @throws Exception When `formats` is set, or the format or output mode is invalid.
	 */
	private function preflight(array $options): array {
		if (isset($options['formats']) === true) {
			throw new Exception(message: 'options.formats is answered by MultiFormatOutputProducer::generate()', code: 400);
		}

		$format = $options['format'] ?? self::DEFAULT_FORMAT;
		$this->validateFormat(format: $format);
		$this->resolveOutputMode(options: $options);

		return [$format, $this->vendorSlugOf(options: $options)];

	}//end preflight()

	/**
	 * The template a generation renders: the version asked for, else the last published one.
	 *
	 * @param string $templateId The template.
	 * @param array  $options    Generation options; `templateVersion` pins a version.
	 *
	 * @return array The template.
	 */
	private function publishedTemplateFor(string $templateId, array $options): array {
		$template = null;
		if (isset($options['templateVersion']) === true) {
			$template = $this->sources->templates->getTemplateAtVersion(id: $templateId, version: (int) $options['templateVersion']);
		}

		// Users generate from the last published version, never from a draft (REQ-SCR-015).
		return $template ?? $this->sources->templates->getPublishedTemplate(id: $templateId);

	}//end publishedTemplateFor()

	/**
	 * Add the wizard interview to a generation's record fields.
	 *
	 * A wizard run: the answers are checked against the stored wizard before
	 * anything renders, and the entry records the interview (REQ-DDGDW-005/008).
	 *
	 * @param array<string, mixed> $run The run so far: `templateId`, `dataRefs`, `options` (where `wizardContext`
	 *                                  marks a wizard run) and `recordFields`.
	 *
	 * @return array The record fields, with the wizard's when this is a wizard run.
	 */
	private function withWizardFields(array $run): array {
		$options = $run['options'];
		if (isset($options['wizardContext']) === false || $this->wizardGate === null) {
			return $run['recordFields'];
		}

		$wizardFields = $this->wizardGate->check(templateId: $run['templateId'], dataRefs: $run['dataRefs'], context: $options['wizardContext']);

		return array_merge($run['recordFields'], $wizardFields);

	}//end withWizardFields()

	/**
	 * The vendor source slug `options.engine` names, or null when filinq renders.
	 *
	 * Without a vendor render on this instance every engine but filinq's own
	 * is refused, so a vendor render can never land on filinq's engine.
	 *
	 * @param array<string, mixed> $options The generation options.
	 *
	 * @return string|null The source slug, or null for filinq's own render.
	 *
	 * @throws Exception 400 naming the value when it is no engine this instance can render with.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-render-names-its-engine-req-tev-001
	 */
	private function vendorSlugOf(array $options): ?string {
		$engine = ($options['engine'] ?? null);
		if ($this->production->vendor !== null) {
			return $this->production->vendor->vendorSlug(engine: $engine);
		}

		if (in_array($engine, [null, '', 'filinq'], true) === true) {
			return null;
		}

		throw new Exception(
			message: 'options.engine ' . json_encode($engine) . ' cannot be rendered on this instance: no vendor render is configured.',
			code: 400
		);

	}//end vendorSlugOf()

	/**
	 * Hand a render to the integriq source of a slug; never to filinq's own engine.
	 *
	 * @param string               $slug The source slug from `vendor:<slug>`.
	 * @param array<string, mixed> $run  The generation run: templateId, template, dataRefs, options,
	 *                                   recordFields and format.
	 *
	 * @return array<string, mixed> The pending generation result.
	 *
	 * @throws Exception The vendor refusal; nothing is rendered by filinq's engine.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-vendor-render-goes-to-integriq-and-never-falls-back-req-tev-002
	 */
	private function renderThroughVendor(string $slug, array $run): array {
		$resolved = $this->resolveTemplateData(run: $run);

		// Where the vendor's document is filed once integriq hands it over:
		// the same folder and name a filinq render of this run would get.
		$run['recordFields'] = array_merge((array) ($run['recordFields'] ?? []), $this->vendorOutputFields(run: $run));

		$result = $this->production->vendor->render(slug: $slug, run: $run, data: $resolved['data']);
		$result['warnings'] = array_merge($resolved['warnings'], $result['warnings']);

		return $result;

	}//end renderThroughVendor()

	/**
	 * The folder and name a vendor's document is filed under.
	 *
	 * @param array<string, mixed> $run The generation run.
	 *
	 * @return array<string, string> The output folder and output name.
	 */
	private function vendorOutputFields(array $run): array {
		return [
			'outputFolder' => $this->buildOutputTargetPath(
				templateId: (string) $run['templateId'],
				explicitTargetPath: ($run['options']['output']['targetPath'] ?? null),
				template: $run['template']
			),
			'outputName' => $this->buildOutputFilename(filename: ($run['options']['filename'] ?? 'document'), format: (string) $run['format']),
		];

	}//end vendorOutputFields()

	/**
	 * Generate a document from a template the caller already holds.
	 *
	 * The body of {@see generateDocument()}, split out so a caller that
	 * resolved its template another way (by slug through
	 * {@see TemplateSlugResolver}, or as inline template text on a flow step)
	 * reaches the exact same render, store and audit path instead of a
	 * second copy of it. `generateDocument()` is this method plus a lookup by
	 * id, so its behaviour is unchanged.
	 *
	 * @param string $templateId The template's identifier, for the audit record and default folder.
	 * @param array $template The template: at least `content`; `name`, `namespace`, `version`,
	 *                        `format` and `orientation` when known.
	 * @param array $dataRefs Data references: [{register, schema, id}, ...]
	 * @param array $options The same options {@see generateDocument()} takes.
	 * @param array $recordFields The same extra entry fields {@see generateDocument()} takes.
	 *
	 * @return array{content: string, html: string, format: string, metadata: array, warnings: string[],
	 *     output: array, templateVersion: int|null, sha256: string, pageCount?: int}
	 *               `html` is the rendered template before format conversion.
	 *
	 * @throws Exception If generation fails
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	public function generateFromTemplate(
		string $templateId,
		array $template,
		array $dataRefs,
		array $options = [],
		array $recordFields = [],
	): array {
		$format = ($options['format'] ?? self::DEFAULT_FORMAT);
		$run    = self::runOf(parts: compact('templateId', 'template', 'dataRefs', 'options', 'recordFields', 'format'));
		$this->validateFormat(format: $run['format']);
		$run['outputMode'] = $this->resolveOutputMode(options: $options);
		$this->assertStoredMode(options: $options, mode: $run['outputMode']);

		$resolved = $this->resolveTemplateData(run: $run);

		// 🔴 THE PLAIN RENDITION IS PLANNED BEFORE ANYTHING IS FILED. REQ-DIO-04's
		// fourth scenario asks a refused generation to leave NEITHER rendition
		// behind, and a check made after the formal document is stored cannot
		// give that: the formal letter would already be in the folder by the
		// time the plain one turned out to be impossible. A template declaring
		// no counterpart plans nothing, and this line costs it one null.
		$plainPlan = $this->plainPlan(run: $run, data: $resolved['data']);

		$rendered = $this->renderDocument(run: $run, resolved: $resolved);
		$stored   = $this->storeOutputIfRequested(run: $run, output: $rendered);
		$plain    = $this->producePlainRendition(run: $run, formal: $rendered + ['plan' => $plainPlan, 'stored' => $stored]);

		$outcome = self::outcomeOf(parts: compact('rendered', 'stored', 'plain'));
		$outcome['metadata'] = $this->logGenerated(run: $run, outcome: $outcome);
		$outcome = $this->deliverToCaseSystem(run: $run, outcome: $outcome);

		return $this->generationResult(run: $run, outcome: $outcome);

	}//end generateFromTemplate()

	/**
	 * Plan the plain rendition, or null when the template declares none.
	 *
	 * @param array<string, mixed> $run  The run.
	 * @param array<string, mixed> $data The resolved template data.
	 *
	 * @return array<string, mixed>|null
	 */
	private function plainPlan(array $run, array $data): ?array {
		return $this->plainRendition?->plan(
			template: $run['template'],
			data: $data,
			acceptance: (array)($run['options']['plainRenditionAcceptance'] ?? [])
		);

	}//end plainPlan()

	/**
	 * One generation run: the template, its input and the output format.
	 *
	 * @param array<string, mixed> $parts `templateId`, `template`, `dataRefs`, `options`, `recordFields` and `format`.
	 *
	 * @return array<string, mixed> The run.
	 */
	private static function runOf(array $parts): array {
		return [
			'templateId' => $parts['templateId'],
			'template' => $parts['template'],
			'dataRefs' => $parts['dataRefs'],
			'options' => $parts['options'],
			'recordFields' => $parts['recordFields'],
			'format' => $parts['format'],
		];

	}//end runOf()

	/**
	 * The parts of a generation and their warnings, as one outcome.
	 *
	 * @param array<string, array<string, mixed>> $parts The rendering, the stored output and the plain rendition,
	 *                                                   under `rendered`, `stored` and `plain`.
	 *
	 * @return array<string, mixed> The outcome.
	 */
	private static function outcomeOf(array $parts): array {
		return $parts + ['warnings' => array_merge($parts['stored']['warnings'], $parts['plain']['warnings'])];

	}//end outcomeOf()

	/**
	 * Produce, file and log a document from HTML that was already rendered, without rendering it again.
	 *
	 * The finish of a document draft. It runs the same produce, file and log steps
	 * as {@see generateDocument()}, so a finished draft and a direct generation
	 * cannot drift apart.
	 *
	 * @param string $templateId The template the HTML was rendered from.
	 * @param string $html The rendered (and edited, sanitised) HTML.
	 * @param array $dataRefs The data references the HTML was rendered with.
	 * @param array $options The generation options (format,
	 *                       filename, output, huisstijlId, templateVersion, wizardContext, caseId).
	 * @param array|null $recordFields Extra fields for the generatedDocument record (draftId, editedBy),
	 *                                 or null to write no such record, for a caller that records the
	 *                                 document itself.
	 *
	 * @return array<string, mixed> The same result shape as {@see generateDocument()}; empty metadata when skipped.
	 *
	 * @throws Exception On an unsupported format or output mode, or a storage failure.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.2
	 */
	public function generateFromHtml(
		string $templateId,
		string $html,
		array $dataRefs = [],
		array $options = [],
		?array $recordFields = [],
	): array {
		[$run, $outcome] = $this->produceHtmlRun(
			run: ['templateId' => $templateId, 'dataRefs' => $dataRefs, 'options' => $options, 'recordFields' => ($recordFields ?? [])],
			html: $html
		);
		if ($recordFields !== null) {
			$outcome['metadata'] = $this->logGenerated(run: $run, outcome: $outcome);
		}

		return $this->generationResult(run: $run, outcome: $outcome);

	}//end generateFromHtml()

	/**
	 * Produce and file already-rendered HTML, without the generatedDocument record.
	 *
	 * @param array<string, mixed> $run  The run (templateId, dataRefs, options, recordFields).
	 * @param string               $html The rendered HTML.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The completed run and its outcome.
	 *
	 * @throws Exception On an unsupported format or output mode, or a storage failure.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.2
	 */
	private function produceHtmlRun(array $run, string $html): array {
		$run      = $this->prepareHtmlRun(run: $run);
		$options  = $run['options'];
		$pipeline = $this->production->pipeline;

		$huisstijl  = $pipeline->loadHuisstijl(huisstijlId: ($options['huisstijlId'] ?? null));
		$pdfOptions = $pipeline->buildPdfOptions(template: $run['template'], huisstijl: $huisstijl, options: $options);
		$content    = $pipeline->produceOutput(htmlContent: $html, format: $run['format'], pdfOptions: $pdfOptions);
		$rendered   = ['html' => $html, 'content' => $content, 'warnings' => $pipeline->getLastOutputWarnings()];
		$stored     = $this->storeOutputIfRequested(run: $run, output: $rendered);

		$plain   = ['rendition' => null, 'record' => [], 'warnings' => []];
		$outcome = ['rendered' => $rendered, 'stored' => $stored, 'plain' => $plain, 'warnings' => $stored['warnings'], 'metadata' => []];

		return [$run, $outcome];

	}//end produceHtmlRun()

	/**
	 * Settle a run's format, output mode and template, and its wizard fields.
	 *
	 * @param array<string, mixed> $run The run (templateId, dataRefs, options, recordFields).
	 *
	 * @return array<string, mixed> The run with format, outputMode and template set.
	 *
	 * @throws Exception On an unsupported format or output mode.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.2
	 */
	private function prepareHtmlRun(array $run): array {
		$options       = $run['options'];
		$run['format'] = ($options['format'] ?? self::DEFAULT_FORMAT);
		$this->validateFormat(format: $run['format']);
		$run['outputMode'] = $this->resolveOutputMode(options: $options);
		$run['template']   = $this->templateFor(templateId: $run['templateId'], options: $options);

		$run['recordFields'] = $this->withWizardFields(run: $run);

		return $run;

	}//end prepareHtmlRun()

	/**
	 * The template of a generation: the stored version the options name, else the head.
	 *
	 * @param string $templateId The template UUID.
	 * @param array<string, mixed> $options The generation options (templateVersion).
	 *
	 * @return array<string, mixed> The template.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.2
	 */
	private function templateFor(string $templateId, array $options): array {
		if (isset($options['templateVersion']) === true) {
			return $this->sources->templates->getTemplateAtVersion(id: $templateId, version: (int) $options['templateVersion']);
		}

		return $this->sources->templates->getTemplate(id: $templateId);
	}//end templateFor()

	/**
	 * Resolve the data a generation renders, turning failed references into warnings.
	 *
	 * @param array<string, mixed> $run The generation run: dataRefs and options.
	 *
	 * @return array{data: array<string, mixed>, warnings: array<int, string>} The data and the warnings so far.
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	private function resolveTemplateData(array $run): array {
		$resolution = $this->sources->data->resolve(
			dataRefs: $run['dataRefs'],
			listRefs: ($run['options']['listRefs'] ?? []),
			adHocData: ($run['options']['adHocData'] ?? [])
		);
		$warnings   = $resolution['warnings'];

		foreach ($resolution['errors'] as $error) {
			$ref = $error['register'] . '/' . $error['schema'] . '/' . $error['id'];
			$warnings[] = "Data resolution failed for {$ref}: {$error['message']}";
		}

		return ['data' => $resolution['data'], 'warnings' => $warnings];
	}//end resolveTemplateData()

	/**
	 * Render the template with the huisstijl and produce the output bytes.
	 *
	 * @param array<string, mixed> $run      The generation run: template, format and options.
	 * @param array<string, mixed> $resolved The resolved data and the warnings so far.
	 *
	 * @return array{data: array<string, mixed>, huisstijl: array<string, mixed>|null, pdfOptions: array<string, mixed>,
	 *     html: string, content: string, warnings: array<int, string>} The rendering and the warnings so far.
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	private function renderDocument(array $run, array $resolved): array {
		if ($this->officeRenderer !== null && $this->officeRenderer->isOffice(template: $run['template']) === true) {
			return $this->renderOfficeDocument(run: $run, resolved: $resolved);
		}

		[$huisstijl, $pdfOptions] = $this->pdfSetup(run: $run);
		$twig         = $this->twigContent(template: $run['template']);
		$renderResult = $this->production->pipeline->renderWithHuisstijl(templateContent: $twig['content'], data: $resolved['data'], huisstijl: $huisstijl);
		$content      = $this->production->pipeline->produceOutput(htmlContent: $renderResult['html'], format: $run['format'], pdfOptions: $pdfOptions);

		return [
			'data' => $resolved['data'],
			'huisstijl' => $huisstijl,
			'pdfOptions' => $pdfOptions,
			'html' => $renderResult['html'],
			'content' => $content,
			'warnings' => $this->renderWarnings(parts: [$resolved['warnings'], $twig['warnings'], $renderResult['warnings']]),
			'fragments' => $twig['fragments'],
		];
	}//end renderDocument()

	/**
	 * The huisstijl and the PDF options of a run.
	 *
	 * @param array<string, mixed> $run The run.
	 *
	 * @return array{0: array<string, mixed>|null, 1: array<string, mixed>} The huisstijl and the PDF options.
	 */
	private function pdfSetup(array $run): array {
		$huisstijl = $this->production->pipeline->loadHuisstijl(huisstijlId: ($run['options']['huisstijlId'] ?? null));

		return [
			$huisstijl,
			$this->production->pipeline->buildPdfOptions(template: $run['template'], huisstijl: $huisstijl, options: $run['options']),
		];

	}//end pdfSetup()

	/**
	 * Every warning of a render, with the pipeline's output warnings last.
	 *
	 * @param array<int, array<int, string>> $parts The warnings of the steps before the output.
	 *
	 * @return array<int, string>
	 */
	private function renderWarnings(array $parts): array {
		$parts[] = $this->production->pipeline->getLastOutputWarnings();

		return array_merge(...$parts);

	}//end renderWarnings()

	/**
	 * Fill an office template and produce the output bytes.
	 *
	 * An office template carries its own house style, so a requested
	 * huisstijl is not applied and the warnings say so.
	 *
	 * @param array<string, mixed> $run      The generation run: template, format and options.
	 * @param array<string, mixed> $resolved The resolved data and the warnings so far.
	 *
	 * @return array<string, mixed> The rendering, in the shape renderDocument() returns.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-office-templates-render-through-the-conversion-cascade-req-ddota-003
	 */
	private function renderOfficeDocument(array $run, array $resolved): array {
		$warnings = $resolved['warnings'];
		if (empty($run['options']['huisstijlId']) === false) {
			$warnings[] = 'A huisstijl is not applied to an office template; the document keeps its own house style.';
		}

		$rendered = $this->officeRenderer->render(
			template: $run['template'],
			data: $resolved['data'],
			format: $run['format'],
			options: $run['options']
		);

		return [
			'data' => $resolved['data'],
			'huisstijl' => null,
			'pdfOptions' => [],
			'html' => $rendered['html'],
			'content' => $rendered['content'],
			'warnings' => array_merge($warnings, $rendered['warnings']),
			'fragments' => $rendered['fragments'],
		];
	}//end renderOfficeDocument()

	/**
	 * A Twig template's text with its fragment references resolved.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return array{content: string, warnings: array<int, string>, fragments: array<int, string>}
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-reusable-text-fragments-bouwstenen-resolve-in-templates-req-ddota-004
	 */
	private function twigContent(array $template): array {
		$content = (string) ($template['content'] ?? '');
		if ($this->officeRenderer === null) {
			return ['content' => $content, 'warnings' => [], 'fragments' => []];
		}

		return $this->officeRenderer->resolveTwigFragments(content: $content, namespace: (string) ($template['namespace'] ?? ''));
	}//end twigContent()

	/**
	 * Write the generatedDocument audit entry for a generation.
	 *
	 * @param array<string, mixed> $run     The generation run.
	 * @param array<string, mixed> $outcome The filed formal and plain documents and the warnings.
	 *
	 * @return array<string, mixed> The audit entry.
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	private function logGenerated(array $run, array $outcome): array {
		return $this->output->log->log(
			generation: new DocumentGenerationRecord(
				template: [
					'id' => $run['templateId'],
					'version' => ($run['template']['version'] ?? null),
					'name' => ($run['template']['name'] ?? ''),
				],
				dataRefs: $run['dataRefs'],
				format: $run['format'],
				userId: (string)($run['options']['userId'] ?? ''),
				extra: array_merge($run['recordFields'], $outcome['plain']['record'], $this->templateRecord(run: $run, outcome: $outcome))
			),
			outcome: [
				'status' => 'generated',
				'warnings' => $outcome['warnings'],
				'caseId' => ($run['options']['caseId'] ?? null),
				'errorMessage' => null,
				'fileId' => $outcome['stored']['fileId'],
				'filePath' => $outcome['stored']['path'],
			]
		);
	}//end logGenerated()

	/**
	 * Hand a stored document to the case system when a destination applies (REQ-GSC-002).
	 *
	 * Only a filed document is delivered; recording the delivery never fails
	 * the generation, it adds a warning instead (design D3, D4).
	 *
	 * @param array<string, mixed> $run     The generation run.
	 * @param array<string, mixed> $outcome The filed documents, the audit entry and the warnings.
	 *
	 * @return array<string, mixed> The outcome with the linked audit entry and any delivery warning.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
	 */
	private function deliverToCaseSystem(array $run, array $outcome): array {
		if ($this->caseSystem === null || $run['outputMode'] === 'return') {
			return $outcome;
		}

		$sent = $this->caseSystem->recordGeneration(
			template: ['id' => $run['templateId'], 'namespace' => ($run['template']['namespace'] ?? '')],
			document: $outcome['metadata'],
			generation: ['stored' => $outcome['stored'], 'options' => $run['options'], 'format' => $run['format']]
		);

		$outcome['metadata'] = $sent['document'];
		$outcome['warnings'] = array_merge($outcome['warnings'], $sent['warnings']);

		return $outcome;
	}//end deliverToCaseSystem()

	/**
	 * What the audit entry records about the template's type and fragments.
	 *
	 * A Twig template without fragments adds nothing, so its entry is as before.
	 *
	 * @param array<string, mixed> $run     The generation run.
	 * @param array<string, mixed> $outcome The rendering.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-office-templates-render-through-the-conversion-cascade-req-ddota-003
	 */
	private function templateRecord(array $run, array $outcome): array {
		$record = [];
		if ($this->officeRenderer !== null && $this->officeRenderer->isOffice(template: $run['template']) === true) {
			$record['templateType'] = OfficeTemplateRenderer::TYPE_OFFICE;
		}

		$fragments = ($outcome['rendered']['fragments'] ?? []);
		if ($fragments !== []) {
			$record['templateType'] ??= 'twig';
			$record['fragments'] = $fragments;
		}

		return $record;
	}//end templateRecord()

	/**
	 * The answer of a generation: the bytes, the audit entry and where the output went.
	 *
	 * @param array<string, mixed> $run     The generation run.
	 * @param array<string, mixed> $outcome The rendering, the filed documents, the audit entry and the warnings.
	 *
	 * @return array<string, mixed> The generation result.
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	private function generationResult(array $run, array $outcome): array {
		$stored  = $outcome['stored'];
		$content = $outcome['rendered']['content'];

		return [
			'content' => $content,
			'html' => $outcome['rendered']['html'],
			'format' => $run['format'],
			'metadata' => $outcome['metadata'],
			'plainRendition' => $outcome['plain']['rendition'],
			'templateVersion' => ($run['template']['version'] ?? null),
			'warnings' => $outcome['warnings'],
			'output' => [
				'mode' => $run['outputMode'],
				'fileId' => $stored['fileId'],
				'path' => $stored['path'],
				'name' => $stored['name'],
				'size' => $stored['size'],
			],
		] + $this->production->pipeline->describeOutput(content: $content, format: $run['format']);
	}//end generationResult()


	/**
	 * Generate an HTML preview of a template without producing final output.
	 *
	 * Resolves data and renders the Twig template but returns plain HTML
	 * without PDF/ODF conversion. No audit log entry is created for previews.
	 *
	 * @param string $templateId The UUID of the template to preview
	 * @param array $dataRefs Data references: [{register, schema, id}, ...]
	 * @param array $options Options: huisstijlId, adHocData, listRefs.
	 *                       listRefs: [{register, schema, filter?, limit?,
	 *                       order?, as?}, ...] — each resolves to an array
	 *                       of objects under the Twig context key 'as'
	 *                       (default: schema + '_list')
	 *
	 * @return array{html: string, warnings: string[]}
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function generatePreview(
		string $templateId,
		array $dataRefs,
		array $options = [],
	): array {
		$template = $this->sources->templates->getTemplate(id: $templateId);
		$preview = $this->renderPreview(run: ['template' => $template, 'dataRefs' => $dataRefs, 'options' => $options]);

		return [
			'html' => $preview['html'],
			'warnings' => $preview['warnings'],
		];

	}//end generatePreview()

	/**
	 * Preview a template and name the fields it fills.
	 *
	 * The preview of generatePreview(), plus the template's merge fields in
	 * the resolved data: each with its path, label, source, value and whether
	 * it is filled, and whether all are. Like the preview it stores nothing
	 * and logs nothing.
	 *
	 * @param string $templateId The UUID of the template to preview
	 * @param array  $dataRefs   Data references: [{register, schema, id}, ...]
	 * @param array  $options    Options: huisstijlId, adHocData, listRefs.
	 *
	 * @return array{html: string, warnings: string[], fields: array<int, array<string, string|bool>>, complete: bool}
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function generateMergePreview(
		string $templateId,
		array $dataRefs,
		array $options = [],
	): array {
		$template = $this->sources->templates->getTemplate(id: $templateId);
		$preview = $this->renderPreview(run: ['template' => $template, 'dataRefs' => $dataRefs, 'options' => $options]);
		$mergeFields = ($this->mergeFields ?? new TemplateMergeFieldService());
		$merge = $mergeFields->resolve(template: $template, data: $preview['data']);

		return [
			'html' => $preview['html'],
			'warnings' => $preview['warnings'],
			'fields' => $merge['fields'],
			'complete' => $merge['complete'],
		];

	}//end generateMergePreview()

	/**
	 * Resolve a template's data and render it with the house style, without output.
	 *
	 * @param array<string, mixed> $run The preview run: template, dataRefs
	 *                                  ([{register, schema, id}, ...]) and options
	 *                                  (huisstijlId, adHocData, listRefs).
	 *
	 * @return array{html: string, warnings: string[], data: array}
	 *
	 * @throws Exception If rendering fails
	 */
	private function renderPreview(array $run): array {
		$resolved = $this->resolveTemplateData(run: $run);
		if ($this->officeRenderer !== null && $this->officeRenderer->isOffice(template: $run['template']) === true) {
			// An office preview shows the filled document's text; the PDF of the
			// same fill comes from a generation with format pdf.
			$filled = $this->officeRenderer->fill(template: $run['template'], data: $resolved['data']);
			return [
				'html' => $filled['html'],
				'warnings' => array_merge($resolved['warnings'], $filled['warnings']),
				'data' => $resolved['data'],
			];
		}

		$huisstijl = $this->production->pipeline->loadHuisstijl(huisstijlId: ($run['options']['huisstijlId'] ?? null));
		$twig = $this->twigContent(template: $run['template']);
		$renderResult = $this->production->pipeline->renderWithHuisstijl(
			templateContent: $twig['content'],
			data: $resolved['data'],
			huisstijl: $huisstijl
		);

		return [
			'html' => $renderResult['html'],
			'warnings' => array_merge($resolved['warnings'], $twig['warnings'], $renderResult['warnings']),
			'data' => $resolved['data'],
		];

	}//end renderPreview()

	/**
	 * Resolve the data of an office template and fill its DOCX, without
	 * converting, storing or logging anything: the one fill every format of
	 * a multi-format run is made from.
	 *
	 * @param array<string, mixed> $template The office template.
	 * @param array                $dataRefs Data references: [{register, schema, id}, ...].
	 * @param array                $options  Options: adHocData, listRefs.
	 *
	 * @return array{docx: string, html: string, warnings: array<int, string>, fragments: array<int, string>}
	 *
	 * @throws Exception When no office renderer is wired (501), or the source is missing (404) or unreadable (422).
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/document-creatie-sjablonen/spec.md
	 */
	public function fillOfficeTemplate(array $template, array $dataRefs, array $options = []): array {
		if ($this->officeRenderer === null) {
			throw new Exception(message: 'Office templates cannot be rendered on this server', code: 501);
		}

		$resolved = $this->resolveTemplateData(run: ['dataRefs' => $dataRefs, 'options' => $options]);
		$filled = $this->officeRenderer->fill(template: $template, data: $resolved['data']);
		$filled['warnings'] = array_merge($resolved['warnings'], $filled['warnings']);

		return $filled;

	}//end fillOfficeTemplate()

	/**
	 * Generate documents for multiple objects in a single request.
	 *
	 * For batches <= SYNC_BATCH_LIMIT objects processing is synchronous.
	 * For larger batches a queued background job is dispatched and a jobId
	 * is returned so the caller can poll GET /api/documents/jobs/{jobId}.
	 *
	 * Note: `options.listRefs` is still NOT supported on this path. As of
	 * document-output-destinations-and-bulk-retention the async job no
	 * longer discards its per-object output (see REQ-DDOB-006) — the
	 * original justification for excluding listRefs (nowhere for a
	 * per-object-resolved collection to end up) no longer holds — but
	 * wiring listRefs through bulk was intentionally left out of this
	 * change's scope; it remains unimplemented pending a real use case.
	 * See openspec/changes/archive/2026-09-28-document-generation-list-refs/proposal.md and
	 * openspec/changes/document-output-destinations-and-bulk-retention/proposal.md.
	 *
	 * For batches larger than SYNC_BATCH_LIMIT (async), `options.output.mode`
	 * MUST be exactly 'files' — the generated bytes have nowhere to go once
	 * the job is queued and today's synchronous HTTP response has already
	 * returned, so 'return' (default) and 'both' are both rejected with
	 * HTTP 400 (REQ-DDOB-005).
	 *
	 * @param string $templateId The UUID of the template
	 * @param array $objectIds Array of object UUIDs to generate for
	 * @param array $options Options: register, schema, format, huisstijlId,
	 *                       userId, output. For batches >SYNC_BATCH_LIMIT,
	 *                       options.output.mode must be 'files'.
	 *
	 * @return array Synchronous: {results, total, completed, errors}
	 *               Async: {jobId, status, total}
	 *
	 * @throws Exception If dispatch fails, or if an async batch does not
	 *                   request options.output.mode 'files'
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-005
	 */
	public function generateBulk(
		string $templateId,
		array $objectIds,
		array $options = [],
	): array {
		$count = count($objectIds);

		if ($count <= self::SYNC_BATCH_LIMIT) {
			$bulk = new SyncBulkGeneration(documents: $this, documentLogger: $this->output->log);
			return $bulk->run(templateId: $templateId, objectIds: $objectIds, options: $options);
		}

		$this->validateAsyncOutputMode(options: $options);

		return $this->dispatchBulkJob(run: ['templateId' => $templateId, 'objectIds' => $objectIds, 'options' => $options]);

	}//end generateBulk()

	/**
	 * Validate that an async (>SYNC_BATCH_LIMIT) bulk request requests
	 * options.output.mode 'files' — the only mode that makes sense once
	 * the job is queued and the HTTP response has already returned.
	 *
	 * @param array $options The request options
	 *
	 * @return void
	 *
	 * @throws Exception Code 400 if options.output.mode is not exactly 'files'
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-005
	 */
	private function validateAsyncOutputMode(array $options): void {
		$mode = $this->resolveOutputMode(options: $options);

		if ($mode !== 'files') {
			throw new Exception(
				message: 'Asynchronous bulk generation (more than ' . self::SYNC_BATCH_LIMIT . ' objects) '
					. 'discards generated output unless options.output.mode is "files". '
					. 'Set options.output.mode="files" and retry.',
				code: 400
			);
		}

	}//end validateAsyncOutputMode()

	/**
	 * Get the status of an async bulk document generation job.
	 *
	 * @param string $jobId The job UUID
	 *
	 * @return array|null The job status or null if not found
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	public function getJobStatus(string $jobId): ?array {
		return $this->production->jobs->get(jobId: $jobId);

	}//end getJobStatus()

	/**
	 * Update an async job status in the app config.
	 *
	 * @param string $jobId The job UUID
	 * @param array $status The status data to store
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	public function updateJobStatus(string $jobId, array $status): void {
		$this->production->jobs->put(jobId: $jobId, status: $status);

	}//end updateJobStatus()

	/**
	 * Validate that the requested format is supported.
	 *
	 * @param string $format The output format
	 *
	 * @return void
	 *
	 * @throws Exception If the format is not supported
	 */
	private function validateFormat(string $format): void {
		if (in_array(needle: $format, haystack: self::VALID_FORMATS, strict: true) === false) {
			$valid = implode(', ', self::VALID_FORMATS);
			throw new Exception(
				message: "Unsupported format '{$format}'. Valid formats: {$valid}",
				code: 400
			);
		}

	}//end validateFormat()

	/**
	 * Resolve and validate options.output.mode.
	 *
	 * @param array $options The request options
	 *
	 * @return string One of 'return', 'files', 'both'
	 *
	 * @throws Exception Code 400 if an unsupported mode is requested
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-001
	 */
	private function resolveOutputMode(array $options): string {
		$mode = $options['output']['mode'] ?? self::DEFAULT_OUTPUT_MODE;

		if (in_array(needle: $mode, haystack: self::VALID_OUTPUT_MODES, strict: true) === false) {
			$valid = implode(', ', self::VALID_OUTPUT_MODES);
			throw new Exception(
				message: "Unsupported options.output.mode '{$mode}'. Valid values: {$valid}",
				code: 400
			);
		}

		return $mode;
	}//end resolveOutputMode()

	/**
	 * Refuse a request that names a case-system destination but files nothing (design D3).
	 *
	 * @param array<string, mixed> $options The generation options (`output.caseSystem`).
	 * @param string               $mode    The resolved output mode.
	 *
	 * @return void
	 *
	 * @throws Exception Code 400 when `output.caseSystem` is set with mode `return`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-stored-document-gets-a-delivery-for-its-destination-req-gsc-002
	 */
	private function assertStoredMode(array $options, string $mode): void {
		$override = ($options['output']['caseSystem'] ?? null);
		if ($mode === 'return' && is_array($override) === true && $override !== []) {
			throw new Exception(message: CaseSystemDeliveryService::MUST_STORE, code: 400);
		}

	}//end assertStoredMode()

	/**
	 * Build the effective storage target path for a generation.
	 *
	 * An explicit `options.output.targetPath` always wins. Otherwise the
	 * default is `DocuDesk/<template namespace>/`. When a template array is
	 * not supplied (the async bulk job calls this once, before its
	 * per-object loop, with no template already loaded) the template is
	 * looked up via TemplateService.
	 *
	 * @param string $templateId The template UUID
	 * @param string|null $explicitTargetPath An explicit targetPath, if provided
	 * @param array|null $template A pre-fetched template array, if available
	 *
	 * @return string The effective target path (no trailing slash)
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-002
	 */
	public function buildOutputTargetPath(
		string $templateId,
		?string $explicitTargetPath,
		?array $template = null,
	): string {
		if (empty($explicitTargetPath) === false) {
			return rtrim($explicitTargetPath, '/');
		}

		if ($template === null) {
			try {
				$template = $this->sources->templates->getTemplate(id: $templateId);
			} catch (Exception $e) {
				$template = [];
			}
		}

		$namespace = $template['namespace'] ?? 'default';

		return self::DEFAULT_OUTPUT_FOLDER_PREFIX . '/' . $namespace;
	}//end buildOutputTargetPath()

	/**
	 * Build the filename a stored (or downloaded) document should use,
	 * mirroring the extension DocumentController's download response uses
	 * per format.
	 *
	 * @param string $filename The requested filename (without extension)
	 * @param string $format The output format (pdf, odf, html)
	 *
	 * @return string The filename including extension
	 */
	private function buildOutputFilename(string $filename, string $format): string {
		$basename = pathinfo($filename, PATHINFO_FILENAME);
		if (empty($basename) === true) {
			$basename = 'document';
		}

		$extension = '.pdf';
		if ($format === 'odf') {
			$extension = '.odt';
		} elseif ($format === 'html') {
			$extension = '.html';
		} elseif ($format === 'docx') {
			$extension = '.docx';
		}

		return $basename . $extension;
	}//end buildOutputFilename()

	/**
	 * Store the generated output in Files when the requested mode calls for
	 * it, applying the fail-open-for-'both' rule (REQ-DDOB-003): a targetPath
	 * validation failure (code 400) always propagates; a storage execution
	 * failure (code 507) propagates for mode 'files' but is downgraded to a
	 * warning for mode 'both' so the binary is still returned.
	 *
	 * @param string $mode The resolved output mode
	 * @param string $templateId The template UUID
	 * @param array $template The already-fetched template array
	 * @param string $format The output format
	 * @param string $content The generated content to store
	 * @param array $options The request options
	 * @param array $warnings Warnings accumulated so far
	 *
	 * @return array{fileId: int|null, path: string|null, name: string|null, size: int|null, warnings: string[]}
	 *
	 * @throws Exception If storage fails and the mode does not fail open
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-003
	 */
	/**
	 * Produce the plain-language rendition, when the template declared one.
	 *
	 * 🔴 BOTH RENDITIONS COME OUT OF ONE GENERATION, which is what makes
	 * REQ-DIO-04's fifth scenario true by construction: regenerating the formal
	 * letter after a correction regenerates the plain one in the same act,
	 * because there is no path that produces one without the other. A separate
	 * "regenerate the plain version" call would be a path somebody can forget,
	 * and a stale plain letter beside a corrected formal one is the failure the
	 * scenario names.
	 *
	 * 🔑 IT RENDERS FROM THE SAME DATA AND THE SAME HUISSTIJL. Rendering the
	 * plain counterpart from anything else would let the two letters disagree
	 * about a date while both claim to describe one decision.
	 *
	 * 🔑 A PLAIN RENDITION THAT COULD NOT BE STORED IS A WARNING, NOT A THROW,
	 * and only once the formal document is already filed. Everything that can
	 * refuse the pair has refused before this point; failing here would mean
	 * losing a formal letter that is already on disk over its companion.
	 *
	 * @param array<string, mixed> $run    The generation run: format, options and output mode.
	 * @param array<string, mixed> $formal The formal rendering (data, huisstijl, pdfOptions), the plan
	 *                                     (null when no counterpart is declared) and the filed formal document.
	 *
	 * @return array{rendition: array<string, mixed>|null, record: array<string, mixed>,
	 *               warnings: array<int, string>} The rendition, its record fields and any warnings.
	 *
	 * @spec openspec/changes/archive/2026-11-26-documents-in-and-out-of-the-building/specs/letter-correspondence-generation/spec.md
	 */
	private function producePlainRendition(array $run, array $formal): array {
		$plan = $formal['plan'];
		if ($plan === null || $this->plainRendition === null) {
			return ['rendition' => null, 'record' => [], 'warnings' => []];
		}

		[$content, $renderWarnings, $stored] = $this->renderAndStorePlain(run: $run, formal: $formal);

		$record = $this->plainRendition->recordFields(
			plan: $plan,
			formal: $formal['stored'],
			plainFile: $stored,
			moment: date('c')
		);

		return [
			'rendition' => $this->renditionEntry(plan: $plan, made: compact('content', 'stored', 'record') + ['format' => $run['format']]),
			'record' => $record,
			'warnings' => array_merge($renderWarnings, $stored['warnings']),
		];
	}//end producePlainRendition()

	/**
	 * The plain rendition as the generation result reports it.
	 *
	 * @param array<string, mixed> $plan The rendition plan.
	 * @param array<string, mixed> $made The rendered bytes (`content`), the output `format`, the stored plain file
	 *                                   (`stored`: `fileId`, `path`) and the rendition's record fields (`record`).
	 *
	 * @return array<string, mixed> The rendition entry.
	 */
	private function renditionEntry(array $plan, array $made): array {
		return [
			'content' => $made['content'],
			'format' => $made['format'],
			'templateId' => $plan['templateId'],
			'explains' => $made['record']['plainRenditionExplains'],
			'source' => $plan['source'],
			'acceptedBy' => $plan['acceptedBy'],
			'acceptedAt' => $plan['acceptedAt'],
			'fileId' => $made['stored']['fileId'],
			'path' => $made['stored']['path'],
		];

	}//end renditionEntry()

	/**
	 * Render the plain-language template with the formal document's data and huisstijl, and store it beside it.
	 *
	 * @param array<string, mixed> $run    The generation run.
	 * @param array<string, mixed> $formal The formal document's data, huisstijl and pdf options, and the accepted plain
	 *                                     rendition plan under `plan`.
	 *
	 * @return array{0: string, 1: list<string>, 2: array<string, mixed>} The content, the render warnings and the stored file.
	 *
	 * @spec openspec/changes/archive/2026-11-26-documents-in-and-out-of-the-building/specs/letter-correspondence-generation/spec.md
	 */
	private function renderAndStorePlain(array $run, array $formal): array {
		$plan     = $formal['plan'];
		$pipeline = $this->production->pipeline;
		$rendered = $pipeline->renderWithHuisstijl(templateContent: $plan['content'], data: $formal['data'], huisstijl: $formal['huisstijl']);
		$content  = $pipeline->produceOutput(htmlContent: $rendered['html'], format: $run['format'], pdfOptions: $formal['pdfOptions']);

		$stored = $this->storeOutputIfRequested(
			run: self::plainRun(run: $run, plan: $plan),
			output: ['content' => $content, 'warnings' => $pipeline->getLastOutputWarnings()]
		);

		return [$content, $rendered['warnings'], $stored];
	}//end renderAndStorePlain()

	/**
	 * The generation run of the plain rendition: the plan's template, the formal run's namespace and a filename
	 * that says it is the plain-language version.
	 *
	 * @param array<string, mixed> $run  The formal generation run.
	 * @param array<string, mixed> $plan The accepted plain rendition plan.
	 *
	 * @return array<string, mixed> The plain run.
	 */
	private static function plainRun(array $run, array $plan): array {
		return [
			'templateId' => $plan['templateId'],
			'template' => ['namespace' => ($run['options']['namespace'] ?? '')],
			'options' => ['filename' => ((string)($run['options']['filename'] ?? 'document')) . '-in-gewone-taal'] + $run['options'],
		] + $run;

	}//end plainRun()

	/**
	 * File the rendered bytes when the caller asked for them to be stored.
	 *
	 * @param array<string, mixed> $run    The generation run: outputMode (`return` hands the bytes back unfiled,
	 *                                     anything else files them), templateId, template, format and options
	 *                                     (carrying `userId` and the target).
	 * @param array<string, mixed> $output The rendered bytes (`content`) and the warnings collected so far.
	 *
	 * @return array{fileId: ?int, path: ?string, name: ?string, size: ?int, warnings: array<int, string>}
	 *         What was filed, or nulls when the mode was `return`.
	 *
	 * @spec exclude Private helper of generateDocument(); the storing rule is specified there.
	 */
	private function storeOutputIfRequested(array $run, array $output): array {
		if ($run['outputMode'] === 'return') {
			return $this->storedOutput(stored: [], warnings: $output['warnings']);
		}

		return $this->fileOutput(run: $run, output: $output);
	}//end storeOutputIfRequested()

	/**
	 * File the rendered bytes for the run's user; mode `both` turns a storage failure into a warning.
	 *
	 * @param array<string, mixed> $run The generation run.
	 * @param array<string, mixed> $output The rendered bytes (`content`) and the warnings collected so far.
	 *
	 * @return array{fileId: ?int, path: ?string, name: ?string, size: ?int, warnings: array<int, string>}
	 *         What was filed, or nulls when a tolerated storage failure left it unfiled.
	 *
	 * @throws Exception 400 without a user, or the storage failure when the mode does not tolerate it.
	 */
	private function fileOutput(array $run, array $output): array {
		$target = $this->storeTarget(run: $run);
		try {
			$stored = $this->output->storage->store(...$target, content: $output['content']);
		} catch (Exception $e) {
			$this->rethrowUnlessTolerated(run: $run, failure: $e);
			$stored = [];
			$output['warnings'][] = 'Document generated but could not be stored in Files: ' . $e->getMessage();
		}

		return $this->storedOutput(stored: $stored, warnings: $output['warnings']);
	}//end fileOutput()

	/**
	 * Who the bytes are filed for, and where: refused before anything is stored when there is no user.
	 *
	 * @param array<string, mixed> $run The generation run: templateId, template, format and options
	 *                                  (carrying `userId`, `filename` and `output.targetPath`).
	 *
	 * @return array{userId: string, targetPath: string, filename: string} The store arguments.
	 *
	 * @throws Exception 400 when options.userId is missing or empty.
	 */
	private function storeTarget(array $run): array {
		$userId = (string)($run['options']['userId'] ?? '');
		if ($userId === '') {
			throw new Exception(message: 'options.userId is required to store generated documents in Files', code: 400);
		}

		return [
			'userId' => $userId,
			'targetPath' => $this->buildOutputTargetPath(
				templateId: $run['templateId'],
				explicitTargetPath: ($run['options']['output']['targetPath'] ?? null),
				template: $run['template']
			),
			'filename' => $this->buildOutputFilename(filename: ($run['options']['filename'] ?? 'document'), format: $run['format']),
		];
	}//end storeTarget()

	/**
	 * Rethrow a storage failure unless mode `both` tolerates it: only a storage failure, never a refused path.
	 *
	 * @param array<string, mixed> $run The generation run.
	 * @param Exception $failure What storing threw.
	 *
	 * @return void
	 *
	 * @throws Exception The failure, when it is not tolerated.
	 */
	private function rethrowUnlessTolerated(array $run, Exception $failure): void {
		if ($run['outputMode'] === 'both' && $failure->getCode() === DocumentStorageService::ERROR_CODE_STORAGE_FAILURE) {
			return;
		}

		throw $failure;
	}//end rethrowUnlessTolerated()

	/**
	 * The stored-output shape: the filed refs, or nulls when nothing was filed.
	 *
	 * @param array<string, mixed> $stored What the storage service returned, or [].
	 * @param array<int, string> $warnings The warnings collected so far.
	 *
	 * @return array{fileId: ?int, path: ?string, name: ?string, size: ?int, warnings: array<int, string>}
	 */
	private function storedOutput(array $stored, array $warnings): array {
		return [
			'fileId' => ($stored['fileId'] ?? null),
			'path' => ($stored['path'] ?? null),
			'name' => ($stored['name'] ?? null),
			'size' => ($stored['size'] ?? null),
			'warnings' => $warnings,
		];
	}//end storedOutput()

	/**
	 * Dispatch an async bulk generation background job.
	 *
	 * Computes the per-job storage folder once (REQ-DDOB-006):
	 * `<targetPath>/<jobId>/`, where `<targetPath>` is the request's
	 * `options.output.targetPath` if provided, else the same
	 * `DocuDesk/<template namespace>/` default single-generate uses. Every
	 * per-object `generateDocument()` call the job makes uses this same
	 * fixed path, so a large batch's outputs land in one folder instead of
	 * spraying across the destination.
	 *
	 * @param array<string, mixed> $run The bulk run: templateId, objectIds and options
	 *                                  (options.output.mode is already validated
	 *                                  to be 'files' by the caller).
	 *
	 * @return array{jobId: string, status: string, total: int}
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-006
	 */
	private function dispatchBulkJob(array $run): array {
		$jobId = $this->production->jobs->newId();
		$argument = [
			'jobId' => $jobId,
			'templateId' => $run['templateId'],
			'objectIds' => $run['objectIds'],
			'options' => $this->perJobOptions(run: $run, jobId: $jobId),
		];

		$this->production->jobs->enqueue(jobId: $jobId, status: (new BulkJobStatus())->queued(argument: $argument), argument: $argument);

		return [
			'jobId' => $jobId,
			'status' => 'queued',
			'total' => count($run['objectIds']),
		];

	}//end dispatchBulkJob()

	/**
	 * The bulk run's options with the output target path fixed to the job's own folder.
	 *
	 * @param array<string, mixed> $run   The bulk run: templateId, objectIds and options.
	 * @param string               $jobId The job id.
	 *
	 * @return array<string, mixed> The options every per-object generation of the job uses.
	 */
	private function perJobOptions(array $run, string $jobId): array {
		$options = $run['options'];
		$baseTargetPath = $this->buildOutputTargetPath(
			templateId: $run['templateId'],
			explicitTargetPath: ($options['output']['targetPath'] ?? null)
		);
		$options['output']['targetPath'] = $baseTargetPath . '/' . $jobId;

		return $options;

	}//end perJobOptions()

}//end class
