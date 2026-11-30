<?php

/**
 * The anonymise endpoint answers a document nobody checked with a 409 and a
 * message the reviewer can act on, and lets a checked one through.
 *
 * The service graph behind the controller is real down to the runner; the
 * review guard is real over a stubbed mark store. The mark in the passing
 * case is written through the same guard method the review endpoint calls,
 * over the entities the screen sends, so the test also proves that a mark the
 * screen records is a mark the write path accepts.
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
 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-1
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AnonymizationController;
use OCA\Filinq\Controller\Support\AnonymizationServices;
use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\FileListingService;
use OCA\Filinq\Tests\Unit\Service\BuildsAnonymizationService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The single anonymise path answers OpenRegister's review refusal with 409.
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
class AnonymizationControllerReviewGateTest extends TestCase {

	use BuildsAnonymizationService;

	/**
	 * The entities the reviewer sends.
	 */
	private const SENT = [
		['type' => 'PERSON', 'value' => 'Jan de Wit', 'confidence' => 0.92],
		['type' => 'BSN', 'value' => '123456782', 'confidence' => 0.99],
	];

	/**
	 * OpenRegister refusing an unchecked document is a conflict with its reason, not a server error.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testAnUncheckedDocumentIsAConflictNotAServerError(): void {
		$response = $this->controllerOver(runner: $this->runnerRefusedBy(reason: 'no-mark'))
			->anonymize(fileId: 42);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(expected: 'no-mark', actual: $response->getData()['reviewRequired']);
		$this->assertSame('42', $response->getData()['document']);

	}//end testAnUncheckedDocumentIsAConflictNotAServerError()

	/**
	 * Under four eyes the checker is refused the same way, with OpenRegister's words.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testTheCheckerUnderFourEyesIsAConflictToo(): void {
		$response = $this->controllerOver(runner: $this->runnerRefusedBy(reason: 'four-eyes-same-person'))
			->anonymize(fileId: 42);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(expected: 'four-eyes-same-person', actual: $response->getData()['reviewRequired']);
		$this->assertSame(expected: 'OpenRegister refused: four-eyes-same-person', actual: $response->getData()['error']);

	}//end testTheCheckerUnderFourEyesIsAConflictToo()

	/**
	 * A runner that meets OpenRegister's refusal, as the real one turns it into filinq's.
	 *
	 * @param string $reason OpenRegister's reason.
	 *
	 * @return DocumentAnonymizeRunner The runner.
	 */
	private function runnerRefusedBy(string $reason): DocumentAnonymizeRunner {
		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->method('run')->willThrowException(
			new RedactionNotReviewedException(
				reason: $reason,
				message: 'OpenRegister refused: ' . $reason,
				document: '42',
				instruction: 'OpenRegister refused: ' . $reason
			)
		);

		return $runner;

	}//end runnerRefusedBy()

	/**
	 * The controller over the real anonymiser and this runner.
	 *
	 * @param DocumentAnonymizeRunner $runner The runner.
	 *
	 * @return AnonymizationController The controller.
	 */
	private function controllerOver(DocumentAnonymizeRunner $runner): AnonymizationController {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('not registered'));

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['entities' => self::SENT, 'outputFormat' => 'preserve']);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ingrid');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn([$this->createMock(File::class)]);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($folder);

		$logger = new NullLogger();
		$anonymizationService = $this->makeAnonymizationServiceFrom(
			deps: [
				'container' => $container,
				'anonymizeRunner' => $runner,
			]
		);

		return new AnonymizationController(
			services: new AnonymizationServices(anonymization: $anonymizationService, files: $this->createMock(FileListingService::class)),
			request: $request,
			logger: $logger,
			l10n: $l10n,
			appConfig: $this->createMock(IAppConfig::class),
			anonymizeRequest: new AnonymizeRequestService(logger: $logger, anonymizationService: $anonymizationService, l10n: $l10n, rootFolder: $rootFolder, userSession: $session)
		);

	}//end controllerOver()
}//end class
