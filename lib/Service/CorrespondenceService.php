<?php

/**
 * Correspondence Service
 *
 * Orchestrates end-to-end correspondence generation: fetch template,
 * resolve recipient data, render with huisstijl, produce output in
 * multiple formats, and log to the correspondence register.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-output-format-selection
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-generation-api
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-email-body-generation
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-register-logging
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Kernel\Contracts\CorrespondenceServiceInterface;
use OCA\Filinq\Kernel\JobQueueInterface;
use OCA\Filinq\Service\Charts\SvgRasterizer;
use OCA\Filinq\Service\Conversion\HtmlToOfficeConverter;
use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\Support\PdfRendering;
use OCA\Filinq\Service\Support\TemplateSources;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Service for generating correspondence from templates with recipient data
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 *
 * @spec openspec/changes/letter-correspondence-generation/tasks.md#task-2
 */
class CorrespondenceService implements CorrespondenceServiceInterface {

	/**
	 * Maximum number of recipients for synchronous batch processing
	 *
	 * @var int
	 */
	/**
	 * Where a letter an agent generates is saved in the user's Files: the
	 * folder My documents shows (see DocumentService::DEFAULT_OUTPUT_FOLDER_PREFIX
	 * for why it is still called DocuDesk).
	 *
	 * @var string
	 */
	public const AGENT_LETTER_FOLDER = 'DocuDesk';

	private const SYNC_BATCH_LIMIT = 10;

	/**
	 * Default output format
	 *
	 * @var string
	 */
	private const DEFAULT_FORMAT = 'pdf';

	/**
	 * Valid output formats
	 *
	 * @var string[]
	 */
	private const VALID_FORMATS = ['pdf', 'docx', 'html', 'email'];

	/**
	 * Service for template CRUD.
	 *
	 * @var TemplateService
	 */
	private readonly TemplateService $templateService;

	/**
	 * Service for data resolution.
	 *
	 * @var DataResolverService
	 */
	private readonly DataResolverService $dataResolver;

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
	 * App manager interface.
	 *
	 * @var IAppManager
	 */
	private readonly IAppManager $appManager;

	/**
	 * Container for DI.
	 *
	 * @var ContainerInterface
	 */
	private readonly ContainerInterface $container;

	/**
	 * Constructor for CorrespondenceService
	 *
	 * @param TemplateSources $sources The template store and the data resolver.
	 * @param PdfRendering $rendering The template renderer and the PDF generator.
	 * @param OpenRegisterAccess $openRegister The app manager and container that reach OpenRegister.
	 * @param JobQueueInterface $jobList Nextcloud job list for async
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param IAppConfig $appConfig App configuration accessor
	 *
	 * @return void
	 */
	public function __construct(
		TemplateSources $sources,
		PdfRendering $rendering,
		OpenRegisterAccess $openRegister,
		private readonly JobQueueInterface $jobList,
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $appConfig,
	) {
		$this->appManager = $openRegister->apps;
		$this->container = $openRegister->container;
		$this->templateRenderer = $rendering->renderer;
		$this->pdfService = $rendering->pdf;
		$this->templateService = $sources->templates;
		$this->dataResolver = $sources->data;

	}//end __construct()

	/**
	 * Resolve the configured sync-batch limit, falling back to the constant.
	 *
	 * Reads `filinq.correspondence.sync_batch_limit` (canonical key declared
	 * in manifest.yaml under docudesk-adopt-or-abstractions task 11).
	 *
	 * @return int
	 */
	private function getSyncBatchLimit(): int {
		$value = $this->appConfig->getValueString(
			'filinq',
			'correspondence.sync_batch_limit',
			''
		);
		if ($value !== '') {
			return (int)$value;
		}

		return self::SYNC_BATCH_LIMIT;
	}//end getSyncBatchLimit()

	/**
	 * Resolve the configured default output format, falling back to the constant.
	 *
	 * Reads `filinq.correspondence.default_format` (canonical key declared in
	 * manifest.yaml under docudesk-adopt-or-abstractions task 11).
	 *
	 * @return string
	 */
	private function getDefaultFormat(): string {
		$value = $this->appConfig->getValueString(
			'filinq',
			'correspondence.default_format',
			''
		);
		if ($value !== '') {
			return $value;
		}

		return self::DEFAULT_FORMAT;
	}//end getDefaultFormat()

