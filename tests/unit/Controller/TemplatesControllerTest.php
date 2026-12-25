<?php

/**
 * Unit tests for TemplatesController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\TemplateRequestHandler;
use OCA\Filinq\Controller\TemplatesController;
use OCA\Filinq\Service\TemplatePreviewService;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateVersionService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for TemplatesController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class TemplatesControllerTest extends TestCase {

	/**
	 * @var TemplatesController
	 */
	private TemplatesController $controller;

	/**
	 * @var IRequest|MockObject
	 */
	private IRequest|MockObject $mockRequest;

	/**
	 * @var TemplateService|MockObject
	 */
	private TemplateService|MockObject $mockTemplateService;

	/**
	 * @var TemplateRequestHandler|MockObject
	 */
	private TemplateRequestHandler|MockObject $mockRequestHandler;

	/**
	 * @var TemplateVersionService|MockObject
	 */
	private TemplateVersionService|MockObject $mockVersionService;

	/**
	 * @var TemplatePreviewService|MockObject
	 */
	private TemplatePreviewService|MockObject $mockPreviewService;

	/**
	 * @var IUserSession|MockObject
	 */
	private IUserSession|MockObject $mockUserSession;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockRequest = $this->createMock(IRequest::class);
		$this->mockTemplateService = $this->createMock(TemplateService::class);
		$this->mockRequestHandler = $this->createMock(TemplateRequestHandler::class);
		$this->mockVersionService = $this->createMock(TemplateVersionService::class);
		$this->mockPreviewService = $this->createMock(TemplatePreviewService::class);
		$this->mockUserSession = $this->createMock(IUserSession::class);
		$this->mockLogger = $this->createMock(LoggerInterface::class);

		$mockUser = $this->createMock(\OCP\IUser::class);
		$mockUser->method('getUID')->willReturn('testuser');
		$this->mockUserSession->method('getUser')->willReturn($mockUser);

		$this->controller = new TemplatesController(
			'filinq',
			$this->mockRequest,
			$this->mockTemplateService,
			$this->mockRequestHandler,
			$this->mockUserSession,
			$this->mockLogger
		);

	}//end setUp()

	/**
	 * Test index returns template list
	 *
	 * @return void
	 */
	public function testIndexReturnsTemplateList(): void {
		$this->mockRequestHandler->method('parseListParams')
			->willReturn(['filters' => [], 'limit' => 20, 'offset' => 0]);
		$this->mockTemplateService->method('getTemplates')
			->willReturn(['results' => [], 'total' => 0]);

		$result = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testIndexReturnsTemplateList()

	/**
	 * Test show returns template
	 *
	 * @return void
	 */
	public function testShowReturnsTemplate(): void {
		$this->mockTemplateService->method('getTemplate')
			->with('uuid-1')
			->willReturn(['id' => 'uuid-1', 'name' => 'Test']);

		$result = $this->controller->show('uuid-1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testShowReturnsTemplate()

	/**
	 * Test create returns created template
	 *
	 * @return void
	 */
	public function testCreateReturnsCreatedTemplate(): void {
		$this->mockRequestHandler->method('parseBodyParams')
			->willReturn(['name' => 'New Template']);
		$this->mockTemplateService->method('createTemplate')
			->willReturn(['id' => 'uuid-new', 'name' => 'New Template']);

		$result = $this->controller->create();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testCreateReturnsCreatedTemplate()

	/**
	 * Test destroy returns success
	 *
	 * @return void
	 */
	public function testDestroyReturnsSuccess(): void {
		$this->mockTemplateService->expects($this->once())
			->method('deleteTemplate')
			->with('uuid-1');

		$result = $this->controller->destroy('uuid-1');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(200, $result->getStatus());

	}//end testDestroyReturnsSuccess()

	/**
	 * Test index returns error on exception
	 *
	 * @return void
	 */
	public function testIndexReturnsErrorOnException(): void {
		$this->mockRequestHandler->method('parseListParams')
			->willReturn(['filters' => [], 'limit' => 20, 'offset' => 0]);
		$this->mockTemplateService->method('getTemplates')
			->willThrowException(new \Exception('Error'));
		$this->mockRequestHandler->method('buildErrorResponse')
			->willReturn(new JSONResponse(['error' => 'Error'], 500));

		$result = $this->controller->index();

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(500, $result->getStatus());

	}//end testIndexReturnsErrorOnException()
	/**
	 * A controller whose session answers the given users, one per call.
	 *
	 * @param array<int, \OCP\IUser|null> $users The answers.
	 *
	 * @return TemplatesController The controller.
	 */
	private function controllerWithUsers(array $users): TemplatesController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls(...$users);

		return new TemplatesController(
			'filinq',
			$this->mockRequest,
			$this->mockTemplateService,
			$this->mockRequestHandler,
			$session,
			$this->mockLogger
		);

	}//end controllerWithUsers()

	/**
	 * Publishing returns what the service published.
	 *
	 * @return void
	 */
	public function testPublishReturnsThePublishedTemplate(): void {
		$this->mockTemplateService->expects($this->once())->method('publishTemplate')
			->with('tpl-1')
			->willReturn(['id' => 'tpl-1', 'publishedVersion' => 4]);

		$response = $this->controller->publish(id: 'tpl-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['id' => 'tpl-1', 'publishedVersion' => 4], $response->getData());

	}//end testPublishReturnsThePublishedTemplate()

	/**
	 * Publishing without a session user answers 401 and publishes nothing.
	 *
	 * @return void
	 */
	public function testPublishAsksForASessionUser(): void {
		$this->mockTemplateService->expects($this->never())->method('publishTemplate');

		$response = $this->controllerWithUsers(users: [null])->publish(id: 'tpl-1');

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());

	}//end testPublishAsksForASessionUser()

	/**
	 * A failed publish answers through the shared error handler.
	 *
	 * @return void
	 */
	public function testAFailedPublishUsesTheSharedErrorAnswer(): void {
		$failure = new \Exception('locked by someone else', 409);
		$this->mockTemplateService->method('publishTemplate')->willThrowException($failure);
		$answer = new \OCP\AppFramework\Http\JSONResponse(['error' => 'x'], 409);
		$this->mockRequestHandler->expects($this->once())->method('buildErrorResponse')
			->with($failure, 'Failed to publish template: ')
			->willReturn($answer);

		$this->assertSame($answer, $this->controller->publish(id: 'tpl-1'));

	}//end testAFailedPublishUsesTheSharedErrorAnswer()

	/**
	 * A session that ends between the check and the lookup unlocks as 'anonymous'.
	 *
	 * @return void
	 */
	public function testASessionEndingMidRequestUnlocksAsAnonymous(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$this->mockTemplateService->expects($this->once())->method('releaseLock')
			->with('tpl-1', 'anonymous')
			->willReturn(['id' => 'tpl-1']);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, null);
		$response = (new \OCA\Filinq\Controller\TemplateLockController(
			'filinq',
			$this->mockRequest,
			$this->mockTemplateService,
			$this->mockRequestHandler,
			$session
		))->unlock(id: 'tpl-1');

		$this->assertSame(['id' => 'tpl-1'], $response->getData());

	}//end testASessionEndingMidRequestUnlocksAsAnonymous()
}//end class
