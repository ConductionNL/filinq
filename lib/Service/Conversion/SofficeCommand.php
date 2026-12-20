<?php

/**
 * Soffice Command
 *
 * How soffice is started for one export: the binary, the timeout and the input filter.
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

/**
 * The soffice binary, the timeout in seconds and the extra arguments that
 * choose how soffice opens the source.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/pdf-conversion/spec.md
 */
final class SofficeCommand {

	/**
	 * Constructor.
	 *
	 * @param string             $binary      Path to the soffice binary.
	 * @param int                $timeout     Timeout in seconds.
	 * @param array<int, string> $inputFilter Extra arguments that choose how soffice opens the source.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function __construct(
		public readonly string $binary,
		public readonly int $timeout,
		public readonly array $inputFilter = [],
	) {

	}//end __construct()

	/**
	 * The argument vector that converts one source file into the output asked for.
	 *
	 * The array form of proc_open avoids the `/bin/sh -c` layer entirely.
	 * `--norestore` and `--nofirststartwizard` keep soffice from bringing up
	 * its on-disk profile UI under headless; the input filter, when there is
	 * one, chooses how soffice opens the source. The output lands beside the source.
	 *
	 * @param SofficeExport $export  The source and the output asked for.
	 * @param string        $srcPath Path of the source file.
	 *
	 * @return array<int, string> The argv.
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function argv(SofficeExport $export, string $srcPath): array {
		return [
			$this->binary,
			'--headless',
			'--norestore',
			'--nofirststartwizard',
			...$this->inputFilter,
			'--convert-to',
			$export->convertTo,
			'--outdir',
			dirname($srcPath),
			$srcPath,
		];
	}//end argv()

	/**
	 * The failure to throw when soffice exits non-zero.
	 *
	 * @param string $backend  The backend name.
	 * @param int    $exitCode The soffice exit code.
	 *
	 * @return ConversionFailedException The failure.
	 *
	 * @spec openspec/specs/pdf-conversion/spec.md
	 */
	public function failure(string $backend, int $exitCode): ConversionFailedException {
		return new ConversionFailedException(
			message: sprintf('soffice exited with code %d.', $exitCode),
			attempts: [
				[
					'name' => $backend,
					'available' => true,
					'supports' => true,
					'reason' => sprintf('soffice non-zero exit: %d', $exitCode),
				],
			]
		);
	}//end failure()
}//end class
