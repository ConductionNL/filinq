<?php

/**
 * Filinq's door to OpenRegister's image seam.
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
 * @spec openspec/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCP\Files\File;
use Throwable;

/**
 * Hands regions to `ImageRedactionService::redactImage()` in OpenRegister.
 *
 * OpenRegister does the pixel work and writes the `_anonymized` sibling;
 * filinq only builds the regions. When OpenRegister has no seam the gateway
 * says so, and when the seam refuses a region nothing is written.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/image-redaction/spec.md#requirement-a-page-a-page-range-or-a-whole-document-is-redacted-in-one-action-req-ddimr-009
 */
class ImageSeamGateway {

	/**
	 * OpenRegister's image seam.
	 */
	public const SEAM_CLASS = 'OCA\OpenRegister\Service\File\ImageRedactionService';

	/**
	 * OpenRegister's region value.
	 */
	public const REGION_CLASS = 'OCA\OpenRegister\Service\File\ImageRegion';

	/**
	 * What a scope region holds.
	 */
	public const ENTITY_TYPE = 'WITHHELD';

	/**
	 * The type whose pages a scope burns.
	 */
	public const PDF_TYPE = 'application/pdf';

	/**
	 * The source recorded on a scope region.
	 */
	public const SOURCE = 'filinq-scope';

	/**
	 * Constructor.
	 *
	 * @param OpenRegisterServiceLocator $locator Resolver for OpenRegister services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OpenRegisterServiceLocator $locator,
	) {

	}//end __construct()

	/**
	 * Whether OpenRegister offers the image seam.
	 *
	 * @return bool True when the seam and its region value exist and resolve.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function available(): bool {
		if (class_exists(self::SEAM_CLASS) === false || class_exists(self::REGION_CLASS) === false) {
			return false;
		}

		try {
			return is_object($this->locator->get(className: self::SEAM_CLASS)) === true;
		} catch (Throwable) {
			return false;
		}

	}//end available()

	/**
	 * Detect the regions of an image-bearing file through the seam.
	 *
	 * @param File $file The file.
	 *
	 * @return array{detected: bool, reason: string|null, regions: list<array<string, mixed>>,
	 *     detectors: array<string, mixed>, objectDetection: string, objectDetectionReason: string|null} The outcome.
	 *
	 * @throws ScopeDecisionRefusedException When the seam is absent.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.3
	 */
	public function detect(File $file): array {
		if ($this->available() === false) {
			throw new ScopeDecisionRefusedException(message: ScopeRedactionService::NO_SEAM);
		}

		$outcome = $this->locator->get(className: self::SEAM_CLASS)->detectImage(file: $file)->toArray();

		return [
			'detected' => ($outcome['detected'] ?? false) === true,
			'reason' => ($outcome['reason'] ?? null),
			'regions' => array_values(array_filter((array) ($outcome['regions'] ?? []), 'is_array')),
			'detectors' => (array) ($outcome['detectors'] ?? []),
			'objectDetection' => (string) ($outcome['objectDetection'] ?? 'not-run'),
			'objectDetectionReason' => ($outcome['objectDetectionReason'] ?? null),
		];

	}//end detect()

	/**
	 * Whether the seam hands a PDF's page images to its detectors, so a born-digital PDF is looked at.
	 *
	 * @return bool False without the seam or on an OpenRegister that does not (it lacks `detectsPdfPageImages()`).
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.1
	 */
	public function detectsEmbeddedPdfImages(): bool {
		if ($this->available() === false) {
			return false;
		}

		$seam = $this->locator->get(className: self::SEAM_CLASS);
		if (method_exists($seam, 'detectsPdfPageImages') === false) {
			return false;
		}

		try {
			return $seam->detectsPdfPageImages() === true;
		} catch (Throwable) {
			return false;
		}

	}//end detectsEmbeddedPdfImages()

	/**
	 * How many decided regions the seam holds for a file.
	 *
	 * @param File $file The file.
	 *
	 * @return int The regions not marked skip, 0 without the seam.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.3
	 */
	public function decidedRegionCount(File $file): int {
		if ($this->available() === false) {
			return 0;
		}

		return count($this->locator->get(className: self::SEAM_CLASS)->decidedRegions(file: $file));

	}//end decidedRegionCount()

	/**
	 * Whether OpenRegister's anonymise call burns a file's decided regions itself.
	 *
	 * An OpenRegister whose text path sends a DOCX, ODT or PDF through the
	 * seam (`burnsEmbeddedImages()`) burns every decided region into the
	 * output of the same call, or refuses the whole run. An older one has no
	 * such method, and its anonymise leaves the pixels as they were.
	 *
	 * @param File $file The source file.
	 *
	 * @return bool True when a successful anonymise of this file burned its decided regions.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-3.4
	 */
	public function burnsInsideAnonymise(File $file): bool {
		if ($this->available() === false) {
			return false;
		}

		$seam = $this->locator->get(className: self::SEAM_CLASS);
		if (method_exists($seam, 'burnsEmbeddedImages') === false) {
			return false;
		}

		try {
			return $seam->burnsEmbeddedImages(mimeType: (string) $file->getMimeType()) === true;
		} catch (Throwable) {
			return false;
		}

	}//end burnsInsideAnonymise()

