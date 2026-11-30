<?php

/**
 * DocumentTextControllerTest
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\DocumentTextController;
use OCA\Filinq\Kernel\Contracts\DocumentTextReaderInterface;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The editor page reads a document back as the agent does; anything unreadable is a uniform 404.
 *
 * @covers \OCA\Filinq\Controller\DocumentTextController
 *
 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
class DocumentTextControllerTest extends TestCase {

	/**
	 * A readable document answers the agent's read unchanged.
	 *
	 * @return void
	 */
	public function testAReadableDocumentAnswersTheAgentsRead(): void {
		$read = ['name' => 'brief.docx', 'version' => 'v1', 'blocks' => [['anchor' => 'a1', 'text' => 'binnen zes weken']]];
		$documents = $this->createMock(originalClassName: DocumentTextReaderInterface::class);
		$documents->expects(self::once())->method('readDocument')->with(42)->willReturn($read);

		$controller = new DocumentTextController(appName: 'filinq', request: $this->createMock(originalClassName: IRequest::class), documents: $documents);
		$response = $controller->read(fileId: 42);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: $read, actual: $response->getData());

	}//end testAReadableDocumentAnswersTheAgentsRead()

	/**
	 * A file the caller cannot read, or that is no text document, is 404 without the reason.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsAUniformNotFound(): void {
		$documents = $this->createMock(originalClassName: DocumentTextReaderInterface::class);
		$documents->method('readDocument')->willThrowException(new RuntimeException('File 7 is not shared with you'));

		$controller = new DocumentTextController(appName: 'filinq', request: $this->createMock(originalClassName: IRequest::class), documents: $documents);
		$response = $controller->read(fileId: 7);

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Document not found'], actual: $response->getData());

	}//end testAnUnreadableDocumentIsAUniformNotFound()
}//end class
