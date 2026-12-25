<?php

/**
 * Read failure log
 *
 * Writes the one warning both the download agreement and the review mark
 * repositories give when a read of their rows fails, so they log it alike.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec exclude Logging helper shared by two repositories.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Logs a failed read of the rows about one document.
 *
 * @spec exclude Logging helper shared by two repositories.
 */
final class ReadFailureLog {

	/**
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Log why the rows of a document were not read.
	 *
	 * @param string                    $message What happened, and what it means for the caller.
	 * @param array{document: string, error: Throwable} $failed  The document and the failure.
	 *
	 * @return void
	 */
	public function warn(string $message, array $failed): void {
		$this->logger->warning(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'document' => $failed['document'],
				'error' => $failed['error']->getMessage(),
			]
		);

	}//end warn()

}//end class
