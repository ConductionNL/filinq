<?php

/**
 * Missing record answer
 *
 * Turns a failure that only says "this id does not exist" into a 404, so an
 * unknown or made-up id never surfaces as a 500.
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

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\NotFoundException;
use Throwable;

/**
 * Recognises a not-found failure anywhere in an exception chain.
 *
 * OpenRegister answers an unknown object id with DoesNotExistException, the
 * file layer with NotFoundException; services often wrap either in a
 * RuntimeException. A service may also signal it with code 404.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/api-contract/spec.md
 */
final class MissingRecord {

	/**
	 * Whether the failure means the addressed record or file does not exist.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return bool True when a link in the chain is a not-found failure.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function isMissing(Throwable $exception): bool {
		$current = $exception;
		while ($current !== null) {
			if ($current instanceof DoesNotExistException || $current instanceof NotFoundException) {
				return true;
			}

			if ((int) $current->getCode() === Http::STATUS_NOT_FOUND) {
				return true;
			}

			$current = $current->getPrevious();
		}

		return false;

	}//end isMissing()

	/**
	 * The 404 answer for a not-found failure, or null for any other failure.
	 *
	 * @param Throwable $exception The failure.
	 * @param string $message The error the caller sees.
	 *
	 * @return JSONResponse|null 404, or null when the failure is something else.
	 *
	 * @spec openspec/specs/api-contract/spec.md
	 */
	public function answer(Throwable $exception, string $message = 'Not found'): ?JSONResponse {
		if ($this->isMissing(exception: $exception) === false) {
			return null;
		}

		return new JSONResponse(data: ['error' => $message], statusCode: Http::STATUS_NOT_FOUND);

	}//end answer()
}//end class
