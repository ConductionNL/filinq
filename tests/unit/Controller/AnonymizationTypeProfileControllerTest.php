<?php

/**
 * Unit tests for AnonymizationTypeProfileController.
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

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Filinq\Controller\AnonymizationTypeProfileController;
use OCA\Filinq\Kernel\Contracts\AnonymizationProfileServiceInterface;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The per-document-type profile endpoints link and unlink through the profile store.
 */
class AnonymizationTypeProfileControllerTest extends TestCase {

	/**
	 * The profile store.
	 *
	 * @var AnonymizationProfileServiceInterface&MockObject
	 */
	private AnonymizationProfileServiceInterface&MockObject $profiles;

	/**
	 * A controller over a request with these params.
	 *
	 * @param array<string, mixed> $params   The request params.
	 * @param bool                 $loggedIn Whether a user is in session.
	 *
	 * @return AnonymizationTypeProfileController
	 */
	private function controller(array $params, bool $loggedIn = true): AnonymizationTypeProfileController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $s): string => $s);

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($loggedIn === true ? $this->createMock(IUser::class) : null);

		$this->profiles = $this->createMock(AnonymizationProfileServiceInterface::class);

		return new AnonymizationTypeProfileController(
			request: $request,
			profileService: $this->profiles,
			userSession: $session,
			l10n: $l10n,
			logger: $this->createMock(LoggerInterface::class)
		);

	}//end controller()

	public function testAnonymousCallerGets401AndNothingIsLinkedOrUnlinked(): void {
		$controller = $this->controller(['anonymize' => [], 'keep' => []], loggedIn: false);
		$this->profiles->expects($this->never())->method('saveProfileFor');
		$this->profiles->expects($this->never())->method('removeProfileFor');

		$this->assertSame(401, $controller->save(documentType: 'invoice')->getStatus());
		$this->assertSame(401, $controller->remove(documentType: 'invoice')->getStatus());

	}//end testAnonymousCallerGets401AndNothingIsLinkedOrUnlinked()

	public function testLinksTheTwoListsToTheDocumentType(): void {
		$controller = $this->controller(['anonymize' => ['IBAN'], 'keep' => ['ORG'], 'extra' => 'ignored']);
		$this->profiles->expects($this->once())->method('saveProfileFor')
			->with('invoice', ['anonymize' => ['IBAN'], 'keep' => ['ORG']]);

		$response = $controller->save(documentType: 'invoice');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['message' => 'Profile linked'], $response->getData());

	}//end testLinksTheTwoListsToTheDocumentType()

	public function testARefusedProfileIsA400WithTheReason(): void {
		$controller = $this->controller(['anonymize' => ['IBAN']]);
		$this->profiles->method('saveProfileFor')
			->willThrowException(new InvalidArgumentException('A profile needs a document type and both an anonymize and a keep list'));

		$response = $controller->save(documentType: 'invoice');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'A profile needs a document type and both an anonymize and a keep list'], $response->getData());

	}//end testARefusedProfileIsA400WithTheReason()

	public function testAStoreFailureIsA500WithoutItsMessage(): void {
		$controller = $this->controller(['anonymize' => [], 'keep' => []]);
		$this->profiles->method('saveProfileFor')->willThrowException(new RuntimeException('config store down'));
		$this->profiles->method('removeProfileFor')->willThrowException(new RuntimeException('config store down'));

		$saved = $controller->save(documentType: 'invoice');
		$removed = $controller->remove(documentType: 'invoice');

		$this->assertSame(500, $saved->getStatus());
		$this->assertSame(['error' => 'Failed to link profile'], $saved->getData());
		$this->assertSame(500, $removed->getStatus());
		$this->assertSame(['error' => 'Failed to unlink profile'], $removed->getData());

	}//end testAStoreFailureIsA500WithoutItsMessage()

	public function testUnlinksTheDocumentType(): void {
		$controller = $this->controller([]);
		$this->profiles->expects($this->once())->method('removeProfileFor')->with('invoice');

		$response = $controller->remove(documentType: 'invoice');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['message' => 'Profile unlinked'], $response->getData());

	}//end testUnlinksTheDocumentType()
}//end class
