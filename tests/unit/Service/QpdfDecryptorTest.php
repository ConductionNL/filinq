<?php

/**
 * Unit tests for QpdfDecryptor against the qpdf binary, with a PDF locked at test time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-intake-pdf-password-removal/tasks.md#1-service-and-route
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\QpdfDecryptor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(QpdfDecryptor::class)]
class QpdfDecryptorTest extends TestCase {

	/**
	 * Without the binary the tool is unavailable and decrypting throws, without the password.
	 *
	 * @return void
	 */
	public function testAMissingBinaryIsUnavailableAndRefuses(): void {
		$qpdf = new QpdfDecryptor('/nonexistent/qpdf-' . bin2hex(random_bytes(4)));

		$this->assertFalse($qpdf->isAvailable());
		$this->assertNull($qpdf->version());
		try {
			$qpdf->decrypt('%PDF-1.4', 'geheim-wachtwoord');
			$this->fail('decrypting without qpdf must throw');
		} catch (RuntimeException $e) {
			$this->assertStringNotContainsString('geheim-wachtwoord', $e->getMessage());
		}
	}//end testAMissingBinaryIsUnavailableAndRefuses()

	/**
	 * With qpdf installed: the right password unlocks, a wrong one answers null.
	 * On a host without qpdf this asserts the tool says it is absent instead.
	 *
	 * @return void
	 */
	public function testTheRightPasswordUnlocksAndAWrongOneDoesNot(): void {
		$qpdf = new QpdfDecryptor();
		$locked = $this->lockedPdf(password: 'juist-wachtwoord');
		if ($locked === null) {
			$this->assertFalse($qpdf->isAvailable(), 'no locked fixture could be made, so qpdf is absent');
			return;
		}

		$this->assertTrue($qpdf->isAvailable());
		$this->assertStringStartsWith('qpdf', strtolower((string)$qpdf->version()));
		$this->assertStringContainsString('/Encrypt', $locked);

		$unlocked = $qpdf->decrypt($locked, 'juist-wachtwoord');
		$this->assertIsString($unlocked);
		$this->assertStringStartsWith('%PDF', $unlocked);
		$this->assertStringNotContainsString('/Encrypt', $unlocked);

		$this->assertNull($qpdf->decrypt($locked, 'fout-wachtwoord'));
	}//end testTheRightPasswordUnlocksAndAWrongOneDoesNot()

	/**
	 * With qpdf installed: a locked PDF is encrypted, an unlocked one is not;
	 * a missing binary cannot tell.
	 *
	 * @return void
	 */
	public function testIsEncryptedTellsALockedPdfFromAPlainOne(): void {
		$missing = new QpdfDecryptor('/nonexistent/qpdf-' . bin2hex(random_bytes(4)));
		$this->assertNull($missing->isEncrypted('%PDF-1.4'));

		$qpdf = new QpdfDecryptor();
		$locked = $this->lockedPdf(password: 'juist-wachtwoord');
		if ($locked === null) {
			$this->assertFalse($qpdf->isAvailable(), 'no locked fixture could be made, so qpdf is absent');
			return;
		}

		$this->assertTrue($qpdf->isEncrypted($locked));
		$this->assertFalse($qpdf->isEncrypted((string)$qpdf->decrypt($locked, 'juist-wachtwoord')));
	}//end testIsEncryptedTellsALockedPdfFromAPlainOne()

	/**
	 * A PDF with a user password, made with qpdf at test time; null without qpdf.
	 *
	 * @param string $password The user password.
	 *
	 * @return string|null The locked PDF.
	 */
	private function lockedPdf(string $password): ?string {
		$dir = sys_get_temp_dir() . '/filinq-qpdf-test-' . bin2hex(random_bytes(4));
		@mkdir($dir);
		$plain = $dir . '/plain.pdf';
		$locked = $dir . '/locked.pdf';
		exec('qpdf --empty ' . escapeshellarg($plain) . ' 2>/dev/null', $out, $code);
		if ($code !== 0) {
			return null;
		}

		exec('qpdf --encrypt ' . escapeshellarg($password) . ' owner-pw 256 -- ' . escapeshellarg($plain) . ' ' . escapeshellarg($locked) . ' 2>/dev/null', $out, $code);
		$bytes = ($code === 0 ? (string)file_get_contents($locked) : null);
		@unlink($plain);
		@unlink($locked);
		@rmdir($dir);
		return $bytes;
	}//end lockedPdf()

	/**
	 * A fake qpdf: a shell script that answers by the password it reads on stdin.
	 *
	 * @param string $versionLine What `--version` prints.
	 *
	 * @return string The script's path.
	 */
	private function fakeQpdf(string $versionLine): string {
		$path = tempnam(sys_get_temp_dir(), 'filinq-fake-qpdf-');
		$this->assertIsString($path);
		file_put_contents(
			$path,
			"#!/bin/sh\n"
			. 'if [ "$1" = "--version" ]; then printf "%s" ' . escapeshellarg($versionLine) . "; exit 0; fi\n"
			. "pw=\$(cat)\n"
			. "case \"\$pw\" in\n"
			. "  good) cp \"\$3\" \"\$4\"; exit 0 ;;\n"
			. "  warn) printf 'warned' > \"\$4\"; exit 3 ;;\n"
			. "  bad) echo 'qpdf: invalid password' >&2; exit 2 ;;\n"
			. "  gone) exit 127 ;;\n"
			. "  *) echo 'damaged file' >&2; exit 2 ;;\n"
			. "esac\n"
		);
		chmod($path, 0700);
		$this->fakes[] = $path;

		return $path;
	}//end fakeQpdf()

	/**
	 * The fake binaries made by a test.
	 *
	 * @var array<int, string>
	 */
	private array $fakes = [];

	/**
	 * Remove the fake binaries.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->fakes as $fake) {
			@unlink($fake);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The first version line is answered; an empty one reads as not available.
	 *
	 * @return void
	 */
	public function testTheVersionLineIsTheFirstLine(): void {
		$this->assertSame('qpdf version 11.9.0', (new QpdfDecryptor($this->fakeQpdf("qpdf version 11.9.0\nCopyright")))->version());
		$this->assertTrue((new QpdfDecryptor($this->fakeQpdf('qpdf version 11.9.0')))->isAvailable());

		$silent = new QpdfDecryptor($this->fakeQpdf(''));
		$this->assertNull($silent->version());
		$this->assertFalse($silent->isAvailable());
	}//end testTheVersionLineIsTheFirstLine()

	/**
	 * Each qpdf exit code reads as decrypted, wrong password, missing binary or failure.
	 *
	 * @return void
	 */
	public function testEachExitCodeIsRead(): void {
		$qpdf = new QpdfDecryptor($this->fakeQpdf('qpdf version 11.9.0'));

		$this->assertSame('%PDF-1.7 bytes', $qpdf->decrypt('%PDF-1.7 bytes', 'good'));
		$this->assertSame('warned', $qpdf->decrypt('%PDF-1.7', 'warn'));
		$this->assertNull($qpdf->decrypt('%PDF-1.7', 'bad'));

		foreach (['gone' => 'qpdf could not be started.', 'other' => 'qpdf could not decrypt the PDF (exit 2).'] as $password => $message) {
			try {
				$qpdf->decrypt('%PDF-1.7', $password);
				$this->fail('A failing qpdf must throw.');
			} catch (RuntimeException $e) {
				$this->assertSame($message, $e->getMessage());
				$this->assertStringNotContainsString($password, $e->getMessage());
			}
		}
	}//end testEachExitCodeIsRead()
}//end class
