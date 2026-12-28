<?php

/**
 * EditorPageSupportTest
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Editing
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

namespace OCA\Filinq\Tests\Unit\Service\Editing;

use OCA\Filinq\Service\Editing\DocumentAgentService;
use OCA\Filinq\Service\Editing\EditorDeliveryRegistry;
use OCA\Filinq\Service\Editing\EditorPageSupport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The editor page's server side answers from the registry and the agent's read.
 *
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
#[CoversClass(EditorPageSupport::class)]
#[UsesClass(EditorDeliveryRegistry::class)]
class EditorPageSupportTest extends TestCase {

	/**
	 * The host apps are the registry's editors, and the read is the agent's own.
	 *
	 * @return void
	 */
	public function testHostAppsAndReadComeFromTheEditingServices(): void {
		$read = ['name' => 'a.docx', 'blocks' => []];
		$documents = $this->createMock(originalClassName: DocumentAgentService::class);
		$documents->expects(self::once())->method('readDocument')->with(5)->willReturn($read);

		$support = new EditorPageSupport(editors: new EditorDeliveryRegistry(), documents: $documents);

		self::assertSame(expected: (new EditorDeliveryRegistry())->owners(), actual: $support->hostApps());
		self::assertContains(needle: 'richdocuments', haystack: $support->hostApps());
		self::assertSame(expected: $read, actual: $support->readDocument(fileId: 5));

	}//end testHostAppsAndReadComeFromTheEditingServices()
}//end class
