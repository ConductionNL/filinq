<?php

/**
 * Streams an MBOX file in units
 *
 * Splits on `From ` at line start from a saved byte offset and stops after a
 * bounded number of messages, so a large mailbox drains over many runs.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\MailArchive
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#2-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\MailArchive;

/**
 * Reads the messages of one MBOX file, a bounded unit at a time.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#2-1
 */
class MboxStreamReader {

	/**
	 * Stream an MBOX from a byte offset, splitting on `From ` at line start.
	 *
	 * Quoted `>From ` lines are unescaped by one level, which reads both
	 * mboxrd and mboxo correctly.
	 *
	 * @param string          $path The MBOX file.
	 * @param MailArchiveRead $read The archive's single folder, the limit, the cursor (`offset` and `ordinal`) and whether to return the bytes.
	 *
	 * @return array{messages: list<array<string, string>>, cursor: array<string, int>, done: bool} The unit.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#2-1
	 */
	public function next(string $path, MailArchiveRead $read): array {
		$handle = $this->openMbox(path: $path);
		[$position, $ordinal] = [(int) ($read->cursor()['offset'] ?? 0), (int) ($read->cursor()['ordinal'] ?? 0)];
		fseek($handle, $position);

		[$messages, $current] = [[], null];
		while (($line = fgets($handle)) !== false) {
			$position += strlen($line);
			if (str_starts_with($line, 'From ') === true) {
				if ($current !== null) {
					$messages[] = $this->mboxMessage(read: $read, ordinal: ++$ordinal, raw: $current);
					if (count($messages) >= $read->limit) {
						fclose($handle);
						return ['messages' => $messages, 'cursor' => ['offset' => ($position - strlen($line)), 'ordinal' => $ordinal], 'done' => false];
					}
				}

				$current = '';
				continue;
			}

			if ($current !== null) {
				$current .= (string) preg_replace('/^>(>*From )/', '$1', $line);
			}
		}//end while

		fclose($handle);

		return $this->mboxTail(read: $read, run: [$messages, $current, $position, $ordinal]);

	}//end next()

	/**
	 * The final unit of an MBOX run: the last message, when one is pending, and the closing cursor.
	 *
	 * @param MailArchiveRead $read The read.
	 * @param array           $run  The messages so far, the last unflushed message or null, the end position and the ordinal so far.
	 *
	 * @return array{messages: list<array<string, string>>, cursor: array<string, int>, done: bool} The unit.
	 */
	private function mboxTail(MailArchiveRead $read, array $run): array {
		[$messages, $raw, $position, $ordinal] = $run;
		if ($raw !== null) {
			$messages[] = $this->mboxMessage(read: $read, ordinal: ++$ordinal, raw: $raw);
		}

		return ['messages' => $messages, 'cursor' => ['offset' => $position, 'ordinal' => $ordinal], 'done' => true];

	}//end mboxTail()

	/**
	 * Open an MBOX file for reading.
	 *
	 * @param string $path The MBOX file.
	 *
	 * @return resource The open handle.
	 *
	 * @throws MailArchiveRefused When the file is missing or unreadable.
	 */
	private function openMbox(string $path) {
		$handle = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$handle = fopen($path, 'rb');
		}

		if ($handle === false) {
			throw new MailArchiveRefused(MailArchiveSplitter::UNREADABLE);
		}

		return $handle;

	}//end openMbox()

	/**
	 * One MBOX message, without the blank separator line before the next `From `.
	 *
	 * @param MailArchiveRead $read    The folder, and whether to return the bytes.
	 * @param int             $ordinal The message's position in the archive, from 1.
	 * @param string          $raw     The message lines.
	 *
	 * @return array<string, string> The message.
	 */
	private function mboxMessage(MailArchiveRead $read, int $ordinal, string $raw): array {
		// Drop the one blank separator line: a CRLF after a CRLF, else a LF after a LF.
		$raw = (string) preg_replace('/(?<=\r\n)\r\n\z|(?<=\n)\n\z/', '', $raw);

		$message = ['folder' => $read->rootName, 'name' => sprintf('%s-%06d.eml', $read->rootName, $ordinal)];
		if ($read->withContent() === true) {
			$message['raw'] = $raw;
		}

		return $message;

	}//end mboxMessage()
}//end class
