<?php

/**
 * Trace tests for the print-status endpoint: the answer, the access check and the service call.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/print-functionality/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use Exception;
use InvalidArgumentException;
use OCA\Filinq\Controller\PrintJobAction;
use OCA\Filinq\Controller\PrintJobController;
use OCA\Filinq\Kernel\Contracts\PrintJobServiceInterface;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Every path through updateStatus(), compared with JSON recorded from the
 * implementation before it was split.
 */
#[CoversClass(PrintJobController::class)]
#[UsesClass(PrintJobAction::class)]
class PrintJobStatusTraceTest extends TestCase {

	/**
	 * What the doubles were asked, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * The scenarios: caller, admin or not, request parameters, and how the service answers.
	 *
	 * @return array<string, array{0: string|null, 1: bool, 2: array<string, mixed>, 3: array<string, mixed>}>
	 */
	public static function scenarios(): array {
		return [
			'nobody logged in' => [null, false, ['status' => 'printed'], []],
			'no such job' => ['anna', false, ['status' => 'printed'], ['job' => null]],
			'somebody else' => ['bob', false, ['status' => 'printed'], []],
			'somebody else naming the owner' => ['bob', false, ['status' => 'printed', 'userId' => 'anna', 'requestedBy' => 'anna'], []],
			'an admin' => ['root', true, ['status' => 'printed'], []],
			'the owner, details as a list' => ['anna', false, ['status' => 'printing', 'details' => ['tray' => 2, 'sheets' => [1, 2]]], []],
			'the owner, details as a number' => ['anna', false, ['status' => 'failed', 'details' => 42], []],
			'the owner, no status' => ['anna', false, [], []],
			'an unknown status' => ['anna', false, ['status' => 'lost'], ['record' => 'invalid']],
			'the service fails' => ['anna', false, ['status' => 'printed'], ['record' => 'fail']],
			'the lookup fails' => ['anna', false, ['status' => 'printed'], ['job' => 'fail']],
		];
	}//end scenarios()

	/**
	 * The trace matches the recorded one.
	 *
	 * @param string|null          $uid     The caller, or null for nobody.
	 * @param bool                 $isAdmin Whether the caller is an admin.
	 * @param array<string, mixed> $params  The request parameters.
	 * @param array<string, mixed> $world   How the service answers.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('scenarios')]
	public function testTrace(?string $uid, bool $isAdmin, array $params, array $world): void {
		$logger = new class extends AbstractLogger {
			/**
			 * @var array<int, array<int, mixed>>
			 */
			public array $lines = [];

			/**
			 * Record one line, without the exception object.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array<mixed>      $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$context['exception'] = isset($context['exception']) === true ? $context['exception']::class : null;
				$this->lines[] = [$level, (string)$message, $context];
			}
		};

		$response = $this->controller($uid, $isAdmin, $params, $world, $logger)->updateStatus('job-1');
		$trace = ['status' => $response->getStatus(), 'data' => $response->getData(), 'calls' => $this->calls, 'logs' => $logger->lines];

		$path = __DIR__ . '/golden/print-job-status-trace.json';
		$recorded = [];
		if (is_file($path) === true) {
			$recorded = json_decode((string)file_get_contents($path), true);
		}

		$name = (string)$this->dataName();
		if (getenv('GOLDEN_RECORD') === '1') {
			$recorded[$name] = $trace;
			file_put_contents($path, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		}

		$this->assertSame($recorded[$name] ?? null, $trace);
	}//end testTrace()

	/**
	 * The controller over recording doubles.
	 *
	 * @param string|null          $uid     The caller.
	 * @param bool                 $isAdmin Whether the caller is an admin.
	 * @param array<string, mixed> $params  The request parameters.
	 * @param array<string, mixed> $world   How the service answers.
	 * @param AbstractLogger       $logger  The logger.
	 *
	 * @return PrintJobController
	 */
	private function controller(?string $uid, bool $isAdmin, array $params, array $world, AbstractLogger $logger): PrintJobController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => $params[$key] ?? $default
		);

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(
			function (string $userId) use ($isAdmin): bool {
				$this->calls[] = ['isAdmin', $userId];
				return $isAdmin;
			}
		);

		$jobs = $this->createMock(PrintJobServiceInterface::class);
		$jobs->method('getJob')->willReturnCallback(
			function (string $jobId) use ($world): ?array {
				$this->calls[] = ['getJob', $jobId];
				if (($world['job'] ?? '') === 'fail') {
					throw new Exception('repository offline');
				}

				return array_key_exists('job', $world) === true ? $world['job'] : ['id' => $jobId, 'requestedBy' => 'anna', 'status' => 'ready'];
			}
		);
		$jobs->method('recordExternalStatus')->willReturnCallback(
			function (array $job, string $externalStatus, ?string $details) use ($world): array {
				$this->calls[] = ['recordExternalStatus', $job['id'], $externalStatus, $details];
				if (($world['record'] ?? '') === 'invalid') {
					throw new InvalidArgumentException('Unknown print status "' . $externalStatus . '".');
				}

				if (($world['record'] ?? '') === 'fail') {
					throw new Exception('write failed');
				}

				return ['status' => $externalStatus, 'statusDetails' => $details] + $job;
			}
		);

		return new PrintJobController('filinq', $request, $jobs, $session, $groups, $logger);
	}//end controller()
}//end class
