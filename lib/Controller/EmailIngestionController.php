<?php

/**
 * Email ingestion controller
 *
 * The status list of filed and failed emails, a re-scan by hand, the retry
 * of a conversion, and the inbox to dossier mapping. Admins and delegated
 * admins of the filinq settings only: the records name senders and
 * recipients, and the mapping decides which dossier receives which mail.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#2-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\AnswersMissingRecord;
use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\EmailDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionSettingsInterface;
use OCA\Filinq\Settings\FilinqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * api/email-ingestion.
 */
class EmailIngestionController extends Controller {

	use AnswersMissingRecord;

	/**
	 * Constructor.
	 *
	 * @param string                  $appName    The app id.
	 * @param IRequest                $request    The request.
	 * @param EmailIngestionServiceInterface   $ingestion  The ingestion.
	 * @param EmailDocumentRepositoryInterface $repository The records.
	 * @param EmailIngestionSettingsInterface  $settings   The mapping.
	 * @param LoggerInterface         $logger     The logger.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly EmailIngestionServiceInterface $ingestion,
		private readonly EmailDocumentRepositoryInterface $repository,
		private readonly EmailIngestionSettingsInterface $settings,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * The ingested emails, newest first, filtered by status, state and dossier.
	 *
	 * Every row also carries its `state` (filed, not-converted, failed or received),
	 * the word the status page shows: a filed email without its PDF copy is its own state.
	 *
	 * @param string $status  filed or failed; '' for all.
	 * @param string $dossier A dossier; '' for all.
	 * @param string $state   filed, not-converted, failed or received; '' for all.
	 *
	 * @return JSONResponse {results}.
	 *
	 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#3-1
	 */
	#[AuthorizedAdminSetting(settings: FilinqAdmin::class)]
	public function index(string $status = '', string $dossier = '', string $state = ''): JSONResponse {
		$filters = array_filter(['status' => $status, 'dossierRef' => $dossier], static fn (string $value): bool => $value !== '');

		return $this->answer(
			action: function () use ($filters, $state): array {
				$rows = array_map(static fn (array $row): array => $row + ['state' => self::stateOf(row: $row)], $this->repository->search(filters: $filters));
				if ($state !== '') {
					$rows = array_values(array_filter($rows, static fn (array $row): bool => $row['state'] === $state));
				}

				usort($rows, static fn (array $left, array $right): int => strcmp((string) ($right['ingestedAt'] ?? ''), (string) ($left['ingestedAt'] ?? '')));

				return ['results' => $rows];
			}
		);

	}//end index()

	/**
	 * The state of a record as the status page shows it.
	 *
	 * @param array<string, mixed> $row An email document record.
	 *
	 * @return string failed, not-converted, filed or received.
	 */
	private static function stateOf(array $row): string {
		$status = ($row['status'] ?? '');
		if ($status === 'failed') {
			return 'failed';
		}

		if ($status !== 'filed') {
			return 'received';
		}

		if (empty($row['pdfFileRef']) === true) {
			return 'not-converted';
		}

		return 'filed';
	}//end stateOf()

	/**
	 * Scan the inboxes now, with the job's budget.
	 *
	 * @return JSONResponse {processed, filed, failed, duplicates}.
	 *
	 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#2-5
	 */
	#[AuthorizedAdminSetting(settings: FilinqAdmin::class)]
	public function scan(): JSONResponse {
		return $this->answer(
			action: fn (): array => $this->ingestion->scan(limit: $this->settings->filesPerTick(), source: EmailIngestionServiceInterface::SOURCE_MANUAL)
		);

	}//end scan()

	/**
	 * Convert a filed email that was not converted.
	 *
	 * @param string $uuid The record.
	 *
	 * @return JSONResponse The record, 404 or 409.
	 *
	 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#2-5
	 */
	#[AuthorizedAdminSetting(settings: FilinqAdmin::class)]
	public function retry(string $uuid): JSONResponse {
		return $this->answer(action: fn (): array => $this->ingestion->retryConversion(uuid: $uuid));

	}//end retry()

	/**
	 * The inbox mapping and the per-tick budget.
	 *
	 * @return JSONResponse {inboxes, filesPerTick}.
	 *
	 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#2-5
	 */
	#[AuthorizedAdminSetting(settings: FilinqAdmin::class)]
	public function settings(): JSONResponse {
		return $this->answer(action: fn (): array => $this->settings->toArray());

	}//end settings()

	/**
	 * Store the inbox mapping and the per-tick budget.
	 *
	 * @param array<int, mixed> $inboxes      Rows of {folderId, dossierRef}.
	 * @param int               $filesPerTick The budget.
	 *
	 * @return JSONResponse The stored settings, or 400.
	 *
	 * @spec openspec/changes/archive/2026-10-01-email-ingestion/tasks.md#2-5
	 */
	#[AuthorizedAdminSetting(settings: FilinqAdmin::class)]
	public function updateSettings(array $inboxes = [], int $filesPerTick = EmailIngestionSettingsInterface::DEFAULT_FILES_PER_TICK): JSONResponse {
		return $this->answer(action: fn (): array => $this->settings->update(inboxes: $inboxes, filesPerTick: $filesPerTick));

	}//end updateSettings()

	/**
	 * Run an action; a refusal keeps its status, anything else is a 500 with a generic body.
	 *
	 * @param callable $action The action.
	 *
	 * @return JSONResponse The answer.
	 */
	private function answer(callable $action): JSONResponse {
		try {
			return new JSONResponse(data: $action());
		} catch (InvalidArgumentException $e) {
			$status = $e->getCode();
			if (in_array($status, [400, 404, 409], true) === false) {
				$status = Http::STATUS_INTERNAL_SERVER_ERROR;
			}

			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: $status);
		} catch (Throwable $e) {
			$missing = $this->missingRecordAnswer(exception: $e);
			if ($missing !== null) {
				return $missing;
			}

			$this->logger->error('[EmailIngestionController] request failed', ['exception' => $e->getMessage()]);

			return new JSONResponse(data: ['error' => 'failed'], statusCode: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

	}//end answer()
}//end class
