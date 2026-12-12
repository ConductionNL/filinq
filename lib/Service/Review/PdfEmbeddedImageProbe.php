<?php

/**
 * Tells whether a PDF carries embedded raster images.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCP\Files\File;
use Throwable;

/**
 * Looks for an image XObject in a PDF's bytes.
 *
 * An image XObject is always a stream, and a stream's dictionary is never
 * packed into an object stream, so `/Subtype /Image` stays readable in the
 * raw bytes even when the rest of the file is compressed. The file is read
 * in chunks, so a large PDF is never held in memory at once.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
 */
class PdfEmbeddedImageProbe {

	/**
	 * Bytes read per step.
	 */
	private const CHUNK = 1048576;

	/**
	 * Bytes kept from the previous step, so a marker split over two reads is still found.
	 */
	private const OVERLAP = 64;

	/**
	 * The marker of an image XObject's dictionary.
	 */
	private const IMAGE_MARKER = '#/Subtype\s*/Image(?![A-Za-z0-9])#';

	/**
	 * Whether the file is a PDF with at least one embedded image.
	 *
	 * A file that cannot be read answers false: the probe only adds a flag,
	 * it never takes one away.
	 *
	 * @param File $file The file.
	 *
	 * @return bool True when the PDF carries an image XObject.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
	 */
	public function carriesImages(File $file): bool {
		if ((string) $file->getMimeType() !== 'application/pdf') {
			return false;
		}

		try {
			$handle = $file->fopen('r');
		} catch (Throwable) {
			return false;
		}

		if (is_resource($handle) === false) {
			return false;
		}

		try {
			return self::streamCarriesImages(handle: $handle);
		} finally {
			fclose($handle);
		}

	}//end carriesImages()

	/**
	 * Whether an open stream holds an image XObject marker.
	 *
	 * @param resource $handle The open stream.
	 *
	 * @return bool True when the marker is found.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
	 */
	public static function streamCarriesImages($handle): bool {
		$tail = '';
		while (feof($handle) === false) {
			$chunk = fread($handle, self::CHUNK);
			if ($chunk === false || $chunk === '') {
				return false;
			}

			$window = $tail.$chunk;
			if (preg_match(self::IMAGE_MARKER, $window) === 1) {
				return true;
			}

			$tail = substr($window, -self::OVERLAP);
		}

		return false;

	}//end streamCarriesImages()
}//end class
