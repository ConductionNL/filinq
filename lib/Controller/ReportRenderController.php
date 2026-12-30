<?php

/**
 * Report Render Controller
 *
 * The external, slug-addressed render contract other Conduction apps call
 * (learniq's `ReportCardPdfDelegationService` today) to turn ad-hoc data
 * into a stored, school-styled PDF. Server-to-server: authenticated via a
 * static shared-secret bearer token (`filinq.report_render_api_token`),
 * never an interactive Nextcloud session — mirroring
 * {@see PortalSigningReceiverController}'s server-to-server shape, with a
 * static secret instead of a signed per-caller assertion because there is
 * exactly one caller identity to check here.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Kernel\Contracts\ReportRenderServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Controller for the external documents/render and documents/render/batch
 * endpoints.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 */
class ReportRenderController extends Controller {

	/**
	 * App-config key holding the shared-secret bearer token external
	 * callers must present.
	 *
	 * @var string
	 */
	private const CFG_API_TOKEN = 'report_render_api_token';

	/**
	 * Constructor for ReportRenderController.
	 *
	 * @param string $appName The application name.
	 * @param IRequest $request The request object.
	 * @param ReportRenderServiceInterface $renderService Slug resolution + render + store.
	 * @param IAppConfig $appConfig App-config reader for the shared-secret token.
	 * @param LoggerInterface $logger Logger for rejected/failed calls.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ReportRenderServiceInterface $renderService,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * POST /api/v1/documents/render
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-single-document-render-by-template-slug-req-rra-01
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#requirement-the-caller-can-ask-for-the-pdf-itself-req-rra-04
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 60)]
	public function render(): JSONResponse {
		$refused = $this->refusedRequest();
		if ($refused !== null) {
			return $refused;
		}

		$templateSlug = (string)$this->request->getParam('templateSlug', '');

		$data = $this->request->getParam('data', []);
		if (is_array($data) === false) {
			$data = [];
		}

		try {
			$result = $this->renderService->render(
				templateSlug: $templateSlug,
				tenantId: $this->resolveTenantId(),
				data: $data,
				options: $this->withRequestedOutput(options: $this->resolveOptions())
			);

			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->exceptionResponse(exception: $e);
		}//end try

	}//end render()

	/**
	 * POST /api/v1/documents/render/batch
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-batch-render-and-zip-req-rra-03
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	public function renderBatch(): JSONResponse {
		$refused = $this->refusedRequest();
		if ($refused !== null) {
			return $refused;
		}

		$templateSlug = (string)$this->request->getParam('templateSlug', '');

		$items = $this->request->getParam('items', []);
		if (is_array($items) === false || empty($items) === true) {
			return $this->badRequest(message: 'items is required and must be a non-empty array');
		}

		try {
			$result = $this->renderService->renderBatch(
				templateSlug: $templateSlug,
				tenantId: $this->resolveTenantId(),
				items: $items,
				options: $this->resolveOptions()
			);

			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
		} catch (Exception $e) {
			return $this->exceptionResponse(exception: $e);
		}//end try

	}//end renderBatch()

	/**
	 * The refusal for a request without a valid token, from a named storage user, or without a template slug.
	 *
	 * @return JSONResponse|null The refusal, or null when the request may go on.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
	 */
	private function refusedRequest(): ?JSONResponse {
		$unauthorised = $this->requireValidToken() ?? $this->refuseNamedStorageUser();
		if ($unauthorised instanceof JSONResponse) {
			return $unauthorised;
		}

		if ((string)$this->request->getParam('templateSlug', '') === '') {
			return $this->badRequest(message: 'templateSlug is required');
		}

		return null;

	}//end refusedRequest()

