<?php

/**
 * OCR Run Service
 *
 * Runs the local Tesseract engine on one file for a person (the route) or
 * for the anonymisation pipeline (the fallback), with the admin's settings,
 * and records what it found in an `ocrResult` row. It says why when it cannot
 * run, so no caller has to guess from an empty text.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Ocr
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Ocr;

use OCA\Filinq\Kernel\Contracts\OcrRunServiceInterface;
use OCA\Filinq\Service\OcrService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One OCR run on one file node.
 */
class OcrRunService implements OcrRunServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param OcrService $ocr The Tesseract engine and the admin's OCR settings.
	 * @param OcrResultRepository $results The ocrResult rows.
	 * @param ITimeFactory $time The clock.
	 * @param LoggerInterface $logger The logger.
	 * @param OcrTextLayerService|null $textLayer Writes the recognised text back into the file; none: no text layer.
	 */
	public function __construct(
		private readonly OcrService $ocr,
		private readonly OcrResultRepository $results,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
		private readonly ?OcrTextLayerService $textLayer = null,
	) {

	}//end __construct()

	/**
	 * Whether OCR can run on this instance at all.
	 *
	 * @return array{enabled: bool, tesseractAvailable: bool, available: bool} The capability.
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-3.1
	 */
	public function capability(): array {
		$enabled = $this->ocr->isOcrEnabled();
		$installed = $this->ocr->isTesseractAvailable();

		return [
			'enabled' => $enabled,
			'tesseractAvailable' => $installed,
			'available' => $enabled === true && $installed === true,
		];

	}//end capability()

	/**
	 * Whether a MIME type is one OCR is offered for: an image, or a PDF.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return bool True for an OCR candidate.
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.4
	 */
	public function isCandidate(string $mimeType): bool {
		// A PDF with no text is a candidate; needsOcr() without text answers that.
		return $this->ocr->needsOcr(mimeType: $mimeType);

	}//end isCandidate()

	/**
	 * Run OCR on a file and record the result.
	 *
	 * @param File $file The file, already resolved and access-checked by the caller.
	 * @param string $trigger `manual`, `fallback` or `flow`.
	 *
	 * @return array{processed: bool, reason: string|null, text: string, result: array<string, mixed>|null, textLayer?: string|null}
	 *         `text` is for the pipeline only; no caller may return it. `textLayer`, on a processed run, is
	 *         what became of the text layer: one of OcrTextLayerService's outcomes, or null without one.
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.1
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#task-1.1
	 */
	public function run(File $file, string $trigger): array {
		$reason = $this->refusal(mimeType: $file->getMimeType());
		if ($reason !== null) {
			return $this->skipped(reason: $reason);
		}

		$recognised = $this->recognise(file: $file);
		if ($recognised === null) {
			return $this->skipped(reason: self::SKIP_FAILED);
		}

		if ($recognised['text'] === '') {
			return $this->skipped(reason: self::SKIP_NO_TEXT);
		}

		return $this->record(file: $file, recognised: $recognised, trigger: $trigger);

	}//end run()

	/**
	 * Save a recognition and put its text back into the file.
	 *
	 * @param File                 $file       The file.
	 * @param array<string, mixed> $recognised The recognition (text, confidence, languages, dpi).
	 * @param string               $trigger    `manual`, `fallback` or `flow`.
	 *
	 * @return array<string, mixed> The processed answer of run().
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.1
	 */
	private function record(File $file, array $recognised, string $trigger): array {
		$recognised['triggeredBy'] = $trigger;
		$result = $this->results->saveForFile(result: $this->resultFields(file: $file, recognised: $recognised));

		// The recognised text goes back into the file, so the file itself is searchable (REQ-FHB-01).
		$textLayer = $this->textLayer?->apply(file: $file, languages: $recognised['languages'], dpi: $recognised['dpi']);

		return ['processed' => true, 'reason' => null, 'text' => $recognised['text'], 'result' => $result, 'textLayer' => $textLayer];

	}//end record()

	/**
	 * Recognise the text of one file, trimmed; a failing engine is logged and answers null.
	 *
	 * @param File $file The file.
	 *
	 * @return array<string, mixed>|null The recognition (text, confidence, languages, dpi), or null when it failed.
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.1
	 */
	private function recognise(File $file): ?array {
		try {
			$recognised = $this->ocr->processNode(file: $file);
		} catch (Throwable $e) {
			$this->logger->warning(
				'OCR failed',
				['fileId' => $file->getId(), 'exception' => $e->getMessage()]
			);
			return null;
		}

		$recognised['text'] = trim($recognised['text']);
		return $recognised;

	}//end recognise()

	/**
	 * The stored OCR result fields for one recognised file.
	 *
	 * @param File                 $file       The file.
	 * @param array<string, mixed> $recognised The recognition, with its trimmed text and triggeredBy.
	 *
	 * @return array<string, mixed> The result fields.
	 *
	 * @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-2.1
	 */
	private function resultFields(File $file, array $recognised): array {
		return [
			'fileId' => (int) $file->getId(),
			'confidence' => round(max(0.0, min(100.0, $recognised['confidence'])), 1),
			'languages' => $recognised['languages'],
			'dpi' => $recognised['dpi'],
			'textLength' => mb_strlen($recognised['text']),
			'ocrProcessedAt' => $this->time->getDateTime()->format(DATE_ATOM),
			'triggeredBy' => $recognised['triggeredBy'],
			'engineVersion' => $this->engineVersion(),
		];

	}//end resultFields()

	/**
	 * Why OCR cannot run on a file of this type now, or null when it can.
	 *
	 * @param string $mimeType The MIME type.
	 *
	 * @return string|null One of the SKIP_* reasons, or null.
	 */
	private function refusal(string $mimeType): ?string {
		if ($this->ocr->isOcrEnabled() === false) {
			return self::SKIP_DISABLED;
		}

		if ($this->ocr->isTesseractAvailable() === false) {
			return self::SKIP_NO_TESSERACT;
		}

		if ($this->isCandidate(mimeType: $mimeType) === false) {
			return self::SKIP_NOT_CANDIDATE;
		}

		return null;

	}//end refusal()

	/**
	 * A run that did not produce a result.
	 *
	 * @param string $reason Why.
	 *
	 * @return array{processed: false, reason: string, text: string, result: null} The outcome.
	 */
	private function skipped(string $reason): array {
		return ['processed' => false, 'reason' => $reason, 'text' => '', 'result' => null];

	}//end skipped()

	/**
	 * The Tesseract version, as the row records it.
	 *
	 * @return string The first line of `tesseract --version`, e.g. "tesseract 5.3.0", or
	 *                "tesseract" when it is unknown.
	 */
	private function engineVersion(): string {
		$version = trim((string) $this->ocr->getTesseractVersion());
		if ($version === '') {
			return 'tesseract';
		}

		return substr($version, 0, 64);

	}//end engineVersion()
}//end class
