<?php

/**
 * Upload Failure Answer
 *
 * Maps a failed upload to its JSON response: a blocking validation finding
 * answers 422 with every finding, any other failure keeps its 4xx/5xx code
 * (or 500) with a translated message.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller\Support;

use OCA\Filinq\Exception\ValidationBlockedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The response for an upload that failed.
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 */
class UploadFailureAnswer {
	/**
	 * Hold the translator and the logger.
	 *
	 * @param IL10N           $l10n   The translator.
	 * @param LoggerInterface $logger The logger for an unexpected failure.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer a failed upload.
	 *
	 * @param Throwable $exception Why the upload failed.
	 *
	 * @return JSONResponse 422 with the findings for a blocking validation finding; the exception's 4xx/5xx code, else 500.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function answer(Throwable $exception): JSONResponse {
		if ($exception instanceof ValidationBlockedException) {
			// A blocking validation finding: the file is not kept, every finding is answered.
			return new JSONResponse(
				[
					'error' => $this->l10n->t('The document failed a blocking validation check.'),
					'validationFindings' => $exception->getFindings(),
				],
				Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}

		return $this->failed(exception: $exception);
	}//end answer()

	/**
	 * Answer any other failure with its own 4xx/5xx code, else 500, and log it.
	 *
	 * @param Throwable $exception Why the upload failed.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function failed(Throwable $exception): JSONResponse {
		$statusCode = 500;
		if ($exception->getCode() >= 400 && $exception->getCode() < 600) {
			$statusCode = $exception->getCode();
		}

		$this->logger->error('Failed to upload file: '.$exception->getMessage(), ['exception' => $exception]);
		return new JSONResponse(['error' => $this->l10n->t('Failed to upload file: %s', [$exception->getMessage()])], $statusCode);
	}//end failed()
}//end class