	/**
	 * Get the ObjectService from OpenRegister
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService The ObjectService instance
	 *
	 * @throws RuntimeException If OpenRegister is not available
	 */
	private function getObjectService(): \OCA\OpenRegister\Service\ObjectService {
		return (new DocumentObjectServiceResolver(container: $this->container, appManager: $this->appManager))->resolve();
	}//end getObjectService()

	/**
	 * Who generates the letter: the signed-in user when there is one, else the
	 * `userId` a sessionless caller (a background job) passes.
	 *
	 * An agent calls `generateCorrespondence` with options it composes itself,
	 * so `options.userId` cannot be trusted while a user is signed in: the
	 * session's user is the invoking principal and is recorded as `generatedBy`
	 * (filinq-mcp-surface, mcp-generation-tools REQ-DDMGT-005). Without this an
	 * agent call carried no user and the correspondence row was refused.
	 *
	 * @param array<string, mixed> $options The generation options.
	 *
	 * @return string The acting user id, or '' when there is none.
	 *
	 * @spec openspec/specs/mcp-generation-tools/spec.md#requirement-invocations-are-grant-gated-and-attributably-logged-req-ddmgt-005
	 */
	private function actingUid(array $options): string {
		try {
			$session = $this->container->get(\OCP\IUserSession::class);
		} catch (\Throwable $e) {
			$session = null;
		}

		$user = null;
		if ($session instanceof \OCP\IUserSession) {
			$user = $session->getUser();
		}

		if ($user !== null) {
			return $user->getUID();
		}

		$passed = $options['userId'] ?? null;
		if (is_string($passed) === false) {
			return '';
		}

		return $passed;
	}//end actingUid()

