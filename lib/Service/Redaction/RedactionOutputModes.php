<?php

/**
 * Every mode filinq writes a redacted copy in.
 *
 * The verification of each mode is OpenRegister's (decision D2,
 * REQ-RRS-001); filinq keeps only the names of its output modes.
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

/**
 * The output modes.
 */
final class RedactionOutputModes {

	/**
	 * The mode written in the document's own format.
	 *
	 * @var string
	 */
	public const NATIVE = 'native';

	/**
	 * Converted to PDF beside the native intermediate.
	 *
	 * @var string
	 */
	public const PDF = 'pdf';

	/**
	 * Converted to PDF, with the native intermediate deleted.
	 *
	 * @var string
	 */
	public const PDF_ONLY = 'pdf-only';

	/**
	 * The archival profile.
	 *
	 * @var string
	 */
	public const PDF_A = 'pdf/a';

	/**
	 * The accessibility profile.
	 *
	 * @var string
	 */
	public const PDF_UA = 'pdf/ua';

	/**
	 * Every mode a redacted copy can leave the building in.
	 *
	 * @var string[]
	 */
	public const ALL = [
		self::NATIVE,
		self::PDF,
		self::PDF_ONLY,
		self::PDF_A,
		self::PDF_UA,
	];
}//end class
