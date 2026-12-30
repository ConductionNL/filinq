<?php

/**
 * The soffice run happens inside the exclusive conversion lock.
 *
 * Scenario "Concurrent calls serialise" of pdf-conversion: soffice processes
 * share one user profile, so a conversion takes the exclusive
 * `soffice:headless:convert` lock before soffice starts and gives it back when
 * soffice is done, also when the run fails.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service\Conversion
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2
 * @link      https://github.com/ConductionNL/filinq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Conversion;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\Conversion\SofficeProcessRunner;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Orders the lock calls against the soffice run.
 */
class LibreOfficeSerialisedRunTest extends TestCase {

	/**
	 * What happened, in order: acquire, run, release.
	 *
	 * @var array<int, string>
	 */
	private array $events = [];

	/**
	 * A backend whose lock and runner record into $this->events.
	 *
	 * @param int $exit The exit code soffice gives.
	 *
	 * @return LibreOfficeHeadlessBackend
	 */
	private function backend(int $exit): LibreOfficeHeadlessBackend {
		$events    = &$this->events;
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = '') => match ($key) {
				'filinq.conversion.libreoffice_binary_path' => '/bin/sh',
				'filinq.conversion.backends.libreoffice_enabled' => 'true',
				default => $default,
			}
		);

		$lock = $this->createMock(ILockingProvider::class);
		$lock->method('acquireLock')->willReturnCallback(
			static function (string $key, int $type) use (&$events): void {
				$events[] = sprintf('acquire %s %s', $key, ($type === ILockingProvider::LOCK_EXCLUSIVE ? 'exclusive' : 'shared'));
			}
		);
		$lock->method('releaseLock')->willReturnCallback(
			static function (string $key, int $type) use (&$events): void {
				$events[] = sprintf('release %s %s', $key, ($type === ILockingProvider::LOCK_EXCLUSIVE ? 'exclusive' : 'shared'));
			}
		);

		$runner = new class ($events, $exit) extends SofficeProcessRunner {

			/**
			 * @param array<int, string> $events The shared event log.
			 * @param int                $exit   The exit code to give.
			 */
			public function __construct(private array &$events, private readonly int $exit) {
			}

			/**
			 * Record the run and emit a PDF when the exit code is 0.
			 *
			 * @param array<int, string> $argv        The argv.
			 * @param int                $timeout     The timeout.
			 * @param string             $tmpDir      The directory.
			 * @param string             $backendName The backend.
			 *
			 * @return int The exit code.
			 */
			public function run(array $argv, int $timeout, string $tmpDir, string $backendName): int {
				$this->events[] = 'soffice';
				if ($this->exit === 0) {
					$input  = (string) end($argv);
					$outdir = $argv[(int) array_search('--outdir', $argv, true) + 1];
					file_put_contents($outdir . '/' . pathinfo($input, PATHINFO_FILENAME) . '.pdf', '%PDF-1.7 emitted');
				}

				return $this->exit;
			}
		};

		return new LibreOfficeHeadlessBackend(
			appConfig: $appConfig,
			lockingProvider: $lock,
			logger: $this->createMock(LoggerInterface::class),
			processRunner: $runner,
		);
	}//end backend()

	/**
	 * A DOCX source that sits in a folder which accepts the PDF.
	 *
	 * @return File
	 */
	private function source(): File {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(false);
		$parent->method('newFile')->willReturn($this->createMock(File::class));
		$source = $this->createMock(File::class);
		$source->method('getName')->willReturn('brief.docx');
		$source->method('getContent')->willReturn('docx bytes');
		$source->method('getParent')->willReturn($parent);

		return $source;
	}//end source()

	/**
	 * soffice runs once, between taking and giving back the exclusive lock.
	 *
	 * @return void
	 */
	public function testSofficeRunsOnlyWhileTheExclusiveLockIsHeld(): void {
		$this->backend(exit: 0)->convert(source: $this->source());

		self::assertSame(
			[
				'acquire soffice:headless:convert exclusive',
				'soffice',
				'release soffice:headless:convert exclusive',
			],
			$this->events
		);
	}//end testSofficeRunsOnlyWhileTheExclusiveLockIsHeld()

	/**
	 * A failed soffice run still gives the lock back, so the next conversion can start.
	 *
	 * @return void
	 */
	public function testAFailedRunStillReleasesTheLock(): void {
		try {
			$this->backend(exit: 1)->convert(source: $this->source());
			self::fail('A failing soffice must fail the conversion.');
		} catch (ConversionFailedException $e) {
			self::assertNotEmpty($e->getAttempts());
		}

		self::assertSame('acquire soffice:headless:convert exclusive', $this->events[0]);
		self::assertSame('release soffice:headless:convert exclusive', end($this->events));
	}//end testAFailedRunStillReleasesTheLock()
}//end class
