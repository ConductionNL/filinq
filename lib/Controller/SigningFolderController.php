<?php

/**
 * Signing Folder Controller
 *
 * The folder a signer opens, the pass that signs a selection from it, and the
 * mandate declarations an administrator records on a consuming app's behalf.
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

use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\SigningFolderServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningMandateServiceInterface;
use OCA\Filinq\Service\ReadsCurrentUserId;
use OCA\Filinq\Kernel\Contracts\SigningDelegationServiceInterface;
use OCA\Filinq\Settings\FilinqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for the signing folder.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */
class SigningFolderController extends Controller {
	use ReadsCurrentUserId;
	use AnswersSigningFolder;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request object.
	 * @param SigningFolderServiceInterface $folderService The folder query and the pass.
	 * @param SigningMandateServiceInterface $mandateService The mandate declarations.
	 * @param IUserSession $userSession User session.
	 * @param LoggerInterface $logger Logger.
	 * @param IL10N $l10n Localisation.
	 * @param SigningDelegationServiceInterface|null $delegations Delegated signing authority (REQ-SCR-003).
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly SigningFolderServiceInterface $folderService,
		private readonly SigningMandateServiceInterface $mandateService,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
		private readonly ?SigningDelegationServiceInterface $delegations = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * The folder for the calling signer.
	 *
	 * @param int $limit Page size.
	 * @param int $offset Page offset.
	 *
	 * @return JSONResponse The folder page.
	 *
	 * @no-admin-idor-exempt the folder is read for the session's own user id
	 *       (currentUserId()), never for an id from the request.
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	#[NoAdminRequired]
	public function folder(int $limit = 50, int $offset = 0): JSONResponse {
		$userId = $this->currentUserId();
		if ($userId === '') {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		return $this->guarded(
			work: fn (): JSONResponse => new JSONResponse($this->folderService->folder(userId: $userId, limit: $limit, offset: $offset)),
			failure: 'Failed to read the signing folder'
		);

	}//end folder()

	/**
	 * Sign a selection from the folder.
	 *
	 * @return JSONResponse A result per selected document.
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	#[NoAdminRequired]
	public function signFolder(): JSONResponse {
		$userId = $this->currentUserId();
		if ($userId === '') {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$requestIds = $this->request->getParam('requestIds', []);
		if (is_array($requestIds) === false || $requestIds === []) {
			return $this->badRequest(message: $this->l10n->t('Select at least one document to sign'));
		}

		return $this->guarded(
			work: fn (): JSONResponse => new JSONResponse(
				$this->folderService->signSelection(requestIds: $requestIds, userId: $userId)
			),
			failure: 'Failed to sign the selection'
		);

	}//end signFolder()

	/**
	 * The mandate declarations on this instance.
	 *
	 * @return JSONResponse The declarations, keyed by type reference.
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function mandates(): JSONResponse {
		return $this->guarded(
			work: fn (): JSONResponse => new JSONResponse(['mandates' => $this->mandateService->declarations()]),
			failure: 'Failed to read the mandate declarations'
		);

	}//end mandates()

	/**
	 * Record a consuming app's mandate for one of its record types.
	 *
	 * @return JSONResponse The stored declaration.
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function declareMandate(): JSONResponse {
		$typeReference = (string)$this->request->getParam('typeReference', '');
		$groups = $this->request->getParam('groups', []);
		$rule = (string)$this->request->getParam('rule', '');

		return $this->guardedInput(
			work: fn (): JSONResponse => new JSONResponse(
				[
					'typeReference' => $typeReference,
					'mandate'       => $this->mandateService->declareMandate(
						typeReference: $typeReference,
						groups: (array)$groups,
						rule: $rule
					),
				]
			),
			failure: 'Failed to record the mandate'
		);

	}//end declareMandate()

	/**
	 * Withdraw the mandate declared for one record type.
	 *
	 * @param string $typeApp The consuming app half of the type reference.
	 * @param string $typeSchema The schema half of the type reference.
	 *
	 * @return JSONResponse Whether a declaration was withdrawn.
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function withdrawMandate(string $typeApp, string $typeSchema): JSONResponse {
		return $this->guarded(
			work: fn (): JSONResponse => new JSONResponse(
				['withdrawn' => $this->mandateService->withdrawMandate($typeApp . '/' . $typeSchema)]
			),
			failure: 'Failed to withdraw the mandate'
		);

	}//end withdrawMandate()

	/**
	 * The delegations the caller gave and received.
	 *
	 * @return JSONResponse {given: delegation[], received: delegation[]}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	#[NoAdminRequired]
	public function delegations(): JSONResponse {
		$userId = $this->currentUserId();
		if ($userId === '' || $this->delegations === null) {
			return $this->noDelegations(userId: $userId);
		}

		$delegations = $this->delegations;
		return $this->guarded(
			work: fn (): JSONResponse => new JSONResponse($delegations->forUser(userId: $userId)),
			failure: 'Failed to read the delegations'
		);

	}//end delegations()

	/**
	 * Delegate the caller's signing authority to a colleague for a period and document types.
	 *
	 * @return JSONResponse The stored delegation, 201.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	#[NoAdminRequired]
	public function declareDelegation(): JSONResponse {
		$userId = $this->currentUserId();
		if ($userId === '' || $this->delegations === null) {
			return $this->noDelegations(userId: $userId);
		}

		$delegations = $this->delegations;
		return $this->guardedInput(
			work: fn (): JSONResponse => $this->created(
				data: $delegations->declare(
					delegator: $userId,
					delegate: (string) $this->request->getParam('delegate', ''),
					from: (string) $this->request->getParam('from', ''),
					until: (string) $this->request->getParam('until', ''),
					types: (array) $this->request->getParam('types', [])
				)
			),
			failure: 'Failed to record the delegation'
		);

	}//end declareDelegation()

	/**
	 * Withdraw a delegation the caller gave.
	 *
	 * @param string $id The delegation.
	 *
	 * @return JSONResponse {withdrawn: true}, or 404 when the caller gave no such delegation.
	 *
	 * @no-admin-idor-exempt withdraw() takes the session's own user id as the
	 *       delegator, so only the person who gave a delegation can withdraw it.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/document-signing/spec.md#requirement-a-signer-delegates-signing-authority-for-a-period-and-for-named-document-types-req-scr-003
	 */
	#[NoAdminRequired]
	public function withdrawDelegation(string $id): JSONResponse {
		$userId = $this->currentUserId();
		if ($userId === '' || $this->delegations === null) {
			return $this->noDelegations(userId: $userId);
		}

		return $this->guarded(
			work: fn (): JSONResponse => $this->withdrawnAnswer(id: $id, userId: $userId),
			failure: 'Failed to withdraw the delegation'
		);

	}//end withdrawDelegation()

	/**
	 * Withdraw one delegation the caller gave, answering 404 when there is none.
	 *
	 * @param string $id     The delegation.
	 * @param string $userId The caller, as the delegator.
	 *
	 * @return JSONResponse {withdrawn: true}, or 404.
	 */
	private function withdrawnAnswer(string $id, string $userId): JSONResponse {
		if ($this->delegations?->withdraw(id: $id, delegator: $userId) !== true) {
			return $this->notFound(message: $this->l10n->t('Delegation not found'));
		}

		return new JSONResponse(['withdrawn' => true]);
	}//end withdrawnAnswer()
}//end class
