<?php

/**
 * Validation Blocked Exception
 *
 * Raised when an uploaded document trips a validation check that its profile
 * sets to `blocking`. The file is removed again before this is thrown, so a
 * document that fails a blocking check never enters the pipeline.
 *
 * @category  Exception
 * @package   OCA\Filinq\Exception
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

namespace OCA\Filinq\Exception;

use RuntimeException;

/**
 * A blocking validation finding refused the upload; carries every finding.
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 */
class ValidationBlockedException extends RuntimeException {
	/**
	 * Carry the findings that refused the upload.
	 *
	 * @param string                           $message  The refusal message.
	 * @param array<int, array<string, mixed>> $findings Every finding of the run, blocking and other.
	 */
	public function __construct(
		string $message,
		private readonly array $findings,
	) {
		// CODE 422: the controllers map a 4xx code straight onto the HTTP status.
		parent::__construct(message: $message, code: 422);
	}//end __construct()

	/**
	 * The findings of the validation run that refused the upload.
	 *
	 * @return array<int, array<string, mixed>> The findings.
	 *
	 * @spec openspec/specs/document-validation-checks/spec.md
	 */
	public function getFindings(): array {
		return $this->findings;
	}//end getFindings()
}//end class
