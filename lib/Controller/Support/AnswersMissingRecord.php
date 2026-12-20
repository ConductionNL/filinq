<?php

/**
 * Missing record answer for controllers
 *
 * Gives a controller the 404 answer for a not-found failure, so an unknown or
 * made-up id never surfaces as a 500.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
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

namespace OCA\Filinq\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Lets a controller turn a not-found failure into its 404 answer.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/api-contract/spec.md
 */
trait AnswersMissingRecord {

	/**
	 * The 404 answer for a not-found failure, or null for any other failure.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse|null 404, or null when the failure is something else.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	private function missingRecordAnswer(Throwable $exception): ?JSONResponse {
		return (new MissingRecord())->answer(exception: $exception);

	}//end missingRecordAnswer()
}//end trait
