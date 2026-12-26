<?php

/**
 * Runs the veraPDF command line with a wall-clock budget and keeps what it
 * printed.
 *
 * The array form of proc_open execs the binary directly, so no shell reads
 * the arguments. A run past the budget is killed and reported as timed out.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\VeraPdf
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\VeraPdf;

use OCA\Filinq\Exception\VeraPdfException;

/**
 * One veraPDF process.
 */
class VeraPdfProcess {

	/**
	 * The most output kept; a report for one document is far smaller.
	 */
	private const MAX_OUTPUT_BYTES = 16777216;

	/**
	 * Run a command and wait for it, at most $seconds.
	 *
	 * @param array<int, string> $argv    The binary and its arguments.
	 * @param int                $seconds The wall-clock budget.
	 *
	 * @return array{exitCode: int, stdout: string, stderr: string, timedOut: bool} What happened.
	 *
	 * @throws VeraPdfException When the binary cannot be started.
	 *
	 * @spec openspec/changes/archive/2026-09-29-verapdf-validation/tasks.md#task-2.1
	 */
	public function run(array $argv, int $seconds): array {
		[$proc, $pipes] = $this->start(argv: $argv);

		$outcome = $this->pump(proc: $proc, pipes: $pipes, deadline: (hrtime(true) + (max(1, $seconds) * 1000000000)));
		fclose($pipes[1]);
		fclose($pipes[2]);
		$closed = proc_close($proc);
		if ($outcome['exitCode'] === null) {
			$outcome['exitCode'] = $closed;
		}

		return $outcome;

	}//end run()

	/**
	 * Start the process with its input closed and its outputs non-blocking.
	 *
	 * @param array<int, string> $argv The command and its arguments.
	 *
	 * @return array{0: resource, 1: array<int, resource>} The process and its pipes.
	 *
	 * @throws VeraPdfException When the process cannot be started.
	 */
	private function start(array $argv): array {
		if ($this->isRunnable(binary: (string) ($argv[0] ?? '')) === false) {
			throw new VeraPdfException(reason: VeraPdfException::REASON_UNAVAILABLE, message: 'veraPDF could not be started: ' . $argv[0]);
		}

		$pipes = [];
		$proc  = proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
		if (is_resource($proc) === false) {
			throw new VeraPdfException(reason: VeraPdfException::REASON_UNAVAILABLE, message: 'veraPDF could not be started: ' . $argv[0]);
		}

		fclose($pipes[0]);
		stream_set_blocking($pipes[1], false);
		stream_set_blocking($pipes[2], false);

		return [$proc, $pipes];
	}//end start()

	/**
	 * Read both pipes until the process exits or the deadline passes.
	 *
	 * @param resource             $proc     The process.
	 * @param array<int, resource> $pipes    Its pipes.
	 * @param int                  $deadline When to give up, on the monotonic hrtime() clock in nanoseconds.
	 *
	 * @return array{exitCode: int|null, stdout: string, stderr: string, timedOut: bool} What happened.
	 */
	private function pump($proc, array $pipes, int $deadline): array {
		$out = ['exitCode' => null, 'stdout' => '', 'stderr' => '', 'timedOut' => false];
		while (true) {
			$remaining = (($deadline - hrtime(true)) / 1000000000);
			if ($remaining <= 0) {
				proc_terminate($proc, 9);
				$out['timedOut'] = true;
				return $out;
			}

			$out = $this->readReady(wait: ['pipes' => $pipes, 'remaining' => (float) $remaining], out: $out);
			$status = proc_get_status($proc);
			if ($status['running'] === false) {
				// The exit code is only reported by the first status call after exit.
				return $this->drain(pipes: $pipes, out: array_merge($out, ['exitCode' => (int) $status['exitcode']]));
			}
		}//end while

	}//end pump()

	/**
	 * Take what the pipes have ready within one select slice.
	 *
	 * @param array<string, mixed> $wait The process pipes (pipes) and the seconds left before the deadline (remaining).
	 * @param array<string, mixed> $out  What was read so far.
	 *
	 * @return array<string, mixed> The output with the new bytes appended.
	 */
	private function readReady(array $wait, array $out): array {
		$pipes = $wait['pipes'];
		$read = [$pipes[1], $pipes[2]];
		$write = null;
		$except = null;
		if ((int) stream_select($read, $write, $except, 0, (int) min(200000, ($wait['remaining'] * 1000000.0))) > 0) {
			$out['stdout'] .= $this->chunk(stream: $pipes[1], ready: $read, kept: strlen($out['stdout']));
			$out['stderr'] .= $this->chunk(stream: $pipes[2], ready: $read, kept: strlen($out['stderr']));
		}

		return $out;

	}//end readReady()

	/**
	 * Collect what is left in the pipes once the process has exited.
	 *
	 * @param array<int, resource> $pipes The process pipes.
	 * @param array<string, mixed> $out   What was read so far, with the exit code of the process (exitCode).
	 *
	 * @return array<string, mixed> The final output.
	 */
	private function drain(array $pipes, array $out): array {
		$out['stdout'] .= (string) stream_get_contents($pipes[1], (self::MAX_OUTPUT_BYTES - strlen($out['stdout'])));
		$out['stderr'] .= (string) stream_get_contents($pipes[2], 65536);

		return $out;

	}//end drain()

	/**
	 * Read what a ready stream has, up to the output cap.
	 *
	 * @param resource             $stream The stream.
	 * @param array<int, resource> $ready  The streams select marked ready.
	 * @param int                  $kept   How much was kept already.
	 *
	 * @return string The new bytes.
	 */
	private function chunk($stream, array $ready, int $kept): string {
		if (in_array($stream, $ready, true) === false || $kept >= self::MAX_OUTPUT_BYTES) {
			return '';
		}

		return (string) fread($stream, 65536);

	}//end chunk()

	/**
	 * Whether the binary exists and may run: a path, or a name on the PATH.
	 * Checked first so a missing binary is an answer, not a PHP warning.
	 *
	 * @param string $binary The binary.
	 *
	 * @return bool
	 */
	private function isRunnable(string $binary): bool {
		if ($binary === '') {
			return false;
		}

		if (str_contains($binary, '/') === true) {
			return self::isExecutableFile(path: $binary);
		}

		return self::onPath(binary: $binary);
	}//end isRunnable()

	/**
	 * Whether a path is a file the process may execute.
	 *
	 * @param string $path The path.
	 *
	 * @return bool
	 */
	private static function isExecutableFile(string $path): bool {
		return is_file($path) === true && is_executable($path) === true;
	}//end isExecutableFile()

	/**
	 * Whether a bare binary name is an executable file in one of the PATH directories.
	 *
	 * @param string $binary The binary name.
	 *
	 * @return bool
	 */
	private static function onPath(string $binary): bool {
		foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
			if ($dir !== '' && self::isExecutableFile(path: $dir . '/' . $binary) === true) {
				return true;
			}
		}

		return false;
	}//end onPath()
}//end class
