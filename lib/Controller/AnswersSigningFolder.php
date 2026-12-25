<?php

/**
 * AnswersSigningFolder — the JSON answers of the signing folder endpoints.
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

use Exception;
use InvalidArgumentException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Builds the signing folder's status answers and runs an endpoint's work with
 * its failures mapped (used by SigningFolderController, whose `$l10n` and
 * `$logger` properties it reads).
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude response helper — carries no product behaviour of its own
 */
trait AnswersSigningFolder {
	use AnswersNotAuthenticated;

	/**
	 * Run an endpoint's work; a failure becomes a generic 500 with the detail in the log.
	 *
	 * @param callable():JSONResponse $work    The endpoint's work.
	 * @param string                  $failure The generic message for a failure.
	 *
	 * @return JSONResponse The work's answer or the failure's.
	 */
	private function guarded(callable $work, string $failure): JSONResponse {
		try {
			return $work();
		} catch (Exception $e) {
			return $this->errorResponse(message: $failure, exception: $e);
		}

	}//end guarded()

	/**
	 * Run an endpoint's work that reads the caller's input: an
	 * InvalidArgumentException is about that input, names no record and cannot
	 * probe for one, so it becomes a 400 with its message; any other failure a
	 * generic 500.
	 *
	 * @param callable():JSONResponse $work    The endpoint's work.
	 * @param string                  $failure The generic message for a failure.
	 *
	 * @return JSONResponse The work's answer or the failure's.
	 */
	private function guardedInput(callable $work, string $failure): JSONResponse {
		try {
			return $work();
		} catch (InvalidArgumentException $e) {
			return $this->badRequest(message: $e->getMessage());
		} catch (Exception $e) {
			return $this->errorResponse(message: $failure, exception: $e);
		}

	}//end guardedInput()

	/**
	 * A 400 response carrying the message under `error`.
	 *
	 * @param string $message The message.
	 *
	 * @return JSONResponse The 400 response.
	 */
	private function badRequest(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_BAD_REQUEST);

	}//end badRequest()

	/**
	 * A 404 response carrying the message under `error`.
	 *
	 * @param string $message The message.
	 *
	 * @return JSONResponse The 404 response.
	 */
	private function notFound(string $message): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_NOT_FOUND);

	}//end notFound()

	/**
	 * A 201 response carrying the stored record.
	 *
	 * @param array<array-key, mixed> $data The stored record.
	 *
	 * @return JSONResponse The 201 response.
	 */
	private function created(array $data): JSONResponse {
		return new JSONResponse(data: $data, statusCode: Http::STATUS_CREATED);

	}//end created()

	/**
	 * The answer without a session, or without the delegation store.
	 *
	 * @param string $userId The caller, '' without a session.
	 *
	 * @return JSONResponse 401 or 503.
	 */
	private function noDelegations(string $userId): JSONResponse {
		if ($userId === '') {
			return $this->notAuthenticated(message: $this->l10n->t('Not authenticated'));
		}

		return new JSONResponse(data: ['error' => $this->l10n->t('Delegated signing is not available')], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);

	}//end noDelegations()

	/**
	 * One generic error body, with the detail in the log.
	 *
	 * The signing endpoints deliberately never return an exception message:
	 * distinct text confirms whether a request id exists even when the status
	 * code does not (filinq#100). The folder keeps that contract.
	 *
	 * @param string $message The generic message.
	 * @param Exception $exception The exception, logged and not returned.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
	 */
	private function errorResponse(string $message, Exception $exception): JSONResponse {
		$this->logger->error($message . ': ' . $exception->getMessage(), ['exception' => $exception]);

		return new JSONResponse(
			['error' => $this->l10n->t($message)],
			Http::STATUS_INTERNAL_SERVER_ERROR
		);

	}//end errorResponse()
}//end trait
