<?php

/**
 * Unit tests for ConsentUpdateHandler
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

use OCA\Filinq\Service\ConsentStatusChange;
use OCA\Filinq\Service\ConsentUpdateHandler;
use OCA\Filinq\Service\RegisterObjectRef;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Unit tests for ConsentUpdateHandler
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ConsentUpdateHandlerTest extends TestCase {

	/**
	 * Handler under test.
	 *
	 * @var ConsentUpdateHandler
	 */
	private ConsentUpdateHandler $handler;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Mock DI container.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * Mock app manager.
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->mockContainer = $this->createMock(originalClassName: ContainerInterface::class);
		$this->mockAppManager = $this->createMock(originalClassName: IAppManager::class);

		$this->handler = new ConsentUpdateHandler(
			logger: $this->mockLogger,
			objects: new \OCA\Filinq\Service\DocumentObjectServiceResolver($this->mockContainer, $this->mockAppManager)
		);

	}//end setUp()

	/**
	 * Test updateConsentStatus throws when OpenRegister not installed
	 *
	 * @return void
	 */
	public function testUpdateConsentStatusThrowsWhenNotInstalled(): void {
		$this->expectException(exception: \Exception::class);
		$this->expectExceptionMessage(message: 'Failed to update consent status');

		$this->mockAppManager->method('getInstalledApps')
			->willReturn([]);

		$this->handler->updateConsentStatus(consent: new RegisterObjectRef(id: 'uuid-1', register: 'reg-1', schema: 'sch-1'), change: new ConsentStatusChange(data: ['status' => 'granted']));

	}//end testUpdateConsentStatusThrowsWhenNotInstalled()

	/**
	 * Test getConsentsByDocument throws when OpenRegister not installed
	 *
	 * @return void
	 */
	public function testGetConsentsByDocumentThrowsWhenNotInstalled(): void {
		$this->expectException(exception: \Exception::class);
		$this->expectExceptionMessage(message: 'Failed to get consents for document');

		$this->mockAppManager->method('getInstalledApps')
			->willReturn([]);

		$this->handler->getConsentsByDocument('doc-1', 'reg-1', 'sch-1');

	}//end testGetConsentsByDocumentThrowsWhenNotInstalled()

	/**
	 * Test handler can be instantiated
	 *
	 * @return void
	 */
	public function testCanBeInstantiated(): void {
		$this->assertInstanceOf(expected: ConsentUpdateHandler::class, actual: $this->handler);

	}//end testCanBeInstantiated()

	/**
	 * Invoke the private `guardPolicyPreemptedTransition` method via reflection.
	 *
	 * The guard is private because nothing outside the handler should
	 * call it directly — but unit-testing its branch table is the
	 * tightest way to lock down the PR #147 Thread B regression
	 * (the matchKind-driven standing-consent carve-out).
	 *
	 * @param array<string, mixed> $existing Current record state.
	 * @param array<string, mixed> $data Proposed update.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the guard rejects the update.
	 */
	private function invokeGuard(array $existing, array $data): void {
		$ref = new \ReflectionClass($this->handler);
		$method = $ref->getMethod('guardPolicyPreemptedTransition');
		$method->setAccessible(true);
		$method->invoke($this->handler, $existing, $data);

	}//end invokeGuard()

	/**
	 * Invoke the private `guardServerControlledFields` method via
	 * reflection. This is the always-on immutability gate that runs
	 * ahead of `guardPolicyPreemptedTransition` in `updateConsentStatus`
	 * — see PR #147 sixth-pass review for why splitting the two guards
	 * was necessary.
	 *
	 * @param array<string, mixed> $existing Current record state.
	 * @param array<string, mixed> $data Proposed update.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When the guard rejects the update.
	 */
	private function invokeServerControlledGuard(array $existing, array $data): void {
		$ref = new \ReflectionClass($this->handler);
		$method = $ref->getMethod('guardServerControlledFields');
		$method->setAccessible(true);
		$method->invoke($this->handler, $existing, $data);

	}//end invokeServerControlledGuard()

	/**
	 * Standing-consent carve-out fires when matchKind is the persisted
	 * 'standing_consent' marker and the operator flips publicationDecision
	 * only. This is the PR #147 Thread B regression case: pre-fix the
	 * guard read $existing['matchKind'] which was never persisted by
	 * ConsentService::buildConsentData, so the carve-out never fired
	 * and the override was 400-locked.
	 *
	 * @return void
	 */
	public function testStandingConsentCarveOutAllowsPublicationDecisionOverride(): void {
		$existing = [
			'policyMatch' => 'sc-uuid-1',
			'matchKind' => 'standing_consent',
			'consentStatus' => 'consent_given',
			'publicationDecision' => 'publish_with_consent',
		];
		$data = [
			'publicationDecision' => 'anonymize',
		];

		// Should NOT throw — the standing-consent carve-out permits the
		// operator override on publicationDecision while consentStatus is
		// preserved.
		$this->invokeGuard(existing: $existing, data: $data);

		// Reflection-invoke returns void; the absence of a thrown
		// exception is the assertion. Anchor it explicitly so PHPUnit
		// records a positive assertion.
		$this->addToAssertionCount(count: 1);

	}//end testStandingConsentCarveOutAllowsPublicationDecisionOverride()

	/**
	 * Prohibition match locks both consentStatus AND publicationDecision —
	 * the carve-out MUST NOT fire when matchKind is 'prohibition'.
	 *
	 * @return void
	 */
	public function testProhibitionMatchRejectsPublicationDecisionOverride(): void {
		$existing = [
			'policyMatch' => 'pro-uuid-1',
			'matchKind' => 'prohibition',
			'consentStatus' => 'anonymized',
			'publicationDecision' => 'anonymize',
		];
		$data = [
			'publicationDecision' => 'publish',
		];

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->invokeGuard(existing: $existing, data: $data);

	}//end testProhibitionMatchRejectsPublicationDecisionOverride()

	/**
	 * Records without a `policyMatch` are not policy-pre-empted; the
	 * consent-status guard returns early and the
	 * consentStatus / publicationDecision update flows through. The
	 * server-controlled-fields guard still applies — see
	 * `testUnmatchedRecordRejectsServerControlledFieldInjection` for
	 * the regression lock on the sixth-pass bypass.
	 *
	 * @return void
	 */
	public function testNoPolicyMatchAllowsConsentStatusTransition(): void {
		$existing = [
			'policyMatch' => null,
			'matchKind' => null,
			'consentStatus' => 'pending',
			'publicationDecision' => 'pending',
		];
		$data = [
			'consentStatus' => 'consent_given',
			'publicationDecision' => 'publish',
		];

		$this->invokeGuard(existing: $existing, data: $data);
		$this->addToAssertionCount(count: 1);

	}//end testNoPolicyMatchAllowsConsentStatusTransition()

	/**
	 * Regression lock for the PR #147 sixth-pass blocker
	 * (discussion_r3289219546). A PATCH that fabricates
	 * `policyMatch` + `matchKind` on a vanilla record (policyMatch:
	 * null, default WOO-objection state) was slipping past the
	 * `if ($existingMatch === null) return` early-return inside
	 * `guardPolicyPreemptedTransition` — because the foreach
	 * immutability check sat AFTER that early-return.
	 *
	 * Splitting the guards (server-controlled fields now run as
	 * `guardServerControlledFields` ahead of the consent-status lock)
	 * closes the hole on both the matched and unmatched branches.
	 * This test exercises the unmatched branch end-to-end.
	 *
	 * @return void
	 */
	public function testUnmatchedRecordRejectsServerControlledFieldInjection(): void {
		$existing = [
			'policyMatch' => null,
			'matchKind' => null,
			'consentStatus' => 'pending',
			'publicationDecision' => 'pending',
			'objectionDeadline' => '2026-06-20T00:00:00+00:00',
		];
		$data = [
			'policyMatch' => 'sc-uuid-attacker-picked',
			'matchKind' => 'standing_consent',
			'consentStatus' => 'consent_given',
			'publicationDecision' => 'publish_with_consent',
			'objectionDeadline' => null,
		];

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/(matchKind|policyMatch) is server-controlled/');
		$this->invokeServerControlledGuard(existing: $existing, data: $data);

	}//end testUnmatchedRecordRejectsServerControlledFieldInjection()

	/**
	 * Symmetric to the above — a PATCH carrying ONLY `policyMatch`
	 * (no consentStatus / publicationDecision) on a `policyMatch:
	 * null` record must still be rejected. Without the split-guard
	 * fix the foreach immutability check was unreachable on this
	 * branch.
	 *
	 * @return void
	 */
	public function testUnmatchedRecordRejectsPolicyMatchInjection(): void {
		$existing = [
			'policyMatch' => null,
			'matchKind' => null,
			'consentStatus' => 'pending',
			'publicationDecision' => 'pending',
		];
		$data = [
			'policyMatch' => 'pro-uuid-attacker-picked',
		];

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/policyMatch is server-controlled/');
		$this->invokeServerControlledGuard(existing: $existing, data: $data);

	}//end testUnmatchedRecordRejectsPolicyMatchInjection()

	/**
	 * Regression lock for the PR #147 fourth-pass blocker — step 1 of the
	 * 2-step prohibition-lock bypass. A PUT carrying ONLY `matchKind`
	 * (no consentStatus / publicationDecision change) would otherwise
	 * slip past the both-fields-false early-return and the downstream
	 * `array_merge` would corrupt the server-controlled field. The guard
	 * must reject the mutation before any merge can happen, regardless
	 * of whether other update fields are present.
	 *
	 * @return void
	 */
	public function testProhibitionMatchKindMutationRejected(): void {
		$existing = [
			'policyMatch' => 'pro-uuid-1',
			'matchKind' => 'prohibition',
			'consentStatus' => 'anonymized',
			'publicationDecision' => 'anonymize',
		];
		$data = [
			'matchKind' => 'standing_consent',
		];

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/matchKind is server-controlled/');
		$this->invokeServerControlledGuard(existing: $existing, data: $data);

	}//end testProhibitionMatchKindMutationRejected()

	/**
	 * Regression lock for the related shape of the same bypass — swapping
	 * `policyMatch` to a different non-empty UUID. The original
	 * clearing-only guard (rejected only `policyMatch: null`) left UUID
	 * swaps open; the broader server-controlled check rejects all
	 * non-equal proposals.
	 *
	 * @return void
	 */
	public function testProhibitionPolicyMatchUuidSwapRejected(): void {
		$existing = [
			'policyMatch' => 'pro-uuid-1',
			'matchKind' => 'prohibition',
			'consentStatus' => 'anonymized',
			'publicationDecision' => 'anonymize',
		];
		$data = [
			'policyMatch' => 'pro-uuid-2',
		];

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/policyMatch is server-controlled/');
		$this->invokeServerControlledGuard(existing: $existing, data: $data);

	}//end testProhibitionPolicyMatchUuidSwapRejected()

	/**
	 * A PUT carrying matchKind / policyMatch values EQUAL to the existing
	 * values is a no-op for those fields. The guard must NOT reject this
	 * — otherwise idempotent clients that re-send the full record state
	 * on every update would break. Only mutations to a different value
	 * are rejected.
	 *
	 * @return void
	 */
	public function testEqualServerControlledValuesAreAllowed(): void {
		$existing = [
			'policyMatch' => 'pro-uuid-1',
			'matchKind' => 'prohibition',
			'consentStatus' => 'anonymized',
			'publicationDecision' => 'anonymize',
		];
		$data = [
			'policyMatch' => 'pro-uuid-1',
			'matchKind' => 'prohibition',
		];

		$this->invokeServerControlledGuard(existing: $existing, data: $data);
		$this->addToAssertionCount(count: 1);

	}//end testEqualServerControlledValuesAreAllowed()

	/**
	 * An officer's consent is saved past the cascade with its event appended.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 * @spec openspec/specs/consent-management/spec.md#scenario-update-consent-status-to-consent-given
	 */
	public function testAConsentChangeIsSavedWithItsEvent(): void {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(['consentStatus' => 'pending', 'notificationStatus' => 'sent', 'policyMatch' => null]);

		$saved = [];
		$objects = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object = [], ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) use (&$saved) {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				$uuid = $options->uuid;
				$saved[] = ['object' => $object, 'rbac' => $_rbac];
				$entity = new \OCA\OpenRegister\Db\ObjectEntity();
				$entity->setObject($object);
				return $entity;
			}
		);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($objects);

		$result = $this->handler->updateConsentStatus(consent: new RegisterObjectRef(id: 'c-1', register: 'filinq', schema: 'publicationConsent'), change: new ConsentStatusChange(data: ['consentStatus' => 'consent_given', 'evidence' => 'Signed form received by post'], actor: 'ingrid'));

		$this->assertSame(expected: 'consent_given', actual: $result['consentStatus']);
		$this->assertSame(expected: 'ingrid', actual: $result['statusEvents'][0]['by']);
		// OpenRegister's cascade applies: the handler passes no bypass flag (multi-tenant-hardening D2).
		$this->assertTrue(condition: $saved[0]['rbac']);

	}//end testAConsentChangeIsSavedWithItsEvent()

	/**
	 * Save a publication decision on a record that got no response, and report what the handler returned and stored.
	 *
	 * @param string $decision The publication decision to set.
	 *
	 * @return array{result: array<string, mixed>, saved: array<int, array<string, mixed>>}
	 */
	private function saveDecisionOnNoResponse(string $decision): array {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(['consentStatus' => 'no_response', 'publicationDecision' => 'pending', 'objectionDeadline' => '2020-01-01T00:00:00+00:00', 'policyMatch' => null]);

		$saved = [];
		$objects = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object = [], ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) use (&$saved) {
				$saved[] = $object;
				$entity = new \OCA\OpenRegister\Db\ObjectEntity();
				$entity->setObject($object);
				return $entity;
			}
		);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($objects);

		$result = $this->handler->updateConsentStatus(
			consent: new RegisterObjectRef(id: 'c-1', register: 'filinq', schema: 'publicationConsent'),
			change: new ConsentStatusChange(data: ['publicationDecision' => $decision], actor: 'ingrid')
		);

		return ['result' => $result, 'saved' => $saved];
	}//end saveDecisionOnNoResponse()

	/**
	 * After the objection deadline, the decision to publish anonymised is saved on a record with no response.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-publication-decision-after-objection-period
	 */
	public function testAnAnonymisedPublicationDecisionIsSavedOnARecordWithNoResponse(): void {
		$done = $this->saveDecisionOnNoResponse(decision: 'publish_anonymized');

		$this->assertSame(expected: 'publish_anonymized', actual: $done['result']['publicationDecision']);
		$this->assertSame(expected: 'no_response', actual: $done['result']['consentStatus']);
		$this->assertCount(1, $done['saved']);
		$this->assertSame(expected: 'publish_anonymized', actual: $done['saved'][0]['publicationDecision']);

	}//end testAnAnonymisedPublicationDecisionIsSavedOnARecordWithNoResponse()

	/**
	 * After the objection deadline, the decision to publish with consent is saved on a record with no response.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-publication-decision-after-objection-period
	 */
	public function testAPublishWithConsentDecisionIsSavedOnARecordWithNoResponse(): void {
		$done = $this->saveDecisionOnNoResponse(decision: 'publish_with_consent');

		$this->assertSame(expected: 'publish_with_consent', actual: $done['result']['publicationDecision']);
		$this->assertCount(1, $done['saved']);
		$this->assertSame(expected: 'publish_with_consent', actual: $done['saved'][0]['publicationDecision']);

	}//end testAPublishWithConsentDecisionIsSavedOnARecordWithNoResponse()

	/**
	 * A consent without evidence is refused with 400 and nothing is saved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function testAConsentWithoutEvidenceIsNotSaved(): void {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(['consentStatus' => 'pending', 'policyMatch' => null]);
		$objects = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($stored);
		$objects->expects($this->never())->method('saveObject');
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($objects);

		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionCode(code: 400);

		$this->handler->updateConsentStatus(consent: new RegisterObjectRef(id: 'c-1', register: 'filinq', schema: 'publicationConsent'), change: new ConsentStatusChange(data: ['consentStatus' => 'consent_given'], actor: 'ingrid'));

	}//end testAConsentWithoutEvidenceIsNotSaved()

	/**
	 * An override-up on a standing-consent match flips only the decision and keeps the consent and its policy link.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 */
	public function testAnOverrideUpOnAStandingConsentMatchKeepsTheConsentAndThePolicyLink(): void {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(
			[
				'scope' => 'document',
				'policyMatch' => 'sc-uuid-1',
				'matchKind' => 'standing_consent',
				'consentStatus' => 'consent_given',
				'publicationDecision' => 'publish_with_consent',
			]
		);

		$saved = [];
		$objects = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($stored);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object = [], ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true) use (&$saved) {
				$saved[] = $object;
				$entity = new \OCA\OpenRegister\Db\ObjectEntity();
				$entity->setObject($object);
				return $entity;
			}
		);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->willReturn($objects);

		$result = $this->handler->updateConsentStatus(
			consent: new RegisterObjectRef(id: 'c-1', register: 'filinq', schema: 'publicationConsent'),
			change: new ConsentStatusChange(data: ['publicationDecision' => 'anonymize'], actor: 'ingrid')
		);

		$this->assertCount(1, $saved);
		$this->assertSame('anonymize', $saved[0]['publicationDecision']);
		$this->assertSame('consent_given', $saved[0]['consentStatus']);
		$this->assertSame('sc-uuid-1', $saved[0]['policyMatch']);
		$this->assertSame('standing_consent', $saved[0]['matchKind']);
		$this->assertSame('anonymize', $result['publicationDecision']);

	}//end testAnOverrideUpOnAStandingConsentMatchKeepsTheConsentAndThePolicyLink()
}//end class
