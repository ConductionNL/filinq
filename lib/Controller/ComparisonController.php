<?php

/**
 * Comparison Controller
 *
 * Exposes the on-demand document-comparison endpoint. Both subjects are resolved
 * through the requesting user's folder inside the service, so the endpoint is
 * IDOR-safe (ADR-005): an inaccessible subject yields 404 with no existence
 * disclosure.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-comparison/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\ComparisonException;
use OCA\Filinq\Kernel\Contracts\DocumentComparisonServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Controller for document comparison.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ComparisonController extends Controller {
	use AnswersNotAuthenticated;
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param LoggerInterface $logger Logger.
	 * @param DocumentComparisonServiceInterface $service The comparison service.
	 * @param IL10N $l10n Localisation.
	 * @param IUserSession $userSession User session.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LoggerInterface $logger,
		private readonly DocumentComparisonServiceInterface $service,
		private readonly IL10N $l10n,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Compare two document subjects.
	 *
	 * Body: {"left": {"fileId": int, "versionTimestamp"?: int},
	 *        "right": {"fileId": int, "versionTimestamp"?: int}}
	 *
	 * @return JSONResponse The structured comparison or an error.
	 *
	 * @spec openspec/specs/document-comparison/spec.md
	 *
	 * @no-admin-idor-exempt object access runs under OpenRegister's RBAC,
	 * which is ON by default. This method passes no `_rbac: false`, and none
	 * of the services it reaches does either — the 22 real opt-outs in this
	 * app are in the dossier, policy, consent-validator and custom-dictionary
	 * paths, none of which this endpoint touches. The data layer is the guard,
	 * so an id belonging to another tenant returns nothing.
	 */
	#[NoAdminRequired]
	public function compare(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		$left = $this->request->getParam('left');
		$right = $this->request->getParam('right');
		if ($this->isSubject(subject: $left) === false || $this->isSubject(subject: $right) === false) {
			return new JSONResponse(
				data: ['error' => $this->l10n->t('Both "left" and "right" subjects with a fileId are required')],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		// A fileId sent as a digit string ("710") is the same file; the service takes an int.
		$left['fileId'] = (int) $left['fileId'];
		$right['fileId'] = (int) $right['fileId'];

		return $this->runComparison(left: $left, right: $right);

	}//end compare()

	/**
	 * Whether a request value is a subject: an array carrying a fileId.
	 *
	 * @param mixed $subject The request value.
	 *
	 * @return bool True for a subject.
	 *
	 * @psalm-assert-if-true array $subject
	 */
	private function isSubject(mixed $subject): bool {
		if (is_array($subject) === false || isset($subject['fileId']) === false) {
			return false;
		}

		$fileId = $subject['fileId'];
		return is_int($fileId) === true || (is_string($fileId) === true && ctype_digit($fileId) === true);

	}//end isSubject()

	/**
	 * Compare two subjects, answering a refusal with its reason and any other failure with a logged 500.
	 *
	 * @param array<array-key, mixed> $left  The left subject.
	 * @param array<array-key, mixed> $right The right subject.
	 *
	 * @return JSONResponse The structured comparison or an error.
	 */
	private function runComparison(array $left, array $right): JSONResponse {
		try {
			return new JSONResponse(data: $this->service->compare(left: $left, right: $right), statusCode: Http::STATUS_OK);
		} catch (ComparisonException $e) {
			return new JSONResponse(
				data: ['error' => $this->mapReasonToMessage(reason: $e->getReason()), 'reason' => $e->getReason()],
				statusCode: $e->getStatusCode()
			);
		} catch (Throwable $e) {
			$this->logger->error('Comparison failed', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				data: ['error' => $this->l10n->t('Comparison failed')],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try

	}//end runComparison()

	/**
	 * Map a machine-readable reason code to a localised message.
	 *
	 * @param string $reason The reason code.
	 *
	 * @return string The localised message.
	 */
	private function mapReasonToMessage(string $reason): string {
		switch ($reason) {
			case 'not-found':
				return $this->l10n->t('Subject not found');
			case 'versions-unavailable':
				return $this->l10n->t('File versions are not available on this instance');
			case 'too-large':
				return $this->l10n->t('A subject is too large to compare');
			case 'unsupported-format':
				return $this->l10n->t('A subject has an unsupported format');
			default:
				return $this->l10n->t('Comparison failed');
		}

	}//end mapReasonToMessage()
}//end class
