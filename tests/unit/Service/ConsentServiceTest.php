<?php

/**
 * Unit tests for ConsentService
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
 *
 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\PolicyRejectedException;
use OCA\Filinq\Kernel\ConsentUpdate;
use OCA\Filinq\Service\ConsentNotesHelper;
use OCA\Filinq\Service\ConsentPolicyReferentValidator;
use OCA\Filinq\Service\ConsentRecordWriter;
use OCA\Filinq\Service\ConsentScopeValidator;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\ConsentStatusChange;
use OCA\Filinq\Service\ConsentUpdateHandler;
use OCA\Filinq\Service\ObjectionDeadlineChecker;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\RegisterObjectRef;
use OCA\Filinq\Service\Support\ConsentRecordRules;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCP\App\IAppManager;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Unit tests for ConsentService
 *
 * Covers: delegation wrappers, idempotency on (documentId, entityKey),
 * workflow-state preservation, policyMatch re-evaluation, prohibition
 * rejection, and the validatePublicationConsentData scope rules.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 *
 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
 */
class ConsentServiceTest extends TestCase {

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
	 * Mock app manager (OpenRegister installed by default).
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Mock objection-deadline checker.
	 *
	 * @var ObjectionDeadlineChecker|MockObject
	 */
	private ObjectionDeadlineChecker|MockObject $mockDeadlineChecker;

	/**
	 * Mock update handler.
	 *
	 * @var ConsentUpdateHandler|MockObject
	 */
	private ConsentUpdateHandler|MockObject $mockUpdateHandler;

	/**
	 * Mock consent scope validator.
	 *
	 * @var ConsentScopeValidator|MockObject
	 */
	private ConsentScopeValidator|MockObject $mockScopeValidator;

	/**
	 * Real notes helper (no external deps).
	 *
	 * @var ConsentNotesHelper
	 */
	private ConsentNotesHelper $notesHelper;

