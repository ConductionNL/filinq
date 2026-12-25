<?php

/**
 * Template Lock Controller
 *
 * Acquires and releases the edit lock on a template.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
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
use OCA\Filinq\Kernel\Contracts\TemplateServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Controller for the edit lock on a template
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/template-management/spec.md
 */
class TemplateLockController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * Constructor for TemplateLockController
	 *
	 * @param string $appName The application name
	 * @param IRequest $request The request object
	 * @param TemplateServiceInterface $templateService Service for template operations
	 * @param TemplateRequestHandler $requestHandler Request param parser and error handler
	 * @param IUserSession $userSession User session for current user
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly TemplateServiceInterface $templateService,
		private readonly TemplateRequestHandler $requestHandler,
		private readonly IUserSession $userSession,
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
			return $this->lockRefusal(error: $e);
		}//end try

	}//end lock()

	/**
	 * The answer to a lock that failed: 409 with the current holder, or the usual error answer.
	 *
	 * @param Exception $error Why the lock failed.
	 *
	 * @return JSONResponse The answer.
	 */
	private function lockRefusal(Exception $error): JSONResponse {
		if ($error->getCode() !== 409) {
			return $this->requestHandler->buildErrorResponse($error, 'Failed to lock template: ');
		}

		$decoded = json_decode($error->getMessage(), true);
		return new JSONResponse(data: $decoded ?? ['error' => $error->getMessage()], statusCode: 409);
	}//end lockRefusal()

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
}//end class
