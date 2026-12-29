<?php

/**
 * Whether OCR recovered text from a scan.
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
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCA\Filinq\Kernel\Contracts\OcrResultRepositoryInterface;
use OCA\Filinq\Service\OcrService;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers whether a scan has an OCR text layer, from a stored result or a fresh run.
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */
class ScanOcrText {

	/**
	 * Hold the OCR service, the stored results and the logger.
	 *
	 * @param OcrService                   $ocr        Tesseract OCR.
	 * @param OcrResultRepositoryInterface $ocrResults The last OCR result per file.
	 * @param LoggerInterface              $logger     Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OcrService $ocr,
		private readonly OcrResultRepositoryInterface $ocrResults,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Whether OCR recovered text from the scan, from a stored result or a fresh run.
	 *
	 * @param File $source The scan.
	 *
	 * @return bool True when there is an OCR text layer.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
	 */
	public function recovered(File $source): bool {
		if ($this->stored(source: $source) === true) {
			return true;
		}

		if ($this->ocr->isOcrEnabled() === false || $this->ocr->isTesseractAvailable() === false) {
			return false;
		}

		try {
			return trim($this->ocr->processNode(file: $source)['text']) !== '';
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ReviewRenditionService] OCR failed; the scan has no text layer',
				['fileId' => (int) $source->getId(), 'error' => $e->getMessage()]
			);
			return false;
		}

	}//end recovered()

	/**
	 * Whether a stored OCR result for the file recovered any text.
	 *
	 * @param File $source The file.
	 *
	 * @return bool True when it did.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
	 */
	public function stored(File $source): bool {
		try {
			$stored = $this->ocrResults->findForFile(fileId: (int) $source->getId());
		} catch (Throwable) {
			return false;
		}

		return $stored !== null && (int) ($stored['textLength'] ?? 0) > 0;

	}//end stored()
}//end class