	/**
	 * Generate one letter for an agent and save it in the invoking user's Files.
	 *
	 * Runs the same generation as generate() (template, data, huisstijl,
	 * render, correspondence log with the signed-in user as generator), then
	 * saves the rendered letter in the user's DocuDesk folder, the folder My
	 * documents shows. The answer names the saved file and never carries the
	 * rendered bytes: an agent can pass the fileId on (to startSigningRequest
	 * as documentFileId), and a PDF or DOCX answer stays JSON.
	 *
	 * @param string $templateId The UUID of the template to use
	 * @param array  $dataRefs   The recipient's data: a list of objects, each {"register": "<register slug>",
	 *                           "schema": "<schema slug>", "id": "<object uuid>"}, for example
	 *                           [{"register": "brp", "schema": "ingeschreven-persoon", "id": "..."}]
	 * @param array  $options    Options object: {"format": "pdf"|"docx"|"html"}, optionally huisstijlId,
	 *                           caseReference, recipientType
	 *
	 * @return array{fileId: int, path: string, name: string, format: string, warnings: array, correspondenceId: string}
	 *
	 * @throws Exception If generation fails, code 401 without a signed-in user, or the storage failure
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	#[McpTool(
		name: 'generateCorrespondence',
		// `generate`, not `create`: it renders a document from a template and a
		// data source, which is a different authority from authoring one.
		subject: 'correspondence',
		action: 'generate',
		description: 'Generate one letter from a Filinq template for one recipient: resolves the '
			. 'recipient\'s data from OpenRegister, applies the organisation huisstijl, renders the '
			. 'template, saves the letter in your Files (folder DocuDesk) and logs it to the '
			. 'correspondence register. Answers the saved file\'s fileId, which startSigningRequest '
			. 'takes as documentFileId. Use searchTemplate first to find the template id. Generates '
			. 'a single letter only -- batch mail-merge is not available to agents.',
		readOnlyHint: false,
		destructiveHint: false,
		idempotentHint: false,
		scope: 'create',
		// The letter lands in the caller's own Files and the instance's correspondence log;
		// nobody outside is reached (sending it for signing is startSigningRequest, which is).
		reach: 'instance'
	)]
	public function generateIntoFiles(string $templateId, array $dataRefs, array $options = []): array {
		$uid = $this->actingUid(options: []);
		if ($uid === '') {
			throw new Exception(message: 'A letter is saved in the Files of a signed-in user; there is none.', code: 401);
		}

		$this->refuseMalformedDataRefs(dataRefs: $dataRefs);
		$letter = $this->generate(templateId: $templateId, dataRefs: $dataRefs, options: $options);
		$format = (string)($letter['format'] ?? 'pdf');
		$templateName = (string)($letter['registerEntry']['templateName'] ?? 'Brief');

		$storage = $this->container->get(DocumentStorageService::class);
		$stored = $storage->store(
			userId: $uid,
			targetPath: self::AGENT_LETTER_FOLDER,
			filename: $this->agentLetterName(templateName: $templateName, format: $format),
			content: (string)($letter['content'] ?? '')
		);

		return [
			'fileId' => (int)$stored['fileId'],
			'path' => self::AGENT_LETTER_FOLDER . '/' . $stored['name'],
			'name' => (string)$stored['name'],
			'format' => $format,
			'warnings' => ($letter['warnings'] ?? []),
			'correspondenceId' => (string)($letter['registerEntry']['id'] ?? ($letter['registerEntry']['uuid'] ?? '')),
		];
	}//end generateIntoFiles()

	/**
	 * Refuse data references that are not {register, schema, id} objects, with
	 * an answer an agent can correct from, before anything is generated.
	 *
	 * @param array $dataRefs The references the caller passed.
	 *
	 * @return void
	 *
	 * @throws Exception Code 400 naming the expected shape.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	private function refuseMalformedDataRefs(array $dataRefs): void {
		foreach ($dataRefs as $ref) {
			$complete = is_array($ref) === true
				&& is_string($ref['register'] ?? null) === true && $ref['register'] !== ''
				&& is_string($ref['schema'] ?? null) === true && $ref['schema'] !== ''
				&& is_string($ref['id'] ?? null) === true && $ref['id'] !== '';
			if ($complete === false) {
				throw new Exception(
					message: 'Each entry of dataRefs must be an object {"register": "<slug>", "schema": "<slug>", "id": "<uuid>"}.',
					code: 400
				);
			}
		}

	}//end refuseMalformedDataRefs()

	/**
	 * The file name of a letter an agent generated: the template's name and the moment, safe for Files.
	 *
	 * @param string $templateName The template's name.
	 * @param string $format       The output format.
	 *
	 * @return string The file name with its extension.
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	private function agentLetterName(string $templateName, string $format): string {
		$base = trim((string)preg_replace('/[^A-Za-z0-9 _.\-]+/', ' ', $templateName));
		$base = trim((string)preg_replace('/\s+/', ' ', $base), ' .');
		if ($base === '') {
			$base = 'Brief';
		}

		$extension = 'html';
		if ($format === 'pdf' || $format === 'docx') {
			$extension = $format;
		}

		return $base . ' ' . date('Y-m-d His') . '.' . $extension;
	}//end agentLetterName()

	/**
	 * Generate a single correspondence document
	 *
	 * Fetches the template, resolves recipient data, applies huisstijl,
	 * renders the template, produces the output, and logs to the register.
	 *
	 * @param string $templateId The UUID of the template to use
	 * @param array $dataRefs Array of data references with register/schema/id
	 * @param array $options Options: format (pdf|docx|html|email),
	 *                       huisstijlId, caseReference, recipientType, userId
	 *
	 * @return array{content: string, format: string, warnings: array, registerEntry: array}
	 *
	 * @throws Exception If generation fails
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-generation-api
	 * @spec openspec/changes/filinq-mcp-adoption/tasks.md#task-2-1
	 * @spec openspec/specs/template-charts/spec.md#REQ-DDTCH-007
	 */
	public function generate(string $templateId, array $dataRefs, array $options = []): array {
		$options['userId'] = $this->actingUid(options: $options);
		$letter = $this->compose(templateId: $templateId, dataRefs: $dataRefs, options: $options);

		// Log to correspondence register.
		$registerEntry = $this->logCorrespondence(
			request: new CorrespondenceRequest(templateId: $templateId, options: $options),
			outcome: [
				'templateName' => ($letter['template']['name'] ?? ''),
				'dataRefs'     => $dataRefs,
				'status'       => 'generated',
				'errorMessage' => null,
			]
		);

		return [
			'content' => $letter['content'],
			'format' => $letter['format'],
			'warnings' => $letter['warnings'],
			'registerEntry' => $registerEntry,
		];

	}//end generate()

