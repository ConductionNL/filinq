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
use OCA\Filinq\Kernel\Contracts\EditorPageSupportInterface;
use OCA\Filinq\Kernel\Contracts\ReadableFileResolverInterface;
use OCP\Files\File;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The editor page reads a document back as the agent does; anything unreadable is a uniform 404.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
#[CoversClass(DocumentTextController::class)]
class DocumentTextControllerTest extends TestCase {

	/**
	 * A controller over these collaborators.
	 *
	 * @param EditorPageSupportInterface $documents The reader.
	 * @param bool                       $readable  Whether the caller may read the file.
	 *
	 * @return DocumentTextController
	 */
	private function controller(EditorPageSupportInterface $documents, bool $readable=true): DocumentTextController {
		$files = $this->createMock(originalClassName: ReadableFileResolverInterface::class);
		$node = null;
		if ($readable === true) {
			$node = $this->createMock(originalClassName: File::class);
		}

		$files->method('node')->willReturn($node);

		return new DocumentTextController(
			appName: 'filinq',
			request: $this->createMock(originalClassName: IRequest::class),
			documents: $documents,
			files: $files
		);

	}//end controller()

	/**
	 * A readable document answers the agent's read unchanged.
	 *
	 * @return void
	 */
	public function testAReadableDocumentAnswersTheAgentsRead(): void {
		$read = ['name' => 'brief.docx', 'version' => 'v1', 'blocks' => [['anchor' => 'a1', 'text' => 'binnen zes weken']]];
		$documents = $this->createMock(originalClassName: EditorPageSupportInterface::class);
		$documents->expects(self::once())->method('readDocument')->with(42)->willReturn($read);

		$response = $this->controller(documents: $documents)->read(fileId: 42);

		self::assertSame(expected: 200, actual: $response->getStatus());
		self::assertSame(expected: $read, actual: $response->getData());

	}//end testAReadableDocumentAnswersTheAgentsRead()

	/**
	 * A file the caller may not read is 404 and is never opened.
	 *
	 * @return void
	 */
	public function testAFileTheCallerMayNotReadIsNotOpened(): void {
		$documents = $this->createMock(originalClassName: EditorPageSupportInterface::class);
		$documents->expects(self::never())->method('readDocument');

		$response = $this->controller(documents: $documents, readable: false)->read(fileId: 7);

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Document not found'], actual: $response->getData());

	}//end testAFileTheCallerMayNotReadIsNotOpened()

	/**
	 * A readable file that is no editable text document is the same 404, without the reason.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsAUniformNotFound(): void {
		$documents = $this->createMock(originalClassName: EditorPageSupportInterface::class);
		$documents->method('readDocument')->willThrowException(new RuntimeException('File 7 is not a Word or OpenDocument text file'));

		$response = $this->controller(documents: $documents)->read(fileId: 7);

		self::assertSame(expected: 404, actual: $response->getStatus());
		self::assertSame(expected: ['error' => 'Document not found'], actual: $response->getData());

	}//end testAnUnreadableDocumentIsAUniformNotFound()
}//end class
