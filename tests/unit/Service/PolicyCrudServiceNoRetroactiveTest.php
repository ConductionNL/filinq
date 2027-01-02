<?php

/**
 * A new prohibition changes nothing that was already published
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-new-prohibition-does-not-republish-past-documents
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\PolicyCrudService;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Adding a prohibition writes that one rule. It does not read, save or delete
 * any other record, so the published documents and their consent records stay as they were.
 */
#[CoversClass(PolicyCrudService::class)]
#[UsesClass(SettingsService::class)]
#[UsesClass(\OCA\Filinq\Service\PolicyPermissionGate::class)]
#[UsesClass(\OCA\Filinq\Service\RegisterOptions::class)]
class PolicyCrudServiceNoRetroactiveTest extends TestCase {

	/**
	 * OpenRegister object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * Consent service.
	 *
	 * @var ConsentService&MockObject
	 */
	private ConsentService&MockObject $consentService;

	/**
	 * Build the service under test for an administrator.
	 *
	 * @return PolicyCrudService
	 */
	private function service(): PolicyCrudService {
		$this->objectService  = $this->createMock(ObjectService::class);
		$this->consentService = $this->createMock(ConsentService::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objectService);

		return new PolicyCrudService(
			$settings,
			$this->consentService,
			$groupManager,
			$userSession,
			$this->createMock(LoggerInterface::class)
		);

	}//end service()

	/**
	 * A saved prohibition as OpenRegister returns it.
	 *
	 * @return ObjectEntity
	 */
	private function saved(): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(['entityText' => 'Jan Janssen', 'active' => true]);
		return $entity;

	}//end saved()

	/**
	 * Creating a prohibition for "Jan Janssen" saves that one rule and touches no consent
	 * record and no published document: no second save, no delete, no search over existing records.
	 *
	 * @return void
	 */
	public function testANewProhibitionWritesOnlyTheRule(): void {
		$service = $this->service();

		$this->objectService->expects($this->once())
			->method('saveObject')
			->with(...LegacyObjectArgs::with(method: 'saveObject', expected: [
				'object' => ['entityText' => 'Jan Janssen', 'active' => true],
				'register' => 'filinq',
				'schema' => 'publicationProhibition',
			]))
			->willReturn($this->saved());
		$this->objectService->expects($this->never())->method('deleteObject');
		$this->objectService->expects($this->never())->method('searchObjectsBySlug');
		$this->consentService->expects($this->never())->method($this->anything());

		$result = $service->createProhibition(['entityText' => 'Jan Janssen']);

		$this->assertSame(['entityText' => 'Jan Janssen', 'active' => true], $result);

	}//end testANewProhibitionWritesOnlyTheRule()
}//end class
