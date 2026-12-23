<?php

/**
 * Sanitization status
 *
 * What earlier sanitization runs on a file removed, and whether the file is
 * itself a sanitized derivative: the signal the publication hand-off reads.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Sanitization
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Sanitization;

use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\SanitizationStatusInterface;
use OCP\Files\IRootFolder;
use Throwable;

/**
 * Reads the sanitization records of one file.
 */
class SanitizationStatus implements SanitizationStatusInterface {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder                  $rootFolder The files, read through the user's folder.
	 * @param SanitizationRecordRepository $records    The run records.
	 * @param SealLookup|null              $seals      Whether the file carries an active waarmerk.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly SanitizationRecordRepository $records,
		private readonly ?SealLookup $seals=null,
	) {

	}//end __construct()

	/**
	 * The status of a file the user can read.
	 *
	 * @param int    $fileId The file.
	 * @param string $userId The user.
	 *
	 * @return array{fileId: int, sanitized: bool, sealed: bool, runs: list<array<string, mixed>>} Whether it is a
	 *     sanitized derivative, whether it carries an active waarmerk, and the runs on it.
	 *
	 * @throws InvalidArgumentException 404 when the user cannot read the file.
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-5
	 */
	public function forFile(int $fileId, string $userId): array {
		try {
			$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		} catch (Throwable) {
			$nodes = [];
		}

		if ($nodes === []) {
			throw new InvalidArgumentException(message: 'not_found', code: 404);
		}

		$runs = array_map(
			static fn (array $record): array => self::runView(record: $record),
			$this->records->forSourceFile(fileId: $fileId)
		);

		return [
			'fileId'    => $fileId,
			'sanitized' => $this->isSanitized(fileId: $fileId),
			// A sanitize on a sealed file warns that the copy needs a new seal (REQ-DDSAN-005).
			'sealed'    => $this->seals?->hasActiveSeal(fileId: $fileId) === true,
			'runs'      => $runs,
		];

	}//end forFile()

	/**
	 * One sanitization record as the API shows it.
	 *
	 * @param array<string, mixed> $record The stored record.
	 *
	 * @return array<string, mixed> The run view.
	 */
	private static function runView(array $record): array {
		return [
			'sanitizedFileId' => (int) ($record['sanitizedFileId'] ?? 0),
			'trigger'         => (string) ($record['trigger'] ?? ''),
			'engine'          => (string) ($record['engine'] ?? ''),
			'report'          => (array) ($record['report'] ?? []),
			'sanitizedAt'     => (string) ($record['sanitizedAt'] ?? ''),
			'sanitizedBy'     => (string) ($record['sanitizedBy'] ?? ''),
		];

	}//end runView()

	/**
	 * Whether the file is the derivative of a sanitization run.
	 *
	 * @param int $fileId The file.
	 *
	 * @return bool True when a record names it as the sanitized file.
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-5
	 */
	public function isSanitized(int $fileId): bool {
		foreach ($this->records->forSanitizedFile(fileId: $fileId) as $record) {
			if ((int) ($record['sanitizedFileId'] ?? 0) === $fileId) {
				return true;
			}
		}

		return false;

	}//end isSanitized()
}//end class
