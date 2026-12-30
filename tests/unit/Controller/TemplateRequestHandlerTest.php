<?php

/**
 * Unit tests for TemplateRequestHandler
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\TemplateRequestHandler;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for TemplateRequestHandler
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class TemplateRequestHandlerTest extends TestCase {

	/**
	 * @var TemplateRequestHandler
	 */
	private TemplateRequestHandler $handler;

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
		$this->mockLogger = $this->createMock(LoggerInterface::class);
		$this->handler = new TemplateRequestHandler($this->mockLogger);

	}//end setUp()

	/**
	 * Test parseListParams with namespace and search
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-email-templates-listed-by-namespace
	 * @spec openspec/specs/template-management/spec.md#scenario-paginated-listing
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-search-by-text
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-combined-filter-and-search
	 */
	public function testParseListParamsWithNamespaceAndSearch(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getParam')
			->willReturnMap([
				['namespace', null, 'filinq'],
				['_search', null, 'invoice'],
				['_limit', '20', '10'],
				['_offset', '0', '5'],
			]);

		$result = $this->handler->parseListParams($mockRequest);

		$this->assertEquals('filinq', $result['filters']['namespace']);
		$this->assertEquals('invoice', $result['filters']['_search']);
		$this->assertEquals(10, $result['limit']);
		$this->assertEquals(5, $result['offset']);

	}//end testParseListParamsWithNamespaceAndSearch()

	/**
	 * Test parseListParams with defaults
	 *
	 * @return void
	 */
	public function testParseListParamsWithDefaults(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getParam')
			->willReturnMap([
				['namespace', null, null],
				['_search', null, null],
				['_limit', '20', '20'],
				['_offset', '0', '0'],
			]);

		$result = $this->handler->parseListParams($mockRequest);

		$this->assertEmpty($result['filters']);
		$this->assertEquals(20, $result['limit']);
		$this->assertEquals(0, $result['offset']);

	}//end testParseListParamsWithDefaults()

	/**
	 * Test parseBodyParams strips route and extra keys
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-body-parser-strips-framework-caller-listed-keys
	 */
	public function testParseBodyParamsStripsKeys(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getParams')
			->willReturn([
				'_route' => 'some.route',
				'id' => 'uuid-1',
				'name' => 'Template',
			]);

		$result = $this->handler->parseBodyParams($mockRequest, ['id']);

		$this->assertArrayNotHasKey('_route', $result);
		$this->assertArrayNotHasKey('id', $result);
		$this->assertEquals('Template', $result['name']);

	}//end testParseBodyParamsStripsKeys()

	/**
	 * Test buildErrorResponse returns proper status code
	 *
	 * @return void
	 */
	public function testBuildErrorResponseReturnsProperStatusCode(): void {
		$exception = new \Exception('Not found', 404);
		$result = $this->handler->buildErrorResponse($exception, 'Error: ');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(404, $result->getStatus());

	}//end testBuildErrorResponseReturnsProperStatusCode()

	/**
	 * Test buildErrorResponse defaults to 500 for invalid codes
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-error-helper-defaults-to-500
	 */
	public function testBuildErrorResponseDefaults500(): void {
		$exception = new \Exception('Error', 0);
		$result = $this->handler->buildErrorResponse($exception, 'Error: ');

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertEquals(500, $result->getStatus());

	}//end testBuildErrorResponseDefaults500()

	/**
	 * A filter left empty is dropped, so only the namespace filters; the page defaults to twenty from zero.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-list-params-parser-keeps-only-non-empty-filters
	 */
	public function testAnEmptySearchIsNotAFilter(): void {
		$mockRequest = $this->createMock(IRequest::class);
		$mockRequest->method('getParam')
			->willReturnMap([
				['namespace', null, 'larpingapp'],
				['_search', null, ''],
				['_limit', '20', '20'],
				['_offset', '0', '0'],
			]);

		$result = $this->handler->parseListParams($mockRequest);

		$this->assertSame(['namespace' => 'larpingapp'], $result['filters']);
		$this->assertSame(20, $result['limit']);
		$this->assertSame(0, $result['offset']);

	}//end testAnEmptySearchIsNotAFilter()

	/**
	 * An exception code inside 400 to 599 is the status, the body carries its message, and the log line prefixes it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-error-helper-clamps-status-code
	 */
	public function testAnErrorKeepsItsOwnClientOrServerStatus(): void {
		$exception = new \Exception('nope', 418);
		$this->mockLogger->expects($this->once())
			->method('error')
			->with('x: nope', ['exception' => $exception]);

		$result = $this->handler->buildErrorResponse($exception, 'x: ');

		$this->assertSame(418, $result->getStatus());
		$this->assertSame(['error' => 'nope'], $result->getData());

	}//end testAnErrorKeepsItsOwnClientOrServerStatus()

	/**
	 * Codes below 400 and from 600 up are not HTTP errors, so they answer 500.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-error-helper-defaults-to-500
	 */
	public function testACodeOutsideTheErrorRangeAnswers500(): void {
		foreach ([200, 399, 600, -1] as $code) {
			$result = $this->handler->buildErrorResponse(new \Exception('odd', $code), 'x: ');

			$this->assertSame(500, $result->getStatus(), 'code ' . $code);
		}

		$this->assertSame(599, $this->handler->buildErrorResponse(new \Exception('edge', 599), 'x: ')->getStatus());
		$this->assertSame(400, $this->handler->buildErrorResponse(new \Exception('edge', 400), 'x: ')->getStatus());

	}//end testACodeOutsideTheErrorRangeAnswers500()
}//end class
