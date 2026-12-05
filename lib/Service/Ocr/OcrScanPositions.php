<?php

/**
 * OCR Scan Positions
 *
 * The two position-aware OCR answers a redaction pipeline needs from filinq:
 * the words of a scan with their page and box, and an invisible text layer on
 * a redacted scan. OcrService exposes both under its contract; this class does
 * the work on a file the service has already resolved and access-checked.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Ocr
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Ocr;

use InvalidArgumentException;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Words with positions, and a text layer, for one file.
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 */
class OcrScanPositions {

	/**
	 * Constructor.
	 *
	 * @param OcrWordReader       $wordReader Reads each word with its page and box.
	 * @param OcrTextLayerService $textLayer  Writes an invisible text layer onto a PDF.
	 * @param LoggerInterface     $logger     The logger.
	 */
	public function __construct(
		private readonly OcrWordReader $wordReader,
		private readonly OcrTextLayerService $textLayer,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The words of a file with their page and relative box; none when they cannot be read.
	 *
	 * @param File   $file      The file OCR just read.
	 * @param string $languages The Tesseract language codes.
	 * @param int    $dpi       The resolution.
	 *
	 * @return list<array{text: string, page: int, box: array{x: float, y: float, w: float, h: float}}> The words.
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-1.2
	 */
	public function words(File $file, string $languages, int $dpi): array {
		$temp = sys_get_temp_dir() . '/filinq_ocrwords_' . bin2hex(random_bytes(6));
		try {
			file_put_contents($temp, $file->getContent());
			$isPdf = ($file->getMimeType() === 'application/pdf');
			return $this->wordReader->read(path: $temp, isPdf: $isPdf, languages: $languages, dpi: $dpi);
		} catch (Throwable $e) {
			$this->logger->warning('The OCR word positions could not be read', ['fileId' => $file->getId(), 'exception' => $e->getMessage()]);
			return [];
		} finally {
			if (file_exists($temp) === true) {
				unlink($temp);
			}
		}

	}//end words()

	/**
	 * Write an invisible text layer onto a PDF in place, or throw why it was not written.
	 *
	 * @param File   $file      The PDF, already access-checked by the caller.
	 * @param string $languages The Tesseract language codes.
	 * @param int    $dpi       The resolution.
	 *
	 * @return array{pages: int, pagesWithText: int} The page count and the pages that carry text now.
	 *
	 * @throws InvalidArgumentException When the file is not a PDF.
	 * @throws RuntimeException         When the layer was not written; the message names the reason.
	 *
	 * @spec openspec/changes/archive/2026-11-29-ocr-word-positions-and-text-layer/tasks.md#task-2.2
	 */
	public function textLayer(File $file, string $languages, int $dpi): array {
		if ($file->getMimeType() !== 'application/pdf') {
			throw new InvalidArgumentException(sprintf('A text layer is written onto a PDF, not onto %s.', $file->getMimeType()));
		}

		$written = $this->textLayer->write(file: $file, languages: $languages, dpi: $dpi);
		if ($written['status'] !== OcrTextLayerService::WRITTEN) {
			throw new RuntimeException(sprintf('The text layer of file %d was not written: %s.', $file->getId(), $written['status']));
		}

		return ['pages' => $written['pages'], 'pagesWithText' => $written['pagesWithText']];

	}//end textLayer()
}//end class
