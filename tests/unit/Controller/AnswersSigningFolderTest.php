<?php

/**
 * Tests for the AnswersSigningFolder trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Filinq\Controller\AnswersSigningFolder;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The signing folder controller's answers: guarded work, input refusals, and the plain status answers.
 */
class AnswersSigningFolderTest extends TestCase {

	/**
	 * Guarded work answers its own response, or a logged 500 with the translated failure.
	 *
	 * @return void
	 */
	public function testGuardedWorkAnswersOrFailsWith500(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Failed to sign: disk full');
		$host = new AnswersSigningFolderHost(l10n: $this->l10n(), logger: $logger);

		$this->assertSame(expected: 200, actual: $host->guard(work: static fn (): JSONResponse => new JSONResponse(['ok' => true]))->getStatus());

		$failed = $host->guard(work: static fn (): JSONResponse => throw new RuntimeException(message: 'disk full'));
		$this->assertSame(expected: 500, actual: $failed->getStatus());
		$this->assertSame(expected: ['error' => 'Failed to sign'], actual: $failed->getData());
	}//end testGuardedWorkAnswersOrFailsWith500()

	/**
	 * Guarded input answers an invalid argument with 400 and its message, any other failure with 500.
	 *
	 * @return void
	 */
	public function testGuardedInputRefusesInvalidInputWith400(): void {
		$host = new AnswersSigningFolderHost(l10n: $this->l10n(), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$refused = $host->guardInput(work: static fn (): JSONResponse => throw new InvalidArgumentException(message: 'No folder given'));
		$this->assertSame(expected: 400, actual: $refused->getStatus());
		$this->assertSame(expected: ['error' => 'No folder given'], actual: $refused->getData());

		$this->assertSame(expected: 500, actual: $host->guardInput(work: static fn (): JSONResponse => throw new RuntimeException(message: 'x'))->getStatus());
	}//end testGuardedInputRefusesInvalidInputWith400()

	/**
	 * Without a user there is no delegation list (401); with one, delegated signing is unavailable (503).
	 *
	 * @return void
	 */
	public function testNoDelegationsAnswers401Or503(): void {
		$host = new AnswersSigningFolderHost(l10n: $this->l10n(), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 401, actual: $host->delegations(userId: '')->getStatus());
		$unavailable = $host->delegations(userId: 'anna');
		$this->assertSame(expected: 503, actual: $unavailable->getStatus());
		$this->assertSame(expected: ['error' => 'Delegated signing is not available'], actual: $unavailable->getData());
	}//end testNoDelegationsAnswers401Or503()

	/**
	 * Created is 201 with the data, not found is 404 with the message.
	 *
	 * @return void
	 */
	public function testCreatedAndNotFound(): void {
		$host = new AnswersSigningFolderHost(l10n: $this->l10n(), logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: [201, ['id' => 'f-1']], actual: [$host->made(data: ['id' => 'f-1'])->getStatus(), $host->made(data: ['id' => 'f-1'])->getData()]);
		$this->assertSame(expected: [404, ['error' => 'gone']], actual: [$host->missing(message: 'gone')->getStatus(), $host->missing(message: 'gone')->getData()]);
	}//end testCreatedAndNotFound()

	/**
	 * A translator that answers the text as given.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return $l10n;
	}//end l10n()
}//end class

/**
 * A controller-shaped host for the trait.
 */
class AnswersSigningFolderHost {
	use AnswersSigningFolder;

	/**
	 * Hold the translator and logger the trait reads.
	 *
	 * @param IL10N           $l10n   The translator.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(private IL10N $l10n, private LoggerInterface $logger) {
	}

	/**
	 * Guarded work.
	 *
	 * @param callable $work The work.
	 *
	 * @return JSONResponse
	 */
	public function guard(callable $work): JSONResponse {
		return $this->guarded(work: $work, failure: 'Failed to sign');
	}

	/**
	 * Guarded input.
	 *
	 * @param callable $work The work.
	 *
	 * @return JSONResponse
	 */
	public function guardInput(callable $work): JSONResponse {
		return $this->guardedInput(work: $work, failure: 'Failed to sign');
	}

	/**
	 * The no-delegations answer.
	 *
	 * @param string $userId The caller.
	 *
	 * @return JSONResponse
	 */
	public function delegations(string $userId): JSONResponse {
		return $this->noDelegations(userId: $userId);
	}

	/**
	 * The created answer.
	 *
	 * @param array<string, mixed> $data The created object.
	 *
	 * @return JSONResponse
	 */
	public function made(array $data): JSONResponse {
		return $this->created(data: $data);
	}

	/**
	 * The not-found answer.
	 *
	 * @param string $message The message.
	 *
	 * @return JSONResponse
	 */
	public function missing(string $message): JSONResponse {
		return $this->notFound(message: $message);
	}
}//end class
