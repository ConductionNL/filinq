<?php

/**
 * Unit tests for ReportRenderController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

use Exception;
use OCA\Filinq\Controller\ReportRenderController;
use OCA\Filinq\Service\ReportRenderService;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for ReportRenderController::render() and ::renderBatch(),
 * added for openspec/changes/filinq-configurable-report-templates.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ReportRenderControllerTest extends TestCase {

	/**
	 * Mocked request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest $request;

	/**
	 * Mocked render service.
	 *
	 * @var ReportRenderService&MockObject
	 */
	private ReportRenderService $renderService;

	/**
	 * Mocked app config.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig $appConfig;

	/**
	 * The controller under test.
	 *
	 * @var ReportRenderController
	 */
	private ReportRenderController $controller;

	/**
	 * Set up mocks and the controller under test, pre-authorised with a
	 * matching shared-secret token unless a test overrides it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->renderService = $this->createMock(ReportRenderService::class);
		$this->appConfig = $this->createMock(IAppConfig::class);

		$this->appConfig->method('getValueString')
			->willReturn('correct-token');
		$this->request->method('getHeader')
			->with('Authorization')
			->willReturn('Bearer correct-token');

		$this->controller = new ReportRenderController(
			'filinq',
			$this->request,
			$this->renderService,
			$this->appConfig,
			$this->createMock(LoggerInterface::class)
		);

	}//end setUp()

	/**
	 * A missing/mismatched bearer token is rejected with 401, before the
	 * render service is ever called.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-missing-or-mismatched-token-is-rejected
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-missing-or-mismatched-token-is-rejected
	 */
	public function testRenderRejectsInvalidToken(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getHeader')->with('Authorization')->willReturn('Bearer wrong-token');

		$this->renderService->expects($this->never())->method('render');

		$controller = new ReportRenderController(
			'filinq',
			$this->request,
			$this->renderService,
			$this->appConfig,
			$this->createMock(LoggerInterface::class)
		);

		$result = $controller->render();

		$this->assertEquals(401, $result->getStatus());

	}//end testRenderRejectsInvalidToken()

	/**
	 * A request without a bearer token, or with an Authorization header that is
	 * not a bearer token, is rejected with 401 before the service is called.
	 *
	 * @param string $header The Authorization header the request carries.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-missing-or-mismatched-token-is-rejected
	 */
	#[DataProvider('missingTokenProvider')]
	public function testRenderRejectsAMissingToken(string $header): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->with('Authorization')->willReturn($header);

		$this->renderService->expects($this->never())->method('render');
		$this->renderService->expects($this->never())->method('renderBatch');

		$controller = new ReportRenderController(
			'filinq',
			$request,
			$this->renderService,
			$this->appConfig,
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(expected: 401, actual: $controller->render()->getStatus());
		$this->assertSame(expected: 401, actual: $controller->renderBatch()->getStatus());

	}//end testRenderRejectsAMissingToken()

	/**
	 * Authorization headers that carry no usable bearer token.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function missingTokenProvider(): array {
		return [
			'no header'     => [''],
			'empty bearer'  => ['Bearer '],
			'basic auth'    => ['Basic dXNlcjpwYXNz'],
		];

	}//end missingTokenProvider()

	/**
	 * An unconfigured token rejects every call (fails closed).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-no-token-configured-refuses-every-call
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-no-token-configured-refuses-every-call
	 */
	public function testRenderRejectsWhenNoTokenConfigured(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');

		$this->renderService->expects($this->never())->method('render');

		$controller = new ReportRenderController(
			'filinq',
			$this->request,
			$this->renderService,
			$appConfig,
			$this->createMock(LoggerInterface::class)
		);

		$result = $controller->render();

		$this->assertEquals(401, $result->getStatus());

	}//end testRenderRejectsWhenNoTokenConfigured()

	/**
	 * Missing templateSlug is a 400, checked after auth.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-missing-templateslug-is-rejected
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-missing-templateslug-is-rejected
	 */
	public function testRenderRejectsMissingTemplateSlug(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				return $default;
			});

		$result = $this->controller->render();

		$this->assertEquals(400, $result->getStatus());
		$this->assertStringContainsString('templateSlug', $result->getData()['error']);

	}//end testRenderRejectsMissingTemplateSlug()

	/**
	 * A successful render returns 200 with the service's result payload.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-successful-render-returns-a-document-reference
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-successful-render-returns-a-document-reference
	 */
	public function testRenderReturnsDocumentRefOnSuccess(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = [
					'templateSlug' => 'report-card',
					'tenantId' => 'school-a',
					'data' => ['leerling' => ['naam' => 'Test']],
					'options' => ['outputQuality' => 'print'],
				];

				return $values[$key] ?? $default;
			});

		$this->renderService->expects($this->once())
			->method('render')
			->with(
				'report-card',
				'school-a',
				['leerling' => ['naam' => 'Test']],
				['outputQuality' => 'print']
			)
			->willReturn([
				'documentRef' => '123',
				'templateSlug' => 'report-card',
				'renderedAt' => '2026-09-25T00:00:00+00:00',
			]);

		$result = $this->controller->render();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals('123', $result->getData()['documentRef']);

	}//end testRenderReturnsDocumentRefOnSuccess()

	/**
	 * A top-level `output: "pdf"` reaches the service as an option, and the
	 * PDF it adds comes back in the answer.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#scenario-a-caller-asks-for-the-pdf-itself
	 */
	public function testAskingForThePdfForwardsTheOutputOption(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = [
					'templateSlug' => 'results-overview',
					'output' => 'pdf',
					'data' => ['learnerName' => 'Milan'],
				];

				return $values[$key] ?? $default;
			});

		$this->renderService->expects($this->once())
			->method('render')
			->with('results-overview', null, ['learnerName' => 'Milan'], ['output' => 'pdf'])
			->willReturn([
				'documentRef' => '9',
				'templateSlug' => 'results-overview',
				'renderedAt' => '2026-11-29T00:00:00+00:00',
				'content' => base64_encode('%PDF-1.7'),
			]);

		$result = $this->controller->render();

		$this->assertSame(expected: 200, actual: $result->getStatus());
		$this->assertSame(expected: '%PDF-1.7', actual: base64_decode($result->getData()['content'], true));

	}//end testAskingForThePdfForwardsTheOutputOption()

	/**
	 * A 404 from the service (unknown slug) is propagated as a 404 JSON error.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-unknown-slug-returns-404
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-unknown-slug-returns-404
	 */
	public function testRenderPropagates404FromService(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = ['templateSlug' => 'does-not-exist'];

				return $values[$key] ?? $default;
			});

		$this->renderService->method('render')
			->willThrowException(new Exception('No template found for namespace "learniq" and slug "does-not-exist".', 404));

		$result = $this->controller->render();

		$this->assertEquals(404, $result->getStatus());
		$this->assertStringContainsString('does-not-exist', $result->getData()['error']);

	}//end testRenderPropagates404FromService()

	/**
	 * Empty items on the batch endpoint is a 400.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-empty-items-array-is-rejected
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-empty-items-array-is-rejected
	 */
	public function testRenderBatchRejectsEmptyItems(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = ['templateSlug' => 'report-card', 'items' => []];

				return $values[$key] ?? $default;
			});

		$this->renderService->expects($this->never())->method('renderBatch');

		$result = $this->controller->renderBatch();

		$this->assertEquals(400, $result->getStatus());

	}//end testRenderBatchRejectsEmptyItems()

	/**
	 * A successful batch render returns 200 with documentRef and count.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/report-render-api/spec.md#scenario-batch-render-produces-one-zip
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-batch-render-produces-one-zip
	 */
	public function testRenderBatchReturnsDocumentRefAndCount(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = [
					'templateSlug' => 'report-card',
					'tenantId' => 'school-a',
					'items' => [['data' => ['a' => 1]], ['data' => ['a' => 2]]],
					'options' => [],
					'userId' => null,
				];

				return array_key_exists($key, $values) ? $values[$key] : $default;
			});

		$this->renderService->expects($this->once())
			->method('renderBatch')
			->willReturn(['documentRef' => '456', 'count' => 2, 'failures' => []]);

		$result = $this->controller->renderBatch();

		$this->assertEquals(200, $result->getStatus());
		$this->assertEquals(2, $result->getData()['count']);

	}//end testRenderBatchReturnsDocumentRefAndCount()

	/**
	 * A request may not choose whose Files receive the output.
	 *
	 * @param string               $endpoint render or renderBatch.
	 * @param array<string, mixed> $params   The request parameters.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-the-request-does-not-choose-the-storage-user
	 */
	#[DataProvider('requestNamedUserProvider')]
	public function testARequestNamingAStorageUserIsRefused(string $endpoint, array $params): void {
		$params += ['templateSlug' => 'report-card', 'items' => [['data' => []]]];
		$this->request->method('getParam')
			->willReturnCallback(fn (string $key, $default = null) => $params[$key] ?? $default);

		$this->renderService->expects($this->never())->method('render');
		$this->renderService->expects($this->never())->method('renderBatch');

		$result = $this->controller->$endpoint();

		$this->assertEquals(expected: 400, actual: $result->getStatus());

	}//end testARequestNamingAStorageUserIsRefused()

	/**
	 * Requests that name a storage user, top-level or inside options.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function requestNamedUserProvider(): array {
		return [
			'render, top-level'      => ['render', ['userId' => 'alice']],
			'render, in options'     => ['render', ['options' => ['userId' => 'alice']]],
			'batch, top-level'       => ['renderBatch', ['userId' => 'alice']],
			'batch, in options'      => ['renderBatch', ['options' => ['userId' => 'alice']]],
		];

	}//end requestNamedUserProvider()

	/**
	 * A non-array data or options parameter is treated as empty.
	 *
	 * @return void
	 */
	public function testNonArrayDataAndOptionsAreTreatedAsEmpty(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = ['templateSlug' => 'report-card', 'data' => 'not-an-array', 'options' => 'nope'];

				return $values[$key] ?? $default;
			});
		$this->renderService->expects($this->once())->method('render')
			->with('report-card', null, [], $this->isType('array'))
			->willReturn(['documentRef' => '1']);

		$this->assertSame(200, $this->controller->render()->getStatus());

	}//end testNonArrayDataAndOptionsAreTreatedAsEmpty()

	/**
	 * The batch endpoint needs a template slug.
	 *
	 * @return void
	 */
	public function testRenderBatchRejectsMissingTemplateSlug(): void {
		$this->request->method('getParam')
			->willReturnCallback(fn (string $key, $default = null) => $default);
		$this->renderService->expects($this->never())->method('renderBatch');

		$result = $this->controller->renderBatch();

		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'templateSlug is required'], $result->getData());

	}//end testRenderBatchRejectsMissingTemplateSlug()

	/**
	 * A batch failure without an HTTP code answers 500 and is logged.
	 *
	 * @return void
	 */
	public function testRenderBatchFailureIsA500AndLogged(): void {
		$this->request->method('getParam')
			->willReturnCallback(function (string $key, $default = null) {
				$values = ['templateSlug' => 'report-card', 'items' => [['data' => []]]];

				return $values[$key] ?? $default;
			});
		$this->renderService->method('renderBatch')->willThrowException(new Exception('zip failed', 7));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('[ReportRenderController] Render failed: {msg}', $this->callback(static fn (array $context): bool => $context['msg'] === 'zip failed'));
		$controller = new ReportRenderController('filinq', $this->request, $this->renderService, $this->appConfig, $logger);

		$result = $controller->renderBatch();

		$this->assertSame(500, $result->getStatus());

	}//end testRenderBatchFailureIsA500AndLogged()
}//end class
