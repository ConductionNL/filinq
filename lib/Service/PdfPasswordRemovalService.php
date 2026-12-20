<?php

/**
 * Filinq PdfPasswordRemovalService
 *
 * Unlocks one password-protected PDF into a copy beside it, `<name> (unlocked).pdf`,
 * and checks the copy at once (intake-pdf-password-removal D1–D4, D6). The
 * original stays as it arrived. The password lives for this one call: it goes
 * to qpdf on standard input and into no log, exception, audit entry or object.
 * A final document is refused, and a server without qpdf says so.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\PdfPasswordRemovalServiceInterface;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Remove the password of a PDF into a checked copy.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
 */
class PdfPasswordRemovalService implements PdfPasswordRemovalServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param FinalDocumentService      $finalDocuments Tells whether a document is final, failing closed.
	 * @param DocumentValidationService $validation     Checks the copy.
	 * @param LoggerInterface           $logger         Records a failure, never the password.
	 * @param QpdfDecryptor             $qpdf           The decryption tool.
	 */
	public function __construct(
		private readonly FinalDocumentService $finalDocuments,
		private readonly DocumentValidationService $validation,
		private readonly LoggerInterface $logger,
		private readonly QpdfDecryptor $qpdf = new QpdfDecryptor(),
	) {
	}//end __construct()

	/**
	 * Whether qpdf is installed, for the admin settings page.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public function isAvailable(): bool {
		return $this->qpdf->isAvailable();
	}//end isAvailable()

	/**
	 * Unlock a PDF the caller may read into a copy beside it, and check the copy.
	 *
	 * @param File   $file     The locked PDF, already proven readable by the caller.
	 * @param string $password The password the clerk typed.
	 *
	 * @return array<string, mixed> `outcome` (one of the constants), with `message` on a refusal, or the
	 *                              copy's `fileId`, `name`, `validationStatus` and `validationFindings`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public function unlock(File $file, string $password): array {
		$refusal = $this->finalDocuments->refusalFor(fileId: (int)$file->getId(), action: 'remove the password of this document');
		if ($refusal !== null) {
			return ['outcome' => self::FINAL, 'message' => $refusal];
		}

		try {
			$bytes   = (string)$file->getContent();
			$refusal = $this->refusalBeforeDecrypting(bytes: $bytes);
			if ($refusal !== null) {
				return $refusal;
			}

			$unlocked = $this->qpdf->decrypt(pdf: $bytes, password: $password);
			if ($unlocked === null) {
				return ['outcome' => self::WRONG_PASSWORD];
			}

			$copy = $this->writeCopy(original: $file, bytes: $unlocked);
		} catch (Throwable $e) {
			return $this->failed(file: $file, error: $e);
		}

		return ['outcome' => self::UNLOCKED, 'fileId' => (int)$copy->getId(), 'name' => $copy->getName()]
			+ $this->validation->validate(file: $copy);
	}//end unlock()

	/**
	 * Why the bytes are not decrypted at all, or null when they are a password-protected PDF qpdf can open.
	 *
	 * @param string $bytes The file's bytes.
	 *
	 * @return array<string, mixed>|null The outcome, or null to decrypt.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	private function refusalBeforeDecrypting(string $bytes): ?array {
		// A file that is not a PDF is refused first: that answer is true whether or not qpdf is installed.
		if (str_starts_with($bytes, '%PDF') === false) {
			return ['outcome' => self::FAILED, 'message' => 'This file is not a PDF.'];
		}

		if ($this->qpdf->isAvailable() === false) {
			return ['outcome' => self::NO_TOOL];
		}

		// A PDF without a password gets no '(unlocked)' copy; when qpdf cannot tell, try as before.
		if ($this->qpdf->isEncrypted(pdf: $bytes) === false) {
			return ['outcome' => self::NOT_ENCRYPTED];
		}

		return null;

	}//end refusalBeforeDecrypting()

	/**
	 * Log a failed removal and answer it, never naming the password.
	 *
	 * @param File      $file  The file.
	 * @param Throwable $error What failed.
	 *
	 * @return array<string, mixed> The failed outcome.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	private function failed(File $file, Throwable $error): array {
		// The exception never carries the password (QpdfDecryptor); the
		// context names the file and the class only.
		$this->logger->warning(
			'Filinq: a PDF password could not be removed',
			['fileId' => $file->getId(), 'exception' => $error::class]
		);
		return ['outcome' => self::FAILED, 'message' => 'The password could not be removed from this PDF.'];

	}//end failed()

	/**
	 * The name of the copy: `<name> (unlocked).pdf`.
	 *
	 * @param string $name The original's file name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public static function copyName(string $name): string {
		$base = (string)preg_replace('/\.pdf$/i', '', $name);
		if ($base === '') {
			$base = 'document';
		}

		return $base . ' (unlocked).pdf';
	}//end copyName()

	/**
	 * Write the unlocked bytes beside the original, never over it.
	 *
	 * @param File   $original The locked original.
	 * @param string $bytes    The unlocked PDF.
	 *
	 * @return File The copy.
	 */
	private function writeCopy(File $original, string $bytes): File {
		// The parent of a file is its folder.
		$folder = $original->getParent();
		$name   = $folder->getNonExistingName(self::copyName(name: $original->getName()));

		return $folder->newFile($name, $bytes);
	}//end writeCopy()
}//end class
