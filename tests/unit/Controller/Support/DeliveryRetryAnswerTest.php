<?php

/**
 * Unit tests for DeliveryRetryAnswer: the status a delivery retry answers with.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\DeliveryRetryAnswer;
use OCA\Filinq\Kernel\Contracts\CaseSystemDeliveryServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

/**
 * The retry answer per outcome.
 */
#[CoversClass(DeliveryRetryAnswer::class)]
class DeliveryRetryAnswerTest extends TestCase {

	/**
	 * The service double whose retry() answers $result or throws it.
	 *
	 * @param array<string, mixed>|Throwable $result The outcome.
	 *
	 * @return CaseSystemDeliveryServiceInterface
	 */
	private function deliveries(array|Throwable $result): CaseSystemDeliveryServiceInterface {
		$deliveries = $this->createMock(CaseSystemDeliveryServiceInterface::class);
		if ($result instanceof Throwable) {
			$deliveries->method('retry')->willThrowException($result);
		} else {
			$deliveries->method('retry')->willReturn($result);
		}

		return $deliveries;
	}//end deliveries()

	/**
	 * A retry that runs answers its delivery.
	 *
	 * @return void
	 */
	public function testARetryAnswersTheDelivery(): void {
		$response = (new DeliveryRetryAnswer())->answer(deliveries: $this->deliveries(['id' => 'd1', 'status' => 'queued']), id: 'd1');

		self::assertSame(200, $response->getStatus());
		self::assertSame(['id' => 'd1', 'status' => 'queued'], $response->getData());
	}//end testARetryAnswersTheDelivery()

	/**
	 * A 404 or 409 from the service keeps its code; any other code is a 500.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsNotFoundOrConflictCode(): void {
		$answer = new DeliveryRetryAnswer();

		self::assertSame(404, $answer->answer(deliveries: $this->deliveries(new RuntimeException('gone', 404)), id: 'd1')->getStatus());
		self::assertSame(409, $answer->answer(deliveries: $this->deliveries(new RuntimeException('busy', 409)), id: 'd1')->getStatus());
		$failed = $answer->answer(deliveries: $this->deliveries(new RuntimeException('broken', 0)), id: 'd1');
		self::assertSame(500, $failed->getStatus());
		self::assertSame(['error' => 'broken'], $failed->getData());
	}//end testARefusalKeepsItsNotFoundOrConflictCode()

	/**
	 * A delivery that does not exist is a 404.
	 *
	 * @return void
	 */
	public function testAMissingDeliveryIs404(): void {
		$response = (new DeliveryRetryAnswer())->answer(deliveries: $this->deliveries(new DoesNotExistException('no')), id: 'd1');

		self::assertSame(404, $response->getStatus());
		self::assertSame(['error' => 'Delivery not found'], $response->getData());
	}//end testAMissingDeliveryIs404()
}//end class
