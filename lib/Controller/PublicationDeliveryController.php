<?php

/**
 * Publication delivery controller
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
use OCA\Filinq\Controller\Support\PublishedCopyDelivery;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\PublicationAccessInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * The published copy of a publication, once the caller accepted its download
 * agreement.
 *
 * Every method acts only on a publication whose document the caller can open.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 */
class PublicationDeliveryController extends Controller {

	/**
	 * Constructor
	 *
	 * @param IRequest                   $request  The request
	 * @param PublicationFlow            $flow     The publication pipeline and its store.
	 * @param PublicationAccessInterface $access   Who may see
	 * @param IUserSession               $session  The caller
	 * @param PublishedCopyDelivery      $delivery Answers with the copy or why not
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly PublicationFlow $flow,
		private readonly PublicationAccessInterface $access,
		private readonly IUserSession $session,
		private readonly PublishedCopyDelivery $delivery,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Download the published copy of a publication, once the caller accepted
	 * the download agreement in force for it.
	 *
	 * @param string $id The record
	 *
	 * @return Response The file, 404 when not visible or not published, 409 with the agreement to accept
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function download(string $id): Response {
		$uid = (string) $this->session->getUser()?->getUID();
		$record = $this->flow->store->findRecord(uuid: $id);
		if ($record !== null && $this->access->maySee(uid: $uid, fileId: (string) ($record['documentFileRef'] ?? '')) === false) {
			$record = null;
		}

		return $this->delivery->serve(record: $record, request: ['id' => $id, 'uid' => $uid]);

	}//end download()
}//end class
