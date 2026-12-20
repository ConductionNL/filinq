<?php

/**
 * Signing error answer
 *
 * The error answer of the signing endpoints: the translated message only,
 * plus the step-up and field refusals the sign dialog acts on.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller\Support;

use Exception;
use OCA\Filinq\Exception\SigningFieldsRefusedException;
use OCA\Filinq\Exception\StepUpRequiredException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use Psr\Log\LoggerInterface;

/**
 * Logs the exception text and answers only the translated message, so the
 * answer cannot tell a missing request from one that is not the caller's.
 *
 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
 */
final class SigningErrorAnswer {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Records the failure.
	 * @param IL10N           $l10n   Translates the answer.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Build an error JSON response with logging.
	 *
	 * @param string    $message   The log message prefix and the answered message.
	 * @param Exception $exception The exception.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/changes/digital-signing-integration/tasks.md#6-1
	 */
	public function answer(string $message, Exception $exception): JSONResponse {
		// Wilco #6 fix (filinq#100, 2026-06-06): the response body carries ONLY
		// the generic translated message, never the exception text, so a
		// not-found and an access-denied exception can no longer act as an
		// existence-probing oracle. The status code is still honoured from the
		// exception (e.g. 400 for invalid input) so genuine client errors are
		// not masked as a generic 500. Operators get the full detail in the log.
		$response = (new TranslatedErrorAnswer(logger: $this->logger, l10n: $this->l10n))->answer(message: $message, exception: $exception);
		$body     = (array) $response->getData();

		// Identity rails (signer-identity-rails REQ-DDSIR-003): a refusal for
		// missing, stale or insufficient identity evidence tells the sign dialog
		// which assurance to step up to. It is thrown only after the ownership
		// check, so only the signer the record belongs to ever sees it.
		if ($exception instanceof StepUpRequiredException) {
			$body['stepUp'] = $exception->stepUp();
		}

		// Signer-filled fields (signing-field-validation REQ-SFV-003): the
		// dialog shows a message on each refused field. Thrown only after the
		// ownership check, and no message carries what was typed.
		if ($exception instanceof SigningFieldsRefusedException) {
			$body['fieldErrors'] = array_map(fn (string $message): string => $this->l10n->t($message), $exception->fieldErrors());
		}

		$response->setData($body);
		return $response;

	}//end answer()
}//end class
