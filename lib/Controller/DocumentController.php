<?php

/**
 * Document Controller
 *
 * REST API controller for document generation endpoints.
 * Provides single document generation, bulk generation, HTML preview,
 * and async job status queries.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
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

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Controller\Support\ControllerFeedback;
use OCA\Filinq\Exception\ErrorDetailsInterface;
use OCA\Filinq\Kernel\Contracts\DocumentServiceInterface;
use OCA\Filinq\Kernel\Contracts\GenerationSourceObjectInterface;
use OCA\Filinq\Kernel\Contracts\MultiFormatOutputProducerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for document generation endpoints
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One branch over the limit (51 of 50): a render a vendor
 *   engine took answers 202 with its job id instead of a document (template-engine-renders-through-a-vendor).
 *   That answer belongs on the same generate endpoint as every other generation result, so it lives in
 *   buildDocumentResponse() beside the files and inline answers rather than in a second controller.
 */
class DocumentController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * File extension and content type per download format; anything else downloads as PDF.
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const DOWNLOAD_TYPES = [
		'pdf' => ['.pdf', 'application/pdf'],
		'odf' => ['.odt', 'application/vnd.oasis.opendocument.text'],
		'docx' => ['.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
	];
	/**
	 * Constructor for DocumentController.
	 *
	 * @param string $appName The application name
	 * @param IRequest $request The request object
	 * @param DocumentServiceInterface $documentSvc Document generation service
	 * @param IUserSession $userSession User session for authentication
	 * @param ControllerFeedback $feedback Translations for the answers and the failure log.
	 * @param MultiFormatOutputProducerInterface|null $multiFormat Answers a request with options.formats
	 * @param GenerationSourceObjectInterface|null $sourceObject Reads options.sourceObject: records it and files the document there
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DocumentServiceInterface $documentSvc,
		private readonly IUserSession $userSession,
		private readonly ControllerFeedback $feedback,
		private readonly ?MultiFormatOutputProducerInterface $multiFormat = null,
		private readonly ?GenerationSourceObjectInterface $sourceObject = null,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Generate a single document from a template.
	 *
	 * POST /api/documents/generate
	 *
	 * Request body:
	 * - templateId (string, required): UUID of the template
	 * - dataRefs (array, required): [{register, schema, id}, ...]
	 * - options (object, optional): format, huisstijlId, zaakId, adHocData,
	 *   listRefs, pdfOptions, output
	 *   - listRefs (array, optional): [{register, schema, filter?, limit?,
	 *     order?, as?}, ...] — each resolves to an array of objects in the
	 *     Twig context under key 'as' (default: schema + '_list')
	 *   - output (object, optional): {mode?: 'return'|'files'|'both', targetPath?}
	 *     — defaults to mode 'return' (byte-identical to omitting it). 'files'
	 *     stores the document in the requesting user's Files and returns JSON
	 *     refs instead of a binary; 'both' stores AND returns the binary, with
	 *     the stored file identified via X-Docudesk-File-Id/X-Docudesk-File-Path
	 *     response headers.
	 * - filename (string, optional): Download filename (also used as the
	 *   stored filename's basename when output.mode is 'files'/'both')
	 * - options.sourceObject (object, optional): {register, schema, id}, one of
	 *   dataRefs — recorded on the generated document's entry; a stored
	 *   document without a targetPath goes into that object's folder
	 *
	 * @return DataDownloadResponse|JSONResponse Generated document binary,
	 *                                           stored-file JSON refs, or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-3.1
	 * @spec openspec/changes/archive/2026-11-29-template-library-leaf/tasks.md#task-2.3
	 */
	public function generate(): DataDownloadResponse|JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->feedback->l10n->t('Not authenticated'));
			}

			$params = $this->parseGenerateParams();
			if ($params instanceof JSONResponse) {
				return $params;
			}

			$recordFields = [];
			if ($this->sourceObject !== null) {
				$placed = $this->sourceObject->apply(dataRefs: $params['dataRefs'], options: $params['options'], userId: $user->getUID());
				$params['options'] = $placed['options'];
				$recordFields      = $placed['recordFields'];
			}

			$params['options']['userId'] = $user->getUID();
			$params['options']['filename'] = $params['filename'];

			return $this->produce(params: $params, recordFields: $recordFields);
		} catch (Exception $e) {
			return $this->handleException(exception: $e);
		}//end try

	}//end generate()

	/**
	 * Render the parsed request: several formats through the multi-format producer when it is there, else one document.
	 *
	 * @param array{templateId: mixed, dataRefs: array, options: array, filename: mixed} $params       The parsed request, options stamped.
	 * @param array<string, mixed>                                                         $recordFields Server-derived fields for the
	 *                                                                                                   generated document's entry,
	 *                                                                                                   such as its source object.
	 *
	 * @return DataDownloadResponse|JSONResponse The document or its manifest.
	 *
	 * @throws Exception When rendering fails.
	 */
	private function produce(array $params, array $recordFields = []): DataDownloadResponse|JSONResponse {
		if (array_key_exists('formats', $params['options']) === true && $this->multiFormat !== null) {
			$result = $this->multiFormat->generate(
				templateId: $params['templateId'],
				dataRefs: $params['dataRefs'],
				options: $params['options']
			);
			return new JSONResponse(
				data: ['outputs' => $result['outputs'], 'metadata' => $result['metadata'], 'warnings' => $result['warnings']],
				statusCode: Http::STATUS_OK
			);
		}

		$result = $this->documentSvc->generateDocument(
			templateId: $params['templateId'],
			dataRefs: $params['dataRefs'],
			options: $params['options'],
			recordFields: $recordFields
		);

		return $this->buildDocumentResponse(result: $result, filename: $params['filename']);

	}//end produce()

	/**
	 * Generate an HTML preview of a template without final output.
	 *
	 * POST /api/documents/generate/preview
	 *
	 * Request body:
	 * - templateId (string, required): UUID of the template
	 * - dataRefs (array, optional): [{register, schema, id}, ...]
	 * - options (object, optional): huisstijlId, adHocData, listRefs
	 *   - listRefs (array, optional): [{register, schema, filter?, limit?,
	 *     order?, as?}, ...] — each resolves to an array of objects in the
	 *     Twig context under key 'as' (default: schema + '_list')
	 *
	 * @return JSONResponse Rendered HTML or error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 *
	 * @no-admin-idor-exempt object access runs under OpenRegister's RBAC,
	 * which is ON by default. This method passes no `_rbac: false`, and none
	 * of the services it reaches does either — the 22 real opt-outs in this
	 * app are in the dossier, policy, consent-validator and custom-dictionary
	 * paths, none of which this endpoint touches. The data layer is the guard,
	 * so an id belonging to another tenant returns nothing.
	 */
	public function preview(): JSONResponse {
		try {
			if ($this->userSession->getUser() === null) {
				return $this->notAuthenticated(message: $this->feedback->l10n->t('Not authenticated'));
			}

			$params = $this->parseGenerateParams();
			if ($params instanceof JSONResponse) {
				return $params;
			}

			$result = $this->documentSvc->generatePreview(
				templateId: $params['templateId'],
				dataRefs: $params['dataRefs'],
				options: $params['options']
			);

			return new JSONResponse(
				data: ['html' => $result['html'], 'warnings' => $result['warnings']],
				statusCode: Http::STATUS_OK
			);
		} catch (Exception $e) {
			return $this->handleException(exception: $e);
		}
	}//end preview()

	/**
	 * Preview a template and name the fields it fills.
	 *
	 * POST /api/documents/generate/merge-preview
	 *
	 * The same request body as preview(). The response adds the template's
	 * merge fields (path, label, source, value, filled) and whether all are
	 * filled. Nothing is stored or logged.
	 *
	 * @return JSONResponse The preview and its fields, or an error
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 *
	 * @no-admin-idor-exempt object access runs under OpenRegister's RBAC, as
	 * for preview(): no `_rbac: false` on this path, so an id belonging to
	 * another tenant resolves to nothing.
	 */
	public function mergePreview(): JSONResponse {
		try {
			if ($this->userSession->getUser() === null) {
				return $this->notAuthenticated(message: $this->feedback->l10n->t('Not authenticated'));
			}

			$params = $this->parseGenerateParams();
			if ($params instanceof JSONResponse) {
				return $params;
			}

			return new JSONResponse(
				data: $this->documentSvc->generateMergePreview(
					templateId: $params['templateId'],
					dataRefs: $params['dataRefs'],
					options: $params['options']
				),
				statusCode: Http::STATUS_OK
			);
		} catch (Exception $e) {
			return $this->handleException(exception: $e);
		}
	}//end mergePreview()

	/**
	 * Generate documents for multiple objects in bulk.
	 *
	 * POST /api/documents/generate/bulk
	 *
	 * Request body:
	 * - templateId (string, required): UUID of the template
	 * - objectIds (array, required): Array of object UUIDs
	 * - options (object, optional): register, schema, format, huisstijlId
	 *   - Note: options.listRefs is NOT supported here — see
	 *     DocumentService::generateBulk() docblock for why.
	 *
	 * @return JSONResponse Synchronous results or async job info (202 Accepted)
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 *
	 * @no-admin-idor-exempt object access runs under OpenRegister's RBAC,
	 * which is ON by default. This method passes no `_rbac: false`, and none
	 * of the services it reaches does either — the 22 real opt-outs in this
	 * app are in the dossier, policy, consent-validator and custom-dictionary
	 * paths, none of which this endpoint touches. The data layer is the guard,
	 * so an id belonging to another tenant returns nothing.
	 */
	public function generateBulk(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->feedback->l10n->t('Not authenticated'));
			}

			$refusal = $this->bulkRefusal();
			if ($refusal !== null) {
				return $refusal;
			}

			$options = $this->arrayParam(name: 'options');
			$options['userId'] = $user->getUID();

			return $this->bulkResponse(
				result: $this->documentSvc->generateBulk(
					templateId: $this->request->getParam('templateId'),
					objectIds: $this->request->getParam('objectIds', []),
					options: $options
				)
			);
		} catch (Exception $e) {
			return $this->handleException(exception: $e);
		}//end try

	}//end generateBulk()

	/**
	 * The 400 answer for a bulk request without a template or without a list of object ids, or null when it has both.
	 *
	 * @return JSONResponse|null The refusal.
	 */
	private function bulkRefusal(): ?JSONResponse {
		if (empty($this->request->getParam('templateId')) === true) {
			return $this->error(message: $this->feedback->l10n->t('templateId is required'), status: Http::STATUS_BAD_REQUEST);
		}

		$objectIds = $this->request->getParam('objectIds', []);
		if (empty($objectIds) === true || is_array($objectIds) === false) {
			return $this->error(message: $this->feedback->l10n->t('objectIds is required and must be an array'), status: Http::STATUS_BAD_REQUEST);
		}

		return null;

	}//end bulkRefusal()

	/**
	 * Answer a bulk run: 202 when it was queued as a job, else 200.
	 *
	 * @param array<string, mixed> $result The bulk service's answer.
	 *
	 * @return JSONResponse The response.
	 */
	private function bulkResponse(array $result): JSONResponse {
		if (isset($result['jobId']) === true) {
			return new JSONResponse(data: $result, statusCode: Http::STATUS_ACCEPTED);
		}

		return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);

	}//end bulkResponse()

	/**
	 * A request parameter that must be an array, or an empty array otherwise.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<array-key, mixed> The parameter value.
	 */
	private function arrayParam(string $name): array {
		$value = $this->request->getParam($name, []);
		if (is_array($value) === false) {
			return [];
		}

		return $value;

	}//end arrayParam()

	/**
	 * Get the status of an async bulk document generation job.
	 *
	 * GET /api/documents/jobs/{jobId}
	 *
	 * @param string $jobId The job UUID
	 *
	 * @return JSONResponse Job status or 404 if not found
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/document-creatie-sjablonen/tasks.md#task-1
	 */
	public function jobStatus(string $jobId): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->feedback->l10n->t('Not authenticated'));
			}

			$status = $this->documentSvc->getJobStatus(jobId: $jobId);

			if ($status === null) {
				return $this->error(message: $this->feedback->l10n->t('Job not found'), status: Http::STATUS_NOT_FOUND);
			}

			$jobUserId = (string)($status['options']['userId'] ?? '');
			if ($jobUserId !== '' && $jobUserId !== $user->getUID()) {
				return $this->error(message: $this->feedback->l10n->t('Access denied'), status: Http::STATUS_FORBIDDEN);
			}

			$status['jobId'] = $jobId;

			return new JSONResponse(data: $status, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->handleException(exception: $e);
		}//end try

	}//end jobStatus()

	/**
	 * An error response with a translated message and a status.
	 *
	 * @param string $message The translated error message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);

	}//end error()

	/**
	 * Parse and validate the generate request parameters.
	 *
	 * @return array|JSONResponse Parsed params array or an error JSONResponse
	 */
	private function parseGenerateParams(): array|JSONResponse {
		$templateId = $this->request->getParam('templateId');
		$dataRefs = $this->arrayParam(name: 'dataRefs');
		$options = $this->arrayParam(name: 'options');
		$filename = $this->request->getParam('filename', 'document');

		if (empty($templateId) === true) {
			return $this->error(message: $this->feedback->l10n->t('templateId is required'), status: Http::STATUS_BAD_REQUEST);
		}

		return [
			'templateId' => $templateId,
			'dataRefs' => $dataRefs,
			'options' => $options,
			'filename' => $filename,
		];

	}//end parseGenerateParams()

	/**
	 * Build a download response for the generated document.
	 *
	 * Returns a binary download for pdf/odf, or JSON with HTML content, when
	 * the resolved output mode is 'return' (the default — byte-identical to
	 * this method's behaviour before options.output existed) or 'both'.
	 * Returns JSON stored-file refs instead, with no binary, when the mode
	 * is 'files'. When the mode is 'both', the stored file is additionally
	 * identified via X-Docudesk-File-Id/X-Docudesk-File-Path response
	 * headers.
	 *
	 * @param array $result The generation result
	 * @param string $filename The requested filename (without extension)
	 *
	 * @return DataDownloadResponse|JSONResponse The formatted response
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-001
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-vendor-render-goes-to-integriq-and-never-falls-back-req-tev-002
	 */
	private function buildDocumentResponse(
		array $result,
		string $filename,
	): DataDownloadResponse|JSONResponse {
		if (($result['status'] ?? null) === 'pending') {
			return $this->pendingResponse(result: $result);
		}

		$output = $result['output'] ?? ['mode' => 'return'];
		if (($output['mode'] ?? 'return') === 'files') {
			return new JSONResponse(
				data: [
					'fileId' => $output['fileId'] ?? null,
					'path' => $output['path'] ?? null,
					'name' => $output['name'] ?? null,
					'size' => $output['size'] ?? null,
					'format' => $result['format'],
				],
				statusCode: Http::STATUS_OK
			);
		}

		$response = $this->inlineDocumentResponse(result: $result, filename: $filename);
		$this->addStoredFileHeaders(response: $response, output: $output);

		return $response;
	}//end buildDocumentResponse()

	/**
	 * A render a vendor engine took: 202 with the pending entry and the job id, no document yet.
	 *
	 * @param array<string, mixed> $result The pending generation result.
	 *
	 * @return JSONResponse 202 with status, engine, vendorJobId, metadata and warnings.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-vendor-render-goes-to-integriq-and-never-falls-back-req-tev-002
	 */
	private function pendingResponse(array $result): JSONResponse {
		$fields = ['status' => 'pending', 'engine' => null, 'vendorJobId' => null, 'format' => null, 'metadata' => [], 'warnings' => []];

		return new JSONResponse(
			data: array_merge($fields, array_intersect_key($result, $fields), ['status' => 'pending']),
			statusCode: Http::STATUS_ACCEPTED
		);

	}//end pendingResponse()

	/**
	 * The document itself: JSON with the content for html, a download otherwise.
	 *
	 * @param array  $result   The generation result
	 * @param string $filename The requested filename (without extension)
	 *
	 * @return DataDownloadResponse|JSONResponse The response carrying the document
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-001
	 */
	private function inlineDocumentResponse(array $result, string $filename): DataDownloadResponse|JSONResponse {
		$format = $result['format'];
		if ($format === 'html') {
			return new JSONResponse(
				data: [
					'content' => $result['content'],
					'format' => $format,
					'metadata' => $result['metadata'],
					'warnings' => $result['warnings'],
				],
				statusCode: Http::STATUS_OK
			);
		}

		[$extension, $contentType] = self::DOWNLOAD_TYPES[$format] ?? self::DOWNLOAD_TYPES['pdf'];

		$basename = pathinfo($filename, PATHINFO_FILENAME);
		if (empty($basename) === true) {
			$basename = 'document';
		}

		return new DataDownloadResponse(
			data: $result['content'],
			filename: $basename . $extension,
			contentType: $contentType
		);
	}//end inlineDocumentResponse()

	/**
	 * Attach X-Docudesk-File-Id/X-Docudesk-File-Path headers when the
	 * output mode is 'both' and the document was actually stored (a
	 * fail-open storage failure leaves no fileId, so no headers are added).
	 *
	 * @param Response $response The response to annotate
	 * @param array    $output   The generation result's output sub-array
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-document-output-destinations-and-bulk-retention/specs/document-creatie-sjablonen/spec.md#req-ddob-001
	 */
	private function addStoredFileHeaders(Response $response, array $output): void {
		if (($output['mode'] ?? 'return') !== 'both' || isset($output['fileId']) === false) {
			return;
		}

		$response->addHeader('X-Docudesk-File-Id', (string)$output['fileId']);
		$response->addHeader('X-Docudesk-File-Path', (string)$output['path']);

	}//end addStoredFileHeaders()

	/**
	 * Handle exceptions and return appropriate JSON error responses.
	 *
	 * @param Exception $exception The exception to handle
	 *
	 * @return JSONResponse The error response
	 *
	 * @psalm-suppress InvalidArgument $statusCode is clamped to int<400, 599>
	 */
	private function handleException(Exception $exception): JSONResponse {
		$statusCode = Http::STATUS_INTERNAL_SERVER_ERROR;
		$code = $exception->getCode();
		if ($code >= 400 && $code < 600) {
			$statusCode = $code;
		}

		$this->feedback->logger->error(
			message: 'Document generation failed: ' . $exception->getMessage(),
			context: ['exception' => $exception]
		);

		$data = ['error' => $exception->getMessage()];
		if ($exception instanceof ErrorDetailsInterface) {
			// The conversion attempts of a failed PDF conversion, or which wizard
			// questions were unanswered or answered wrongly.
			$data = array_merge($data, $exception->getErrorDetails());
		}

		return new JSONResponse(
			data: $data,
			statusCode: $statusCode
		);

	}//end handleException()
}//end class
