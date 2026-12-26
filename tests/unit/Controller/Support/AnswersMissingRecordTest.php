<?php

/**
 * Tests for the AnswersMissingRecord trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/api-contract/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\AnswersMissingRecord;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * A controller using the trait answers a not-found failure with 404 and leaves any other failure to itself.
 */
class AnswersMissingRecordTest extends TestCase {

	/**
	 * A not-found failure, also wrapped or as code 404, becomes the 404 answer.
	 *
	 * @return void
	 */
	public function testANotFoundFailureIsAnswered404(): void {
		$host = new AnswersMissingRecordHost();

		foreach ([new DoesNotExistException('gone'), new RuntimeException('read failed', 0, new DoesNotExistException('gone')), new RuntimeException('File not found: 0', 404)] as $failure) {
			$answer = $host->answerFor(exception: $failure);
			$this->assertInstanceOf(expected: JSONResponse::class, actual: $answer);
			$this->assertSame(expected: 404, actual: $answer->getStatus());
		}
	}//end testANotFoundFailureIsAnswered404()

	/**
	 * Any other failure gets no answer, so the controller answers it its own way.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureGetsNoAnswer(): void {
		$this->assertNull((new AnswersMissingRecordHost())->answerFor(exception: new RuntimeException('database down', 500)));
	}//end testAnyOtherFailureGetsNoAnswer()
}//end class

/**
 * A controller-shaped host for the trait.
 */
class AnswersMissingRecordHost {
	use AnswersMissingRecord;

	/**
	 * The trait's answer for a failure.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse|null
	 */
	public function answerFor(Throwable $exception): ?JSONResponse {
		return $this->missingRecordAnswer(exception: $exception);
	}
}//end class
