<?php

/**
 * Tests for the consent overview controller.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 * @copyright 2026 Conduction B.V.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use Exception;
use OCA\Filinq\Controller\ConsentOverviewController;
use OCA\Filinq\Service\ConsentAccess;
use OCA\Filinq\Service\ConsentCrudService;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The rows and key figures endpoint of the Consent page.
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 */
class ConsentOverviewControllerTest extends TestCase {
	/**
	 * The consent store.
	 *
	 * @var ConsentCrudService|MockObject
	 */
	private ConsentCrudService|MockObject $crud;

	/**
	 * Group membership, for the officer check.
	 *
	 * @var IGroupManager|MockObject
	 */
	private IGroupManager|MockObject $groups;

	/**
	 * Set up the consent store and group manager.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->crud   = $this->createMock(ConsentCrudService::class);
		$this->groups = $this->createMock(IGroupManager::class);

	}//end setUp()

	/**
	 * Refused: nobody signed in answers 401 and never reads the configuration.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsRefused(): void {
		$this->crud->expects($this->never())->method('getConsentConfig');

		$this->assertSame(401, $this->controller(null)->index()->getStatus());

	}//end testNobodySignedInIsRefused()

	/**
	 * Refused: a signed-in caller without a configured register gets the 400.
	 *
	 * @return void
	 */
	public function testMissingConfigurationIs400(): void {
		$this->crud->method('getConsentConfig')->willReturn(null);

		$this->assertSame(400, $this->controller('owner')->index()->getStatus());

	}//end testMissingConfigurationIs400()

	/**
	 * Allowed, scoped: the caller sees their own document records and their figures.
	 *
	 * @return void
	 */
	public function testAnswersTheCallersOwnRecordsWithFigures(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->willReturn(false);
		$this->groups->method('isInGroup')->willReturn(false);
		$this->crud->expects($this->once())->method('listConsents')->with('r', 's', 'owner')->willReturn(
			[
				['id' => 1, 'consentStatus' => 'pending'],
				['id' => 2, 'consentStatus' => 'consent_given', 'scope' => 'entity'],
			]
		);

		$data = $this->controller('owner')->index()->getData();

		$this->assertSame([['id' => 1, 'consentStatus' => 'pending', 'policyFlag' => '']], $data['results']);
		$this->assertSame(['total' => 1, 'pending' => 1, 'approved' => 0, 'objected' => 0], $data['stats']);

	}//end testAnswersTheCallersOwnRecordsWithFigures()

	/**
	 * Each figure counts its own status; other statuses only add to the total.
	 *
	 * @return void
	 */
	public function testCountsEachStatusOnItsOwn(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->crud->method('listConsents')->willReturn(
			[
				['consentStatus' => 'pending'],
				['consentStatus' => 'pending'],
				['consentStatus' => 'consent_given'],
				['consentStatus' => 'objection_received'],
				['consentStatus' => 'no_response'],
				['consentStatus' => 'anonymized', 'scope' => 'document'],
				[],
			]
		);

		$stats = $this->controller('boss')->index()->getData()['stats'];

		$this->assertSame(['total' => 7, 'pending' => 2, 'approved' => 1, 'objected' => 1], $stats);

	}//end testCountsEachStatusOnItsOwn()

	/**
	 * A record the entity policy pre-empted is marked, the others are not.
	 *
	 * @return void
	 */
	public function testMarksPolicyPreEmptedRecords(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->crud->method('listConsents')->willReturn(
			[
				['id' => 'a', 'policyMatch' => ['ruleUuid' => 'r1']],
				['id' => 'b', 'policyMatch' => null],
				['id' => 'c'],
			]
		);

		$rows = $this->controller('boss')->index()->getData()['results'];

		$this->assertSame(['policy', '', ''], array_column($rows, 'policyFlag'));

	}//end testMarksPolicyPreEmptedRecords()

	/**
	 * An empty list answers empty rows and zero figures.
	 *
	 * @return void
	 */
	public function testAnEmptyListAnswersZeros(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->crud->method('listConsents')->willReturn([]);

		$this->assertSame(
			['results' => [], 'stats' => ['total' => 0, 'pending' => 0, 'approved' => 0, 'objected' => 0]],
			$this->controller('boss')->index()->getData()
		);

	}//end testAnEmptyListAnswersZeros()

	/**
	 * Allowed, unscoped: an administrator lists every record.
	 *
	 * @return void
	 */
	public function testAnAdministratorIsNotScoped(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->with('boss')->willReturn(true);
		$this->crud->expects($this->once())->method('listConsents')->with('r', 's', null)->willReturn([]);

		$this->assertSame(200, $this->controller('boss')->index()->getStatus());

	}//end testAnAdministratorIsNotScoped()

	/**
	 * A failed read answers 500 with a generic message.
	 *
	 * @return void
	 */
	public function testAFailedReadAnswers500(): void {
		$this->crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$this->groups->method('isAdmin')->willReturn(true);
		$this->crud->method('listConsents')->willThrowException(new Exception('down'));

		$response = $this->controller('boss')->index();

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Failed to list consents'], $response->getData());

	}//end testAFailedReadAnswers500()

	/**
	 * The controller with this user signed in, or nobody.
	 *
	 * @param string|null $uid The signed-in user, or null.
	 *
	 * @return ConsentOverviewController
	 */
	private function controller(?string $uid): ConsentOverviewController {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		return new ConsentOverviewController(
			'filinq',
			$this->createMock(IRequest::class),
			new ConsentAccess(userSession: $session, groupManager: $this->groups),
			$this->crud,
			$l10n,
			$this->createMock(LoggerInterface::class),
			$session
		);

	}//end controller()
}//end class
