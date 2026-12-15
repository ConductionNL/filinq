<?php

/**
 * Anonymization Type Profile Controller
 *
 * Links an anonymisation profile to a document type, and unlinks it again,
 * so a review of a document of that type starts from its own profile.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/batch-anonymization/spec.md#requirement-an-anonymisation-profile-is-kept-per-document-type-req-scr-013
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use InvalidArgumentException;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCA\Filinq\Settings\FilinqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The per-document-type anonymisation profiles.
 *
 * ADMIN-ONLY, as BatchAnonymizationController::updateProfiles(): a profile is
 * instance-wide policy, read for every user's review of that document type.
 * The attribute is the authorization boundary; the null-session check is
 * defence in depth.
 *
 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/batch-anonymization/spec.md#requirement-an-anonymisation-profile-is-kept-per-document-type-req-scr-013
 */
class AnonymizationTypeProfileController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * Constructor.
	 *
	 * @param IRequest                             $request        The request.
	 * @param AnonymizationProfileServiceInterface $profileService The profile store.
	 * @param IUserSession                         $userSession    The session.
	 * @param IL10N                                $l10n           Translations.
	 * @param LoggerInterface                      $logger         The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly AnonymizationProfileServiceInterface $profileService,
		private readonly IUserSession $userSession,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Link an anonymisation profile to a document type, from the request body.
	 *
	 * @param string $documentType The document type.
	 *
	 * @return JSONResponse Success message, or 400 when the type or the body's two lists are missing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/batch-anonymization/spec.md#requirement-an-anonymisation-profile-is-kept-per-document-type-req-scr-013
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function save(string $documentType): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$params = $this->request->getParams();
		try {
			$this->profileService->saveProfileFor(
				documentType: $documentType,
				profile: ['anonymize' => ($params['anonymize'] ?? null), 'keep' => ($params['keep'] ?? null)]
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		} catch (Throwable $e) {
			return $this->failed(msg: 'Failed to link profile', e: $e);
		}

		return new JSONResponse(['message' => 'Profile linked']);

	}//end save()

	/**
	 * Unlink the anonymisation profile of a document type; it uses the default profile again.
	 *
	 * @param string $documentType The document type.
	 *
	 * @return JSONResponse Success message.
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/batch-anonymization/spec.md#requirement-an-anonymisation-profile-is-kept-per-document-type-req-scr-013
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function remove(string $documentType): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		try {
			$this->profileService->removeProfileFor(documentType: $documentType);
		} catch (Throwable $e) {
			return $this->failed(msg: 'Failed to unlink profile', e: $e);
		}

		return new JSONResponse(['message' => 'Profile unlinked']);

	}//end remove()

	/**
	 * A 500 for a store failure, logged with its exception.
	 *
	 * @param string    $msg What failed.
	 * @param Throwable $e   The failure.
	 *
	 * @return JSONResponse
	 */
	private function failed(string $msg, Throwable $e): JSONResponse {
		$this->logger->error($msg.': '.$e->getMessage(), ['exception' => $e]);

		return new JSONResponse(['error' => $msg], 500);

	}//end failed()
}//end class
