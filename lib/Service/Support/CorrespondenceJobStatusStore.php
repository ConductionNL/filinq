<?php

/**
 * Correspondence job status store
 *
 * Keeps the status of a batch correspondence job in app config, so the
 * background job can report progress and the REST endpoint can read it.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use Exception;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes the status of one batch correspondence job.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
 */
final class CorrespondenceJobStatusStore {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the app config accessor
	 * @param LoggerInterface    $logger    Logger for error reporting
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Store the status of a batch job.
	 *
	 * @param string $jobId The job UUID
	 * @param array  $data  The status data to store
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-generation
	 */
	public function store(string $jobId, array $data): void {
		try {
			$config = $this->container->get(IAppConfig::class);
			$config->setValueString(
				'filinq',
				'correspondence_job_' . $jobId,
				json_encode($data)
			);
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to store job status: ' . $e->getMessage(),
				context: ['jobId' => $jobId]
			);
		}

	}//end store()

	/**
	 * Load the status of a batch job from app config.
	 *
	 * @param string $jobId The job UUID
	 *
	 * @return array|null The job status or null if not found
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-batch-correspondence-rest-endpoints
	 */
	public function load(string $jobId): ?array {
		try {
			$config = $this->container->get(IAppConfig::class);
			$value = $config->getValueString(
				'filinq',
				'correspondence_job_' . $jobId,
				''
			);

			if (empty($value) === true) {
				return null;
			}

			return json_decode($value, true);
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to load job status: ' . $e->getMessage(),
				context: ['jobId' => $jobId]
			);
			return null;
		}//end try

	}//end load()
}//end class
