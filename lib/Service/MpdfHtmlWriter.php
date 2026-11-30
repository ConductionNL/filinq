<?php

/**
 * Writes HTML into an mPDF document whatever its size.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/pdf-generation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Mpdf\Mpdf;
use Mpdf\MpdfException;

/**
 * Hands HTML to mPDF with a `pcre.backtrack_limit` that fits it.
 *
 * @spec openspec/specs/pdf-generation/spec.md
 */
final class MpdfHtmlWriter {

	/**
	 * Hand the HTML to mPDF, whatever its size.
	 *
	 * The mPDF engine refuses HTML longer than `pcre.backtrack_limit` (1,000,000 by
	 * default) because its regular expressions could silently stop matching
	 * past it. Forty separator sheets are already longer than that, so the
	 * limit is raised to fit this document for the duration of the call and
	 * put back afterwards.
	 *
	 * @param Mpdf   $mpdf The document being written.
	 * @param string $html The HTML.
	 *
	 * @return void
	 *
	 * @throws MpdfException When mPDF cannot write the HTML.
	 *
	 * @spec openspec/specs/pdf-generation/spec.md
	 */
	public static function write(Mpdf $mpdf, string $html): void {
		$previous = ini_get(option: 'pcre.backtrack_limit');
		$needed = self::backtrackLimitFor(htmlLength: strlen($html), current: (int)$previous);
		if ($needed !== null) {
			ini_set(option: 'pcre.backtrack_limit', value: (string)$needed);
		}

		try {
			$mpdf->WriteHTML(html: $html);
		} finally {
			if ($needed !== null && $previous !== false) {
				ini_set(option: 'pcre.backtrack_limit', value: $previous);
			}
		}

	}//end write()

	/**
	 * The backtrack limit an HTML of this length needs, or null when the
	 * current one is already enough.
	 *
	 * @param int $htmlLength The HTML's length in bytes.
	 * @param int $current    The current `pcre.backtrack_limit`.
	 *
	 * @return int|null Twice the length, or null to leave the limit as it is.
	 *
	 * @spec openspec/specs/pdf-generation/spec.md
	 */
	public static function backtrackLimitFor(int $htmlLength, int $current): ?int {
		if ($htmlLength < $current) {
			return null;
		}

		return ($htmlLength * 2);

	}//end backtrackLimitFor()

}//end class
