<?php

/**
 * Scan Intake Controller
 *
 * The HTTP surface of paper intake: print separator sheets, read and declare
 * the scan profiles, and cut one delivered batch.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\ScanSetupServices;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\ScanBatchServiceInterface;
use OCA\Filinq\Kernel\Contracts\ScanProfileServiceInterface;
use OCA\Filinq\Kernel\Contracts\SeparatorSheetServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Controller for separator sheets, scan profiles and batch splitting.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The thirteenth type is
 * OCP\Files\File, named so the batch id is checked to be a file before it
 * reaches the reader. Without that check a folder id passes as a batch with no
 * pages, which is the silent version of this refusal.
 */
class ScanIntakeController extends Controller {
	use AnswersNotAuthenticated;

	/**
	 * The sheets filinq prints and reads.
	 *
	 * @var SeparatorSheetServiceInterface
	 */
	private readonly SeparatorSheetServiceInterface $sheets;

	/**
	 * The declared scan profiles.
	 *
	 * @var ScanProfileServiceInterface
	 */
	private readonly ScanProfileServiceInterface $profiles;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param ScanSetupServices $setup Separator sheets and scan profiles.
	 * @param ScanBatchServiceInterface $batches The splitter.
	 * @param IRootFolder $rootFolder The file tree.
	 * @param IUserSession $userSession The current session.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		ScanSetupServices $setup,
		private readonly ScanBatchServiceInterface $batches,
		private readonly IRootFolder $rootFolder,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->sheets = $setup->sheets;
		$this->profiles = $setup->profiles;

	}//end __construct()

	/**
	 * Print separator sheets, one page per case number.
	 *
	 * @param string $profileId The scan profile the sheets belong to.
	 * @param array<int, string> $caseNumbers The cases to print a sheet for.
	 *
	 * @return DataDownloadResponse|JSONResponse The sheets, or the refusal.
	 *
	 * @no-admin-idor-exempt this endpoint reads no stored object, so there is
	 *       nothing to scope to the caller. `render()` encodes the profile id and
	 *       the case numbers the caller typed into a barcode payload and renders
	 *       them to a PDF; the profile is instance-wide configuration that every
	 *       clerk may print a sheet for, and no record, folder or file is looked
	 *       up from either argument. Verified by reading SeparatorSheetService::
	 *       render(), which touches the profile store and the PDF writer only.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	#[NoAdminRequired]
	public function separators(string $profileId = '', array $caseNumbers = []): DataDownloadResponse|JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: 'You must be logged in to print separator sheets.');
		}

		try {
			$pdf = $this->sheets->render(profileId: $profileId, caseNumbers: $caseNumbers);
		} catch (Throwable $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new DataDownloadResponse($pdf, 'scheidingsvellen.pdf', 'application/pdf');

	}//end separators()

	/**
	 * The declared scan profiles.
	 *
	 * @return JSONResponse The profiles.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	#[NoAdminRequired]
	public function listProfiles(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return $this->notAuthenticated(message: 'You must be logged in.');
		}

		$profiles = $this->profiles->all();

		return new JSONResponse(
			data: ['results' => $profiles, 'total' => count($profiles)],
			statusCode: Http::STATUS_OK
		);

	}//end listProfiles()

	/**
	 * Declare the scan profiles.
	 *
	 * Administrative: a profile points a scanner's output at a folder and says
	 * how what lands there is cut, which is an instance-wide decision.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles.
	 *
	 * @return JSONResponse What was stored, or the refusal.
	 *
	 * @auth admin-only a profile decides which folder a scanner writes into and how
	 *       everything landing there is cut, for the whole instance; the admin posture
	 *       is the absence of NoAdminRequired, and adding that attribute to satisfy a
	 *       gate would hand every authenticated user the setting this method exists to
	 *       keep administrative.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function declareProfiles(array $profiles = []): JSONResponse {
		try {
			return new JSONResponse(
				data: ['results' => $this->profiles->declare(profiles: $profiles)],
				statusCode: Http::STATUS_OK
			);
		} catch (Throwable $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

	}//end declareProfiles()

	/**
	 * Cut one delivered batch into documents.
	 *
	 * @param int $fileId The batch the scanner wrote.
	 * @param string $profileId The profile to cut it with; when empty, the folder it sits in decides.
	 *
	 * @return JSONResponse The batch, split or failed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md
	 *
	 * @no-admin-idor-exempt the batch file is resolved by batchFile() from the session user's own user
	 * folder, and the segments are written with the Node API into its parent folder, which enforces create
	 * permission.
	 */
	#[NoAdminRequired]
	public function split(int $fileId, string $profileId = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->error(message: 'You must be logged in.', status: Http::STATUS_UNAUTHORIZED);
		}

		try {
			$file = $this->batchFile(userId: $user->getUID(), fileId: $fileId);
			if ($file instanceof JSONResponse) {
				return $file;
			}

			return $this->takeBatch(file: $file, caller: ['userId' => $user->getUID(), 'profileId' => $profileId]);
		} catch (Throwable $e) {
			return $this->error(message: $e->getMessage(), status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

	}//end split()

	/**
	 * Cut a scanned batch by the profile that watches its folder.
	 *
	 * @param File                  $file   The batch file.
	 * @param array<string, string> $caller The calling `userId` and the `profileId` the caller named, or '' to take the one that watches the folder.
	 *
	 * @return JSONResponse The segments, or 400 when no profile says how to cut the batch.
	 *
	 * @spec openspec/specs/scan-intake/spec.md
	 */
	private function takeBatch(File $file, array $caller): JSONResponse {
		$path    = $this->userRelativePath(userId: $caller['userId'], path: $file->getPath());
		$profile = $this->resolveProfile(profileId: $caller['profileId'], path: $path);
		if ($profile === null) {
			return $this->noProfile();
		}

		return new JSONResponse(data: $this->batches->take(file: $file, profile: $profile), statusCode: Http::STATUS_OK);

	}//end takeBatch()

	/**
	 * The 400 answer for a batch no profile says how to cut.
	 *
	 * @return JSONResponse The refusal.
	 */
	private function noProfile(): JSONResponse {
		return $this->error(
			message: 'No scan profile watches this folder, so there is nothing that says how to cut this batch.',
			status: Http::STATUS_BAD_REQUEST
		);

	}//end noProfile()

	/**
	 * An error response with a message and a status.
	 *
	 * @param string $message The error message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);

	}//end error()

	/**
	 * The batch file, as the caller's own user folder resolves it, or the refusal.
	 *
	 * @param string $userId The caller.
	 * @param int    $fileId The batch the scanner wrote.
	 *
	 * @return File|JSONResponse The file, or a 403 when the caller cannot see it and a 400 when it is no file.
	 */
	private function batchFile(string $userId, int $fileId): File|JSONResponse {
		$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		if ($nodes === []) {
			return new JSONResponse(
				data: ['error' => 'You may not read that batch.'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		$file = $nodes[0];
		if (($file instanceof File) === false) {
			// The id answers with whatever node carries it, and a folder id
			// is as valid an int as a file id. Passing a folder on would
			// reach the reader as a batch with no pages.
			return new JSONResponse(
				data: ['error' => 'That id is not a scanned batch.'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $file;

	}//end batchFile()

	/**
	 * The profile to cut a batch with.
	 *
	 * @param string $profileId The profile the caller named, if any.
	 * @param string $path The path the batch sits at.
	 *
	 * @return array<string, mixed>|null The profile, or null when nobody watches this folder.
	 *
	 * @throws Throwable When the profile store cannot be read. The caller, split(),
	 *                   catches it and answers the refusal, so a store that is down
	 *                   is reported rather than read as "nobody watches this folder".
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	private function resolveProfile(string $profileId, string $path): ?array {
		if (trim($profileId) !== '') {
			return $this->profiles->find(id: trim($profileId));
		}

		return $this->profiles->forPath(path: $path);

	}//end resolveProfile()

	/**
	 * A node path as the user sees it in Files, the way a profile stores its watched folder.
	 *
	 * The Node API answers `/<uid>/files/Scans/batch.pdf`; a profile watches
	 * `Scans`. Without this the folder never matched and a split without a
	 * named profile was always refused.
	 *
	 * @param string $userId The owner of the user folder the batch was found in.
	 * @param string $path   The absolute node path.
	 *
	 * @return string The path below the user's Files root, starting with `/`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	private function userRelativePath(string $userId, string $path): string {
		$root = '/' . $userId . '/files';
		if ($path === $root) {
			return '/';
		}

		if (str_starts_with($path, $root . '/') === true) {
			return substr($path, strlen($root));
		}

		return $path;

	}//end userRelativePath()
}//end class