	/**
	 * Compose one letter without logging it.
	 *
	 * Fetches the template, resolves the data, applies the huisstijl, renders
	 * and produces the output. {@see generate()} logs what this returns; a send
	 * by email composes through here and logs the send instead, so one sent
	 * letter is one correspondence entry.
	 *
	 * @param string $templateId The UUID of the template to use
	 * @param array $dataRefs Array of data references with register/schema/id
	 * @param array $options Options: format (pdf|docx|html|email), huisstijlId, listRefs, adHocData, userId
	 *
	 * @return array{content: string, format: string, warnings: array, template: array}
	 *
	 * @throws Exception If composing fails
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-generation-api
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-1
	 */
	public function compose(string $templateId, array $dataRefs, array $options = []): array {
		$format = $options['format'] ?? $this->getDefaultFormat();
		$this->validateFormat(format: $format);

		// Fetch template.
		$template = $this->templateService->getTemplate(id: $templateId);

		// Resolve data from OpenRegister.
		// listRefs fill a template's tables from related records, as on the
		// document generation path (REQ-DDLR-001).
		$resolution = $this->dataResolver->resolve(
			dataRefs: $dataRefs,
			listRefs: ($options['listRefs'] ?? []),
			adHocData: ($options['adHocData'] ?? [])
		);
		$data = $resolution['data'];
		$warnings = $resolution['warnings'];

		// Check for resolution errors (add as warnings, don't abort).
		foreach ($resolution['errors'] as $error) {
			$ref = $error['register'] . '/' . $error['schema'] . '/' . $error['id'];
			$warnings[] = "Data resolution failed for {$ref}: {$error['message']}";
		}

		// Apply huisstijl if configured.
		$requester = null;
		if (is_string($options['userId'] ?? null) === true) {
			$requester = $options['userId'];
		}

		$huisstijl = $this->loadHuisstijl(huisstijlId: ($options['huisstijlId'] ?? null), uid: $requester);
		$pdfOptions = $this->buildPdfOptions(
			template: $template,
			huisstijl: $huisstijl,
			options: $options
		);
		$htmlContent = $this->renderWithHuisstijl(
			templateContent: $template['content'],
			data: $data,
			huisstijl: $huisstijl
		);

		// LibreOffice drops inline SVG on its way to DOCX, so charts go in as PNG.
		if ($format === 'docx') {
			$rasterized = $this->container->get(SvgRasterizer::class)->rasterizeInlineSvg(html: $htmlContent, format: 'docx');
			$htmlContent = $rasterized['html'];
			$warnings = array_merge($warnings, $rasterized['warnings']);
		}

		// Produce output in requested format.
		$content = $this->produceOutput(
			htmlContent: $htmlContent,
			format: $format,
			pdfOptions: $pdfOptions
		);

		return [
			'content' => $content,
			'format' => $format,
			'warnings' => $warnings,
			'template' => $template,
		];

	}//end compose()

	/**
	 * Log a letter sent by email, or a send that failed.
	 *
	 * The same correspondence entry {@see generate()} writes, in format
	 * `email`, with status `sent` (and sentAt, sentTo, sentBy in `extra`) or
	 * `failed` with the reason.
	 *
	 * @param string $templateId The template the letter was composed from.
	 * @param string $templateName The template's name.
	 * @param array $dataRefs The data references, the first being the recipient.
	 * @param array $options The send options: userId, recipientType, caseReference.
	 * @param array{status: string, errorMessage?: string|null, extra?: array<string, mixed>} $sending What the send did.
	 *
	 * @return array The created correspondence register entry, or [] when logging failed.
	 *
	 * @spec openspec/changes/archive/2026-11-24-letter-email-sending/tasks.md#task-1
	 */
	public function logSent(
		string $templateId,
		string $templateName,
		array $dataRefs,
		array $options,
		array $sending,
	): array {
		return $this->logCorrespondence(
			request: new CorrespondenceRequest(templateId: $templateId, options: (['format' => 'email'] + $options)),
			outcome: [
				'templateName' => $templateName,
				'dataRefs' => $dataRefs,
				'status' => $sending['status'],
				'errorMessage' => ($sending['errorMessage'] ?? null),
				'extra' => ($sending['extra'] ?? []),
			]
		);

	}//end logSent()

