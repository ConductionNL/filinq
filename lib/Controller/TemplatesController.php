<?php

/**
 * Templates Controller
 *
 * Controller for managing reusable document templates.
 * Provides CRUD endpoints plus duplication and edit locking. Version history
 * lives in {@see TemplateVersionsController}, preview rendering in
 * {@see TemplatePreviewController}.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/template-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use Exception;
use OCA\Filinq\Exception\RegisterNotConfiguredException;
use OCA\Filinq\Integration\TemplateLeafRow;
use OCA\Filinq\Kernel\Contracts\TemplateServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for template CRUD, duplication and locking
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TemplatesController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * Constructor for TemplatesController
	 *
	 * @param string $appName The application name
	 * @param IRequest $request The request object
	 * @param TemplateServiceInterface $templateService Service for template operations
	 * @param TemplateRequestHandler $requestHandler Request param parser and error handler
	 * @param IUserSession $userSession User session for current user
	 * @param LoggerInterface $logger Logger for not-configured info messages
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly TemplateServiceInterface $templateService,
		private readonly TemplateRequestHandler $requestHandler,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Get the current user ID
	 *
	 * @return string The current user ID or 'anonymous'
	 */
	private function getCurrentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return 'anonymous';
	}//end getCurrentUserId()

	/**
	 * List templates with optional namespace filter and pagination
	 *
	 * @return JSONResponse JSON response with results array and total count
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function index(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$params = $this->requestHandler->parseListParams(request: $this->request);
			$result = $this->templateService->getTemplates(
				filters: $params['filters'],
				limit: $params['limit'],
				offset: $params['offset']
			);
			return new JSONResponse(data: $result);
		} catch (RegisterNotConfiguredException $e) {
			// Configuration missing is a setup state, not a failure — emit
			// an empty list with a notConfigured flag so the UI can render
			// a calm "register not configured yet" empty state instead of
			// surfacing a 500.
			$this->logger->info(
				'Templates list requested but register/schema is not configured: ' . $e->getMessage()
			);
			return new JSONResponse(
				data: [
					'results' => [],
					'total' => 0,
					'notConfigured' => true,
				]
			);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to list templates: ');
		}//end try

	}//end index()

	/**
	 * The templates that apply to one host object, for the
	 * `filinq-generate-document` widget.
	 *
	 * GET /api/templates/for-object?register=&schema=
	 *
	 * Answers the same rows as the `filinq-templates` data provider. The
	 * register and schema are slugs; a template applies when its scope is
	 * empty or holds the pair.
	 *
	 * @return JSONResponse `{results: [{id, name, format, description}]}`
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-29-template-library-leaf/tasks.md#task-2.2
	 *
	 * @no-admin-idor-exempt lists templates through the template service under
	 * OpenRegister's RBAC, exactly as `index()` does; no object id is read.
	 */
	public function forObject(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: 'Not authenticated');
		}

		$register = trim((string) $this->request->getParam('register', ''));
		$schema   = trim((string) $this->request->getParam('schema', ''));
		if ($register === '' || $schema === '') {
			return new JSONResponse(
				data: ['error' => 'register and schema are required'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$leafRow = new TemplateLeafRow();
			$rows    = array_map(
				static fn (array|object $template): array => $leafRow->fromTemplate(template: $template),
				$this->templateService->listForObject(register: $register, schema: $schema)
			);

			return new JSONResponse(data: ['results' => $rows]);
		} catch (RegisterNotConfiguredException $e) {
			return new JSONResponse(data: ['results' => [], 'notConfigured' => true]);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to list templates: ');
		}//end try

	}//end forObject()

	/**
	 * Get a single template by ID
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with the template object
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @no-admin-idor-exempt the read goes through OpenRegister with RBAC and multitenancy on
	 * (TemplateService::getTemplate()), and the template schema grants read to authenticated users.
	 */
	public function show(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$result = $this->templateService->getTemplate(id: $id);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to get template: ');
		}

	}//end show()

	/**
	 * Create a new template
	 *
	 * @return JSONResponse JSON response with the created template object
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function create(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$data = $this->requestHandler->parseBodyParams(request: $this->request);
			$result = $this->templateService->createTemplate(data: $data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to create template: ');
		}//end try

	}//end create()

	/**
	 * Update an existing template
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with the updated template object
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @no-admin-idor-exempt the save goes through OpenRegister saveObject() with RBAC on
	 * (TemplateService::updateTemplate()), and the template schema grants update to filinq-template-
	 * editors only.
	 */
	public function update(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$data = $this->requestHandler->parseBodyParams(request: $this->request, stripKeys: ['id']);
			$result = $this->templateService->updateTemplate(id: $id, data: $data);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to update template: ');
		}//end try

	}//end update()

	/**
	 * Delete a template
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with success status
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @no-admin-idor-exempt deleteObject() runs with RBAC on and is checked against the stored object's
	 * own schema (template delete: filinq-template-editors).
	 */
	public function destroy(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$this->templateService->deleteTemplate(id: $id);
			return new JSONResponse(data: ['success' => true]);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to delete template: ');
		}

	}//end destroy()

	/**
	 * Duplicate a template
	 *
	 * @param string $id The template UUID to duplicate
	 *
	 * @return JSONResponse JSON response with the duplicated template object
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @no-admin-idor-exempt the source is read with OpenRegister RBAC on and the copy is saved as a new
	 * template, which authenticated users may create anyway.
	 */
	public function duplicate(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$result = $this->templateService->duplicateTemplate(id: $id);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to duplicate template: ');
		}

	}//end duplicate()

	/**
	 * Acquire an edit lock on a template
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with the locked template
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function lock(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$userId = $this->getCurrentUserId();
			$result = $this->templateService->acquireLock(id: $id, userId: $userId);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			$code = $e->getCode();
			if ($code === 409) {
				$decoded = json_decode($e->getMessage(), true);
				return new JSONResponse(
					data: $decoded ?? ['error' => $e->getMessage()],
					statusCode: 409
				);
			}

			return $this->requestHandler->buildErrorResponse($e, 'Failed to lock template: ');
		}//end try

	}//end lock()

	/**
	 * Release an edit lock on a template
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with the unlocked template
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function unlock(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$userId = $this->getCurrentUserId();
			$result = $this->templateService->releaseLock(id: $id, userId: $userId);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to unlock template: ');
		}

	}//end unlock()

	/**
	 * Publish the version a template is on, so users may generate from it
	 *
	 * @param string $id The template UUID
	 *
	 * @return JSONResponse JSON response with the published template
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/template-management/spec.md#requirement-a-template-is-tried-with-sample-data-before-users-get-it-req-scr-015
	 *
	 * @no-admin-idor-exempt the publish is a save on the template, which OpenRegister refuses unless
	 * the user is in the group the template schema grants update to.
	 */
	public function publish(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: 'Not authenticated');
			}

			$result = $this->templateService->publishTemplate(id: $id);
			return new JSONResponse(data: $result);
		} catch (Exception $e) {
			return $this->requestHandler->buildErrorResponse($e, 'Failed to publish template: ');
		}

	}//end publish()
}//end class
