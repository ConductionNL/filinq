<?php

/**
 * Unit tests for SigningAuditService — migrate-signing-audit-to-or-audit.
 *
 * Verifies:
 *  1. Constructor accepts AuditTrailMapper + LoggerInterface.
 *  2. logEvent() calls recordObjectEvent() with the correct namespaced
 *     action type (docudesk.signing.{ACTION}) for all seven VALID_ACTIONS.
 *  3. logEvent() builds the context array with all required fields.
 *  4. getAuditTrail() queries the OR audit trail and returns entries
 *     filtered by objectUuid in chronological order.
 *  5. Invalid actions throw RuntimeException.
 *  6. VALID_ACTIONS still includes START (finding L2 — retained).
 *  7. rejectUpdate() and rejectDelete() are absent (finding #289 — retained).
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-migrate-signing-audit-to-or-audit/tasks.md#D-2.1
 * @spec openspec/changes/archive/2026-06-14-migrate-signing-audit-to-or-audit/tasks.md#D-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTime;
use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningAuditService;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Unit tests for the migrated SigningAuditService.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class SigningAuditServiceTest extends TestCase {

	/**
	 * AuditTrailMapper mock.
	 *
	 * @var AuditTrailMapper|MockObject
	 */
	private AuditTrailMapper|MockObject $mapperMock;

	/**
	 * LoggerInterface mock.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $loggerMock;

	/**
	 * Service under test.
	 *
	 * @var SigningAuditService
	 */
	private SigningAuditService $service;

	/**
	 * SettingsService mock (resolves the real signing-request ObjectEntity).
	 *
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $settingsServiceMock;

	/**
	 * IAppConfig mock.
	 *
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $configMock;

	/**
	 * Set up mocks before each test.
	 *
	 * By default `settingsServiceMock->getObjectService()` returns null
	 * (PHPUnit's default stub for a nullable return type), so
	 * `resolveSigningRequestObject()` falls back to the uuid-only stub — the
	 * pre-existing tests below rely on that fallback shape unless a test
	 * explicitly configures a resolving ObjectService (REQ-DDSTR-006 tests).
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mapperMock = $this->createMock(AuditTrailMapper::class);
		$this->loggerMock = $this->createMock(LoggerInterface::class);

		$this->settingsServiceMock = $this->createMock(SettingsService::class);
		$this->configMock = $this->createMock(IAppConfig::class);
		$this->configMock->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$map = [
					'signingRequest_register' => 'signing',
					'signingRequest_schema' => 'signingRequest',
				];
				return $map[$key] ?? $default;
			}
		);

		$this->service = new SigningAuditService(
			auditTrailMapper: $this->mapperMock,
			logger:           $this->loggerMock,
			settingsService:  $this->settingsServiceMock,
			config:           $this->configMock
		);

	}//end setUp()

	/**
	 * Helper: build a mock AuditTrail with objectUuid and creation time set.
	 *
	 * @param string $objectUuid The object UUID.
	 * @param string $action The action string.
	 * @param DateTime|null $created Optional creation time.
	 *
	 * @return AuditTrail|MockObject
	 */
	private function makeAuditTrail(
		string $objectUuid,
		string $action,
		?DateTime $created = null,
	): AuditTrail|MockObject {
		$trail = $this->createMock(AuditTrail::class);
		$trail->method('getObjectUuid')->willReturn($objectUuid);
		$trail->method('getAction')->willReturn($action);
		$trail->method('getCreated')->willReturn($created ?? new DateTime());
		$trail->method('jsonSerialize')->willReturn(
			[
				'objectUuid' => $objectUuid,
				'action' => $action,
				'created' => ($created ?? new DateTime())->format(\DateTimeInterface::ATOM),
			]
		);

		return $trail;
	}//end makeAuditTrail()

	// -------------------------------------------------------------------------
	// D-2.1: logEvent() calls recordObjectEvent() with the correct action
	// -------------------------------------------------------------------------

	/**
	 * logEvent() calls recordObjectEvent() exactly once per call with the
	 * namespaced action type docudesk.signing.{ACTION}.
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-signed-action-creates-or-audit-entry
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-changed-column-carries-signer-identity
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-ip-address-carried-when-available
	 */
	public function testLogEventCallsRecordObjectEventOnce(): void {
		$returnedTrail = $this->createMock(AuditTrail::class);
		$returnedTrail->method('jsonSerialize')->willReturn(['action' => 'docudesk.signing.SIGNED']);

		$capturedAction = null;
		$capturedContext = null;

		$this->mapperMock
			->expects($this->once())
			->method('recordObjectEvent')
			->willReturnCallback(
				function (ObjectAuditEvent $event) use (&$capturedAction, &$capturedContext, $returnedTrail): AuditTrail {
					[$obj, $action, $context] = [$event->object, $event->action, $event->context];
					$capturedAction = $action;
					$capturedContext = $context;
					return $returnedTrail;
				}
			);

		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'sign-001', signatureLevel: 'advanced', provider: 'NativeSigningProvider'),
				action: 'SIGNED',
				actor: new SigningAuditActor(userId: 'user1', displayName: 'User One', ipAddress: '1.2.3.4')
			)
		);

		$this->assertSame('docudesk.signing.SIGNED', $capturedAction);
		$this->assertSame('sign-001', $capturedContext['signRequestId']);
		$this->assertSame('user1', $capturedContext['actorUserId']);
		$this->assertSame('User One', $capturedContext['actorDisplayName']);
		$this->assertSame('1.2.3.4', $capturedContext['ipAddress']);
		$this->assertSame('advanced', $capturedContext['signatureLevel']);
		$this->assertSame('NativeSigningProvider', $capturedContext['provider']);

	}//end testLogEventCallsRecordObjectEventOnce()

	/**
	 * logEvent() passes the signingRequestId as the ObjectEntity UUID so that
	 * objectUuid is set correctly on the audit trail entry.
	 *
	 * @return void
	 */
	public function testLogEventSetsCorrectObjectUuidOnStub(): void {
		$returnedTrail = $this->createMock(AuditTrail::class);
		$returnedTrail->method('jsonSerialize')->willReturn([]);

		$capturedObject = null;

		$this->mapperMock
			->method('recordObjectEvent')
			->willReturnCallback(
				function (ObjectAuditEvent $event) use (&$capturedObject, $returnedTrail): AuditTrail {
					$obj = $event->object;
					$capturedObject = $obj;
					return $returnedTrail;
				}
			);

		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'sign-uuid-42'),
				action: 'CREATED',
				actor: new SigningAuditActor(userId: 'u', displayName: 'U', ipAddress: '0.0.0.0')
			)
		);

		$this->assertNotNull($capturedObject);
		$this->assertSame('sign-uuid-42', $capturedObject->getUuid());

	}//end testLogEventSetsCorrectObjectUuidOnStub()

	/**
	 * All seven VALID_ACTIONS produce the correct namespaced action type when
	 * passed to logEvent(), DECLINED among them.
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-declined-action-creates-or-audit-entry
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-all-valid-actions-produce-or-audit-entries
	 *
	 * @return void
	 */
	public function testAllValidActionsProduceNamespacedType(): void {
		$actions = ['CREATED', 'SIGNED', 'DECLINED', 'CANCELLED', 'EXPIRED', 'COMPLETED', 'VIEWED'];

		foreach ($actions as $action) {
			$capturedAction = null;

			$trail = $this->createMock(AuditTrail::class);
			$trail->method('jsonSerialize')->willReturn([]);

			$this->mapperMock
				->expects($this->once())
				->method('recordObjectEvent')
				->willReturnCallback(
					function (ObjectAuditEvent $event) use (&$capturedAction, $trail): AuditTrail {
						$act = $event->action;
						$capturedAction = $act;
						return $trail;
					}
				);

			$this->service->logEvent(
				event: new SigningAuditEvent(
					request: new SigningAuditSubject(id: 'req'),
					action: $action,
					actor: new SigningAuditActor(userId: 'u', displayName: 'U', ipAddress: '0.0.0.0')
				)
			);

			$this->assertSame('docudesk.signing.' . $action, $capturedAction, "Action type mismatch for $action");

			// Re-create mock for next iteration.
			$this->mapperMock = $this->createMock(AuditTrailMapper::class);
			$this->service = new SigningAuditService(
				auditTrailMapper: $this->mapperMock,
				logger:           $this->loggerMock,
				settingsService:  $this->settingsServiceMock,
				config:           $this->configMock
			);
		}//end foreach

	}//end testAllValidActionsProduceNamespacedType()

	/**
	 * logEvent() throws RuntimeException for an unrecognised action.
	 *
	 * @return void
	 */
	public function testLogEventThrowsForInvalidAction(): void {
		$this->mapperMock
			->expects($this->never())
			->method('recordObjectEvent');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid audit action: UNKNOWN');

		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'req'),
				action: 'UNKNOWN',
				actor: new SigningAuditActor(userId: 'u', displayName: 'U', ipAddress: '0.0.0.0')
			)
		);

	}//end testLogEventThrowsForInvalidAction()

	// -------------------------------------------------------------------------
	// REQ-DDSTR-006: audit entries bind to the REAL signing-request object
	// -------------------------------------------------------------------------

	/**
	 * logEvent() resolves the REAL signing-request ObjectEntity via
	 * ObjectService and passes IT (not a uuid-only stub) to
	 * recordObjectEvent() — the entry carries real register/schema/id
	 * linkage (signing-trust-rebuild REQ-DDSTR-006, closing the #289 residual
	 * where every entry anchored to a uuid-only stub).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-entry-carries-real-object-linkage
	 */
	public function testLogEventResolvesRealObjectEntity(): void {
		$realEntity = $this->createMock(ObjectEntity::class);
		$realEntity->method('getUuid')->willReturn('sign-001');
		$realEntity->method('getId')->willReturn(42);
		$realEntity->method('getRegister')->willReturn('signing');
		$realEntity->method('getSchema')->willReturn('signingRequest');

		$objectService = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->disableOriginalClone()
			->disableArgumentCloning()
			->disallowMockingUnknownTypes()
			->onlyMethods(['find'])
			->getMock();
		$objectService->expects($this->once())
			->method('find')
			->with(...LegacyObjectArgs::with(method: 'find', expected: [
					'id' => $this->identicalTo(value: 'sign-001'),
					'register' => $this->identicalTo(value: 'signing'),
					'schema' => $this->identicalTo(value: 'signingRequest'),
					'_rbac' => $this->identicalTo(value: false),
				]))
			->willReturn($realEntity);

		$this->settingsServiceMock->method('getObjectService')->willReturn($objectService);

		$returnedTrail = $this->createMock(AuditTrail::class);
		$returnedTrail->method('jsonSerialize')->willReturn([]);

		$capturedObject = null;
		$this->mapperMock->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use (&$capturedObject, $returnedTrail): AuditTrail {
				$obj = $event->object;
				$capturedObject = $obj;
				return $returnedTrail;
			}
		);

		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'sign-001'),
				action: 'SIGNED',
				actor: new SigningAuditActor(userId: 'u', displayName: 'U', ipAddress: '0.0.0.0')
			)
		);

		$this->assertSame($realEntity, $capturedObject, 'logEvent() must bind to the REAL resolved ObjectEntity.');

	}//end testLogEventResolvesRealObjectEntity()

	/**
	 * When the signing-request has vanished mid-flight (find() returns null),
	 * logEvent() STILL writes the entry — with the uuid-only fallback stub —
	 * and logs a warning. An unlinked audit entry is acceptable; a dropped one
	 * is not (signing-trust-rebuild REQ-DDSTR-006).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-vanished-request-still-yields-an-audit-entry
	 */
	public function testLogEventFallsBackToStubWithWarningWhenRequestVanished(): void {
		$objectService = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->disableOriginalClone()
			->disableArgumentCloning()
			->disallowMockingUnknownTypes()
			->onlyMethods(['find'])
			->getMock();
		$objectService->method('find')->willReturn(null);
		$this->settingsServiceMock->method('getObjectService')->willReturn($objectService);

		$this->loggerMock->expects($this->once())->method('warning');

		$returnedTrail = $this->createMock(AuditTrail::class);
		$returnedTrail->method('jsonSerialize')->willReturn([]);

		$capturedObject = null;
		$this->mapperMock->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use (&$capturedObject, $returnedTrail): AuditTrail {
				$obj = $event->object;
				$capturedObject = $obj;
				return $returnedTrail;
			}
		);

		// Must NOT throw — the entry is still written.
		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'vanished-request'),
				action: 'CANCELLED',
				actor: new SigningAuditActor(userId: 'u', displayName: 'U', ipAddress: '0.0.0.0')
			)
		);

		$this->assertNotNull($capturedObject);
		$this->assertSame('vanished-request', $capturedObject->getUuid());

	}//end testLogEventFallsBackToStubWithWarningWhenRequestVanished()

	// -------------------------------------------------------------------------
	// D-3.1: getAuditTrail() queries OR audit trail and filters by objectUuid
	// -------------------------------------------------------------------------

	/**
	 * getAuditTrail() pushes an objectUuid-scoped filter into findAll() —
	 * scoped at the query layer, not a PHP-side post-filter — and returns the
	 * (already-scoped) entries sorted chronologically (signing-trust-rebuild
	 * REQ-DDSTR-007, closing the #289 unbounded-scan residual).
	 *
	 * @return void
	 */
	public function testGetAuditTrailFiltersAndSortsChronologically(): void {
		$older = $this->makeAuditTrail('sign-003', 'docudesk.signing.CREATED', new DateTime('2026-01-01 10:00:00'));
		$newer = $this->makeAuditTrail('sign-003', 'docudesk.signing.SIGNED', new DateTime('2026-01-02 10:00:00'));

		// The mock simulates OR's bounded query: it only returns rows for the
		// requested object_uuid filter — proving the scope is pushed into the
		// mapper call, not recovered by client-side filtering.
		$this->mapperMock
			->expects($this->once())
			->method('findAll')
			->willReturnCallback(
				function (?int $limit, ?int $offset, ?array $filters) use ($older, $newer): array {
					if (($filters['object_uuid'] ?? null) === 'sign-003') {
						return [$newer, $older];
					}

					return [];
				}
			);

		$result = $this->service->getAuditTrail('sign-003');

		$this->assertCount(2, $result, 'Only the object-scoped entries should be returned.');
		$this->assertSame('docudesk.signing.CREATED', $result[0]['action'], 'Oldest entry must come first.');
		$this->assertSame('docudesk.signing.SIGNED', $result[1]['action']);

	}//end testGetAuditTrailFiltersAndSortsChronologically()

	/**
	 * An entry without a creation moment sorts first, as moment zero, and is
	 * still returned.
	 *
	 * @return void
	 */
	public function testGetAuditTrailSortsAnEntryWithoutAMomentFirst(): void {
		$dated = $this->makeAuditTrail('sign-004', 'docudesk.signing.SIGNED', new DateTime('2026-01-02 10:00:00'));
		$undated = $this->createMock(AuditTrail::class);
		$undated->method('getCreated')->willReturn(null);
		$undated->method('jsonSerialize')->willReturn(['action' => 'docudesk.signing.CREATED']);

		$this->mapperMock->method('findAll')->willReturn([$dated, $undated]);

		$result = $this->service->getAuditTrail('sign-004');

		$this->assertSame(
			['docudesk.signing.CREATED', 'docudesk.signing.SIGNED'],
			array_column($result, 'action')
		);

	}//end testGetAuditTrailSortsAnEntryWithoutAMomentFirst()

	/**
	 * getAuditTrail() does NOT scan unrelated requests: a query scoped to
	 * request A never sees entries that only match by chance (e.g. a shared
	 * action type) on a DIFFERENT object_uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-trail-query-does-not-scan-unrelated-requests
	 */
	public function testGetAuditTrailDoesNotLeakUnrelatedRequests(): void {
		$this->mapperMock
			->method('findAll')
			->willReturnCallback(
				function (?int $limit, ?int $offset, ?array $filters): array {
					// Simulate OR actually scoping by object_uuid: an
					// unrelated request's entries are never returned for A's query.
					if (($filters['object_uuid'] ?? null) === 'request-a') {
						return [$this->makeAuditTrail('request-a', 'docudesk.signing.SIGNED')];
					}

					return [$this->makeAuditTrail('request-b', 'docudesk.signing.SIGNED')];
				}
			);

		$result = $this->service->getAuditTrail('request-a');

		$this->assertCount(1, $result);
		$this->assertSame('request-a', $result[0]['objectUuid'] ?? null);

	}//end testGetAuditTrailDoesNotLeakUnrelatedRequests()

	/**
	 * getAuditTrail() returns an empty array when no entries match the UUID.
	 *
	 * @return void
	 */
	public function testGetAuditTrailReturnsEmptyArrayWhenNoMatch(): void {
		$this->mapperMock
			->method('findAll')
			->willReturn([]);

		$result = $this->service->getAuditTrail('non-existent-uuid');

		$this->assertSame([], $result);

	}//end testGetAuditTrailReturnsEmptyArrayWhenNoMatch()

	/**
	 * getAuditTrail() passes an action filter containing all docudesk.signing.*
	 * action types to findAll() so the query is bounded to signing events.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-trail-query-does-not-scan-unrelated-requests
	 *
	 * @spec openspec/specs/signing-audit-via-or/spec.md#scenario-signingauditservicegetaudittrail-reads-from-or
	 */
	public function testGetAuditTrailPassesActionFilterToFindAll(): void {
		$capturedFilters = null;

		$this->mapperMock
			->expects($this->once())
			->method('findAll')
			->willReturnCallback(
				function (?int $limit, ?int $offset, ?array $filters) use (&$capturedFilters): array {
					$capturedFilters = $filters;
					return [];
				}
			);

		$this->service->getAuditTrail('any-uuid');

		$this->assertNotNull($capturedFilters);
		$this->assertArrayHasKey('action', $capturedFilters);
		$this->assertArrayHasKey('object_uuid', $capturedFilters, 'The query must be scoped by object_uuid (REQ-DDSTR-007).');
		$this->assertSame('any-uuid', $capturedFilters['object_uuid']);

		// Every VALID_ACTION must appear in the filter string as docudesk.signing.{ACTION}.
		$actionFilter = $capturedFilters['action'];
		foreach (['CREATED', 'SIGNED', 'DECLINED', 'CANCELLED', 'EXPIRED', 'COMPLETED', 'VIEWED'] as $action) {
			$this->assertStringContainsString(
				'docudesk.signing.' . $action,
				$actionFilter,
				"Action filter must include docudesk.signing.$action"
			);
		}

	}//end testGetAuditTrailPassesActionFilterToFindAll()

	// -------------------------------------------------------------------------
	// Regression: interface invariants (finding #289, finding L2)
	// -------------------------------------------------------------------------

	/**
	 * Dead-code rejectUpdate() must not exist (finding #289 — retained check).
	 *
	 * @return void
	 */
	public function testRejectUpdateMethodRemoved(): void {
		$ref = new ReflectionClass(SigningAuditService::class);
		$this->assertFalse(
			$ref->hasMethod('rejectUpdate'),
			'SigningAuditService::rejectUpdate() should be absent; immutability is OR-native.'
		);

	}//end testRejectUpdateMethodRemoved()

	/**
	 * Dead-code rejectDelete() must not exist (finding #289 — retained check).
	 *
	 * @return void
	 */
	public function testRejectDeleteMethodRemoved(): void {
		$ref = new ReflectionClass(SigningAuditService::class);
		$this->assertFalse(
			$ref->hasMethod('rejectDelete'),
			'SigningAuditService::rejectDelete() should be absent; immutability is OR-native.'
		);

	}//end testRejectDeleteMethodRemoved()

	/**
	 * VALID_ACTIONS must include START (finding L2 — signing-session initiation).
	 *
	 * @return void
	 */
	public function testValidActionsIncludesStart(): void {
		$ref = new ReflectionClass(SigningAuditService::class);
		$constant = $ref->getReflectionConstant('VALID_ACTIONS');
		$this->assertNotFalse($constant, 'VALID_ACTIONS constant must exist.');
		$this->assertContains(
			'START',
			$constant->getValue(),
			'VALID_ACTIONS must include START (finding L2).'
		);

	}//end testValidActionsIncludesStart()

	/**
	 * The whole persisted context of an entry, with and without the optional
	 * level, provider and metadata.
	 *
	 * @return void
	 */
	public function testTheWholeContextIsPersisted(): void {
		$returnedTrail = $this->createMock(AuditTrail::class);
		$returnedTrail->method('jsonSerialize')->willReturn(['id' => 7]);
		$contexts = [];
		$this->mapperMock->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use (&$contexts, $returnedTrail): AuditTrail {
				[$obj, $action, $context] = [$event->object, $event->action, $event->context];
				$contexts[] = [$action, $context];
				return $returnedTrail;
			}
		);

		$full = $this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'sign-9', signatureLevel: 'QES', provider: 'native'),
				action: 'DECLINED',
				actor: new SigningAuditActor(userId: 'u9', displayName: 'User Nine', ipAddress: '10.0.0.9'),
				metadata: ['reason' => 'wrong document']
			)
		);
		$this->service->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(id: 'sign-10'),
				action: 'CANCELLED',
				actor: new SigningAuditActor(userId: 'u10', displayName: 'User Ten', ipAddress: '10.0.0.10')
			)
		);

		$this->assertSame(['id' => 7], $full);
		$this->assertSame(
			[
				[
					'docudesk.signing.DECLINED',
					['signRequestId' => 'sign-9', 'actorUserId' => 'u9', 'actorDisplayName' => 'User Nine', 'ipAddress' => '10.0.0.9', 'signatureLevel' => 'QES', 'provider' => 'native', 'extra' => ['reason' => 'wrong document']],
				],
				[
					'docudesk.signing.CANCELLED',
					['signRequestId' => 'sign-10', 'actorUserId' => 'u10', 'actorDisplayName' => 'User Ten', 'ipAddress' => '10.0.0.10', 'signatureLevel' => '', 'provider' => '', 'extra' => []],
				],
			],
			$contexts
		);

	}//end testTheWholeContextIsPersisted()

	/**
	 * logEvent() and getAuditTrail() public surface must still be present.
	 *
	 * @return void
	 */
	public function testPublicSurfaceStillPresent(): void {
		$ref = new ReflectionClass(SigningAuditService::class);
		$this->assertTrue($ref->hasMethod('logEvent'), 'logEvent() must be present.');
		$this->assertTrue($ref->hasMethod('getAuditTrail'), 'getAuditTrail() must be present.');

	}//end testPublicSurfaceStillPresent()

}//end class
