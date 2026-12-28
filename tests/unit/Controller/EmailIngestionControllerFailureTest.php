<?php

/**
 * Unit tests for EmailIngestionController: how failures are answered
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Filinq\Controller\EmailIngestionController;
use OCA\Filinq\Controller\Support\MissingRecord;
use OCA\Filinq\Kernel\Contracts\EmailDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionServiceInterface;
use OCA\Filinq\Kernel\Contracts\EmailIngestionSettingsInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A refusal keeps a known status, a missing record is 404, anything else is a generic 500.
 */
#[CoversClass(EmailIngestionController::class)]
#[UsesClass(MissingRecord::class)]
class EmailIngestionControllerFailureTest extends TestCase {

	/**
	 * The settings double.
	 *
	 * @var EmailIngestionSettingsInterface&MockObject
	 */
	private EmailIngestionSettingsInterface&MockObject $settings;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The controller over a settings double.
	 *
	 * @return EmailIngestionController
	 */
	private function controller(): EmailIngestionController {
		return new EmailIngestionController(
			appName: 'filinq',
			request: $this->createMock(IRequest::class),
			ingestion: $this->createMock(EmailIngestionServiceInterface::class),
			repository: $this->createMock(EmailDocumentRepositoryInterface::class),
			settings: $this->settings,
			logger: $this->logger,
		);
	}//end controller()

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings = $this->createMock(EmailIngestionSettingsInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A refusal with an unknown status code becomes a 500 that keeps its message.
	 *
	 * @return void
	 */
	public function testARefusalWithAnUnknownCodeIsA500(): void {
		$this->settings->method('toArray')->willThrowException(new InvalidArgumentException('mapping unreadable', 418));

		$response = $this->controller()->settings();

		$this->assertSame([500, ['error' => 'mapping unreadable']], [$response->getStatus(), $response->getData()]);
	}//end testARefusalWithAnUnknownCodeIsA500()

	/**
	 * A record that does not exist answers 404 without logging an error.
	 *
	 * @return void
	 */
	public function testAMissingRecordIsA404(): void {
		$this->settings->method('toArray')->willThrowException(new DoesNotExistException('gone'));
		$this->logger->expects($this->never())->method('error');

		$response = $this->controller()->settings();

		$this->assertSame([404, ['error' => 'Not found']], [$response->getStatus(), $response->getData()]);
	}//end testAMissingRecordIsA404()

	/**
	 * Any other failure is logged and answered with a generic 500.
	 *
	 * @return void
	 */
	public function testAnyOtherFailureIsAGeneric500(): void {
		$this->settings->method('toArray')->willThrowException(new RuntimeException('database down'));
		$this->logger->expects($this->once())->method('error')->with('[EmailIngestionController] request failed', ['exception' => 'database down']);

		$response = $this->controller()->settings();

		$this->assertSame([500, ['error' => 'failed']], [$response->getStatus(), $response->getData()]);
	}//end testAnyOtherFailureIsAGeneric500()
}//end class
