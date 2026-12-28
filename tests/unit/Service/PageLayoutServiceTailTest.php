<?php

/**
 * PageLayoutService: the PDF options a layout asks for, and a write that fails or answers oddly.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PageLayoutService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(PageLayoutService::class)]
class PageLayoutServiceTailTest extends TestCase {

	/**
	 * A service with no stored versions, writing through the given ObjectService.
	 *
	 * @param ObjectService $objects The ObjectService.
	 *
	 * @return PageLayoutService The service.
	 */
	private function service(ObjectService $objects): PageLayoutService {
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);
		$service = $this->getMockBuilder(PageLayoutService::class)
			->setConstructorArgs([$resolver, new NullLogger()])
			->onlyMethods(['versionsOf'])
			->getMock();
		$service->method('versionsOf')->willReturn([]);

		return $service;

	}//end service()

	/**
	 * A landscape layout with a logo asks for L and names the logo file.
	 *
	 * @return void
	 */
	public function testLandscapeWithALogo(): void {
		$service = new PageLayoutService($this->createMock(DocumentObjectServiceResolver::class), new NullLogger());

		$options = $service->pdfOptions(['orientation' => 'landscape', 'logo' => '42']);

		$this->assertSame('L', $options['orientation']);
		$this->assertSame(42, $options['logoFileId']);

	}//end testLandscapeWithALogo()

	/**
	 * A document made without a layout is returned unchanged.
	 *
	 * @return void
	 */
	public function testStampWithoutALayout(): void {
		$service = new PageLayoutService($this->createMock(DocumentObjectServiceResolver::class), new NullLogger());

		$this->assertSame(['fileId' => 7], $service->stamp(['fileId' => 7], null));

	}//end testStampWithoutALayout()

	/**
	 * A write that fails says the layout was not stored, keeping the cause.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsReported(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willThrowException(new RuntimeException('register down'));

		try {
			$this->service($objects)->create('brief', ['paperSize' => 'A4']);
			$this->fail('A failed write was not reported.');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not store the page layout: register down', $e->getMessage());
			$this->assertSame('register down', $e->getPrevious()?->getMessage());
		}

	}//end testAFailedWriteIsReported()

	/**
	 * A write that answers no array returns the layout as written.
	 *
	 * @return void
	 */
	public function testAWriteWithoutAnArrayAnswerReturnsTheLayout(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->expects($this->once())->method('saveObject')->willReturn(new \OCA\OpenRegister\Db\ObjectEntity());

		$stored = $this->service($objects)->create('brief', ['paperSize' => 'A4', 'uuid' => 'x']);

		$this->assertSame(['paperSize' => 'A4', 'name' => 'brief', 'layoutVersion' => 1, 'supersedes' => '', 'active' => true], $stored);

	}//end testAWriteWithoutAnArrayAnswerReturnsTheLayout()
}//end class
