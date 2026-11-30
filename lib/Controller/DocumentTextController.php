<?php

/**
 * DocumentTextController
 *
 * The anchored text of a document, for the editor page. An editor that
 * cannot count matches (Collabora's postMessage API) is saved after an agent
 * edit and the stored document read back here, so the relay can confirm that
 * every replaced text is gone before it reports the edit as made.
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
 *
 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Kernel\Contracts\DocumentTextReaderInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

/**
 * Serves `GET api/documents/{fileId}/text`.
 *
 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
class DocumentTextController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string                      $appName   App name.
	 * @param IRequest                    $request   Request object.
	 * @param DocumentTextReaderInterface $documents Reads a document as the signed-in user.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly DocumentTextReaderInterface $documents,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * The anchored blocks of a Word or OpenDocument text file the caller may
	 * read, exactly as the agent's readDocument tool reads them. A file the
	 * caller may not read, one that does not exist and one that is not an
	 * editable text document all answer 404 alike, so the answer reveals
	 * nothing about a file the caller cannot see.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return JSONResponse The read (`name`, `version`, `blocks`, ...), or 404.
	 *
	 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	#[NoAdminRequired]
	public function read(int $fileId): JSONResponse {
		try {
			$read = $this->documents->readDocument(fileId: $fileId);
		} catch (RuntimeException) {
			return new JSONResponse(data: ['error' => 'Document not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: $read, statusCode: Http::STATUS_OK);

	}//end read()
}//end class
