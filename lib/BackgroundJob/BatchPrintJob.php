<?php

/**
 * Batch Print Job
 *
 * Background job for rendering large print batches. Dispatched by
 * PrintJobService when a job holds more letters than it renders during the
 * request; the rendering itself is PrintJobService::renderJob(), the same
 * code a small job runs. It runs as the user who asked for the job, so the
 * letters' data is read with that user's access, as during the request.
 *
 * @category BackgroundJob
 * @package  OCA\Filinq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/print-preview/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\BackgroundJob;

use Exception;
use OCA\Filinq\Kernel\Contracts\PrintJobServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Renders the letters of one queued print job.
 *
 * @category BackgroundJob
 * @package  OCA\Filinq\BackgroundJob
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/print-preview/spec.md
 */
class BatchPrintJob extends QueuedJob {

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory    $time        Time factory
	 * @param PrintJobServiceInterface $printJobSvc The print job service
	 * @param IUserManager    $users       Finds the user who asked for the job
	 * @param IUserSession    $userSession The session the job renders in
	 * @param LoggerInterface $logger      Logger
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly PrintJobServiceInterface $printJobSvc,
		private readonly IUserManager $users,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);

	}//end __construct()

	/**
	 * Render the job's letters.
	 *
	 * @param mixed $argument {jobId, templateId, items, options}
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.2
	 */
	protected function run(mixed $argument): void {
		$jobId = (string) ($argument['jobId'] ?? '');
		$templateId = (string) ($argument['templateId'] ?? '');

		if ($jobId === '' || $templateId === '') {
			$this->logger->error(message: 'BatchPrintJob: missing required arguments', context: ['argument' => $argument]);
			return;
		}

		$this->renderAsRequester(jobId: $jobId, templateId: $templateId, argument: $argument);

	}//end run()

	/**
	 * Render the job's letters as the user who asked for them, then restore the session.
	 *
	 * @param string $jobId      The job uuid.
	 * @param string $templateId The template.
	 * @param mixed  $argument   {items, options}.
	 *
	 * @return void
	 *
	 * @spec exclude Helper of run(); the behaviour is specified there.
	 */
	private function renderAsRequester(string $jobId, string $templateId, mixed $argument): void {
		$previous = $this->userSession->getUser();
		try {
			$this->renderFor(jobId: $jobId, templateId: $templateId, argument: $argument);
		} catch (Exception $e) {
			$this->logger->error(message: 'BatchPrintJob failed: ' . $e->getMessage(), context: ['jobId' => $jobId, 'exception' => $e]);
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end renderAsRequester()

	/**
	 * Make the requester the active user and render, or log that they are unknown.
	 *
	 * @param string $jobId      The job uuid.
	 * @param string $templateId The template.
	 * @param mixed  $argument   {items, options}.
	 *
	 * @return void
	 *
	 * @throws Exception When rendering fails.
	 *
	 * @spec exclude Helper of run(); the behaviour is specified there.
	 */
	private function renderFor(string $jobId, string $templateId, mixed $argument): void {
		$requester = $this->requester(jobId: $jobId);
		if ($requester === null) {
			$this->logger->error(message: 'BatchPrintJob: the user who asked for the job is not known', context: ['jobId' => $jobId]);
			return;
		}

		$this->userSession->setVolatileActiveUser($requester);
		$this->render(jobId: $jobId, templateId: $templateId, argument: $argument);
	}//end renderFor()

	/**
	 * Render the job's letters in the current session and log how many rendered.
	 *
	 * @param string $jobId      The job uuid
	 * @param string $templateId The template
	 * @param mixed  $argument   {items, options}
	 *
	 * @return void
	 *
	 * @throws Exception When rendering fails.
	 */
	private function render(string $jobId, string $templateId, mixed $argument): void {
		$job = $this->printJobSvc->renderJob(
			jobId: $jobId,
			templateId: $templateId,
			items: (array) ($argument['items'] ?? []),
			options: (array) ($argument['options'] ?? [])
		);
		$this->logger->info(
			message: 'BatchPrintJob rendered ' . (int) ($job['rendered'] ?? 0) . ' of ' . (int) ($job['total'] ?? 0) . ' letters',
			context: ['jobId' => $jobId, 'status' => $job['status'] ?? '']
		);

	}//end render()

	/**
	 * The user who asked for a job.
	 *
	 * @param string $jobId The job uuid
	 *
	 * @return IUser|null The user, or null when the job or its user is not found.
	 *
	 * @throws Exception If the job cannot be read
	 *
	 * @spec openspec/changes/archive/2026-09-29-print-jobs-in-the-app/tasks.md#task-1.2
	 */
	private function requester(string $jobId): ?IUser {
		$uid = (string) ($this->printJobSvc->getJob(jobId: $jobId)['requestedBy'] ?? '');
		if ($uid === '') {
			return null;
		}

		return $this->users->get($uid);

	}//end requester()
}//end class
