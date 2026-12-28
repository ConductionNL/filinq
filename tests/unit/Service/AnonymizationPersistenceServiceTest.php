<?php

/**
 * Unit tests for AnonymizationPersistenceService's consent creation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-publication-clearance-anonymise-payload/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Consents carry the contact details given, and a failure is a structured entry.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(AnonymizationPersistenceService::class)]
class AnonymizationPersistenceServiceTest extends TestCase {

	/**
	 * One consent is created with contact details, the next fails and is reported, not thrown.
	 *
	 * @return void
	 */
	public function testConsentsCarryContactsAndFailuresAreReported(): void {
		$crud = $this->createMock(ConsentCrudService::class);
		$crud->method('getConsentConfig')->willReturn(['register' => 'reg', 'schema' => 'consent']);
		$consents = $this->createMock(ConsentService::class);
		$consents->expects($this->exactly(2))->method('createConsentRequest')->willReturnCallback(
			static function (string $documentId, string $entityType, string $entityText, string $register, string $schema, array $extra): array {
				if ($entityText === 'Piet') {
					throw new Exception('register down');
				}

				TestCase::assertSame('99', $documentId);
				TestCase::assertSame(['reg', 'consent', 'PERSON'], [$register, $schema, $entityType]);
				TestCase::assertSame(
					['publicationBases' => ['b1'], 'contactEmail' => 'jan@example.org', 'contactAddress' => 'Straat 1'],
					$extra
				);

				return ['uuid' => 'c-1'];
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Failed to create consent for unredacted entity: register down', $this->arrayHasKey('exception'));

		$service = new AnonymizationPersistenceService(
			logger: $logger,
			locator: $this->createMock(OpenRegisterServiceLocator::class),
			consentCrud: $crud,
			consentService: $consents,
		);

		$result = $service->createConsentsForUnredactedEntities(
			['anonymizedFileId' => 99],
			[
				['entityId' => 'e1', 'entityText' => 'Jan', 'entityType' => 'PERSON', 'publicationBases' => ['b1'], 'contactEmail' => 'jan@example.org', 'contactAddress' => 'Straat 1'],
				['entityId' => 'e2', 'entityText' => 'Piet', 'contactEmail' => ''],
			]
		);

		$this->assertSame(
			[
				['entityId' => 'e1', 'entityText' => 'Jan', 'consentId' => 'c-1', 'consentStatus' => 'pending', 'action' => 'created'],
				['entityId' => 'e2', 'entityText' => 'Piet', 'action' => 'failed', 'error' => 'Consent creation failed.'],
			],
			$result['createdConsents']
		);
	}//end testConsentsCarryContactsAndFailuresAreReported()
}//end class