	/**
	 * Log a letter finished from a draft the clerk edited.
	 *
	 * The same correspondence entry {@see generate()} writes, through the same
	 * {@see logCorrespondence()}, plus the draft it came from and who edited it.
	 *
	 * @param string $templateId The template the draft was rendered from.
	 * @param string $templateName The template's name.
	 * @param array $dataRefs The data references the draft was rendered with.
	 * @param array $options The generation options: format, userId, recipientType, caseReference.
	 * @param string $draftId The documentDraft the letter was finished from.
	 * @param string $editedBy The user who edited and finished it.
	 *
	 * @return array The created correspondence register entry, or [] when logging failed.
	 *
	 * @spec openspec/changes/archive/2026-11-20-generate-draft-and-attended-edit/tasks.md#task-2.2
	 */
	public function logFinishedDraft(
		string $templateId,
		string $templateName,
		array $dataRefs,
		array $options,
		string $draftId,
		string $editedBy,
	): array {
		return $this->logCorrespondence(
			request: new CorrespondenceRequest(templateId: $templateId, options: $options),
			outcome: [
				'templateName' => $templateName,
				'dataRefs' => $dataRefs,
				'status' => 'generated',
				'errorMessage' => null,
				'extra' => ['draftId' => $draftId, 'editedBy' => $editedBy],
			]
		);

	}//end logFinishedDraft()

	/**
	 * Generate correspondence for a batch of recipients
	 *
	 * For batches of 10 or fewer, generation is synchronous.
	 * For larger batches, a background job is dispatched.
	 *
	 * @param string $templateId The UUID of the template to use
	 * @param array $recipientIds Array of recipient object UUIDs
	 * @param array $options Options: format, register, schema, huisstijlId,
	 *                       caseReference, recipientType, userId
	 *
	 * @return array Synchronous results or job info
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function generateBatch(
		string $templateId,
		array $recipientIds,
		array $options = [],
	): array {
		$request = new CorrespondenceRequest(templateId: $templateId, options: $options);

		if (count($recipientIds) <= $this->getSyncBatchLimit()) {
			return $this->generateBatchSync(request: $request, recipientIds: $recipientIds);
		}

		return $this->dispatchBatchJob(request: $request, recipientIds: $recipientIds);

	}//end generateBatch()

	/**
	 * Process a batch synchronously
	 *
	 * @param CorrespondenceRequest $request      The template and generation options
	 * @param array                 $recipientIds Array of recipient UUIDs
	 *
	 * @return array{results: array, total: int, completed: int, errors: int}
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	private function generateBatchSync(CorrespondenceRequest $request, array $recipientIds): array {
		$results = [];
		foreach ($recipientIds as $recipientId) {
			$results[] = $this->generateForRecipient(request: $request, recipientId: $recipientId);
		}

		$errorCount = count(
			array_filter(
				$results,
				static function ($resultItem) {
					return $resultItem['status'] === 'error';
				}
			)
		);

		return [
			'results' => $results,
			'total' => count($recipientIds),
			'completed' => (count($recipientIds) - $errorCount),
			'errors' => $errorCount,
		];

	}//end generateBatchSync()

	/**
	 * Generate the letter for one batch recipient, logging a failed entry when it fails
	 *
	 * @param CorrespondenceRequest $request     The template and generation options
	 * @param string                $recipientId The recipient UUID
	 *
	 * @return array The recipient's batch result
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	private function generateForRecipient(CorrespondenceRequest $request, string $recipientId): array {
		$dataRefs = [
			[
				'register' => ($request->options['register'] ?? ''),
				'schema' => ($request->options['schema'] ?? ''),
				'id' => $recipientId,
			],
		];

		try {
			$result = $this->generate(
				templateId: $request->templateId,
				dataRefs: $dataRefs,
				options: $request->options
			);
			return [
				'recipientId' => $recipientId,
				'status' => 'success',
				'content' => $result['content'],
				'warnings' => $result['warnings'],
			];
		} catch (Exception $e) {
			$this->logCorrespondence(
				request: $request,
				outcome: [
					'templateName' => '',
					'dataRefs'     => $dataRefs,
					'status'       => 'failed',
					'errorMessage' => $e->getMessage(),
				]
			);
			return [
				'recipientId' => $recipientId,
				'status' => 'error',
				'error' => $e->getMessage(),
			];
		}//end try

	}//end generateForRecipient()

	/**
	 * Dispatch a batch generation as a background job
	 *
	 * @param CorrespondenceRequest $request      The template and generation options
	 * @param array                 $recipientIds Array of recipient UUIDs
	 *
	 * @return array{jobId: string, status: string, totalRecipients: int}
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	private function dispatchBatchJob(CorrespondenceRequest $request, array $recipientIds): array {
		$jobId = $this->generateJobId();

		$this->jobList->add(
			JobQueueInterface::BATCH_CORRESPONDENCE,
			[
				'jobId' => $jobId,
				'templateId' => $request->templateId,
				'recipientIds' => $recipientIds,
				'options' => $request->options,
			]
		);

		// Store initial job status in app config via container.
		// SB1 fix: persist ownerUserId at the top level so the controller's
		// ownership check can actually read it (options.userId is never stored
		// in mid-job progress updates, so the old check always read null).
		$this->storeJobStatus(
			jobId: $jobId,
			data: [
				'status' => 'queued',
				'total' => count($recipientIds),
				'completed' => 0,
				'errors' => 0,
				'results' => [],
				'ownerUserId' => (string)($request->options['userId'] ?? ''),
			]
		);

		return [
			'jobId' => $jobId,
			'status' => 'queued',
			'totalRecipients' => count($recipientIds),
		];

	}//end dispatchBatchJob()

	/**
	 * Get the status of a batch job
	 *
	 * @param string $jobId The job UUID
	 *
	 * @return array|null The job status or null if not found
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
	 */
	public function getJobStatus(string $jobId): ?array {
		return $this->loadJobStatus(jobId: $jobId);
	}//end getJobStatus()

