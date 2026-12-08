<?php

/**
 * Unit tests for ContractController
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
 * @spec openspec/changes/archive/2026-09-30-contract-lifecycle-management/tasks.md#4-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

require_once __DIR__ . '/../Service/Contract/InMemoryContracts.php';

use OCA\Filinq\Controller\ContractController;
use OCA\Filinq\Controller\Support\ContractTerms;
use OCA\Filinq\Service\Contract\ContractDocumentText;
use OCA\Filinq\Service\Contract\ContractParties;
use OCA\Filinq\Service\Contract\ContractService;
use OCA\Filinq\Service\Contract\ContractSigningLink;
use OCA\Filinq\Service\Contract\ContractTermSuggestionService;
use OCA\Filinq\Kernel\Contracts\ContractTermSuggestionServiceInterface;
use OCA\Filinq\Service\SigningService;
use OCA\Filinq\Tests\Unit\Service\Contract\InMemoryContracts;
use OCP\Contacts\IManager;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The action routes answer 404 for a contract the caller cannot read and
 * change nothing; the ordinary outcomes map to their status codes.
 */
class ContractControllerTest extends TestCase {

	/**
	 * The store behind the controller.
	 *
	 * @var InMemoryContracts
	 */
	private InMemoryContracts $store;

	/**
	 * The controller under test.
	 *
	 * @var ContractController
	 */
	private ContractController $controller;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->store = new InMemoryContracts();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$suggestions = new ContractTermSuggestionService(
			repository: $this->store,
			text: new ContractDocumentText(rootFolder: $this->createMock(IRootFolder::class)),
			appConfig: $this->createMock(IAppConfig::class)
		);
		$this->controller = new ContractController(
			terms: new ContractTerms(suggestions: $suggestions, parties: new ContractParties(contacts: $this->createMock(IManager::class))),
			request: $this->createMock(IRequest::class),
			contracts: new ContractService(repository: $this->store),
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
			signingLink: new ContractSigningLink(contracts: $this->store, signing: $this->createMock(SigningService::class), userSession: $session)
		);

	}//end setUp()

	/**
	 * Renew, terminate, suggest and decide on somebody else's contract: 404, nothing written.
	 *
	 * @return void
	 */
	public function testAContractTheCallerCannotReadIsNotFound(): void {
		$this->assertSame(404, $this->controller->renew(id: 'not-mine')->getStatus());
		$this->assertSame(404, $this->controller->terminate(id: 'not-mine', reason: 'x')->getStatus());
		$this->assertSame(404, $this->controller->suggest(id: 'not-mine')->getStatus());
		$this->assertSame(404, $this->controller->decideSuggestion(id: 'not-mine', index: 0, decision: 'accepted')->getStatus());
		$this->assertSame(404, $this->controller->linkSigning(id: 'not-mine', signingRequestId: 'req-1')->getStatus());
		$this->assertSame(404, $this->controller->parties(id: 'not-mine')->getStatus());
		$this->assertSame([], $this->store->writes);

	}//end testAContractTheCallerCannotReadIsNotFound()

	/**
	 * Suggestions are read for the session user, not for a userId the request names.
	 *
	 * @return void
	 */
	public function testSuggestRunsForTheSessionUserNotAForgedUserId(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($key === 'userId') ? 'mallory' : $default);
		$suggestions = $this->createMock(ContractTermSuggestionServiceInterface::class);
		$suggestions->expects($this->once())
			->method('suggest')
			->with($this->callback(static fn (array $contract): bool => ($contract['title'] ?? null) === 'A'), 'bob')
			->willReturn(['added' => 0]);
		$controller = new ContractController(
			terms: new ContractTerms(suggestions: $suggestions, parties: new ContractParties(contacts: $this->createMock(IManager::class))),
			request: $request,
			contracts: new ContractService(repository: $this->store),
			userSession: $session,
			logger: $this->createMock(LoggerInterface::class),
			signingLink: new ContractSigningLink(contracts: $this->store, signing: $this->createMock(SigningService::class), userSession: $session)
		);

		$this->assertSame(200, $controller->suggest(id: $active)->getStatus());

	}//end testSuggestRunsForTheSessionUserNotAForgedUserId()

	/**
	 * Terminate without a reason is 400, a draft is 409, with a reason is 200.
	 *
	 * @return void
	 */
	public function testTerminateAnswers(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);
		$draft = $this->store->seed(['title' => 'D', 'status' => 'draft']);

		$this->assertSame(400, $this->controller->terminate(id: $active)->getStatus());
		$this->assertSame(409, $this->controller->terminate(id: $draft, reason: 'x')->getStatus());
		$done = $this->controller->terminate(id: $active, reason: 'Opgezegd');
		$this->assertSame(200, $done->getStatus());
		$this->assertSame('terminated', $done->getData()['status']);

	}//end testTerminateAnswers()

	/**
	 * Renewal answers both contracts.
	 *
	 * @return void
	 */
	public function testRenewAnswersBothContracts(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);

		$data = $this->controller->renew(id: $active)->getData();

		$this->assertSame('renewed', $data['contract']['status']);
		$this->assertSame('draft', $data['successor']['status']);

	}//end testRenewAnswersBothContracts()

	/**
	 * A signing request the caller cannot read is 404 on a contract they can; no id is 400.
	 *
	 * @return void
	 */
	public function testLinkSigningAnswers(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);

		$this->assertSame(400, $this->controller->linkSigning(id: $active)->getStatus());
		$this->assertSame(404, $this->controller->linkSigning(id: $active, signingRequestId: 'someone-elses')->getStatus());
		$this->assertSame([], $this->store->writes);

	}//end testLinkSigningAnswers()

	/**
	 * The parties of a readable contract, with the stored name when no contact answers.
	 *
	 * @return void
	 */
	public function testPartiesAnswers(): void {
		$uuid = $this->store->seed(['title' => 'A', 'status' => 'draft', 'parties' => [['role' => 'opdrachtgever', 'displayName' => 'Gemeente Demostad']]]);

		$data = $this->controller->parties(id: $uuid)->getData();

		$this->assertSame('Gemeente Demostad', $data[0]['displayName']);
		$this->assertFalse($data[0]['linked']);

	}//end testPartiesAnswers()

	/**
	 * A controller whose signing service throws the given error.
	 *
	 * @param \Throwable $error What getRequest throws.
	 *
	 * @return ContractController
	 */
	private function controllerWithFailingSigning(\Throwable $error): ContractController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$signing = $this->createMock(SigningService::class);
		$signing->method('getRequest')->willThrowException($error);
		$suggestions = new ContractTermSuggestionService(
			repository: $this->store,
			text: new ContractDocumentText(rootFolder: $this->createMock(IRootFolder::class)),
			appConfig: $this->createMock(IAppConfig::class)
		);
		$logger = $this->createMock(LoggerInterface::class);
		if ($error instanceof \InvalidArgumentException === false) {
			$logger->expects($this->once())->method('error')->with('Contract action failed', $this->anything());
		}

		return new ContractController(
			terms: new ContractTerms(suggestions: $suggestions, parties: new ContractParties(contacts: $this->createMock(IManager::class))),
			request: $this->createMock(IRequest::class),
			contracts: new ContractService(repository: $this->store),
			userSession: $session,
			logger: $logger,
			signingLink: new ContractSigningLink(contracts: $this->store, signing: $signing, userSession: $session)
		);

	}//end controllerWithFailingSigning()

	/**
	 * A refusal with a status outside 400/404/409/422 answers 400 with its message.
	 *
	 * @return void
	 */
	public function testAnOddRefusalCodeAnswersBadRequest(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);

		$response = $this->controllerWithFailingSigning(new \InvalidArgumentException('odd', 418))
			->linkSigning(id: $active, signingRequestId: 'req-1');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'odd'], $response->getData());

	}//end testAnOddRefusalCodeAnswersBadRequest()

	/**
	 * Anything else is logged and answers 500 without its message.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureAnswers500(): void {
		$active = $this->store->seed(['title' => 'A', 'status' => 'active']);

		$response = $this->controllerWithFailingSigning(new \LogicException('secret detail'))
			->linkSigning(id: $active, signingRequestId: 'req-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'failed'], $response->getData());
		$this->assertSame([], $this->store->writes);

	}//end testAnUnexpectedFailureAnswers500()
}//end class