	/**
	 * Burn the regions through the seam.
	 *
	 * For a standalone image the seam's regions carry no page, so page 1 of
	 * an image becomes the image itself.
	 *
	 * @param File                                                                    $file    The source document.
	 * @param list<array{page: int, box: array{x: float, y: float, w: float, h: float}}> $regions The regions.
	 * @param list<string>                                                            $bases   The grounds, recorded as the source.
	 *
	 * @return File The `_anonymized` sibling OpenRegister wrote.
	 *
	 * @throws ScopeDecisionRefusedException When the seam is absent or refuses; nothing is written.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function burn(File $file, array $regions, array $bases): File {
		if ($this->available() === false) {
			throw new ScopeDecisionRefusedException(message: ScopeRedactionService::NO_SEAM);
		}

		$seam = $this->locator->get(className: self::SEAM_CLASS);
		$values = $this->regionValues(file: $file, regions: $regions, bases: $bases);

		try {
			$output = $seam->redactImage(file: $file, regions: $values);
		} catch (Throwable $e) {
			throw new ScopeDecisionRefusedException(
				message: 'OpenRegister could not burn these pages, so nothing was written: ' . $e->getMessage(),
				previous: $e
			);
		}

		if (($output instanceof File) === false) {
			throw new ScopeDecisionRefusedException(message: 'OpenRegister wrote no redacted file, so nothing was written.');
		}

		return $output;

	}//end burn()

	/**
	 * Whether the seam can burn full-page regions into the bytes of a PDF.
	 *
	 * An OpenRegister with `burnEmbeddedImages()` blanks a page a full-page
	 * region covers, whatever the page holds (openregister#11441); an older
	 * one has no such method.
	 *
	 * @return bool True when PDF pages can be burned into an existing output.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function burnsPdfPages(): bool {
		if ($this->available() === false) {
			return false;
		}

		$seam = $this->locator->get(className: self::SEAM_CLASS);
		if (method_exists($seam, 'burnEmbeddedImages') === false || method_exists($seam, 'burnsEmbeddedImages') === false) {
			return false;
		}

		try {
			return $seam->burnsEmbeddedImages(mimeType: self::PDF_TYPE) === true;
		} catch (Throwable) {
			return false;
		}

	}//end burnsPdfPages()

	/**
	 * Burn full-page regions into a PDF's bytes through the seam.
	 *
	 * Nothing is written here: the caller writes the bytes back, so it decides
	 * what happens to its file when the seam refuses.
	 *
	 * @param File                                                                    $pdf     The PDF whose pages are burned.
	 * @param list<array{page: int, box: array{x: float, y: float, w: float, h: float}}> $regions The regions.
	 * @param list<string>                                                            $bases   The grounds, recorded as the source.
	 *
	 * @return string The burned PDF.
	 *
	 * @throws ScopeDecisionRefusedException When the seam cannot burn PDF pages or refuses a region.
	 *
	 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.2
	 */
	public function burnPdfBytes(File $pdf, array $regions, array $bases): string {
		if ($this->burnsPdfPages() === false) {
			throw new ScopeDecisionRefusedException(message: ScopeRedactionService::NO_SEAM);
		}

		$seam = $this->locator->get(className: self::SEAM_CLASS);
		try {
			return (string) $seam->burnEmbeddedImages(
				bytes: (string) $pdf->getContent(),
				mimeType: self::PDF_TYPE,
				regions: $this->regionValues(file: $pdf, regions: $regions, bases: $bases),
				fileName: $pdf->getName()
			);
		} catch (Throwable $e) {
			throw new ScopeDecisionRefusedException(
				message: 'OpenRegister could not burn these pages: ' . $e->getMessage(),
				previous: $e
			);
		}

	}//end burnPdfBytes()

	/**
	 * The seam's region values for the regions to burn.
	 *
	 * A standalone image has no pages, so its regions carry none.
	 *
	 * @param File                                                                    $file    The source document.
	 * @param list<array{page: int, box: array{x: float, y: float, w: float, h: float}}> $regions The regions.
	 * @param list<string>                                                            $bases   The grounds, recorded as the source.
	 *
	 * @return list<object> The region values.
	 */
	private function regionValues(File $file, array $regions, array $bases): array {
		$standalone = in_array((string) $file->getMimeType(), constant(self::SEAM_CLASS . '::STANDALONE_TYPES'), true);
		$regionClass = self::REGION_CLASS;
		$values = [];
		foreach ($regions as $region) {
			$page = $region['page'];
			if ($standalone === true) {
				$page = null;
			}

			$values[] = new $regionClass(
				page: $page,
				box: $region['box'],
				entityType: self::ENTITY_TYPE,
				confidence: 1.0,
				source: self::SOURCE . ':' . implode(',', $bases)
			);
		}

		return $values;

	}//end regionValues()
}//end class
