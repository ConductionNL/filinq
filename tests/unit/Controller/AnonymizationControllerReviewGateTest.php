<?php

/**
 * The anonymise endpoint answers a document nobody checked with a 409 and a
 * message the reviewer can act on, and lets a checked one through.
 *
 * The service graph behind the controller is real down to the runner. The
 * gate is OpenRegister's (REQ-RWB-02): the runner stands in for the engine and
 * throws the refusal the bridge makes of OpenRegister's 409, so the test proves
 * the controller answers the engine's refusal as a conflict with its message.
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
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AnonymizationController;
use OCA\Filinq\Controller\Support\AnonymizationServices;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\FileListingService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\RedactionReviewMarkRepository;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\Filinq\Tests\Unit\Service\BuildsAnonymizationService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * AnonymizationController::anonymize() over the human review gate.
 */
class AnonymizationControllerReviewGateTest extends TestCase {

	use BuildsAnonymizationService;

	/**
	 * The entities as the review screen sends them.
	 */
	private const SENT = [
		['type' => 'PERSON', 'value' => 'Jan de Wit', 'confidence' => 0.92],
		['type' => 'BSN', 'value' => '123456782', 'confidence' => 0.99],
	];

	/**
	 * No mark: 409, the reason by name, the instruction to translate, and no file.
	 *
	 * @return void
	 */
	public function testAnUncheckedDocumentIsAConflictNotAServerError(): void {
		$response = $this->controllerOver(
			runner: $this->runnerTheEngineRefuses(reason: ReviewRequiredException::NO_MARK, message: 'This document must be checked before it is anonymised.')
		)->anonymize(fileId: 42);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(expected: 'no-mark', actual: $response->getData()['reviewRequired']);
		$this->assertSame('Check the detected data first', $response->getData()['error']);
		$this->assertSame('42', $response->getData()['document']);

	}//end testAnUncheckedDocumentIsAConflictNotAServerError()

	/**
	 * A mark over different findings: 409 with its own instruction.
	 *
	 * @return void
	 */
	public function testAMarkOverOtherFindingsIsAConflictToo(): void {
		$response = $this->controllerOver(
			runner: $this->runnerTheEngineRefuses(reason: ReviewRequiredException::STALE_MARK, message: 'This document must be checked again.')
		)->anonymize(fileId: 42);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(expected: 'stale-mark', actual: $response->getData()['reviewRequired']);
		$this->assertStringContainsString('changed after the check', $response->getData()['error']);

	}//end testAMarkOverOtherFindingsIsAConflictToo()

	/**
	 * Control: a document the engine lets through is written.
	 *
	 * @return void
	 */
	public function testAMarkOverTheSentEntitiesLetsTheRunThrough(): void {
		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->expects($this->once())->method('run')->willReturn(['anonymizedFileId' => 99]);

		$response = $this->controllerOver(runner: $runner)->anonymize(fileId: 42);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(99, $response->getData()['anonymizedFileId']);

	}//end testAMarkOverTheSentEntitiesLetsTheRunThrough()

	/**
	 * A runner whose anonymise call OpenRegister's review gate refuses.
	 *
	 * @param string $reason  The engine's reason.
	 * @param string $message The engine's message.
	 *
	 * @return DocumentAnonymizeRunner The double.
	 */
	private function runnerTheEngineRefuses(string $reason, string $message): DocumentAnonymizeRunner {
		$bridge = new WorkbenchEngineBridge(
			locator: $this->createMock(originalClassName: OpenRegisterServiceLocator::class),
			records: $this->createMock(originalClassName: RedactionReviewMarkRepository::class),
			users: $this->createMock(originalClassName: IUserManager::class)
		);
		$refusal = $bridge->refusalOf(
			error: new ReviewRequiredException(reason: $reason, undecided: 0, message: $message),
			fileId: 42
		);

		$runner = $this->getMockBuilder(DocumentAnonymizeRunner::class)
			->disableOriginalConstructor()
			->onlyMethods(['run'])
			->getMock();
		$runner->expects($this->once())->method('run')->willThrowException($refusal);

		return $runner;

	}//end runnerTheEngineRefuses()

	/**
	 * The controller over a real service graph.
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
