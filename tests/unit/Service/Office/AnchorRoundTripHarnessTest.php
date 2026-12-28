<?php

/**
 * The anchor round-trip measurement has three outcomes, and this test proves two of them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Office
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/office-suite-portability/spec.md#requirement-anchor-stability-across-a-suite-round-trip-must-be-measured-not-assumed
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Office;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Runs AnchorRoundTripTest in a child PHPUnit: once with no suite configured (it must report
 * not run, never a pass) and once against a passthrough "suite" that hands the input back
 * unchanged (it must fail and name the round-trip as vacuous).
 */
#[CoversNothing]
class AnchorRoundTripHarnessTest extends TestCase {

	/**
	 * Temporary directory served by the passthrough suite.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * The passthrough suite's server process.
	 *
	 * @var resource|null
	 */
	private $server = null;

	/**
	 * Stop the passthrough suite and remove its files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if (is_resource(value: $this->server) === true) {
			proc_terminate(process: $this->server);
			proc_close(process: $this->server);
		}

		if ($this->dir !== '') {
			foreach ((array) glob(pattern: $this->dir . '/*') as $file) {
				unlink(filename: (string) $file);
			}

			rmdir(directory: $this->dir);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * With no suite reachable the measurement is reported as skipped (NOT MEASURED), not as a pass.
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-an-absent-suite-yields-not-run-never-a-pass
	 *
	 * @return void
	 */
	public function testAnAbsentSuiteIsReportedAsNotRun(): void {
		[$exit, $output] = $this->runMeasurement(env: ['FILINQ_OFFICE_CONVERT_URL' => '']);

		$this->assertStringContainsString(needle: 'NOT MEASURED', haystack: $output);
		$this->assertStringContainsString(needle: 'Skipped: 1', haystack: $output);
		$this->assertStringNotContainsString(needle: 'OK (1 test', haystack: $output, message: 'An absent suite must not read as a plain pass.');
		$this->assertSame(expected: 0, actual: $exit);

	}//end testAnAbsentSuiteIsReportedAsNotRun()

	/**
	 * A "suite" that returns the document byte-for-byte unchanged makes the measurement fail as vacuous.
	 *
	 * @spec openspec/specs/office-suite-portability/spec.md#scenario-a-vacuous-round-trip-is-rejected
	 *
	 * @return void
	 */
	public function testAPassthroughSuiteIsRejectedAsVacuous(): void {
		$port = $this->startPassthroughSuite();
		$base = 'http://127.0.0.1:' . $port;

		[$exit, $output] = $this->runMeasurement(
			env: [
				'FILINQ_OFFICE_CONVERT_URL' => $base . '/convert',
				'FILINQ_OFFICE_FIXTURE_DIR' => $this->dir,
				'FILINQ_OFFICE_FIXTURE_URL' => $base,
				'FILINQ_OFFICE_JWT_SECRET' => '',
			]
		);

		$this->assertNotSame(expected: 0, actual: $exit, message: $output);
		$this->assertStringContainsString(needle: 'FAILURES!', haystack: $output);
		$this->assertStringContainsString(needle: 'this measurement would be vacuous', haystack: $output);
		$this->assertStringNotContainsString(needle: 'content-hash anchors must resolve', haystack: $output, message: 'A vacuous run must not report on anchors.');

	}//end testAPassthroughSuiteIsRejectedAsVacuous()

	/**
	 * Run AnchorRoundTripTest in a child PHPUnit with the given environment.
	 *
	 * @param array<string, string> $env Environment overrides.
	 *
	 * @return array{0: int, 1: string} Exit code and combined output.
	 */
	private function runMeasurement(array $env): array {
		$root = dirname(__DIR__, 4);
		$command = [
			PHP_BINARY,
			$root . '/vendor/bin/phpunit',
			'-c',
			$root . '/phpunit-unit.xml',
			'--no-progress',
			'--display-skipped',
			'--filter',
			'testAnchorsSurviveASuiteReserialisation',
			$root . '/tests/unit/Service/Office/AnchorRoundTripTest.php',
		];

		$pipes = [];
		$process = proc_open(
			command: $command,
			descriptor_spec: [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
			pipes: $pipes,
			cwd: $root,
			env_vars: array_merge(getenv(), $env)
		);
		$this->assertIsResource(actual: $process);
		$output = (string) stream_get_contents(stream: $pipes[1]);
		fclose(stream: $pipes[1]);

		return [proc_close(process: $process), $output];
	}//end runMeasurement()

	/**
	 * Start a PHP built-in server that serves a temp directory and answers every
	 * conversion request with the input URL itself: a suite that changes nothing.
	 *
	 * @return int The port it listens on.
	 */
	private function startPassthroughSuite(): int {
		$this->dir = sys_get_temp_dir() . '/filinq-passthrough-' . bin2hex(random_bytes(length: 4));
		mkdir(directory: $this->dir);
		file_put_contents(
			filename: $this->dir . '/router.php',
			data: '<?php if ($_SERVER["REQUEST_METHOD"] === "POST") {'
				. ' $in = json_decode((string) file_get_contents("php://input"), true);'
				. ' header("Content-Type: application/json");'
				. ' echo json_encode(["fileUrl" => $in["url"], "endConvert" => true]); return true; }'
				. ' return false;'
		);

		$socket = stream_socket_server(address: 'tcp://127.0.0.1:0');
		$this->assertIsResource(actual: $socket);
		$port = (int) substr(string: (string) strrchr(haystack: (string) stream_socket_get_name(socket: $socket, remote: false), needle: ':'), offset: 1);
		fclose(stream: $socket);

		$pipes = [];
		$this->server = proc_open(
			command: [PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', $this->dir, $this->dir . '/router.php'],
			descriptor_spec: [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
			pipes: $pipes
		);

		for ($attempt = 0; $attempt < 50; $attempt++) {
			$probe = @fsockopen(hostname: '127.0.0.1', port: $port);
			if ($probe !== false) {
				fclose(stream: $probe);
				return $port;
			}

			usleep(microseconds: 100000);
		}

		$this->fail(message: 'the passthrough suite did not start');
	}//end startPassthroughSuite()
}//end class
