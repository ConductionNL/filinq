<?php

/**
 * Soffice Refusals
 *
 * The failures the soffice backend answers with when it cannot convert.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Conversion
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/pdf-conversion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Conversion;

use OCA\Filinq\Exception\ConversionFailedException;
use OCP\Lock\LockedException;

/**
 * Builds the soffice backend's refusals, each with its attempt row.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/pdf-conversion/spec.md
 */
final class SofficeRefusals {

	/**
	 * Constructor.
	 *
	 * @param string $backend The backend name the attempt rows carry.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly string $backend,
	) {

	}//end __construct()

	/**
	 * The refusal for accessible PDF output when soffice is not available.
	 *
	 * @return ConversionFailedException The refusal, status 503.
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function taggedUnavailable(): ConversionFailedException {
		return new ConversionFailedException(
			message: 'Accessible PDF output needs LibreOffice, which is not available; no untagged PDF is made instead.',
			attempts: [
				['name' => $this->backend, 'available' => false, 'supports' => true, 'reason' => 'backend disabled or soffice binary not found'],
			],
			code: 503
		);

	}//end taggedUnavailable()

	/**
	 * The refusal for a document conversion soffice cannot do.
	 *
	 * @param bool $available Whether soffice is available.
	 * @param bool $supports Whether the requested output is one it can make.
	 *
	 * @return ConversionFailedException The refusal, status 503.
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function documentRefused(bool $available, bool $supports): ConversionFailedException {
		return new ConversionFailedException(
			message: LibreOfficeHeadlessBackend::UNAVAILABLE_REASON,
			attempts: [
				[
					'name' => $this->backend,
					'available' => $available,
					'supports' => $supports,
					'reason' => 'backend disabled, soffice binary not found or no such output',
				],
			],
			code: 503
		);

	}//end documentRefused()

	/**
	 * The failure for a soffice lock that is already taken.
	 *
	 * @param LockedException $cause The locking provider's exception.
	 *
	 * @return ConversionFailedException The failure, letting the cascade fall through.
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function lockContention(LockedException $cause): ConversionFailedException {
		return new ConversionFailedException(
			message: 'LibreOffice headless lock contention; cascade falling through.',
			attempts: [
				[
					'name' => $this->backend,
					'available' => true,
					'supports' => true,
					'reason' => 'could not acquire soffice:headless:convert lock: ' . $cause->getMessage(),
				],
			],
			previous: $cause
		);

	}//end lockContention()
}//end class