	/**
	 * Update the status of a batch job
	 *
	 * @param string $jobId The job UUID
	 * @param array $data The status data to store
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function storeJobStatus(string $jobId, array $data): void {
		try {
			$container = $this->container;
			$config = $container->get(\OCP\IAppConfig::class);
			$config->setValueString(
				'filinq',
				'correspondence_job_' . $jobId,
				json_encode($data)
			);
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to store job status: ' . $e->getMessage(),
				context: ['jobId' => $jobId]
			);
		}

	}//end storeJobStatus()

	/**
	 * Load the status of a batch job from app config
	 *
	 * @param string $jobId The job UUID
	 *
	 * @return array|null The job status or null if not found
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
	 */
	private function loadJobStatus(string $jobId): ?array {
		try {
			$container = $this->container;
			$config = $container->get(\OCP\IAppConfig::class);
			$value = $config->getValueString(
				'filinq',
				'correspondence_job_' . $jobId,
				''
			);

			if (empty($value) === true) {
				return null;
			}

			return json_decode($value, true);
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to load job status: ' . $e->getMessage(),
				context: ['jobId' => $jobId]
			);
			return null;
		}//end try

	}//end loadJobStatus()

	/**
	 * Validate the requested output format
	 *
	 * @param string $format The format to validate
	 *
	 * @return void
	 *
	 * @throws Exception If the format is not valid
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-output-format-selection
	 */
	private function validateFormat(string $format): void {
		if (in_array($format, self::VALID_FORMATS, true) === false) {
			$validFormats = implode(', ', self::VALID_FORMATS);
			throw new Exception(
				message: "Invalid format: {$format}. Valid formats: {$validFormats}",
				code: 400
			);
		}

	}//end validateFormat()

	/**
	 * Load huisstijl configuration from OpenRegister
	 *
	 * Without an id the managed house style of the user's thematiq token set
	 * applies; a named id always wins.
	 *
	 * @param string|null $huisstijlId Optional specific huisstijl UUID
	 * @param string|null $uid The requesting user; null for the signed-in user
	 *
	 * @return array|null The huisstijl configuration or null if not found
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	private function loadHuisstijl(?string $huisstijlId, ?string $uid = null): ?array {
		if ($huisstijlId === null || $huisstijlId === '') {
			return $this->managedHuisstijl(uid: $uid);
		}

		try {
			$objectService = $this->getObjectService();
			$result = $objectService->find(
				id: $huisstijlId,
				options: new ObjectFindOptions(register: 'filinq', schema: 'huisstijl')
			);

			if (empty($result) === true) {
				return null;
			}

			if (is_object($result) === true
				&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
			) {
				return $result->jsonSerialize();
			}

			return $result;
		} catch (Exception $e) {
			$this->logger->warning(
				message: 'Failed to load huisstijl: ' . $e->getMessage(),
				context: ['huisstijlId' => $huisstijlId]
			);
			return null;
		}//end try

	}//end loadHuisstijl()

	/**
	 * The managed house style of the user's token set, or null without thematiq.
	 *
	 * @param string|null $uid The requesting user; null for the signed-in user
	 *
	 * @return array|null The managed house style
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	private function managedHuisstijl(?string $uid): ?array {
		try {
			$sync = $this->container->get(HuisstijlProfileSync::class);
		} catch (\Throwable) {
			return null;
		}

		if (($sync instanceof HuisstijlProfileSync) === false) {
			return null;
		}

		return $sync->syncFor(uid: $uid);

	}//end managedHuisstijl()

	/**
	 * Build PDF options from template, huisstijl, and request options
	 *
	 * @param array $template The template object
	 * @param array|null $huisstijl The huisstijl configuration
	 * @param array $options The request options
	 *
	 * @return array The merged PDF options
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 */
	private function buildPdfOptions(array $template, ?array $huisstijl, array $options): array {
		$pdfOptions = [
			'format' => $template['format'] ?? 'A4',
			'orientation' => $template['orientation'] ?? 'P',
		];

		// Apply huisstijl margins if available.
		if ($huisstijl !== null && isset($huisstijl['defaultMargins']) === true) {
			$pdfOptions['margin'] = $huisstijl['defaultMargins'];
		}

		// The house style's fonts, and its cover when the template asks for one.
		$pdfOptions = array_merge($pdfOptions, (new HuisstijlProfileMapper())->pdfAssets(template: $template, huisstijl: $huisstijl));

		// Request options override.
		if (isset($options['pdfOptions']) === true) {
			$pdfOptions = array_merge($pdfOptions, $options['pdfOptions']);
		}

		return $pdfOptions;
	}//end buildPdfOptions()

	/**
	 * Render template content with huisstijl header and footer
	 *
	 * @param string $templateContent The Twig template content
	 * @param array $data The data context
	 * @param array|null $huisstijl The huisstijl configuration
	 *
	 * @return string The rendered HTML
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 */
	private function renderWithHuisstijl(
		string $templateContent,
		array $data,
		?array $huisstijl,
	): string {
		$fullContent = '';

		// Add huisstijl header if configured.
		if ($huisstijl !== null && empty($huisstijl['headerHtml']) === false) {
			$headerData = array_merge($data, ['huisstijl' => $huisstijl]);
			$header = $this->templateRenderer->renderTemplate(
				templateContent: $huisstijl['headerHtml'],
				data: $headerData
			);
			$fullContent .= $header;
		}

		// Render main content.
		$fullContent .= $this->templateRenderer->renderTemplate(
			templateContent: $templateContent,
			data: $data
		);

		// Add huisstijl footer if configured.
		if ($huisstijl !== null && empty($huisstijl['footerHtml']) === false) {
			$footerData = array_merge($data, ['huisstijl' => $huisstijl]);
			$footer = $this->templateRenderer->renderTemplate(
				templateContent: $huisstijl['footerHtml'],
				data: $footerData
			);
			$fullContent .= $footer;
		}

		return $fullContent;
	}//end renderWithHuisstijl()

	/**
	 * Produce output in the requested format
	 *
	 * @param string $htmlContent The rendered HTML content
	 * @param string $format The output format (pdf, docx, html, email)
	 * @param array $pdfOptions The PDF generation options
	 *
	 * @return string The generated content
	 *
	 * @throws Exception If output generation fails
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-output-format-selection
	 */
	private function produceOutput(string $htmlContent, string $format, array $pdfOptions): string {
		switch ($format) {
			case 'html':
				return $htmlContent;
			case 'email':
				return $this->stripPageStyling(html: $htmlContent);
			case 'docx':
				return $this->convertToDocx(
					htmlContent: $htmlContent,
					pdfOptions: $pdfOptions
				);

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
	 * Strip page-specific CSS for email output
	 *
	 * Removes @page rules, fixed dimensions, and other print-specific CSS
	 * to produce clean HTML suitable for email clients.
	 *
	 * @param string $html The rendered HTML content
	 *
	 * @return string Clean HTML for email use
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-email-body-generation
	 */
	private function stripPageStyling(string $html): string {
		// Remove @page rules.
		$html = preg_replace('/@page\s*\{[^}]*\}/s', '', $html);

		// Remove fixed width/height on body.
		$html = preg_replace('/\b(width|height)\s*:\s*\d+mm\b/i', '', $html);

		return (string)$html;
	}//end stripPageStyling()

	/**
	 * Convert HTML to DOCX through the shared LibreOffice converter.
	 *
	 * The one HTML to DOCX path in the app (document generation uses it
	 * too), under the conversion lock. Unavailable is a 503 with the reason
	 * the format matrix reports.
	 *
	 * @param string $htmlContent The HTML content to convert
	 * @param array $pdfOptions The page configuration options
	 *
	 * @return string The DOCX binary content
	 *
	 * @throws Exception If LibreOffice is not available (503) or conversion fails (500)
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $pdfOptions reserved for future page config
	 *
	 * @psalm-suppress UnusedParam $pdfOptions reserved for future page config
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-output-format-selection
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.1
	 */
	private function convertToDocx(string $htmlContent, array $pdfOptions): string {
		$converter = $this->container->get(HtmlToOfficeConverter::class);
		if ($converter instanceof HtmlToOfficeConverter === false || $converter->isAvailable() === false) {
			throw new Exception(message: LibreOfficeHeadlessBackend::UNAVAILABLE_REASON, code: 503);
		}

		try {
			return $converter->toDocx(html: $htmlContent);
		} catch (Exception $e) {
			throw new Exception(message: 'DOCX conversion failed: ' . $e->getMessage(), code: 500, previous: $e);
		}

	}//end convertToDocx()

	/**
	 * Log correspondence generation to the document register
	 *
	 * The output format is the requested one, or the configured default.
	 *
	 * @param CorrespondenceRequest $request The template and generation options
	 * @param array                 $outcome templateName, dataRefs, status (generated|failed), errorMessage
	 *
	 * @return array The created correspondence register entry
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-register-logging
	 */
	private function logCorrespondence(CorrespondenceRequest $request, array $outcome): array {
		try {
			$objectService = $this->getObjectService();
			$entry = $this->correspondenceEntry(request: $request, outcome: $outcome);

			$result = $objectService->saveObject(
				object: $entry,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: 'filinq', schema: 'correspondence'))
			);

			if (is_object($result) === true
				&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
			) {
				return $result->jsonSerialize();
			}

			return $result;
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to log correspondence: ' . $e->getMessage(),
				context: ['templateId' => $request->templateId, 'status' => $outcome['status']]
			);
			return [];
		}//end try

	}//end logCorrespondence()

	/**
	 * The correspondence log entry for one generated document.
	 *
	 * The recipient is the first data reference's id, when it has one.
	 *
	 * @param CorrespondenceRequest $request The generation request.
	 * @param array<string, mixed> $outcome The template name, data refs, status and error of the generation.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function correspondenceEntry(CorrespondenceRequest $request, array $outcome): array {
		$options = $request->options;
		$dataRefs = $outcome['dataRefs'];
		$recipientId = '';
		if (empty($dataRefs) === false && isset($dataRefs[0]['id']) === true) {
			$recipientId = $dataRefs[0]['id'];
		}

		return [
			'templateId' => $request->templateId,
			'templateName' => $outcome['templateName'],
			'recipientId' => $recipientId,
			'recipientType' => $options['recipientType'] ?? '',
			'caseReference' => $options['caseReference'] ?? '',
			'generatedAt' => date('c'),
			'format' => ($options['format'] ?? $this->getDefaultFormat()),
			'status' => $outcome['status'],
			'generatedBy' => $options['userId'] ?? '',
			'errorMessage' => $outcome['errorMessage'],
		] + ($outcome['extra'] ?? []);
	}//end correspondenceEntry()

	/**
	 * Generate a unique job ID using a cryptographically secure source
	 *
	 * Uses random_bytes() (CSPRNG) rather than mt_rand() so job IDs cannot
	 * be predicted by an attacker who knows the approximate creation time
	 * (C3 security fix).
	 *
	 * @return string A RFC-4122 v4 UUID job identifier
	 */
	private function generateJobId(): string {
		$data = random_bytes(16);
		$data[6] = chr(ord($data[6]) & 0x0f | 0x40);
		$data[8] = chr(ord($data[8]) & 0x3f | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
	}//end generateJobId()
}//end class