	/**
	 * A 400 response with a message.
	 *
	 * @param string $message The error message.
	 *
	 * @return JSONResponse The response.
	 */
	private function badRequest(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_BAD_REQUEST);

	}//end badRequest()

	/**
	 * Parse the optional `tenantId` request parameter.
	 *
	 * @return string|null The tenant id, or null when absent/empty/non-string.
	 */
	private function resolveTenantId(): ?string {
		$raw = $this->request->getParam('tenantId');
		if (is_string($raw) === true && $raw !== '') {
			return $raw;
		}

		return null;
	}//end resolveTenantId()

	/**
	 * Parse the optional `options` request parameter.
	 *
	 * @return array<string, mixed> The options array.
	 */
	private function resolveOptions(): array {
		$options = $this->request->getParam('options', []);
		if (is_array($options) === false) {
			return [];
		}

		return $options;
	}//end resolveOptions()

	/**
	 * Carry the request's top-level `output` into the render options.
	 *
	 * A caller that sends `output: "pdf"` gets the PDF itself back in the
	 * answer as base64 `content`, beside the stored `documentRef`. Any other
	 * value, or none, leaves the options as they are.
	 *
	 * @param array<string, mixed> $options The parsed `options` parameter.
	 *
	 * @return array<string, mixed> The options, with `output` when asked for.
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#requirement-the-caller-can-ask-for-the-pdf-itself-req-rra-04
	 */
	private function withRequestedOutput(array $options): array {
		if ($this->request->getParam('output') === ReportRenderServiceInterface::OUTPUT_PDF) {
			$options['output'] = ReportRenderServiceInterface::OUTPUT_PDF;
		}

		return $options;
	}//end withRequestedOutput()

	/**
	 * Refuse a request that names whose Files receive the output.
	 *
	 * The bearer token is one instance-wide secret and identifies no user, so
	 * output always goes to the admin-configured `report_render_storage_user`.
	 *
	 * @return JSONResponse|null A 400 response when the request names a user; null otherwise.
	 */
	private function refuseNamedStorageUser(): ?JSONResponse {
		$options = $this->request->getParam('options', []);
		$named = $this->request->getParam('userId') !== null
			|| (is_array($options) === true && array_key_exists('userId', $options) === true);

		if ($named === false) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'userId is not accepted; output is stored for the configured storage user'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end refuseNamedStorageUser()

	/**
	 * Verify the caller's bearer token against the configured shared secret.
	 *
	 * Fails closed: an unconfigured token rejects every request rather than
	 * silently accepting all callers.
	 *
	 * @return JSONResponse|null A 401 response when the token is missing,
	 *                           mismatched, or unconfigured; null when valid.
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#requirement-shared-secret-authentication-req-rra-00
	 */
	private function requireValidToken(): ?JSONResponse {
		$configured = $this->appConfig->getValueString(
			app: 'filinq',
			key: self::CFG_API_TOKEN,
			default: ''
		);

		$header = (string)$this->request->getHeader('Authorization');
		$presented = '';
		if (str_starts_with(haystack: $header, needle: 'Bearer ') === true) {
			$presented = substr($header, 7);
		}

		if ($configured === '' || $presented === '' || hash_equals($configured, $presented) === false) {
			$this->logger->warning(message: '[ReportRenderController] Rejected render request: missing or invalid bearer token.');

			return new JSONResponse(
				data: ['error' => 'Unauthorized'],
				statusCode: Http::STATUS_UNAUTHORIZED
			);
		}

		return null;
	}//end requireValidToken()

	/**
	 * Map a service-layer Exception to a JSON error response, using the
	 * exception's own code when it is a valid HTTP status.
	 *
	 * @param Exception $exception The caught exception.
	 *
	 * @return JSONResponse
	 */
	private function exceptionResponse(Exception $exception): JSONResponse {
		$code = $exception->getCode();
		$status = Http::STATUS_INTERNAL_SERVER_ERROR;
		if ($code >= 400 && $code < 600) {
			$status = $code;
		}

		if ($status === Http::STATUS_INTERNAL_SERVER_ERROR) {
			$this->logger->error(
				message: '[ReportRenderController] Render failed: {msg}',
				context: ['msg' => $exception->getMessage(), 'exception' => $exception]
			);
		}

		return new JSONResponse(
			data: ['error' => $exception->getMessage()],
			statusCode: $status
		);
	}//end exceptionResponse()
}//end class
