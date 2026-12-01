<?php

/**
 * Thrown when the installed OpenRegister cannot verify a redacted copy.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use RuntimeException;

/**
 * filinq writes no redacted copy without the engine's verdict, and does not
 * fall back to a verifier of its own (decision D2).
 */
class EngineVerificationMissingException extends RuntimeException {

	/**
	 * Constructor.
	 *
	 * @param string $release The OpenRegister release filinq needs.
	 *
	 * @return void
	 */
	public function __construct(private readonly string $release) {
		parent::__construct(
			message: 'The installed OpenRegister does not verify redacted copies; filinq needs OpenRegister ' . $release . ' or later. No file was written.'
		);

	}//end __construct()

	/**
	 * The OpenRegister release filinq needs.
	 *
	 * @return string The release.
	 */
	public function getRelease(): string {
		return $this->release;

	}//end getRelease()
}//end class
