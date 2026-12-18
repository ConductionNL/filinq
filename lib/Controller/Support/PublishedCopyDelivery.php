<?php

/**
 * Published copy delivery
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller\Support;

use OCA\Filinq\Kernel\Contracts\DownloadAgreementGateInterface;
use OCA\Filinq\Kernel\Contracts\OpenCatalogiPlatformInterface;
use OCA\Filinq\Service\Audit\DocumentDownloadLog;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers a request for the published copy of a publication: the copy when the
 * caller accepted the download agreement in force, else why not.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 */
class PublishedCopyDelivery {

	/**
	 * Constructor
	 *
	 * @param OpenCatalogiPlatformInterface       $platform   Reads the published copy
	 * @param LoggerInterface                     $logger     Logger
	 * @param DownloadAgreementGateInterface|null $agreements The download conditions (REQ-RWB-04)
	 * @param DocumentDownloadLog|null            $downloads  Records each served copy in its trail (REQ-DIO-06); null records nothing
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OpenCatalogiPlatformInterface $platform,
		private readonly LoggerInterface $logger,
		private readonly ?DownloadAgreementGateInterface $agreements = null,
		private readonly ?DocumentDownloadLog $downloads = null,
	) {

	}//end __construct()

	/**
	 * Serve the published copy of a record to the caller, once the agreement is accepted.
	 *
	 * The agreement is checked on the published copy and on its source
	 * document; either one carrying terms the caller has not accepted in their
	 * current version answers 409 with the terms to show, and no file is served.
	 *
	 * @param array<string, mixed>|null $record The record, or null when not visible
	 * @param string                    $id     The record id, for the log
	 * @param string                    $uid    The caller
	 *
	 * @return Response The file, 404 when not visible or not published, 409 with the agreement to accept
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	public function serve(?array $record, string $id, string $uid): Response {
		$copy = $this->publishedCopy(record: $record);
		if ($record === null || $copy === '') {
			return $this->notFound();
		}

		if ($this->agreements === null) {
			return new JSONResponse(['error' => 'Downloads are not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$unaccepted = $this->unacceptedAgreement(agreements: $this->agreements, documents: [$copy, (string) ($record['documentFileRef'] ?? '')], uid: $uid);
		if ($unaccepted !== null) {
			return $unaccepted;
		}

		try {
			$file = $this->platform->readCopy(fileId: $copy, actor: $uid);
			$response = new DataDownloadResponse($file->getContent(), $file->getName(), $file->getMimeType());
			$this->downloads?->downloaded(fileId: (int) $file->getId(), version: '', route: DocumentDownloadLog::ROUTE_UI);

			return $response;
		} catch (Throwable $e) {
			$this->logger->warning('[PublicationDeliveryController] the published copy could not be read', ['record' => $id, 'error' => $e->getMessage()]);

			return $this->notFound();
		}

	}//end serve()

	/**
	 * The published copy of a record that has been handed off or published, or '' when there is none.
	 *
	 * @param array<string, mixed>|null $record The record, or null when not visible
	 *
	 * @return string The published copy's file reference, or ''
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	private function publishedCopy(?array $record): string {
		if ($record === null || in_array($record['status'] ?? '', ['handed_off', 'published'], true) === false) {
			return '';
		}

		return (string) ($record['redactedFileRef'] ?? '');

	}//end publishedCopy()

	/**
	 * The 409 answer for the first document whose download agreement the caller has not accepted, or null.
	 *
	 * @param DownloadAgreementGateInterface $agreements The download conditions
	 * @param list<string>                   $documents  The published copy and its source document
	 * @param string                         $uid        The caller
	 *
	 * @return JSONResponse|null 409 with the agreement to accept, or null when every agreement is accepted
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-3.3
	 */
	private function unacceptedAgreement(DownloadAgreementGateInterface $agreements, array $documents, string $uid): ?JSONResponse {
		foreach (array_unique($documents) as $document) {
			if ($document === '') {
				continue;
			}

			$decision = $agreements->check(document: $document, person: $uid);
			if (($decision['mayDownload'] ?? false) !== true) {
				return new JSONResponse($decision + ['document' => $document], Http::STATUS_CONFLICT);
			}
		}

		return null;

	}//end unacceptedAgreement()

	/**
	 * The same answer for "not found" and "not yours".
	 *
	 * @return JSONResponse 404.
	 */
	private function notFound(): JSONResponse {
		return new JSONResponse(['error' => 'Publication not found'], Http::STATUS_NOT_FOUND);

	}//end notFound()
}//end class
