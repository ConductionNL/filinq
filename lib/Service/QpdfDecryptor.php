<?php

/**
 * Filinq QpdfDecryptor
 *
 * The qpdf command line, for one job: decrypt a password-protected PDF. The
 * password goes to qpdf on its standard input (`--password-file=-`), never as
 * a process argument, and is never logged or put in an exception message
 * (intake-pdf-password-removal D1, D3).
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

use RuntimeException;

/**
 * Runs qpdf to decrypt a PDF with a password read from standard input.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
 */
class QpdfDecryptor {

	/**
	 * Constructor.
	 *
	 * @param string $binary The qpdf executable.
	 */
	public function __construct(
		private readonly string $binary = 'qpdf',
	) {
	}//end __construct()

	/**
	 * Whether qpdf is installed and answers.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public function isAvailable(): bool {
		return $this->version() !== null;
	}//end isAvailable()

	/**
	 * The installed qpdf version line, or null when qpdf does not answer.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public function version(): ?string {
		$run = $this->run(arguments: ['--version'], input: '');
		if ($run === null || $run['code'] !== 0) {
			return null;
		}

		$line = trim((string)strtok($run['stdout'], "\n"));
		if ($line === '') {
			return null;
		}

		return $line;
	}//end version()

	/**
	 * Whether a PDF is encrypted: true or false, or null when qpdf cannot tell.
	 *
	 * @param string $pdf The PDF's bytes.
	 *
	 * @return bool|null
	 *
	 * @spec openspec/specs/pdf-password-removal/spec.md#requirement-a-clerk-unlocks-a-locked-pdf-into-a-copy-req-ppr-001
	 */
	public function isEncrypted(string $pdf): ?bool {
		$in = tempnam(sys_get_temp_dir(), 'filinq-check-');
		if ($in === false) {
			return null;
		}

		try {
			file_put_contents($in, $pdf);
			$run = $this->run(arguments: ['--is-encrypted', $in], input: '');
		} finally {
			unlink($in);
		}

		// Qpdf answers exit 0 for an encrypted file and 2 for one that is not.
		return match ($run['code'] ?? null) {
			0 => true,
			2 => false,
			default => null,
		};
	}//end isEncrypted()

	/**
	 * The decrypted bytes of a PDF, or null when the password is wrong.
	 *
	 * @param string $pdf      The locked PDF's bytes.
	 * @param string $password The password; it reaches qpdf only on its standard input.
	 *
	 * @return string|null The unlocked PDF, or null for a wrong password.
	 *
	 * @throws RuntimeException When qpdf cannot run or fails otherwise; the message never carries the password.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
	 */
	public function decrypt(string $pdf, string $password): ?string {
		$in  = tempnam(sys_get_temp_dir(), 'filinq-locked-');
		$out = tempnam(sys_get_temp_dir(), 'filinq-unlocked-');
		if ($in === false || $out === false) {
			$this->removeFiles(files: [$in, $out]);
			throw new RuntimeException('No temporary file for qpdf.');
		}

		try {
			file_put_contents($in, $pdf);
			$run = $this->run(arguments: ['--password-file=-', '--decrypt', $in, $out], input: $password);
			if ($run === null) {
				throw new RuntimeException('qpdf could not be started.');
			}

			if ($this->isWrongPassword(run: $run) === true) {
				return null;
			}

			if ($run['code'] !== 0 && $run['code'] !== 3) {
				throw new RuntimeException(sprintf('qpdf could not decrypt the PDF (exit %d).', $run['code']));
			}

			return (string)file_get_contents($out);
		} finally {
			$this->removeFiles(files: [$in, $out]);
		}
	}//end decrypt()

	/**
	 * Whether qpdf's outcome is the "invalid password" error.
	 *
	 * 0 is done, 3 is done with warnings; 2 is an error, and a wrong password
	 * is the error qpdf names "invalid password".
	 *
	 * @param array{code: int, stdout: string, stderr: string} $run The qpdf outcome.
	 *
	 * @return bool True for a wrong password.
	 */
	private function isWrongPassword(array $run): bool {
		return $run['code'] === 2 && stripos($run['stderr'], 'invalid password') !== false;
	}//end isWrongPassword()

	/**
	 * Delete the temporary files that exist.
	 *
	 * @param array<int, string|false> $files The temporary file paths.
	 *
	 * @return void
	 */
	private function removeFiles(array $files): void {
		foreach ($files as $temporary) {
			if (is_string($temporary) === true && is_file($temporary) === true) {
				unlink($temporary);
			}
		}
	}//end removeFiles()

	/**
	 * Run qpdf without a shell, writing the input to its standard input.
	 *
	 * @param array<int, string> $arguments The arguments after the binary.
	 * @param string             $input     What to write to its standard input.
	 *
	 * @return array{code: int, stdout: string, stderr: string}|null The outcome, or null when it could not start.
	 *
	 * @spec openspec/specs/pdf-password-removal/spec.md#requirement-the-password-is-used-once-and-never-kept-req-ppr-003
	 */
	protected function run(array $arguments, string $input): ?array {
		if ($this->isExecutable() === false) {
			return null;
		}

		$pipes   = [];
		$process = proc_open(
			array_merge([$this->binary], $arguments),
			[0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes
		);
		if (is_resource($process) === false) {
			return null;
		}

		fwrite($pipes[0], $input);
		fclose($pipes[0]);
		$stdout = (string)stream_get_contents($pipes[1]);
		$stderr = (string)stream_get_contents($pipes[2]);
		fclose($pipes[1]);
		fclose($pipes[2]);
		$code = proc_close($process);

		// A missing binary surfaces as exit 127 from proc_open's exec.
		if ($code === 127) {
			return null;
		}

		return ['code' => $code, 'stdout' => $stdout, 'stderr' => $stderr];
	}//end run()

	/**
	 * Whether the binary resolves to an executable file: a path as given, a bare
	 * name through PATH. Checked first, so a missing qpdf is answered as
	 * unavailable instead of a proc_open warning.
	 *
	 * @return bool True when it can be started.
	 */
	private function isExecutable(): bool {
		if (str_contains($this->binary, DIRECTORY_SEPARATOR) === true) {
			return is_file($this->binary) === true && is_executable($this->binary) === true;
		}

		foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
			$candidate = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $this->binary;
			if ($directory !== '' && is_file($candidate) === true && is_executable($candidate) === true) {
				return true;
			}
		}

		return false;
	}//end isExecutable()
}//end class
