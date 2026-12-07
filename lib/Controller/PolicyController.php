<?php

/**
 * Policy Controller
 *
 * Controller for CRUD on the `publicationProhibition` policy surface
 * (deny-list). The sibling `publicationConsent` / `scope: "entity"` surface
 * (standing consents) lives in {@see StandingConsentController}.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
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
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Prohibition policy-surface CRUD endpoints.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class PolicyController extends Controller {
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
	 * List all prohibitions.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function indexProhibitions(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireProhibitionPermission(action: 'read');
			return new JSONResponse($this->crudService->listProhibitions());
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to list prohibitions: ', exception: $e);
		}

	}//end indexProhibitions()

	/**
	 * Show a single prohibition.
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
	public function showProhibition(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireProhibitionPermission(action: 'read');
			$record = $this->crudService->getProhibition(uuid: $id);
			if ($record === null) {
				return new JSONResponse(['error' => $this->l10n->t('Prohibition not found')], 404);
			}

			return new JSONResponse($record);
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to load prohibition: ', exception: $e);
		}

	}//end showProhibition()

	/**
	 * Create a prohibition.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function createProhibition(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireProhibitionPermission(action: 'create');
			$data = $this->request->getParams();
			return new JSONResponse($this->crudService->createProhibition(data: $data), 201);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to create prohibition: ', exception: $e);
		}

	}//end createProhibition()

	/**
	 * Update a prohibition.
	 *
	 * @param string $id Record UUID.
	 *
	 * @return JSONResponse
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function updateProhibition(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireProhibitionPermission(action: 'update');
			$data = $this->request->getParams();
			return new JSONResponse($this->crudService->updateProhibition(uuid: $id, data: $data));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Prohibition not found')], Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to update prohibition: ', exception: $e);
		}

	}//end updateProhibition()

	/**
	 * Delete a prohibition.
	 *
	 * `publicationProhibition` declares `x-openregister-archival` in
	 * `lib/Settings/filinq_register.json` (retention P10Y — prohibitions are
	 * court-order-backed and must survive for audit and appeal). OpenRegister
	 * therefore refuses EVERY user-driven delete on this schema: rows expire
	 * only through `OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask`. The endpoint
	 * is consequently impossible to satisfy — never merely "currently failing"
	 * — and previously leaked that as an opaque HTTP 500.
	 *
	 * It now answers HTTP 409 Conflict: the request conflicts with the
	 * resource's declared retention state, and no retry, permission change or
	 * payload change can make it succeed. The body names retention as the
	 * reason and carries OpenRegister's own `SCHEMA_ARCHIVAL_IMMUTABLE`
	 * discriminator so a client can tell this apart from the 403 the
	 * permission gate raises.
	 *
	 * @param string $id Record UUID.
	 *
	 * @return JSONResponse 409 while the schema declares archival retention
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function deleteProhibition(string $id): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->requireProhibitionPermission(action: 'delete');
			$this->crudService->deleteProhibition(uuid: $id);
			return new JSONResponse(['deleted' => $id]);
		} catch (ArchivalImmutableException $e) {
			return $this->retentionProtectedResponse(id: $id, exception: $e);
		} catch (PolicyPermissionDeniedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => $this->l10n->t('Prohibition not found')], Http::STATUS_NOT_FOUND);
		} catch (Exception $e) {
			return $this->error(message: 'Failed to delete prohibition: ', exception: $e);
		}

	}//end deleteProhibition()

	/**
	 * Build the 409 response for a retention-protected delete.
	 *
	 * @param string $id The record UUID the caller tried to delete.
	 * @param ArchivalImmutableException $exception OpenRegister's archival refusal.
	 *
	 * @return JSONResponse The 409 Conflict response
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function retentionProtectedResponse(string $id, ArchivalImmutableException $exception): JSONResponse {
		$this->logger->info(
			'Prohibition delete refused: schema declares archival retention',
			['prohibitionId' => $id, 'exception' => $exception]
		);

		return new JSONResponse(
			[
				'error' => 'SCHEMA_ARCHIVAL_IMMUTABLE',
				'message' => $this->l10n->t(
					'Publication prohibitions are retained under a declared archival '
					. 'retention policy and cannot be deleted. Records expire automatically '
					. 'when their retention period ends.'
				),
				'schema' => 'publicationProhibition',
				'operation' => 'delete',
				'id' => $id,
			],
			Http::STATUS_CONFLICT
		);

	}//end retentionProtectedResponse()

	/**
	 * Require the caller's permission for this verb on the prohibition surface;
	 * throws when it is refused, before the action does anything.
	 *
	 * @param string $action The verb: read, create, update or delete.
	 *
	 * @return void
	 */
	private function requireProhibitionPermission(string $action): void {
		$this->crudService->requirePolicyPermission(
			surface: PolicyCrudServiceInterface::SURFACE_PROHIBITION,
			action: $action
		);

	}//end requireProhibitionPermission()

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
