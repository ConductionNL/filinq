<?php

/**
 * Signing Controller
 *
 * REST API controller for digital document signing operations.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\AnswersMissingRecord;
use Exception;
use OCA\Filinq\Controller\Support\SigningServices;
use OCA\Filinq\Exception\RegisterNotConfiguredException;
use OCA\Filinq\Exception\SigningCancellationNotSupportedException;
use OCA\Filinq\Exception\SigningCancellationRefusedException;
use OCA\Filinq\Exception\SigningFieldsRefusedException;
use OCA\Filinq\Exception\SigningRequestWithdrawnException;
use OCA\Filinq\Exception\StepUpRequiredException;
use OCA\Filinq\Kernel\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Controller for signing-specific endpoints
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth class is
 * StepUpRequiredException: the step-up hint the sign dialog needs rides on
 * the error response, and only this controller knows the response shape.
 */
class SigningController extends Controller {

	use AnswersMissingRecord;
	use AnswersNotAuthenticated;

	/**
	 * Constructor
	 *
	 * @param IRequest $request Request object
	 * @param SigningServices $services Signing, its audit trail and verification.
	 * @param IUserSession $userSession User session
	 * @param LoggerInterface $logger Logger
	 * @param IL10N $l10n Localization
	 * @param IGroupManager $groupManager Group manager for admin checks
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly SigningServices $services,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly IGroupManager $groupManager,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Create a new signing request
	 *
	 * @return JSONResponse The created signing request
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 *
	 * @no-admin-idor-exempt SignedArtifactProducer::initiatorDocument() resolves documentFileId through
	 * the session user's own folder and refuses a file they cannot read; the initiator is always the
	 * session user.
	 */
	public function createRequest(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			$data = $this->request->getParams();
			$result = $this->services->signing->createRequest(data: $data);
			return new JSONResponse($result, Http::STATUS_CREATED);
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to create signing request', exception: $e);
		}

	}//end createRequest()

	/**
	 * List signing requests
	 *
	 * @return JSONResponse List of signing requests
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 */
	public function listRequests(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			// WF2 security fix: pass the caller identity so the service scopes
			// results to requests the caller initiated or is a signer on. An
			// admin lists UNSCOPED, which the service spells as callerUserId=''
			// — the single explicit bypass (see SigningService::listRequests()).
			$scope = $this->callerScope(uid: $user->getUID());

			$result = $this->services->signing->listRequests(callerUserId: $scope);
			return new JSONResponse($result);
		} catch (RegisterNotConfiguredException $e) {
			// Configuration missing is a setup state, not a failure —
			// emit an empty list with a notConfigured flag so the UI can
			// render a calm "register not configured yet" empty state.
			$this->logger->info(
				'Signing requests list called but register/schema is not configured: ' . $e->getMessage()
			);
			return new JSONResponse(
				data: [
					'results' => [],
					'total' => 0,
					'notConfigured' => true,
				]
			);
		}//end try

	}//end listRequests()

	/**
	 * Get a specific signing request
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The signing request details
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#4-screens
	 */
	public function showRequest(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			// WF2 + Wilco #6 fix (filinq#100, 2026-06-06): pass the caller
			// identity so the service enforces that only the initiator or a
			// signer can read a request — and returns null on BOTH not-found
			// and access-denied so we emit a single 404 (never a 404-vs-403
			// split, which would be an existence-probing oracle). An admin
			// reads UNSCOPED, which the service spells as callerUserId=''.
			$scope = $this->callerScope(uid: $user->getUID());

			$result = $this->services->signing->getRequest(requestId: $id, callerUserId: $scope);
			if ($result === null) {
				return $this->notFoundResponse();
			}

			// The detail page lists who signs and who accepts (signing-accept-only-recipient 4.2).
			$result['recipients'] = $this->services->signing->recipientsOf(request: $result);

			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to get signing request', exception: $e);
		}//end try

	}//end showRequest()

	/**
	 * Withdraw a signing request.
	 *
	 * Only the person who created the request may withdraw it: not an
	 * administrator and not a signer (decided 2026-08-16). The refusal for "not
	 * yours" and "does not exist" is one 403, so request ids cannot be probed.
	 * A request in a final state answers 409, and a provider that cannot
	 * withdraw answers 409 naming the provider, with the request still live.
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The withdrawal, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 */
	public function cancelRequest(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			if ($this->services->cancellation === null) {
				throw new RuntimeException('Signing cancellation is not available.');
			}

			return new JSONResponse($this->services->cancellation->cancel(uid: $user->getUID(), requestId: $id));
		} catch (SigningCancellationRefusedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $e->getCode());
		} catch (SigningCancellationNotSupportedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_CONFLICT);
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to cancel signing request', exception: $e);
		}//end try

	}//end cancelRequest()

	/**
	 * The single 404 for a signing request that is missing or out of reach.
	 *
	 * @return JSONResponse The 404 answer; it never names the id.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 */
	private function notFoundResponse(): JSONResponse {
		return new JSONResponse(
			data: ['error' => $this->l10n->t('Signing request not found')],
			statusCode: Http::STATUS_NOT_FOUND
		);

	}//end notFoundResponse()

	/**
	 * Sign a document
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The updated signer record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.3
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 *
	 * @no-admin-idor-exempt SigningActorResolver::loadAuthorisedSigner() refuses unless the signer record
	 * belongs to this request and its userId is the session user.
	 */
	public function sign(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			$signerId = $this->request->getParam('signerId', '');
			// A missing `fields` object means the act carries none (D7).
			$fields = $this->request->getParam('fields');
			if (is_array($fields) === false) {
				$fields = null;
			}

			$result = $this->services->signing->sign(requestId: $id, signerId: $signerId, fields: $fields);
			return new JSONResponse($result);
		} catch (SigningRequestWithdrawnException $e) {
			return new JSONResponse(data: ['error' => $this->l10n->t('The signing request was withdrawn.')], statusCode: $e->getCode());
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to sign document', exception: $e);
		}

	}//end sign()

	/**
	 * Accept a signing request as an accept-only recipient
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The updated recipient record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 *
	 * @no-admin-idor-exempt SigningActorResolver::loadAuthorisedSigner() refuses unless the signer record
	 * belongs to this request and its userId is the session user.
	 */
	public function accept(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			$signerId = $this->request->getParam('signerId', '');
			$result = $this->services->signing->accept(requestId: $id, signerId: $signerId);
			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to accept the document', exception: $e);
		}

	}//end accept()

	/**
	 * Decline a signing request
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The updated signer record
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 *
	 * @no-admin-idor-exempt SigningActorResolver::loadAuthorisedSigner() refuses unless the signer record
	 * belongs to this request and its userId is the session user.
	 */
	public function decline(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			$signerId = $this->request->getParam('signerId', '');
			$reason = $this->request->getParam('reason', '');
			$result = $this->services->signing->decline(requestId: $id, signerId: $signerId, reason: $reason);
			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to decline signing request', exception: $e);
		}

	}//end decline()

	/**
	 * Bulk sign multiple signing requests
	 *
	 * @return JSONResponse Results for each request
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 *
	 * @no-admin-idor-exempt each id is read with getRequest(callerUserId: session user), which hides
	 * requests the caller neither initiated nor signs, and only the caller's own signer record is signed.
	 */
	public function bulkSign(): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			$requestIds = $this->request->getParam('requestIds', []);
			if (is_array($requestIds) === false) {
				$requestIds = [];
			}

			$results = $this->services->signing->bulkSign(requestIds: $requestIds);
			return new JSONResponse($results);
		} catch (Exception $e) {
			return $this->errorResponse(message: 'Failed to bulk sign', exception: $e);
		}

	}//end bulkSign()

	/**
	 * Verify signatures in a document
	 *
	 * @param int $fileId The Nextcloud file ID
	 *
	 * @return JSONResponse The verification results
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 */
	public function verify(int $fileId): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return new JSONResponse(
					['error' => $this->l10n->t('Not authenticated')],
					Http::STATUS_UNAUTHORIZED
				);
			}

			$result = $this->services->verification->verifyDocument(fileId: $fileId, userId: $user->getUID());
			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to verify document', exception: $e);
		}

	}//end verify()

	/**
	 * Get the audit trail for a signing request
	 *
	 * @param string $id The signing request ID
	 *
	 * @return JSONResponse The audit trail entries
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 */
	public function getAudit(string $id): JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null) {
				return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
			}

			// Security (M2 + Wilco #6 / filinq#100): only the initiator,
			// a listed signer, or an admin may read the audit trail —
			// it contains IP addresses + user identifiers that must not
			// leak to unrelated parties. getRequest() now returns null on
			// BOTH not-found and access-denied so we emit a single 404
			// (never split into 404-vs-403).
			$uid = $user->getUID();
			$isAdmin = $this->groupManager->isAdmin($uid);
			if ($isAdmin === false) {
				// Non-admin branch only, so the read is always scoped to $uid.
				$request = $this->services->signing->getRequest(
					requestId: $id,
					callerUserId: $uid
				);
				if ($request === null) {
					return $this->notFoundResponse();
				}
			}

			$result = $this->services->audit->getAuditTrail(signingRequestId: $id);
			return new JSONResponse($result);
		} catch (Exception $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			return $this->errorResponse(message: 'Failed to get audit trail', exception: $e);
		}//end try

	}//end getAudit()

	/**
	 * The scope a signing request is read under: the caller's own uid, or ''
	 * — the single explicit bypass the signing service knows — for an
	 * administrator.
	 *
	 * @param string $uid The signed-in caller.
	 *
	 * @return string The caller uid, or '' for an administrator.
	 */
	private function callerScope(string $uid): string {
		if ($this->groupManager->isAdmin($uid) === true) {
			return '';
		}

		return $uid;

	}//end callerScope()

	/**
	 * Build an error JSON response with logging
	 *
	 * @param string $message The log message prefix
	 * @param Exception $exception The exception
	 *
	 * @return JSONResponse The error response
	 */
	private function errorResponse(string $message, Exception $exception): JSONResponse {
		// Wilco #6 fix (filinq#100, 2026-06-06): do NOT include the
		// exception message in the response body. Previously, a not-found
		// exception ("Signing request not found: <UUID>") and an access-
		// denied exception ("Access denied: signing request belongs to
		// another user") both surfaced verbatim in the 500 body — distinct
		// text confirmed request-ID existence even when the status code
		// didn't. The body now contains only a generic translated message,
		// identical regardless of which exception fired. Operators get
		// the full detail via the logger call.
		$this->logger->error($message . ': ' . $exception->getMessage(), ['exception' => $exception]);

		// Honour an HTTP status carried on the exception code (e.g. 400 for invalid
		// input) so client errors are not masked as a generic 500.
		$statusCode = Http::STATUS_INTERNAL_SERVER_ERROR;
		if ($exception->getCode() >= 400 && $exception->getCode() < 600) {
			$statusCode = $exception->getCode();
		}

		// Wilco #6 fix (filinq#100): the response body carries ONLY the
		// generic translated message — never the exception text — so it can
		// no longer act as an existence-probing oracle. The status code is
		// still honoured from the exception (e.g. 400 for invalid input) so
		// genuine client errors are not masked as a generic 500.
		$body = ['error' => $this->l10n->t($message)];

		// Identity rails (signer-identity-rails REQ-DDSIR-003): a refusal for
		// missing, stale or insufficient identity evidence tells the sign dialog
		// which assurance to step up to. It is thrown only after the ownership
		// check, so only the signer the record belongs to ever sees it.
		if ($exception instanceof StepUpRequiredException) {
			$body['stepUp'] = $exception->stepUp();
		}

		// Signer-filled fields (signing-field-validation REQ-SFV-003): the
		// dialog shows a message on each refused field. Thrown only after the
		// ownership check, and no message carries what was typed.
		if ($exception instanceof SigningFieldsRefusedException) {
			$body['fieldErrors'] = array_map(fn (string $message): string => $this->l10n->t($message), $exception->fieldErrors());
		}

		return new JSONResponse($body, $statusCode);

	}//end errorResponse()
}//end class
