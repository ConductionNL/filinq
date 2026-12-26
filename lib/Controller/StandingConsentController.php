<?php

/**
 * Standing Consent Controller
 *
 * Controller for CRUD on `publicationConsent` records with `scope: "entity"` —
 * the standing-consent policy surface. Split out of `PolicyController`, which
 * retains the `publicationProhibition` (deny-list) surface.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCP\AppFramework\Db\DoesNotExistException;
use OCA\Filinq\Exception\PolicyPermissionDeniedException;
use Exception;
use InvalidArgumentException;
use OCA\Filinq\Controller\Support\ServerErrorAnswer;
use OCA\Filinq\Kernel\Contracts\PolicyCrudServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Standing-consent CRUD endpoints.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class StandingConsentController extends Controller {
	use AnswersNotAuthenticated;
	/**
	 * Constructor.
	 *
	 * @param string $appName App name.
	 * @param IRequest $request Request abstraction.
	 * @param LoggerInterface $logger Logger.
	 * @param PolicyCrudServiceInterface $crudService CRUD wrapper.
	 * @param IL10N $l10n Localisation.
	 * @param IUserSession $userSession User session for authentication.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly PolicyCrudServiceInterface $crudService,
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * List standing consents.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireStandingConsentPermission(action: 'read');
			return new JSONResponse($this->crudService->listStandingConsents());
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to list standing consents: ', exception: $e);
		}

	}//end index()

	/**
	 * Show a single standing consent.
	 *
	 * @param string $id Record UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function show(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireStandingConsentPermission(action: 'read');

			return $this->recordResponse(uuid: $id);
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to load standing consent: ', exception: $e);
		}

	}//end show()

	/**
	 * The response for one standing consent: the record, or a 404.
	 *
	 * @param string $uuid The standing consent uuid.
	 *
	 * @return JSONResponse The record or the 404.
	 *
	 * @throws Exception When the record cannot be read.
	 */
	private function recordResponse(string $uuid): JSONResponse {
		$record = $this->crudService->getStandingConsent(uuid: $uuid);
		if ($record === null) {
			return new JSONResponse(['error' => $this->l10n->t('Standing consent not found')], 404);
		}

		return new JSONResponse($record);

	}//end recordResponse()

	/**
	 * Create a standing consent.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function create(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireStandingConsentPermission(action: 'create');
			return new JSONResponse($this->crudService->createStandingConsent(data: $this->request->getParams()), 201);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 403);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to create standing consent: ', exception: $e);
		}

	}//end create()

	/**
	 * Update a standing consent.
	 *
	 * @param string $id Record UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function update(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireStandingConsentPermission(action: 'update');

			return new JSONResponse($this->crudService->updateStandingConsent(uuid: $id, data: $this->request->getParams()));
		} catch (Exception $e) {
			return $this->updateFailure(exception: $e);
		}

	}//end update()

	/**
	 * The response for an update that failed.
	 *
	 * @param Exception $exception What went wrong.
	 *
	 * @return JSONResponse 403 for a refusal, 400 for bad input, 404 for an unknown record, else the generic error.
	 */
	private function updateFailure(Exception $exception): JSONResponse {
		if ($exception instanceof RuntimeException) {
			return new JSONResponse(['error' => $exception->getMessage()], 403);
		}

		if ($exception instanceof InvalidArgumentException) {
			return new JSONResponse(['error' => $exception->getMessage()], 400);
		}

		if ($exception instanceof DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Standing consent not found')], Http::STATUS_NOT_FOUND);
		}

		return $this->error(message: 'Failed to update standing consent: ', exception: $exception);

	}//end updateFailure()

	/**
	 * Delete a standing consent.
	 *
	 * @param string $id Record UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function destroy(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireStandingConsentPermission(action: 'delete');
			$this->crudService->deleteStandingConsent(uuid: $id);
			return new JSONResponse(['deleted' => $id]);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 403);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Standing consent not found')], Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to delete standing consent: ', exception: $e);
		}

	}//end destroy()

	/**
	 * Require the caller's permission for this verb on the standing consent surface;
	 * throws when it is refused, before the action does anything.
	 *
	 * @param string $action The verb: read, create, update or delete.
	 *
	 * @return void
	 */
	private function requireStandingConsentPermission(string $action): void {
		$this->crudService->requirePolicyPermission(
			surface: PolicyCrudServiceInterface::SURFACE_STANDING_CONSENT,
			action: $action
		);

	}//end requireStandingConsentPermission()

	/**
	 * Wrap an exception into a 500 JSON response and log it.
	 *
	 * @param string $message Log prefix and user-facing prefix.
	 * @param Exception $exception The exception.
	 *
	 * @return JSONResponse
	 */
	private function error(string $message, Exception $exception): JSONResponse {
		return (new ServerErrorAnswer(logger: $this->logger, l10n: $this->l10n))->answer(message: $message, exception: $exception);

	}//end error()
}//end class