	/**
	 * Set up shared mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->mockContainer = $this->createMock(originalClassName: ContainerInterface::class);
		$this->mockAppManager = $this->createMock(originalClassName: IAppManager::class);
		$this->mockDeadlineChecker = $this->createMock(originalClassName: ObjectionDeadlineChecker::class);
		$this->mockUpdateHandler = $this->createMock(originalClassName: ConsentUpdateHandler::class);
		$this->mockScopeValidator = $this->createMock(originalClassName: ConsentScopeValidator::class);
		$this->notesHelper = new ConsentNotesHelper();

		// Default: OpenRegister is installed.
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);

		// Default deadline: 28 days from now.
		$this->mockDeadlineChecker->method('calculateDeadline')->willReturn(new \DateTime('+28 days'));

	}//end setUp()

	// ------------------------------------------------------------------
	// Builder helper
	// ------------------------------------------------------------------

	/**
	 * Build a ConsentService with specific ObjectService and policyMatcher behavior.
	 *
	 * @param array<mixed> $searchResults What searchObjects() returns.
	 * @param array<string, mixed>|null $policyResult What PolicyMatchService::match() returns.
	 * @param IAppManager|null $appManager Override app manager.
	 *
	 * @return array{service: ConsentService, capturedSaveArg: array<string, mixed>|null}
	 */
	private function buildService(
		array $searchResults = [],
		?array $policyResult = null,
		?IAppManager $appManager = null,
	): array {
		$capturedSaveArg = null;

		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->method('searchObjects')->willReturn($searchResults);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$capturedSaveArg): object {
				$capturedSaveArg = $object;
				return $this->buildSavedObject(data: $object);
			}
		);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($objectService);

		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$policyMatcher->method('match')->willReturn($policyResult);

		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter(container: $container, appManager: $appManager)
		);

		return ['service' => $service, 'capturedSaveArg' => &$capturedSaveArg];
	}//end buildService()

	/**
	 * Build the ConsentRecordWriter collaborator over the shared mocks.
	 *
	 * Mirrors, verbatim, the wiring ConsentService performed internally before
	 * the writer became a required constructor dependency, so these tests keep
	 * exercising the real persistence layer against a mocked ObjectService.
	 *
	 * @param ContainerInterface|null $container Override DI container.
	 * @param IAppManager|null $appManager Override app manager.
	 *
	 * @return ConsentRecordWriter
	 */
	private function buildRecordWriter(
		?ContainerInterface $container = null,
		?IAppManager $appManager = null,
	): ConsentRecordWriter {
		$openRegister = new OpenRegisterAccess(apps: ($appManager ?? $this->mockAppManager), container: ($container ?? $this->mockContainer));
		return new ConsentRecordWriter(
			logger: $this->mockLogger,
			openRegister: $openRegister,
			rules: new ConsentRecordRules(
				deadlineChecker: $this->mockDeadlineChecker,
				notesHelper: $this->notesHelper,
				scopeValidator: $this->mockScopeValidator,
				referentValidator: new ConsentPolicyReferentValidator(logger: $this->mockLogger, container: $openRegister->container, appManager: $openRegister->apps)
			)
		);

	}//end buildRecordWriter()

	/**
	 * Build a minimal saved-object stub whose getObject() returns $data.
	 *
	 * @param array<string, mixed> $data Object payload.
	 *
	 * @return object
	 */
	private function buildSavedObject(array $data): object {
		return new class($data) {
			/**
			 * Construct with data.
			 *
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(
				private readonly array $data,
			) {
			}//end __construct()

			/**
			 * Return the data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}//end getObject()
		};

	}//end buildSavedObject()

	// ------------------------------------------------------------------
	// Delegation wrappers
	// ------------------------------------------------------------------

	/**
	 * Test updateConsentStatus delegates to handler
	 *
	 * @return void
	 */
	public function testUpdateConsentStatusDelegates(): void {
		$expected = ['consentStatus' => 'granted'];
		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter()
		);

		$this->mockUpdateHandler->method('updateConsentStatus')
			->with(
				new RegisterObjectRef(id: 'uuid-1', register: 'reg-1', schema: 'sch-1'),
				new ConsentStatusChange(data: ['consentStatus' => 'granted'], actor: 'ingrid')
			)
			->willReturn($expected);

		$result = $service->updateConsentStatus(consentId: 'uuid-1', register: 'reg-1', schema: 'sch-1', data: ['consentStatus' => 'granted'], actor: 'ingrid');
		$this->assertEquals(expected: $expected, actual: $result);

	}//end testUpdateConsentStatusDelegates()

	/**
	 * Test checkObjectionDeadline delegates to checker
	 *
	 * @return void
	 */
	public function testCheckObjectionDeadlineDelegates(): void {
		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter()
		);

		$this->mockDeadlineChecker->method('checkObjectionDeadline')
			->with('uuid-1', 'reg-1', 'sch-1')
			->willReturn(true);

		$result = $service->checkObjectionDeadline(consentId: 'uuid-1', register: 'reg-1', schema: 'sch-1');
		$this->assertTrue(condition: $result);

	}//end testCheckObjectionDeadlineDelegates()

	/**
	 * Test getConsentsByDocument delegates to handler
	 *
	 * @return void
	 */
	public function testGetConsentsByDocumentDelegates(): void {
		$expected = [['documentId' => 'doc-1', 'consentStatus' => 'pending']];
		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter()
		);

		$this->mockUpdateHandler->method('getConsentsByDocument')
			->with('doc-1', 'reg-1', 'sch-1')
			->willReturn($expected);

		$result = $service->getConsentsByDocument(documentId: 'doc-1', register: 'reg-1', schema: 'sch-1');
		$this->assertEquals(expected: $expected, actual: $result);

	}//end testGetConsentsByDocumentDelegates()

	/**
	 * Test createConsentRequest throws when OpenRegister not installed
	 *
	 * @return void
	 */
	public function testCreateConsentRequestThrowsWhenNotInstalled(): void {
		$this->expectException(exception: \Exception::class);
		$this->expectExceptionMessage(message: 'Failed to create consent request');

		// Fresh app manager that reports OR not installed.
		$noOrAppManager = $this->createMock(originalClassName: IAppManager::class);
		$noOrAppManager->method('getInstalledApps')->willReturn([]);

		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter(appManager: $noOrAppManager)
		);

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'John',
			register: 'reg-1',
			schema: 'sch-1'
		);

	}//end testCreateConsentRequestThrowsWhenNotInstalled()

	// ------------------------------------------------------------------
	// Idempotency — Task 6
	// ------------------------------------------------------------------

	/**
	 * New (documentId, entityKey) → creates a new record, wasUpdated=false.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-first-call-creates-a-new-record
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-direct-api-caller-with-unique-key-creates-a-record-as-before
	 */
	public function testCreateConsentRequestCreatesNewRecordWhenNoneExists(): void {
		$bag = $this->buildService(searchResults: []);
		$service = $bag['service'];

		$result = $service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Anneke Jansen',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['entityKey' => 'key-A']
		);

		$this->assertFalse(condition: $result['wasUpdated'], message: 'New record should have wasUpdated=false.');
		$this->assertSame(expected: 'doc-1', actual: $result['documentId']);

	}//end testCreateConsentRequestCreatesNewRecordWhenNoneExists()

	/**
	 * A new consent for a detected person is stored pending, with an objection deadline.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-create-consent-for-a-detected-person
	 */
	public function testANewConsentForADetectedPersonIsStoredPending(): void {
		$bag = $this->buildService(searchResults: []);

		$bag['service']->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Jan de Vries',
			register: 'reg-1',
			schema: 'sch-1'
		);

		$saved = $bag['capturedSaveArg'];
		$this->assertSame(expected: 'doc-1', actual: $saved['documentId']);
		$this->assertSame(expected: 'PERSON', actual: $saved['entityType']);
		$this->assertSame(expected: 'Jan de Vries', actual: $saved['entityText']);
		$this->assertSame(expected: 'pending', actual: $saved['consentStatus']);
		$this->assertSame(expected: 'pending', actual: $saved['notificationStatus']);
		$this->assertSame(expected: 'pending', actual: $saved['publicationDecision']);
		$this->assertArrayHasKey(key: 'objectionDeadline', array: $saved);

	}//end testANewConsentForADetectedPersonIsStoredPending()

	/**
	 * Contact fields in the extra data are merged in and the base consent data is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-create-consent-with-extra-data
	 */
	public function testExtraContactDataIsMergedIntoTheNewConsent(): void {
		$bag = $this->buildService(searchResults: []);

		$bag['service']->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Jan de Vries',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['contactEmail' => 'jan@example.org', 'contactAddress' => 'Dorpsstraat 1, Utrecht']
		);

		$saved = $bag['capturedSaveArg'];
		$this->assertSame(expected: 'jan@example.org', actual: $saved['contactEmail']);
		$this->assertSame(expected: 'Dorpsstraat 1, Utrecht', actual: $saved['contactAddress']);
		$this->assertSame(expected: 'pending', actual: $saved['consentStatus']);
		$this->assertSame(expected: 'pending', actual: $saved['notificationStatus']);
		$this->assertArrayHasKey(key: 'objectionDeadline', array: $saved);

	}//end testExtraContactDataIsMergedIntoTheNewConsent()

	/**
	 * The stored deadline is the one the checker calculates, in ISO 8601 form.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-custom-objection-period
	 */
	public function testTheStoredDeadlineIsTheCalculatedOneInIso8601(): void {
		$deadline = new \DateTime('2027-02-08T10:30:00+00:00');
		$checker = $this->createMock(originalClassName: ObjectionDeadlineChecker::class);
		$checker->expects($this->once())->method('calculateDeadline')->willReturn($deadline);
		$this->mockDeadlineChecker = $checker;
		$bag = $this->buildService(searchResults: []);

		$bag['service']->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Jan de Vries',
			register: 'reg-1',
			schema: 'sch-1'
		);

		$this->assertSame(expected: '2027-02-08T10:30:00+00:00', actual: $bag['capturedSaveArg']['objectionDeadline']);

	}//end testTheStoredDeadlineIsTheCalculatedOneInIso8601()

	/**
	 * Existing (documentId, entityKey) → updates the record, wasUpdated=true.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-re-event-for-the-same-entity-updates-the-existing-record
	 */
	public function testCreateConsentRequestUpdatesExistingRecord(): void {
		$existingData = [
			'documentId' => 'doc-1',
			'entityKey' => 'key-A',
			'scope' => 'document',
			'legalBasis' => 'Old basis',
			'notificationStatus' => 'sent',
			'notificationSentAt' => '2026-04-01T10:00:00Z',
			'consentStatus' => 'pending',
			'publicationDecision' => 'pending',
			'objectionDeadline' => '2026-05-01T10:00:00Z',
		];

		$bag = $this->buildService(searchResults: [$this->buildSavedObject(data: $existingData)]);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$result = $service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Anneke Jansen',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['entityKey' => 'key-A', 'publicationBases' => ['New basis']]
		);

		$this->assertTrue(condition: $result['wasUpdated'], message: 'Re-submit should have wasUpdated=true.');
		$this->assertSame(expected: 'sent', actual: $capturedSaveArg['notificationStatus'] ?? null, message: 'notificationStatus is workflow state and is preserved.');
		$this->assertSame(expected: '2026-04-01T10:00:00Z', actual: $capturedSaveArg['notificationSentAt'] ?? null, message: 'notificationSentAt is preserved.');

	}//end testCreateConsentRequestUpdatesExistingRecord()

	/**
	 * Workflow state (objection fields) is preserved across re-events.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-workflow-state-preserved-across-re-events
	 */
	public function testCreateConsentRequestPreservesWorkflowStateOnUpdate(): void {
		$existingData = [
			'documentId' => 'doc-1',
			'entityKey' => 'key-B',
			'scope' => 'document',
			'consentStatus' => 'objection_received',
			'objectionReceivedAt' => '2026-04-15T12:00:00Z',
			'objectionReason' => 'Privacy concern',
			'notificationStatus' => 'sent',
			'notificationSentAt' => '2026-03-20T08:00:00Z',
			'objectionDeadline' => '2026-04-17T08:00:00Z',
			'publicationDecision' => 'pending',
		];

		$bag = $this->buildService(searchResults: [$this->buildSavedObject(data: $existingData)]);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Karin de Vries',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['entityKey' => 'key-B']
		);

		$this->assertSame(
			expected: 'objection_received',
			actual: $capturedSaveArg['consentStatus'] ?? null,
			message: 'consentStatus must not be reset on re-submit.'
		);
		$this->assertSame(
			expected: '2026-04-15T12:00:00Z',
			actual: $capturedSaveArg['objectionReceivedAt'] ?? null,
			message: 'objectionReceivedAt must not be reset on re-submit.'
		);
		$this->assertSame(
			expected: 'Privacy concern',
			actual: $capturedSaveArg['objectionReason'] ?? null,
			message: 'objectionReason must not be reset on re-submit.'
		);
		$this->assertSame(
			expected: '2026-04-17T08:00:00Z',
			actual: $capturedSaveArg['objectionDeadline'] ?? null,
			message: 'objectionDeadline (WOO timer) must not be reset on re-submit.'
		);

	}//end testCreateConsentRequestPreservesWorkflowStateOnUpdate()

	/**
	 * PolicyMatch is SET on update when previously null and a standing consent now applies.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-policymatch-is-set-on-update-when-newly-applicable
	 */
	public function testPolicyMatchIsSetOnUpdateWhenNewlyApplicable(): void {
		$existingData = [
			'documentId' => 'doc-1',
			'entityKey' => 'key-C',
			'scope' => 'document',
			'policyMatch' => null,
			'consentStatus' => 'pending',
		];

		$standingConsentResult = [
			'uuid' => 'rule-uuid-1',
			'kind' => PolicyMatchService::KIND_STANDING_CONSENT,
			'entityType' => 'PERSON',
			'primaryName' => 'Standing consent rule',
		];

		$bag = $this->buildService(
			searchResults: [$this->buildSavedObject(data: $existingData)],
			policyResult: $standingConsentResult
		);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Kees Bakker',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['entityKey' => 'key-C']
		);

		$this->assertSame(
			expected: 'rule-uuid-1',
			actual: $capturedSaveArg['policyMatch'] ?? null,
			message: 'policyMatch should be SET when previously null and standing consent matches.'
		);
		$this->assertSame(expected: 'pending', actual: $capturedSaveArg['consentStatus'] ?? null, message: 'consentStatus is workflow state and stays unchanged.');

	}//end testPolicyMatchIsSetOnUpdateWhenNewlyApplicable()

	/**
	 * PolicyMatch is NOT cleared on update when no longer matching.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-policymatch-is-not-cleared-on-update-when-no-longer-matching
	 */
	public function testPolicyMatchIsNotClearedOnUpdateWhenNoLongerMatching(): void {
		$existingData = [
			'documentId' => 'doc-1',
			'entityKey' => 'key-D',
			'scope' => 'document',
			'policyMatch' => 'some-existing-uuid',
			'consentStatus' => 'consent_given',
		];

		// No policy match now (rule deactivated).
		$bag = $this->buildService(
			searchResults: [$this->buildSavedObject(data: $existingData)],
			policyResult: null
		);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Pieter Smit',
			register: 'reg-1',
			schema: 'sch-1',
			extra: ['entityKey' => 'key-D']
		);

		$this->assertSame(
			expected: 'some-existing-uuid',
			actual: $capturedSaveArg['policyMatch'] ?? null,
			message: 'policyMatch must not be cleared when the rule no longer matches.'
		);
		$this->assertSame(expected: 'consent_given', actual: $capturedSaveArg['consentStatus'] ?? null, message: 'consentStatus must be preserved.');

	}//end testPolicyMatchIsNotClearedOnUpdateWhenNoLongerMatching()

	/**
	 * A standing-consent match pre-empts the WOO workflow on a brand-new record.
	 *
	 * `consent-management` — "Standing-consent match resolves to existing
	 * 'consent_given' status" — and `entity-publication-policies` — "Standing
	 * consent match short-circuits when no prohibition match" — both require
	 * `consentStatus: consent_given`, `publicationDecision:
	 * publish_with_consent`, `notificationStatus: skipped` and NO objection
	 * deadline. Before the fix `buildNewConsentPayload()` wrote the `pending`
	 * triple plus a computed deadline for EVERY new record, so a matched
	 * standing consent started the very objection clock it must short-circuit.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 * @spec openspec/specs/consent-management/spec.md#scenario-standing-consent-match-resolves-to-existing-consent-given-status
	 */
	public function testStandingConsentMatchPreEmptsTheWooWorkflowOnCreate(): void {
		$standingConsentResult = [
			'uuid' => 'standing-uuid-7',
			'kind' => PolicyMatchService::KIND_STANDING_CONSENT,
			'entityType' => 'PERSON',
			'primaryName' => 'Burgemeester De Vries',
		];

		// No search results => the create branch, not the idempotent update.
		$bag = $this->buildService(policyResult: $standingConsentResult);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-standing-1',
			entityType: 'PERSON',
			entityText: 'Burgemeester De Vries',
			register: 'reg-1',
			schema: 'sch-1'
		);

		$this->assertSame(
			expected: 'consent_given',
			actual: $capturedSaveArg['consentStatus'] ?? null,
			message: 'A standing-consent match must resolve consentStatus to consent_given.'
		);
		$this->assertSame(
			expected: 'publish_with_consent',
			actual: $capturedSaveArg['publicationDecision'] ?? null,
			message: 'A standing-consent match must resolve publicationDecision to publish_with_consent.'
		);
		$this->assertSame(
			expected: 'skipped',
			actual: $capturedSaveArg['notificationStatus'] ?? null,
			message: 'A standing-consent match must skip the WOO notification.'
		);
		$this->assertArrayNotHasKey(
			key: 'objectionDeadline',
			array: $capturedSaveArg,
			message: 'A pre-empted record must carry no objection deadline.'
		);
		$this->assertNull(actual: $capturedSaveArg['notificationSentAt'] ?? null, message: 'A pre-empted record was never notified.');
		$this->assertSame(
			expected: 'standing-uuid-7',
			actual: $capturedSaveArg['policyMatch'] ?? null,
			message: 'policyMatch must reference the matching standing consent.'
		);

	}//end testStandingConsentMatchPreEmptsTheWooWorkflowOnCreate()

	/**
	 * With no policy match at all the WOO objection workflow still runs.
	 *
	 * Positive control for the pre-emption test above: without it, a payload
	 * builder that unconditionally wrote `consent_given` would pass that test
	 * for the wrong reason.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-pending-record-does-not-trigger-smtp
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-unmatched-entity-follows-the-existing-flow
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-no-policy-match-falls-through-to-woo-workflow
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-existing-woo-flow-is-unaffected-for-unmatched-entities
	 */
	public function testNoPolicyMatchStillStartsTheWooWorkflowOnCreate(): void {
		$bag = $this->buildService(policyResult: null);
		$capturedSaveArg = &$bag['capturedSaveArg'];
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-woo-1',
			entityType: 'PERSON',
			entityText: 'Onbekende Burger',
			register: 'reg-1',
			schema: 'sch-1'
		);

		$this->assertSame(
			expected: 'pending',
			actual: $capturedSaveArg['consentStatus'] ?? null,
			message: 'An unmatched entity must fall through to the pending WOO workflow.'
		);
		$this->assertSame(
			expected: 'pending',
			actual: $capturedSaveArg['notificationStatus'] ?? null,
			message: 'An unmatched entity must keep notificationStatus pending.'
		);
		$this->assertArrayHasKey(
			key: 'objectionDeadline',
			array: $capturedSaveArg,
			message: 'An unmatched entity must receive a computed objection deadline.'
		);
		$this->assertSame(expected: 'document', actual: $capturedSaveArg['scope'] ?? null);
		$this->assertSame(expected: 'pending', actual: $capturedSaveArg['publicationDecision'] ?? null);
		$this->assertNull(actual: $capturedSaveArg['policyMatch'] ?? null);
		$this->assertNull(actual: $capturedSaveArg['notificationSentAt'] ?? null, message: 'A pending record has not been sent.');
		$this->assertArrayNotHasKey(key: 'notificationChannel', array: $capturedSaveArg, message: 'A pending record names no send channel.');

		// The default objection period is 28 days from the moment of creation.
		$days = (strtotime((string)$capturedSaveArg['objectionDeadline']) - time()) / 86400;
		$this->assertGreaterThan(expected: 27.9, actual: $days);
		$this->assertLessThan(expected: 28.1, actual: $days);

	}//end testNoPolicyMatchStillStartsTheWooWorkflowOnCreate()

	/**
	 * Prohibition match throws PolicyRejectedException; no record is created or updated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 */
	public function testProhibitionMatchThrowsPolicyRejectedException(): void {
		$this->expectException(exception: PolicyRejectedException::class);

		$prohibitionResult = [
			'uuid' => 'prohibition-uuid-1',
			'kind' => PolicyMatchService::KIND_PROHIBITION,
			'entityType' => 'PERSON',
			'primaryName' => 'Beschermde Getuige A',
		];

		$bag = $this->buildService(policyResult: $prohibitionResult);
		$service = $bag['service'];

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Beschermde Getuige A',
			register: 'reg-1',
			schema: 'sch-1'
		);

	}//end testProhibitionMatchThrowsPolicyRejectedException()

	/**
	 * PolicyRejectedException carries rule UUID and name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-prohibition-match-throws-typed-exception
	 */
	public function testPolicyRejectedExceptionCarriesRuleDetails(): void {
		$prohibitionResult = [
			'uuid' => 'rule-uuid-99',
			'kind' => PolicyMatchService::KIND_PROHIBITION,
			'entityType' => 'PERSON',
			'primaryName' => 'Witness Protection Rule',
		];

		$bag = $this->buildService(policyResult: $prohibitionResult);
		$service = $bag['service'];

		try {
			$service->createConsentRequest(
				documentId: 'doc-1',
				entityType: 'PERSON',
				entityText: 'Protected Person',
				register: 'reg-1',
				schema: 'sch-1'
			);
			$this->fail(message: 'Expected PolicyRejectedException was not thrown.');
		} catch (PolicyRejectedException $e) {
			$this->assertSame(expected: 'rule-uuid-99', actual: $e->getRuleUuid());
			$this->assertSame(expected: 'Witness Protection Rule', actual: $e->getRuleName());
		}

	}//end testPolicyRejectedExceptionCarriesRuleDetails()

	/**
	 * Fallback: when entityKey is null, match by entityText.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-match-falls-back-to-entitytext-when-entitykey-is-null
	 */
	public function testEntityKeyNullFallsBackToEntityText(): void {
		$existingData = [
			'documentId' => 'doc-1',
			'entityKey' => null,
			'entityText' => 'Karin de Vries',
			'scope' => 'document',
			'consentStatus' => 'pending',
		];

		$bag = $this->buildService(searchResults: [$this->buildSavedObject(data: $existingData)]);
		$service = $bag['service'];

		// EntityKey absent → falls back to entityText lookup.
		$result = $service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Karin de Vries',
			register: 'reg-1',
			schema: 'sch-1',
			extra: []
		);

		$this->assertTrue(condition: $result['wasUpdated'], message: 'Should update (entityText fallback match).');

	}//end testEntityKeyNullFallsBackToEntityText()

	/**
	 * Scope=entity records are not matched by the idempotency lookup.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-06-14-consent-create-idempotency-and-notes/tasks.md#task-6
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-scopeentity-records-are-not-matched
	 */
	public function testScopeEntityRecordsAreNotMatchedByIdempotencyLookup(): void {
		// SearchObjects returns a scope=entity record (standing consent for same entity).
		$standingConsent = $this->buildSavedObject(
			data: [
				'documentId' => null,
				'entityText' => 'Karin de Vries',
				'scope' => 'entity',
				'consentStatus' => 'consent_given',
			]
		);

		$bag = $this->buildService(searchResults: [$standingConsent]);
		$service = $bag['service'];

		$result = $service->createConsentRequest(
			documentId: 'doc-2',
			entityType: 'PERSON',
			entityText: 'Karin de Vries',
			register: 'reg-1',
			schema: 'sch-1'
		);

		$this->assertFalse(
			condition: $result['wasUpdated'],
			message: 'scope=entity records must not satisfy the idempotency check.'
		);

	}//end testScopeEntityRecordsAreNotMatchedByIdempotencyLookup()

	/**
	 * The idempotency lookup and both writes address the caller's register and schema.
	 *
	 * @return void
	 */
	public function testLookupAndWritesAddressTheCallersRegisterAndSchema(): void {
		foreach (['create' => [], 'update' => [$this->buildSavedObject(data: ['documentId' => 'doc-1', 'scope' => 'document'])]] as $path => $rows) {
			$queries = [];
			$writes  = [];
			$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
			$objectService->method('searchObjects')->willReturnCallback(
				function (array $query) use (&$queries, $rows): array {
					$queries[] = $query;
					return $rows;
				}
			);
			$objectService->method('saveObject')->willReturnCallback(
				function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$writes): object {
					$register = $options->target->register;
					$schema = $options->target->schema;
					$writes[] = [$register, $schema];
					return $this->buildSavedObject(data: $object);
				}
			);
			$container = $this->createMock(originalClassName: ContainerInterface::class);
			$container->method('get')->willReturn($objectService);
			$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
			$policyMatcher->method('match')->willReturn(null);
			$service = new ConsentService(
				logger: $this->mockLogger,
				deadlineChecker: $this->mockDeadlineChecker,
				updateHandler: $this->mockUpdateHandler,
				scopeValidator: $this->mockScopeValidator,
				policyMatcher: $policyMatcher,
				recordWriter: $this->buildRecordWriter(container: $container)
			);

			$service->createConsentRequest(
				documentId: 'doc-1',
				entityType: 'PERSON',
				entityText: 'Anneke Jansen',
				register: 'reg-9',
				schema: 'sch-9',
				extra: []
			);

			$this->assertSame(
				[['@self' => ['register' => 'reg-9', 'schema' => 'sch-9'], 'documentId' => 'doc-1', 'scope' => 'document', 'entityText' => 'Anneke Jansen']],
				$queries,
				$path
			);
			$this->assertSame([['reg-9', 'sch-9']], $writes, $path);
		}//end foreach

	}//end testLookupAndWritesAddressTheCallersRegisterAndSchema()

	/**
	 * A validated update loads the record from the caller's register and schema, gates a standing consent
	 * on the admin group, checks the transition and delegates the write with the acting user.
	 *
	 * @return void
	 */
	public function testValidateAndUpdateGatesAStandingConsentAndDelegates(): void {
		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->expects($this->once())->method('find')
			->with(...LegacyObjectArgs::with(method: 'find', expected: [
				'id' => 'c-1',
				'register' => 'reg-1',
				'schema' => 'sch-1',
			]))
			->willReturn($this->buildSavedObject(data: ['scope' => 'entity', 'consentStatus' => 'granted']));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('anna');

		$this->mockScopeValidator->expects($this->once())->method('requireStandingConsentAdminGroup')->with($user);
		$this->mockScopeValidator->expects($this->once())->method('validateTransition')
			->with(['scope' => 'entity', 'consentStatus' => 'granted'], ['consentStatus' => 'revoked']);
		$this->mockUpdateHandler->expects($this->once())->method('updateConsentStatus')
			->with(new RegisterObjectRef(id: 'c-1', register: 'reg-1', schema: 'sch-1'), new ConsentStatusChange(data: ['consentStatus' => 'revoked'], actor: 'anna'))
			->willReturn(['id' => 'c-1', 'consentStatus' => 'revoked']);

		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $this->createMock(originalClassName: PolicyMatchService::class),
			recordWriter: $this->buildRecordWriter(container: $container)
		);

		$result = $service->validateAndUpdateConsent(update: new ConsentUpdate(consentId: 'c-1', register: 'reg-1', schema: 'sch-1', data: ['consentStatus' => 'revoked']), user: $user);

		$this->assertSame(['id' => 'c-1', 'consentStatus' => 'revoked'], $result);

	}//end testValidateAndUpdateGatesAStandingConsentAndDelegates()

	/**
	 * A validated update of a record that does not exist throws and writes nothing.
	 *
	 * @return void
	 */
	public function testValidateAndUpdateOfAMissingRecordThrows(): void {
		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->method('find')->willReturn(null);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$this->mockUpdateHandler->expects($this->never())->method('updateConsentStatus');

		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $this->createMock(originalClassName: PolicyMatchService::class),
			recordWriter: $this->buildRecordWriter(container: $container)
		);

		$this->expectExceptionMessage('Consent record not found: c-404');
		$service->validateAndUpdateConsent(update: new ConsentUpdate(consentId: 'c-404', register: 'r', schema: 's', data: []));

	}//end testValidateAndUpdateOfAMissingRecordThrows()

	/**
	 * Build a ConsentService whose ObjectService records every lookup and save.
	 *
	 * @param array<mixed> $rows What searchObjects() returns.
	 * @param array<int, array<string, mixed>> $queries Receives each lookup query.
	 * @param array<int, array<string, mixed>> $saves Receives each save's named arguments.
	 *
	 * @return ConsentService
	 */
	private function recordingService(array $rows, array &$queries, array &$saves): ConsentService {
		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use (&$queries, $rows): array {
				$queries[] = $query;
				return $rows;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$arguments) use (&$saves): object {
				$arguments = LegacyObjectArgs::positional(method: 'saveObject', args: $arguments);
				$saves[] = $arguments;
				return $this->buildSavedObject(data: $arguments[0]);
			}
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$policyMatcher = $this->createMock(originalClassName: PolicyMatchService::class);
		$policyMatcher->method('match')->willReturn(null);

		return new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $policyMatcher,
			recordWriter: $this->buildRecordWriter(container: $container)
		);

	}//end recordingService()

	/**
	 * The idempotent re-submit saves without RBAC, as the system write it is.
	 *
	 * @return void
	 */
	public function testTheResubmitSaveBypassesRbac(): void {
		$queries = [];
		$saves   = [];
		$service = $this->recordingService(
			rows: [$this->buildSavedObject(data: ['documentId' => 'doc-1', 'scope' => 'document'])],
			queries: $queries,
			saves: $saves
		);

		$service->createConsentRequest(documentId: 'doc-1', entityType: 'PERSON', entityText: 'A', register: 'r', schema: 's');

		$this->assertCount(1, $saves);
		$this->assertFalse($saves[0][4], 'The update save must pass _rbac: false.');

	}//end testTheResubmitSaveBypassesRbac()

	/**
	 * With an entityKey the lookup filters on it and not on the entity text.
	 *
	 * @return void
	 */
	public function testTheLookupFiltersOnTheEntityKeyWhenThereIsOne(): void {
		$queries = [];
		$saves   = [];
		$service = $this->recordingService(rows: [], queries: $queries, saves: $saves);

		$service->createConsentRequest(
			documentId: 'doc-1',
			entityType: 'PERSON',
			entityText: 'Anneke Jansen',
			register: 'reg-9',
			schema: 'sch-9',
			extra: ['entityKey' => 'key-A']
		);

		$this->assertSame(
			[['@self' => ['register' => 'reg-9', 'schema' => 'sch-9'], 'documentId' => 'doc-1', 'scope' => 'document', 'entityKey' => 'key-A']],
			$queries
		);

	}//end testTheLookupFiltersOnTheEntityKeyWhenThereIsOne()

	/**
	 * The register and schema address the write; they never become fields of the stored record.
	 *
	 * @return void
	 */
	public function testTheRegisterAndSchemaNeverReachTheStoredRecord(): void {
		foreach (['create' => [], 'update' => [$this->buildSavedObject(data: ['documentId' => 'doc-1', 'scope' => 'document'])]] as $path => $rows) {
			$queries = [];
			$saves   = [];
			$service = $this->recordingService(rows: $rows, queries: $queries, saves: $saves);

			$service->createConsentRequest(documentId: 'doc-1', entityType: 'PERSON', entityText: 'A', register: 'reg-9', schema: 'sch-9');

			$this->assertCount(1, $saves, $path);
			$this->assertArrayNotHasKey('register', $saves[0][0], $path);
			$this->assertArrayNotHasKey('schema', $saves[0][0], $path);
		}

	}//end testTheRegisterAndSchemaNeverReachTheStoredRecord()

	// ------------------------------------------------------------------
	// validatePublicationConsentData scope rules
	// ------------------------------------------------------------------

	/**
	 * Task 4.5 — scope=document must include a documentId
	 *
	 * @return void
	 */
	public function testValidateRejectsScopeDocumentWithoutDocumentId(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/scope=document/');

		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'document',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
			]
		);

	}//end testValidateRejectsScopeDocumentWithoutDocumentId()

	/**
	 * Task 4.5 — scope=entity rejects documentId
	 *
	 * @return void
	 */
	public function testValidateRejectsScopeEntityWithDocumentId(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/scope=entity/');

		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'entity',
				'documentId' => 'doc-1',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Janssen']],
				'consentMethod' => 'paper',
			]
		);

	}//end testValidateRejectsScopeEntityWithDocumentId()

	/**
	 * Task 4.5 — scope=entity requires matchRules
	 *
	 * @return void
	 */
	public function testValidateRejectsScopeEntityWithoutMatchRules(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/matchRule/');

		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'entity',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
				'consentMethod' => 'paper',
			]
		);

	}//end testValidateRejectsScopeEntityWithoutMatchRules()

	/**
	 * Task 4.5 — scope=entity requires consentMethod
	 *
	 * @return void
	 */
	public function testValidateRejectsScopeEntityWithoutConsentMethod(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/consentMethod/');

		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'entity',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Janssen']],
			]
		);

	}//end testValidateRejectsScopeEntityWithoutConsentMethod()

	/**
	 * Task 4.5 — scope=entity must not set policyMatch
	 *
	 * @return void
	 */
	public function testValidateRejectsPolicyMatchOnScopeEntity(): void {
		$this->expectException(exception: \InvalidArgumentException::class);
		$this->expectExceptionMessageMatches(regularExpression: '/policyMatch/');

		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'entity',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Janssen']],
				'consentMethod' => 'paper',
				'policyMatch' => 'some-other-uuid',
			]
		);

	}//end testValidateRejectsPolicyMatchOnScopeEntity()

	/**
	 * Task 4.5 — a fully-valid scope=document record passes
	 *
	 * @return void
	 */
	public function testValidateAcceptsValidScopeDocument(): void {
		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'document',
				'documentId' => 'doc-1',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
			]
		);

		$this->expectNotToPerformAssertions();

	}//end testValidateAcceptsValidScopeDocument()

	/**
	 * Task 4.5 — a fully-valid scope=entity record passes
	 *
	 * @return void
	 */
	public function testValidateAcceptsValidScopeEntity(): void {
		$bag = $this->buildService();
		$bag['service']->validatePublicationConsentData(
			data: [
				'scope' => 'entity',
				'entityType' => 'PERSON',
				'entityText' => 'Jan Janssen',
				'matchRules' => [['type' => 'exact', 'value' => 'Jan Janssen']],
				'consentMethod' => 'paper',
			]
		);

		$this->expectNotToPerformAssertions();

	}//end testValidateAcceptsValidScopeEntity()
	/**
	 * A validated update loads the record, holds a standing consent to the
	 * admin group, checks the transition and saves it as the acting user.
	 *
	 * @return void
	 */
	public function testValidateAndUpdateConsentChecksThenSavesAsTheUser(): void {
		$stored = ['scope' => 'entity', 'consentStatus' => 'pending'];
		$service = $this->serviceOverStoredConsent(stored: $stored);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('ingrid');
		$update = ['consentStatus' => 'consent_given', 'evidence' => 'form'];

		$this->mockScopeValidator->expects($this->once())->method('requireStandingConsentAdminGroup')->with($user);
		$this->mockScopeValidator->expects($this->once())->method('validateTransition')->with($stored, $update);
		$this->mockUpdateHandler->expects($this->once())->method('updateConsentStatus')
			->with(
				new RegisterObjectRef(id: 'c-1', register: 'filinq', schema: 'publicationConsent'),
				new ConsentStatusChange(data: $update, actor: 'ingrid')
			)
			->willReturn(['saved' => true]);

		$result = $service->validateAndUpdateConsent(update: new ConsentUpdate(consentId: 'c-1', register: 'filinq', schema: 'publicationConsent', data: $update), user: $user);

		$this->assertSame(expected: ['saved' => true], actual: $result);

	}//end testValidateAndUpdateConsentChecksThenSavesAsTheUser()

	/**
	 * A document consent, or an update without a user, skips the admin group
	 * and is saved without an actor.
	 *
	 * @return void
	 */
	public function testValidateAndUpdateConsentWithoutAUser(): void {
		$service = $this->serviceOverStoredConsent(stored: ['scope' => 'entity']);

		$this->mockScopeValidator->expects($this->never())->method('requireStandingConsentAdminGroup');
		$this->mockScopeValidator->expects($this->exactly(2))->method('validateTransition');
		$this->mockUpdateHandler->expects($this->exactly(2))->method('updateConsentStatus')
			->willReturnCallback(
				function (RegisterObjectRef $consent, ConsentStatusChange $change): array {
					$this->assertSame(expected: '', actual: $change->actor);
					return [];
				}
			);

		$service->validateAndUpdateConsent(update: new ConsentUpdate(consentId: 'c-1', register: 'r', schema: 's', data: ['objectionReason' => 'x']));

		$user = $this->createMock(originalClassName: IUser::class);
		$document = $this->serviceOverStoredConsent(stored: ['consentStatus' => 'pending']);
		$document->validateAndUpdateConsent(update: new ConsentUpdate(consentId: 'c-2', register: 'r', schema: 's', data: ['objectionReason' => 'x']), user: $user);

	}//end testValidateAndUpdateConsentWithoutAUser()

	/**
	 * A consent service whose record writer reads one stored consent.
	 *
	 * @param array<string, mixed> $stored The stored consent.
	 *
	 * @return ConsentService The service.
	 */
	private function serviceOverStoredConsent(array $stored): ConsentService {
		$objects = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($this->buildSavedObject(data: $stored));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			scopeValidator: $this->mockScopeValidator,
			policyMatcher: $this->createMock(originalClassName: PolicyMatchService::class),
			recordWriter: $this->buildRecordWriter(container: $container)
		);

	}//end serviceOverStoredConsent()

	/**
	 * A failure inside the request is logged once with the document id and rethrown wrapped, keeping its cause.
	 *
	 * @return void
	 */
	public function testAFailedConsentRequestIsLoggedAndWrappedWithItsCause(): void {
		$noOrAppManager = $this->createMock(IAppManager::class);
		$noOrAppManager->method('getInstalledApps')->willReturn([]);

		$logged = [];
		$this->mockLogger->method('error')->willReturnCallback(
			function (string $message, array $context = []) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$bag = $this->buildService(appManager: $noOrAppManager);
		try {
			$bag['service']->createConsentRequest(documentId: 'doc-7', entityType: 'PERSON', entityText: 'Jan', register: 'reg-1', schema: 'sch-1');
			$this->fail('Expected the request to fail.');
		} catch (PolicyRejectedException $e) {
			$this->fail('A missing OpenRegister is not a policy refusal.');
		} catch (\Exception $e) {
			$cause = $e->getPrevious();
			$this->assertNotNull($cause);
			$this->assertSame('Failed to create consent request: ' . $cause->getMessage(), $e->getMessage());
			$this->assertSame(0, $e->getCode());
			$this->assertCount(1, $logged);
			$this->assertSame('Failed to create consent request: ' . $cause->getMessage(), $logged[0][0]);
			$this->assertSame('doc-7', $logged[0][1]['documentId']);
			$this->assertSame($cause, $logged[0][1]['exception']);
		}

	}//end testAFailedConsentRequestIsLoggedAndWrappedWithItsCause()

	/**
	 * A prohibition refuses the request unwrapped and unlogged, before any lookup or write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-prohibition-match-throws-typed-exception
	 */
	public function testAProhibitionIsRefusedBeforeAnyLookupAndIsNotLogged(): void {
		$objectService = $this->createMock(\OCA\OpenRegister\Service\ObjectService::class);
		$objectService->expects($this->never())->method('searchObjects');
		$objectService->expects($this->never())->method('saveObject');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		$policyMatcher = $this->createMock(PolicyMatchService::class);
		$policyMatcher->expects($this->once())->method('match')
			->with('Getuige', 'PERSON')
			->willReturn(['uuid' => 'rule-1', 'kind' => PolicyMatchService::KIND_PROHIBITION, 'primaryName' => 'Getuige']);
		$this->mockLogger->expects($this->never())->method('error');

		$service = new ConsentService(
			logger: $this->mockLogger,
			deadlineChecker: $this->mockDeadlineChecker,
			updateHandler: $this->mockUpdateHandler,
			policyMatcher: $policyMatcher,
			scopeValidator: $this->mockScopeValidator,
			recordWriter: $this->buildRecordWriter(container: $container)
		);

		try {
			$service->createConsentRequest(documentId: 'doc-1', entityType: 'PERSON', entityText: 'Getuige', register: 'reg-1', schema: 'sch-1');
			$this->fail('Expected the prohibition to refuse the request.');
		} catch (PolicyRejectedException $e) {
			$this->assertSame(PolicyRejectedException::class, $e::class);
			$this->assertNull($e->getPrevious());
		}

	}//end testAProhibitionIsRefusedBeforeAnyLookupAndIsNotLogged()

	/**
	 * A failed idempotency lookup is logged and answers "nothing found", so the create goes on.
	 *
	 * @return void
	 */
	public function testAFailedIdempotencyLookupFallsThroughToCreate(): void {
		$objectService = $this->createMock(originalClassName: \OCA\OpenRegister\Service\ObjectService::class);
		$objectService->method('searchObjects')->willThrowException(new \Exception('search index down'));
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$this->mockLogger->expects($this->once())->method('warning')->with(
			'ConsentService: idempotency lookup failed, falling through to create',
			['documentId' => 'doc-1', 'error' => 'search index down']
		);

		$found = $this->buildRecordWriter(container: $container)->findExistingConsent(
			context: ['documentId' => 'doc-1', 'entityKey' => 'e-1', 'entityText' => 'Jan', 'register' => 'filinq', 'schema' => 'consentRequest']
		);

		$this->assertNull($found);

	}//end testAFailedIdempotencyLookupFallsThroughToCreate()

	/**
	 * Publication clearance reads every record of the document and names the blocking one.
	 *
	 * @return void
	 */
	public function testDocumentConsentClearanceReadsTheDocumentsRecords(): void {
		$this->mockUpdateHandler->expects($this->once())->method('getConsentsByDocument')
			->with('doc-1', 'filinq', 'consentRequest')
			->willReturn([['id' => 'c-1', 'publicationDecision' => 'reject'], ['id' => 'c-2', 'scope' => 'entity']]);
		$service = $this->buildService()['service'];

		$verdict = $service->isDocumentConsentClear(documentId: 'doc-1', register: 'filinq', schema: 'consentRequest', now: new \DateTimeImmutable('2026-12-01'));

		$this->assertSame(['clear' => false, 'reasons' => ['Consent request c-1: publication was rejected']], $verdict);

	}//end testDocumentConsentClearanceReadsTheDocumentsRecords()
}//end class
