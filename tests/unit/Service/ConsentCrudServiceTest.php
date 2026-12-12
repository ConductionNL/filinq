<?php

/**
 * Unit tests for ConsentCrudService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Kernel\ConsentUpdate;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\SettingsService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ConsentCrudService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ConsentCrudServiceTest extends TestCase {

	/**
	 * @var ConsentCrudService
	 */
	private ConsentCrudService $service;

	/**
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $mockSettingsService;

	/**
	 * @var ConsentService|MockObject
	 */
	private ConsentService|MockObject $mockConsentService;

	/**
	 * Mock logger — promoted from a local variable to a property so the
	 * server-field-strip tests (PR #147 fifth-pass) can assert on its
	 * warning() calls.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockSettingsService = $this->createMock(SettingsService::class);
		$this->mockConsentService = $this->createMock(ConsentService::class);
		$this->mockLogger = $this->createMock(LoggerInterface::class);

		$this->service = new ConsentCrudService(
			$this->mockSettingsService,
			$this->mockConsentService,
			$this->mockLogger
		);

	}//end setUp()

	/**
	 * A consent OpenRegister cannot find for the caller (another
	 * organisation's, or none) is not found, not a failure.
	 *
	 * @return void
	 */
	public function testGetConsentAnswersNullWhenOpenRegisterFindsNothing(): void {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('find')->willThrowException(new DoesNotExistException('not found in any magic table'));
		$this->mockSettingsService->method('getObjectService')->willReturn($objectService);

		$this->assertNull(actual: $this->service->getConsent(consentId: 'c-of-b', register: 'reg-1', schema: 'schema-1'));

	}//end testGetConsentAnswersNullWhenOpenRegisterFindsNothing()

	/**
	 * Test getConsentConfig returns null when not configured
	 *
	 * @return void
	 */
	public function testGetConsentConfigReturnsNullWhenNotConfigured(): void {
		$this->mockSettingsService->method('getAllSettings')
			->willReturn(
				[
					'configuration' => [
						'publicationConsent_register' => '',
						'publicationConsent_schema' => '',
					],
				]
			);

		$result = $this->service->getConsentConfig();
		$this->assertNull($result);

	}//end testGetConsentConfigReturnsNullWhenNotConfigured()

	/**
	 * Test getConsentConfig returns config when configured
	 *
	 * @return void
	 */
	public function testGetConsentConfigReturnsConfigWhenConfigured(): void {
		$this->mockSettingsService->method('getAllSettings')
			->willReturn(
				[
					'configuration' => [
						'publicationConsent_register' => 'reg-1',
						'publicationConsent_schema' => 'schema-1',
					],
				]
			);

		$result = $this->service->getConsentConfig();
		$this->assertNotNull($result);
		$this->assertEquals('reg-1', $result['register']);
		$this->assertEquals('schema-1', $result['schema']);

	}//end testGetConsentConfigReturnsConfigWhenConfigured()

	/**
	 * Test createFromRequest delegates to ConsentService with only the three
	 * documented fields (documentId, entityType, entityText) — no $extra.
	 *
	 * @return void
	 */
	public function testCreateFromRequestDelegatesToConsentService(): void {
		$expected = ['id' => 'uuid-1', 'consentStatus' => 'pending'];
		$this->mockConsentService->expects($this->once())
			->method('createConsentRequest')
			->with('doc-1', 'PERSON', 'Jan de Vries', 'reg-1', 'schema-1')
			->willReturn($expected);

		$result = $this->service->createFromRequest(
			['documentId' => 'doc-1', 'entityType' => 'PERSON', 'entityText' => 'Jan de Vries'],
			'reg-1',
			'schema-1'
		);

		$this->assertEquals($expected, $result);

	}//end testCreateFromRequestDelegatesToConsentService()

	/**
	 * Extra request fields (e.g. consentStatus, publicationDecision, userId)
	 * must be dropped before the record is written — callers must not be able
	 * to force internal state at creation time (finding #290b).
	 *
	 * The mock asserts that createConsentRequest is called WITHOUT any extra
	 * fields, regardless of what the caller sends.
	 *
	 * @return void
	 */
	public function testCreateFromRequestDropsExtraFields(): void {
		$expected = ['id' => 'uuid-2', 'consentStatus' => 'pending'];

		// The mock must be called with only the three positional args + register + schema.
		// No extra $extra array should be forwarded.
		$this->mockConsentService->expects($this->once())
			->method('createConsentRequest')
			->with('doc-2', 'ORGANISATION', 'Gemeente Amsterdam', 'reg-1', 'schema-1')
			->willReturn($expected);

		$result = $this->service->createFromRequest(
			[
				'documentId' => 'doc-2',
				'entityType' => 'ORGANISATION',
				'entityText' => 'Gemeente Amsterdam',
				// These extra fields must be silently dropped (finding #290b).
				'consentStatus' => 'granted',
				'publicationDecision' => 'approved',
				'userId' => 'attacker',
				'_route' => 'some.route',
				'_method' => 'POST',
			],
			'reg-1',
			'schema-1'
		);

		$this->assertEquals($expected, $result);

	}//end testCreateFromRequestDropsExtraFields()

	/**
	 * Test getConsentsByDocument delegates to ConsentService
	 *
	 * @return void
	 */
	public function testGetConsentsByDocumentDelegatesToConsentService(): void {
		$expected = [['id' => '1'], ['id' => '2']];
		$this->mockConsentService->expects($this->once())
			->method('getConsentsByDocument')
			->with('doc-1', 'reg-1', 'schema-1')
			->willReturn($expected);

		$result = $this->service->getConsentsByDocument('doc-1', 'reg-1', 'schema-1');
		$this->assertCount(2, $result);

	}//end testGetConsentsByDocumentDelegatesToConsentService()

	/**
	 * Regression lock for PR #147 fifth-pass blocker — HTTP-input
	 * boundary defense. The CrudService MUST strip server-controlled
	 * fields from `$extra` before forwarding to `ConsentService`, AND
	 * MUST log a structured security warning naming the stripped
	 * keys (so probing attempts are visible in the audit stream).
	 *
	 * ADR-005: the log payload MUST NOT echo the attacker-supplied
	 * VALUES — only the keys. The test asserts this explicitly.
	 *
	 * @return void
	 */
	public function testCreateFromRequestStripsServerControlledFields(): void {
		$this->mockLogger->expects($this->once())
			->method('warning')
			->willReturnCallback(
				callback: function (string $message, array $context): void {
					$this->assertStringContainsString(needle: 'stripped', haystack: $message);
					$this->assertArrayHasKey(key: 'strippedKeys', array: $context);
					$this->assertContains(needle: 'policyMatch', haystack: $context['strippedKeys']);
					$this->assertContains(needle: 'matchKind', haystack: $context['strippedKeys']);
					// ADR-005: values MUST NOT appear in the log payload.
					$jsonContext = json_encode($context);
					$this->assertStringNotContainsString(needle: 'attacker-supplied-uuid', haystack: (string)$jsonContext);
					$this->assertStringNotContainsString(needle: 'standing_consent', haystack: (string)$jsonContext);
				}
			);

		// The downstream call MUST receive an $extra WITHOUT the server-
		// controlled fields (here: empty, since the input only carried
		// server-controlled fields and the framework keys).
		$this->mockConsentService->expects($this->once())
			->method('createConsentRequest')
			->with('doc-1', 'PERSON', 'Jan de Vries', 'reg-1', 'schema-1', [])
			->willReturn(['id' => 'uuid-1']);

		$this->service->createFromRequest(
			[
				'documentId' => 'doc-1',
				'entityType' => 'PERSON',
				'entityText' => 'Jan de Vries',
				// Injection attempt.
				'policyMatch' => 'attacker-supplied-uuid',
				'matchKind' => 'standing_consent',
				'consentStatus' => 'consent_given',
				'publicationDecision' => 'publish_with_consent',
				'notificationStatus' => 'skipped',
				'objectionDeadline' => null,
			],
			'reg-1',
			'schema-1'
		);

	}//end testCreateFromRequestStripsServerControlledFields()

	/**
	 * Legitimate `$extra` carrying only non-server-controlled fields
	 * (e.g. `consentScope`) MUST pass through to ConsentService
	 * unchanged. The strip MUST NOT over-reach.
	 *
	 * @return void
	 */
	public function testCreateFromRequestForwardsLegitimateExtraFields(): void {
		$this->mockLogger->expects($this->never())->method('warning');

		$this->mockConsentService->expects($this->once())
			->method('createConsentRequest')
			->with('doc-1', 'PERSON', 'Jan de Vries', 'reg-1', 'schema-1', ['consentScope' => 'limited'])
			->willReturn(['id' => 'uuid-1']);

		$this->service->createFromRequest(
			[
				'documentId' => 'doc-1',
				'entityType' => 'PERSON',
				'entityText' => 'Jan de Vries',
				'consentScope' => 'limited',
			],
			'reg-1',
			'schema-1'
		);

	}//end testCreateFromRequestForwardsLegitimateExtraFields()

	/**
	 * A status update hands the consent service the record and payload as one
	 * update, and the session user as its own argument: a user id inside the
	 * payload stays payload and never becomes the acting user.
	 *
	 * @return void
	 */
	public function testUpdateConsentStatusPassesTheSessionUserApart(): void {
		$user = $this->createMock(IUser::class);
		$data = ['consentStatus' => 'consent_withdrawn', 'actor' => 'mallory'];
		$this->mockConsentService->expects($this->once())
			->method('validateAndUpdateConsent')
			->with(new ConsentUpdate(consentId: 'c-1', register: 'reg-1', schema: 'schema-1', data: $data), $this->identicalTo($user))
			->willReturn(['id' => 'c-1']);

		$this->assertSame(['id' => 'c-1'], $this->service->updateConsentStatus('c-1', 'reg-1', 'schema-1', $data, $user));

	}//end testUpdateConsentStatusPassesTheSessionUserApart()


	/**
	 * Listing scopes the query to the owner when one is given and flattens
	 * serialisable objects and plain rows alike.
	 *
	 * @return void
	 */
	public function testListConsentsScopesToOwnerAndFlattensResults(): void {
		$serialisable = new class () implements \JsonSerializable {
			/**
			 * Serialise.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'c-1'];
			}
		};
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->expects($this->once())
			->method('searchObjects')
			->with(['@self' => ['register' => 'reg-1', 'schema' => 'schema-1', 'owner' => 'alice']])
			->willReturn([$serialisable, ['id' => 'c-2']]);
		$this->mockSettingsService->method('getObjectService')->willReturn($objectService);

		$this->assertSame(
			[['id' => 'c-1'], ['id' => 'c-2']],
			$this->service->listConsents(register: 'reg-1', schema: 'schema-1', ownerUid: 'alice')
		);

	}//end testListConsentsScopesToOwnerAndFlattensResults()

	/**
	 * Without an owner the listing is not owner-scoped.
	 *
	 * @return void
	 */
	public function testListConsentsWithoutOwnerIsUnscoped(): void {
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->expects($this->once())
			->method('searchObjects')
			->with(['@self' => ['register' => 'reg-1', 'schema' => 'schema-1']])
			->willReturn([]);
		$this->mockSettingsService->method('getObjectService')->willReturn($objectService);

		$this->assertSame([], $this->service->listConsents(register: 'reg-1', schema: 'schema-1'));

	}//end testListConsentsWithoutOwnerIsUnscoped()

	/**
	 * getConsent answers null for a null find, the serialised object for an
	 * entity, and the array cast for a plain row.
	 *
	 * @return void
	 */
	public function testGetConsentMapsFindResults(): void {
		$serialisable = new class () implements \JsonSerializable {
			/**
			 * Serialise.
			 *
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'c-9'];
			}
		};
		$objectService = $this->createMock(originalClassName: ObjectService::class);
		$objectService->method('find')->willReturnOnConsecutiveCalls(null, $serialisable, ['id' => 'row']);
		$this->mockSettingsService->method('getObjectService')->willReturn($objectService);

		$this->assertNull($this->service->getConsent(consentId: 'a', register: 'r', schema: 's'));
		$this->assertSame(['id' => 'c-9'], $this->service->getConsent(consentId: 'b', register: 'r', schema: 's'));
		$this->assertSame(['id' => 'row'], $this->service->getConsent(consentId: 'c', register: 'r', schema: 's'));

	}//end testGetConsentMapsFindResults()
}//end class
