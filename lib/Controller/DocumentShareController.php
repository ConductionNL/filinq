<?php

/**
 * Share a document by link, and take a link back.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\DocumentShareServiceInterface;
use OCA\Filinq\Service\Share\DocumentShareLister;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * `POST api/shares`, `POST api/shares/preflight` and `DELETE api/shares/{id}`. The session user is the
 * sharer; whether a user may take a link back is decided by the service
 * (the sharer or an admin).
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
 */
class DocumentShareController extends Controller {

	/**
	 * The status codes a refusal may carry.
	 *
	 * @var array<int, int>
	 */
	private const REFUSALS = [400, 401, 403, 404, 409, 503];

	/**
	 * Constructor.
	 *
	 * @param string               $appName The app id.
	 * @param IRequest             $request The request.
	 * @param DocumentShareServiceInterface $shares  Makes and takes back links.
	 * @param DocumentShareLister           $lister  Lists the links for the Shared links page.
	 * @param LoggerInterface      $logger  Logs what went wrong unexpectedly.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DocumentShareServiceInterface $shares,
		private readonly DocumentShareLister $lister,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * The links the session user made, or every link for an admin.
	 *
	 * @return JSONResponse The rows under `results`, or the refusal with its reason.
	 *
	 * @spec openspec/changes/declarative-pages-g1-2/specs/document-share-links/spec.md
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		try {
			return new JSONResponse(data: $this->lister->listShares(), statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->refusal(exception: $e);
		}

	}//end index()

	/**
	 * Share one document by link, as the session user.
	 *
	 * @return JSONResponse The record, the link and the expiry used; or the refusal with its reason.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	#[NoAdminRequired]
	public function create(): JSONResponse {
		$password = $this->request->getParam('password');
		if (is_string($password) === false || $password === '') {
			$password = null;
		}

		try {
			$result = $this->shares->share(
				fileIds: $this->fileIds(),
				name: (string) $this->request->getParam('name', ''),
				expiresOn: (string) $this->request->getParam('expiresOn', ''),
				password: $password,
				note: (string) $this->request->getParam('note', ''),
				labelConfirmed: filter_var($this->request->getParam('labelConfirmed', false), FILTER_VALIDATE_BOOLEAN)
			);
		} catch (Throwable $e) {
			return $this->refusal(exception: $e);
		}

		return new JSONResponse(data: $result, statusCode: Http::STATUS_CREATED);

	}//end create()

	/**
	 * What the dialog shows before sharing: Nextcloud's link rules, the labels, and what a bundle would hold.
	 *
	 * @return JSONResponse The preflight, or the refusal with its reason.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	#[NoAdminRequired]
	public function preflight(): JSONResponse {
		try {
			return new JSONResponse(data: $this->shares->preflight(fileIds: $this->fileIds()), statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->refusal(exception: $e);
		}

	}//end preflight()

	/**
	 * Take a link back. Only its sharer or an admin may.
	 *
	 * @param string $id The share record's uuid.
	 *
	 * @return JSONResponse The revoked record, or the refusal with its reason.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	#[NoAdminRequired]
	public function revoke(string $id): JSONResponse {
		try {
			return new JSONResponse(data: $this->shares->revoke(recordUuid: $id), statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->refusal(exception: $e);
		}

	}//end revoke()

	/**
	 * The chosen file ids: `fileIds` as a list, or one `fileId`.
	 *
	 * @return array<int, mixed> The ids as sent; the service checks them.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	private function fileIds(): array {
		$fileIds = $this->request->getParam('fileIds');
		if (is_array($fileIds) === true) {
			return array_values($fileIds);
		}

		$fileId = $this->request->getParam('fileId');
		if (is_int($fileId) === true || is_string($fileId) === true) {
			return [$fileId];
		}

		return [];

	}//end fileIds()

	/**
	 * A refusal as a response: its own status and reason, or 500 without detail.
	 *
	 * @param Throwable $exception What went wrong.
	 *
	 * @return JSONResponse The response.
	 *
	 * @spec openspec/changes/archive/2026-11-25-share-document-links/tasks.md#task-2.3
	 */
	private function refusal(Throwable $exception): JSONResponse {
		$known = ($exception instanceof InvalidArgumentException || $exception instanceof RuntimeException);
		if ($known === true && in_array($exception->getCode(), self::REFUSALS, true) === true) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: $exception->getCode());
		}

		$this->logger->error('Sharing by link failed', ['exception' => $exception->getMessage()]);

		return new JSONResponse(data: ['error' => 'The link could not be made or taken back'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);

	}//end refusal()
}//end class
