<?php

/**
 * Tests for the classification hook on the on-demand enrich endpoint
 *
 * POST api/metadata/enrich gains the same hook as the event path, over the
 * real InboundClassificationService. The body's objectData is the caller's
 * word, so a suggestion is only made for a file the caller can open.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#2-3
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

require_once __DIR__ . '/../Service/Classification/InboundClassificationFixture.php';

use OCA\Filinq\Controller\MetadataController;
use OCA\Filinq\Controller\Support\MetadataServices;
use OCA\Filinq\Service\MetadataService;
use OCA\Filinq\Tests\Unit\Service\Classification\ClassificationObjectStore;
use OCA\Filinq\Tests\Unit\Service\Classification\InboundClassificationFixture;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The on-demand enrich endpoint offers the document to classification.
 */
class MetadataControllerClassificationTest extends TestCase {
	use InboundClassificationFixture;

	/**
	 * Fresh store.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->store = new ClassificationObjectStore();

	}//end setUp()

	/**
	 * Enriching an inbound document the caller can open leaves a suggestion and reports it.
	 *
	 * @return void
	 */
	public function testOnDemandEnrichSuggestsForAReachableFile(): void {
		$response = $this->controller(reachable: [812010])->enrich();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('suggested', $response->getData()['classification']);
		$this->assertCount(1, $this->store->saves);
		$this->assertSame('intake-1', $this->store->saves[0]['objectId']);

	}//end testOnDemandEnrichSuggestsForAReachableFile()

	/**
	 * A file the caller cannot open gets no suggestion.
	 *
	 * @return void
	 */
	public function testOnDemandEnrichDoesNotSuggestForAnotherUsersFile(): void {
		$response = $this->controller(reachable: [])->enrich();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('skipped', $response->getData()['classification']);
		$this->assertSame([], $this->store->saves);

	}//end testOnDemandEnrichDoesNotSuggestForAnotherUsersFile()

	/**
	 * A caller who can only read the file, such as a read-only share
	 * recipient, cannot replace its classification suggestion.
	 *
	 * @return void
	 */
	public function testOnDemandEnrichDoesNotSuggestForAReadOnlyFile(): void {
		$response = $this->controller(reachable: [812010], writable: false)->enrich();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('skipped', $response->getData()['classification']);
		$this->assertSame([], $this->store->saves);

	}//end testOnDemandEnrichDoesNotSuggestForAReadOnlyFile()

	/**
	 * When the caller's folder cannot be opened, enrich still answers and reports the classification failed.
	 *
	 * @return void
	 */
	public function testOnDemandEnrichReportsAFailedClassificationWhenStorageIsDown(): void {
		$response = $this->controller(reachable: [812010], storageDown: true)->enrich();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('failed', $response->getData()['classification']);
		$this->assertSame([], $this->store->saves);

	}//end testOnDemandEnrichReportsAFailedClassificationWhenStorageIsDown()

	/**
	 * The controller over the real classification service.
	 *
	 * @param int[] $reachable The file ids the caller's folder holds.
	 * @param bool $writable Whether the caller may update those files.
	 * @param bool $storageDown Whether the caller's folder cannot be opened.
	 *
	 * @return MetadataController The controller.
	 */
	private function controller(array $reachable, bool $writable = true, bool $storageDown = false): MetadataController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['objectId' => 'intake-1', 'register' => 'filinq', 'schema' => 'intakeDocument', 'objectData' => $this->intake()]);

		$metadata = $this->createMock(MetadataService::class);
		$metadata->method('enhanceMetadata')->willReturn([]);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('annemarie');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$userFolder = $this->createMock(Folder::class);
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn($writable);
		$userFolder->method('getFirstNodeById')->willReturnCallback(fn (int $id): ?File => (in_array($id, $reachable, true) === true ? $file : null));
		$root = $this->createMock(IRootFolder::class);
		if ($storageDown === true) {
			$root->method('getUserFolder')->willThrowException(new \RuntimeException('storage unavailable'));
		} else {
			$root->method('getUserFolder')->with('annemarie')->willReturn($userFolder);
		}

		return new MetadataController(
			services: new MetadataServices(metadata: $metadata, classification: $this->service()),
			request: $request,
			logger: new NullLogger(),
			l10n: $l10n,
			userSession: $session,
			rootFolder: $root,
		);

	}//end controller()
}//end class
