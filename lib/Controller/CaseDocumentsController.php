<?php

/**
 * Case Documents Controller
 *
 * The HTTP surface of the flat file list, the domains a document record serves
 * and the documents one person created.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\DomainLinkRefusedException;
use OCA\Filinq\Kernel\Contracts\DocumentDomainServiceInterface;
use OCA\Filinq\Kernel\Contracts\FlatFileListServiceInterface;
use OCA\Filinq\Kernel\Contracts\UploadPolicyServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Controller for the files, the domains and the personal documents list.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
 */
class CaseDocumentsController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param FlatFileListServiceInterface $flatList Every file on every record of an object.
	 * @param DocumentDomainServiceInterface $domains The domains a record serves.
	 * @param UploadPolicyServiceInterface $policy What may be uploaded.
	 * @param IUserSession $userSession The current session.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly FlatFileListServiceInterface $flatList,
		private readonly DocumentDomainServiceInterface $domains,
		private readonly UploadPolicyServiceInterface $policy,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Every file on one object, one page of it.
	 *
	 * @param string $register The object's register slug.
	 * @param string $schema The object's schema slug.
	 * @param string $id The object's id.
	 * @param int $page The page to read.
	 * @param int $limit How many rows a page holds.
	 * @param string $search A file-name filter.
	 *
	 * @return JSONResponse The page of files.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 * @spec openspec/changes/archive/2026-11-29-work-content-search/specs/document-content-search/spec.md
	 */
	#[NoAdminRequired]
	public function files(
		string $register = '',
		string $schema = '',
		string $id = '',
		int $page = 1,
		int $limit = 50,
		string $search = '',
	): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		return $this->listing(
			domain: ['register' => $register, 'schema' => $schema, 'id' => $id],
			query: ['page' => $page, 'limit' => $limit, 'search' => $search]
		);

	}//end files()

	/**
	 * The page of files as a response; the `mode` query parameter `content` also finds the words in the files.
	 *
	 * @param array<string, string>                          $domain The register, schema and id.
	 * @param array{page: int, limit: int, search: string} $query  The page, the page size and the words to find.
	 *
	 * @return JSONResponse
	 */
	private function listing(array $domain, array $query): JSONResponse {
		['page' => $page, 'limit' => $limit, 'search' => $search] = $query;
		try {
			$content = $this->request->getParam(key: 'mode', default: 'name') === 'content' && trim($search) !== '';
			$data = match ($content) {
				true => $this->flatList->searchContent(domain: $domain, search: $search, page: $page, limit: $limit),
				false => $this->flatList->listFor(domain: $domain, page: $page, limit: $limit, search: $search),
			};

			return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end listing()

	/**
	 * Which of the caller's listed files hold the words (My documents).
	 *
	 * Only files the caller may read are asked about; the service leaves any
	 * other id out before OpenRegister is asked.
	 *
	 * @param string            $words   The words to find.
	 * @param array<int, mixed> $fileIds The files of the caller's list.
	 *
	 * @return JSONResponse `{available, hits: [{fileId, rank, snippet}], unread: [fileId]}`;
	 *                      400 without words or with too many files; 401 without a session.
	 *
	 * @spec openspec/changes/archive/2026-11-29-work-content-search/tasks.md#task-2.1
	 */
	#[NoAdminRequired]
	public function searchFiles(string $words = '', array $fileIds = []): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		if (trim($words) === '' || count($fileIds) > FlatFileListServiceInterface::MAX_SEARCH_FILES) {
			return new JSONResponse(
				data: ['error' => 'Give the words to find and at most '.FlatFileListServiceInterface::MAX_SEARCH_FILES.' files'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new JSONResponse(data: $this->flatList->searchFiles(words: $words, fileIds: $fileIds), statusCode: Http::STATUS_OK);

	}//end searchFiles()

	/**
	 * Link one document record to one domain.
	 *
	 * @param string $uuid The document record.
	 * @param string $register The domain's register slug.
	 * @param string $schema The domain's schema slug.
	 * @param string $id The domain's id.
	 *
	 * @return JSONResponse The record, with its domains.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	#[NoAdminRequired]
	public function linkDomain(string $uuid, string $register = '', string $schema = '', string $id = ''): JSONResponse {
		return $this->domainCall(
			handler: fn (): array => $this->domains->link(
				uuid: $uuid,
				domain: ['register' => $register, 'schema' => $schema, 'id' => $id]
			)
		);

	}//end linkDomain()

	/**
	 * Unlink one domain from one document record.
	 *
	 * @param string $uuid The document record.
	 * @param string $register The domain's register slug.
	 * @param string $schema The domain's schema slug.
	 * @param string $id The domain's id.
	 *
	 * @return JSONResponse The record, which still exists.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	#[NoAdminRequired]
	public function unlinkDomain(string $uuid, string $register = '', string $schema = '', string $id = ''): JSONResponse {
		return $this->domainCall(
			handler: fn (): array => $this->domains->unlink(
				uuid: $uuid,
				domain: ['register' => $register, 'schema' => $schema, 'id' => $id]
			)
		);

	}//end unlinkDomain()

	/**
	 * The document records the current user created.
	 *
	 * @return JSONResponse Their records.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	#[NoAdminRequired]
	public function mine(): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		$records = $this->domains->listMine();

		return new JSONResponse(
			data: ['results' => $records, 'total' => count($records)],
			statusCode: Http::STATUS_OK
		);

	}//end mine()

	/**
	 * The upload policy in force, so a surface can say what it allows.
	 *
	 * @return JSONResponse The policy, or an empty answer when none is declared.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	#[NoAdminRequired]
	public function uploadPolicy(): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		return new JSONResponse(
			data: ['policy' => $this->policy->activePolicy()],
			statusCode: Http::STATUS_OK
		);

	}//end uploadPolicy()

	/**
	 * Run one domain call and shape its answer.
	 *
	 * @param callable $handler The call.
	 *
	 * @return JSONResponse The record, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function domainCall(callable $handler): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$record = $handler();
		} catch (DomainLinkRefusedException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_FORBIDDEN);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(data: $record, statusCode: Http::STATUS_OK);

	}//end domainCall()

	/**
	 * Refuse an anonymous caller.
	 *
	 * @return JSONResponse|null The refusal, or null when somebody is logged in.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function requireUser(): ?JSONResponse {
		if ($this->userSession->getUser() !== null) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'You must be logged in to read case documents.'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);

	}//end requireUser()
}//end class
