<?php

/**
 * Publication catalog controller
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

use OCA\Filinq\Controller\Support\PublicationFlow;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\OpenCatalogiPlatformInterface;
use OCA\Filinq\Kernel\Contracts\PublicationAccessInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * What the caller can choose from or must still publish: the Woo information
 * categories and the documents that must be published actively.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 */
class PublicationCatalogController extends Controller {

	/**
	 * Constructor
	 *
	 * @param IRequest                      $request  The request
	 * @param PublicationFlow               $flow     The publication pipeline and its store.
	 * @param OpenCatalogiPlatformInterface $platform Whether OpenCatalogi is there, its categories
	 * @param PublicationAccessInterface    $access   Who may see
	 * @param IUserSession                  $session  The caller
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PublicationFlow $flow,
		private readonly OpenCatalogiPlatformInterface $platform,
		private readonly PublicationAccessInterface $access,
		private readonly IUserSession $session,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * The publications the caller can see that must be published actively,
	 * each saying whether it is published and what still blocks it.
	 *
	 * @return JSONResponse {results: [{record, published, blockers}], categories: string[]}
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/woo-publicatie-pipeline/spec.md#requirement-documents-that-must-be-published-actively-are-listed-with-what-they-still-lack-req-scr-008
	 */
	#[NoAdminRequired]
	public function active(): JSONResponse {
		if ($this->flow->active === null) {
			return new JSONResponse(['results' => [], 'categories' => []]);
		}

		$records = $this->visibleSyncedRecords();

		return new JSONResponse(['results' => $this->flow->active->entries(records: $records), 'categories' => $this->flow->active->categories()]);

	}//end active()

	/**
	 * The records whose document the caller may see, synced with the publication pipeline.
	 *
	 * @return list<array<string, mixed>> The records.
	 */
	private function visibleSyncedRecords(): array {
		$uid     = $this->uid();
		$records = [];
		foreach ($this->flow->store->listRecords() as $record) {
			if ($this->access->maySee(uid: $uid, fileId: (string) ($record['documentFileRef'] ?? '')) === true) {
				$records[] = $this->flow->pipeline->sync(record: $record);
			}
		}

		return $records;
	}//end visibleSyncedRecords()

	/**
	 * The Woo information categories to choose from.
	 *
	 * @return JSONResponse {results: [{code, label}]}
	 *
	 * @spec openspec/changes/archive/2026-09-29-woo-publicatie-pipeline/tasks.md#task-3.1
	 */
	#[NoAdminRequired]
	public function categories(): JSONResponse {
		return new JSONResponse(['results' => $this->platform->categories()]);

	}//end categories()

	/**
	 * The caller's user id.
	 *
	 * @return string The uid, or '' without a session.
	 */
	private function uid(): string {
		return (string) $this->session->getUser()?->getUID();

	}//end uid()
}//end class
