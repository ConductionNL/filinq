<?php

/**
 * Unit tests for SigningService
 *
 * Covers the signing request lifecycle: create, get, list, sign, decline,
 * cancel, bulk sign, and status transition validation per REQ-SIGN-01..05.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/document-signing/tasks.md#2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

require_once __DIR__ . '/SignerAuth/AssuranceGateHarness.php';

use OCA\Filinq\Event\SigningConcludedEvent;
use OCA\Filinq\Event\SigningConcludedEventFactory;
use OCA\Filinq\Service\FinalDocumentService;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\Signing\SigningProviderFactory;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\SigningService;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use DateTimeImmutable;
use OCA\Filinq\Exception\StepUpRequiredException;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Service\SignerAuth\IdentityEvidence;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for SigningService signing request lifecycle
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class SigningServiceTest extends TestCase {

	/**
	 * What the audit trail persisted: [action, context] per entry.
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $persistedAudits = [];
	use \OCA\Filinq\Tests\Unit\Service\SignerAuth\AssuranceGateHarness;


	/**
	 * @var SigningService
	 */
	private SigningService $service;

	/**
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $settingsService;

	/**
	 * @var ObjectService|MockObject
	 */
	private ObjectService|MockObject $objectService;

	/**
	 * @var SigningAuditService|MockObject
	 */
	private SigningAuditService|MockObject $auditService;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $config;

	/**
	 * @var IUserSession|MockObject
	 */
	private IUserSession|MockObject $userSession;

	/**
	 * @var IUser|MockObject
	 */
	private IUser|MockObject $user;

	/**
	 * @var IRequest|MockObject
	 */
	private IRequest|MockObject $request;

	/**
	 * @var SigningProviderFactory|MockObject
	 */
	private SigningProviderFactory|MockObject $providerFactory;

	/**
	 * @var \OCP\Files\IRootFolder|MockObject
	 */
	private \OCP\Files\IRootFolder|MockObject $rootFolder;

	/**
	 * The folder the initiator's files resolve in.
	 *
	 * @var Folder|MockObject
	 */
	private Folder|MockObject $userFolder;

	/**
	 * Names an agent's document after the file it can read.
	 *
	 * @var \OCA\Filinq\Service\ReadableFileResolver&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $files;

	/**
	 * The event dispatcher the conclusion emitter dispatches through.
	 *
	 * @var IEventDispatcher&MockObject
	 */
	private IEventDispatcher $eventDispatcher;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->files = $this->createMock(originalClassName: \OCA\Filinq\Service\ReadableFileResolver::class);

		$this->objectService = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->disableOriginalClone()
			->disableArgumentCloning()
			->disallowMockingUnknownTypes()
			->onlyMethods(['saveObject', 'find', 'findAll', 'searchObjects', 'buildSearchQuery', 'searchObjectsPaginated'])
			->getMock();

		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getObjectService')->willReturn($this->objectService);

		// SigningService now resolves its register/schema bindings through
		// SettingsService and FAILS CLOSED when either half is unset, instead
		// of reading them inline with an empty-string default and writing to
		// register '' / schema ''. An unstubbed mock returns null, so these
		// stubs are what keep the suite exercising the configured path — and
		// their absence is what the fail-closed guard is there to catch.
		$this->settingsService->method('resolveSigningRequestBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'signingRequest']);
		$this->settingsService->method('resolveSignerRecordBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'signerRecord']);
		$this->settingsService->method('getFeatureToggles')->willReturn(
			[
				'signing_request_expiry_days' => 30,
				'signing_default_level' => 'SES',
				'signing_provider' => 'native',
			]
		);

		$this->auditService = $this->createMock(SigningAuditService::class);

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$map = [
					'signingRequest_register' => 'signing',
					'signingRequest_schema' => 'signingRequest',
					'signerRecord_register' => 'signing',
					'signerRecord_schema' => 'signerRecord',
					'signing_request_expiry_days' => '30',
					'signing_default_level' => 'SES',
					'signing_provider' => 'native',
				];
				return $map[$key] ?? $default;
			}
		);

		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('alice');
		$this->user->method('getDisplayName')->willReturn('Alice');

		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($this->user);

		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getRemoteAddress')->willReturn('127.0.0.1');

		$this->providerFactory = $this->createMock(SigningProviderFactory::class);
		$logger = $this->createMock(LoggerInterface::class);
		$eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->eventDispatcher = $eventDispatcher;
		$this->rootFolder = $this->createMock(\OCP\Files\IRootFolder::class);
		$this->userFolder = $this->defaultUserFolder();
		$this->rootFolder->method('getUserFolder')->willReturnCallback(fn (): Folder => $this->userFolder);

		// Real (not mocked) collaborators, so these tests still exercise the
		// identity-resolution, signer-authorisation and conclusion-emission
		// code paths end to end after they moved out of SigningService.
		$this->service = new SigningService(
			settingsService: $this->settingsService,
			actorResolver: new SigningActorResolver(
				settingsService: $this->settingsService,
				config: $this->config,
				userSession: $this->userSession,
				request: $this->request
			),
			guards: new SigningGuards(
				validator: new SigningRequestValidator(providerFactory: $this->providerFactory),
				consentGuard: new GuardianConsentGuard(settingsService: $this->settingsService),
				assuranceGate: $this->assuranceGate(userSession: $this->userSession)
			),
			outputs: new SigningOutputs(
				auditService: $this->auditService,
				artifactProducer: new SignedArtifactProducer(
				providerFactory: $this->providerFactory,
				userSession: $this->userSession,
				request: $this->request,
				rootFolder: $this->rootFolder,
				finalDocuments: $this->createMock(FinalDocumentService::class)
			),
				emitter: new SigningConclusionEmitter(
				eventDispatcher: $eventDispatcher,
				logger: $logger,
				eventFactory: new SigningConcludedEventFactory()
			)
			),
			files: $this->files
		);

	}//end setUp()

	/**
	 * A user folder in which every numeric id is a readable PDF.
	 *
	 * @return Folder|MockObject
	 */
	private function defaultUserFolder(): Folder|MockObject {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getById')->willReturnCallback(
			function (int $id): array {
				$file = $this->createMock(originalClassName: File::class);
				$file->method('getId')->willReturn($id);
				$file->method('getName')->willReturn('besluit.pdf');
				$file->method('getMimeType')->willReturn('application/pdf');
				return [$file];
			}
		);

		return $folder;
	}//end defaultUserFolder()

	/**
	 * Let the audit double write through a real SigningAuditService, so the
	 * test reads the action and context the audit trail persists.
	 *
	 * @return void
	 */
	private function persistAuditsThroughTheRealService(): void {
		$trail = $this->createMock(AuditTrail::class);
		$trail->method('jsonSerialize')->willReturn([]);
		$mapper = $this->createMock(AuditTrailMapper::class);
		$mapper->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) use ($trail): AuditTrail {
				[$action, $context] = [$event->action, $event->context];
				$this->persistedAudits[] = [$action, $context];
				return $trail;
			}
		);
		$real = new SigningAuditService(
			auditTrailMapper: $mapper,
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $this->createMock(SettingsService::class),
			config: $this->createMock(IAppConfig::class)
		);
		$this->auditService->expects($this->once())->method('logEvent')->willReturnCallback(
			static fn (...$arguments): array => $real->logEvent(...$arguments)
		);

	}//end persistAuditsThroughTheRealService()

	/**
	 * The one persisted audit entry has this action and context; of its
	 * time-dependent `extra` only the keys and the evidence provider are compared.
	 *
	 * @param string               $action  The persisted action.
	 * @param array<string, mixed> $context The context, with `extraKeys` in place of `extra`.
	 *
	 * @return void
	 */
	private function assertPersistedAudit(string $action, array $context): void {
		$this->assertCount(1, $this->persistedAudits);
		[$persistedAction, $persisted] = $this->persistedAudits[0];
		$this->assertSame('nextcloud-session', $persisted['extra']['identityEvidence']['provider']);
		$persisted['extraKeys'] = array_keys($persisted['extra']);
		unset($persisted['extra']);
		$this->assertSame([$action, $context], [$persistedAction, $persisted]);

	}//end assertPersistedAudit()

	/**
	 * createRequest() with valid data creates and persists a signing request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-create-a-signing-request-for-a-single-signer
	 */
	public function testCreateRequestHappyPath(): void {
		$savedRequest = [
			'id' => 'req-001',
			'documentFileId' => '1001',
			'documentName' => 'besluit.pdf',
			'initiatorUserId' => 'alice',
			'signatureLevel' => 'SES',
			'signingMode' => 'sequential',
			'status' => 'PENDING',
			'provider' => 'native',
			'signerIds' => [],
		];

		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());

		// First saveObject call creates the request; subsequent calls update signerIds.
		$this->objectService->expects($this->atLeastOnce())
			->method('saveObject')
			->willReturn($savedRequest);

		$this->persistAuditsThroughTheRealService();

		$result = $this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertSame('PENDING', $result['status']);
		$this->assertSame('alice', $result['initiatorUserId']);
		$this->assertSame([['docudesk.signing.CREATED', ['signRequestId' => 'req-001', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => 'SES', 'provider' => 'native', 'extra' => []]]], $this->persistedAudits);

	}//end testCreateRequestHappyPath()

	/**
	 * A request may only name a file its initiator can read, and the stored
	 * name is the file's own, never the one the browser sent.
	 *
	 * @return void
	 */
	public function testCreateRequestRefusesAFileTheInitiatorCannotRead(): void {
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getById')->willReturn([]);
		$this->userFolder = $folder;
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$this->service->createRequest(
				data: [
					'documentFileId' => '4242',
					'documentName' => 'mine.pdf',
					'signatureLevel' => 'SES',
					'signingMode' => 'sequential',
					'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
				]
			);
			$this->fail(message: 'A file outside the initiator\'s folder was accepted');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 403, actual: $e->getCode());
		}

	}//end testCreateRequestRefusesAFileTheInitiatorCannotRead()

	/**
	 * The stored document name comes from the file node.
	 *
	 * @return void
	 */
	public function testCreateRequestTakesTheNameFromTheFile(): void {
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$stored = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$stored): array {
				if (isset($object['initiatorUserId']) === true && $stored === []) {
					$stored = $object;
				}

				return $object + ['id' => 'req-1'];
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '42',
				'documentName' => 'someone-elses-name.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertSame(expected: '42', actual: $stored['documentFileId']);
		$this->assertSame(expected: 'besluit.pdf', actual: $stored['documentName']);

	}//end testCreateRequestTakesTheNameFromTheFile()

	/**
	 * createRequest() persists consumer provenance fields onto the request.
	 *
	 * Cross-app delegated-signing contract (filinq-signing-events): a request
	 * raised via DocumentSigningRequestedEvent carries provenance that must be
	 * stored so the terminal SigningConcludedEvent can correlate back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-requested-event-creates-a-provenance-carrying-signing-request
	 */
	public function testCreateRequestPersistsProvenance(): void {
		$captured = [];

		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());

		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured): array {
				// Capture the first save (the signing-request create), which
				// carries the provenance; ignore signer-record saves.
				if (isset($object['initiatorUserId']) === true && $captured === []) {
					$captured = $object;
				}

				$object['id'] = 'req-prov-1';
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '9',
				'documentName' => 'contract.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
				'sourceApp' => 'shillinq',
				'subjectRegister' => 'finance',
				'subjectSchema' => 'invoice',
				'subjectId' => 'inv-42',
				'externalReference' => 'ext-42',
				'correlationId' => 'corr-42',
			]
		);

		$this->assertSame('shillinq', $captured['sourceApp'] ?? null);
		$this->assertSame('inv-42', $captured['subjectId'] ?? null);
		$this->assertSame('ext-42', $captured['externalReference'] ?? null);
		$this->assertSame('corr-42', $captured['correlationId'] ?? null);

	}//end testCreateRequestPersistsProvenance()

	/**
	 * createRequest() leaves an internal request free of provenance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-internal-request-carries-no-provenance
	 */
	public function testCreateRequestInternalHasNoProvenance(): void {
		$captured = [];

		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());

		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured): array {
				if (isset($object['initiatorUserId']) === true && $captured === []) {
					$captured = $object;
				}

				$object['id'] = 'req-int-1';
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '7',
				'documentName' => 'internal.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertArrayNotHasKey('sourceApp', $captured);

	}//end testCreateRequestInternalHasNoProvenance()

	/**
	 * Save the signing requests through a callback that keeps the first one.
	 *
	 * @param array<string, mixed> $captured Receives the first saved signing request.
	 *
	 * @return void
	 */
	private function captureTheCreatedRequest(array &$captured): void {
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured): array {
				if (isset($object['initiatorUserId']) === true && $captured === []) {
					$captured = $object;
				}

				$object['id'] = 'req-via-1';
				return $object;
			}
		);

	}//end captureTheCreatedRequest()

	/**
	 * A request an agent starts says so: the persisted request carries
	 * `initiatedVia: mcp` and its CREATED audit entry `via: mcp`, beside the
	 * signed-in user as initiator and actor.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-agent-initiated-writes-are-attributable-req-ddhat-003
	 */
	public function testAnAgentStartedRequestIsAttributedToMcp(): void {
		$captured = [];
		$this->captureTheCreatedRequest(captured: $captured);
		$this->persistAuditsThroughTheRealService();

		$result = $this->service->startSigningRequest(
			data: [
				'documentFileId' => '7',
				'documentName' => 'internal.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertSame('mcp', $captured['initiatedVia'] ?? null);
		$this->assertSame('alice', $captured['initiatorUserId']);
		$this->assertSame('mcp', $result['initiatedVia'] ?? null);
		$this->assertSame(
			[['docudesk.signing.CREATED', ['signRequestId' => 'req-via-1', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => 'SES', 'provider' => 'native', 'extra' => ['via' => 'mcp']]]],
			$this->persistedAudits
		);

	}//end testAnAgentStartedRequestIsAttributedToMcp()

	/**
	 * A model that wraps the one request object in a list still starts that
	 * request: a list holding exactly one object is read as the object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	public function testAnAgentRequestWrappedInAListIsReadAsTheObject(): void {
		$captured = [];
		$this->captureTheCreatedRequest(captured: $captured);
		$this->persistAuditsThroughTheRealService();

		$this->service->startSigningRequest(
			data: [[
				'documentFileId' => '7',
				'documentName' => 'internal.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]]
		);

		$this->assertSame(expected: '7', actual: (string)($captured['documentFileId'] ?? ''));
		$this->assertSame(expected: 'mcp', actual: $captured['initiatedVia'] ?? null);

	}//end testAnAgentRequestWrappedInAListIsReadAsTheObject()

	/**
	 * An agent's request in the tool's own words: signers with `name` and no
	 * documentName. The signer's name becomes its displayName and the request
	 * passes validation on the name of the file the caller can read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	public function testAnAgentRequestIsReadInTheToolsOwnWords(): void {
		$saved = [];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = 'req-' . count($saved);
				return $object;
			}
		);
		$this->persistAuditsThroughTheRealService();
		$file = $this->createMock(originalClassName: \OCP\Files\File::class);
		$file->method('getName')->willReturn('Contract 2026-12-06.pdf');
		$this->files->method('node')->with(7)->willReturn($file);

		$this->service->startSigningRequest(
			data: ['documentFileId' => 7, 'signatureLevel' => 'SES', 'signingMode' => 'sequential', 'signers' => [['name' => 'Bea', 'email' => 'bea@example.org']]]
		);

		$request = array_values(array_filter($saved, static fn (array $o): bool => isset($o['initiatorUserId'])))[0] ?? [];
		$signer = array_values(array_filter($saved, static fn (array $o): bool => isset($o['signingRequestId'])))[0] ?? [];
		// Validation passes on the readable file's name; the request then carries the document's own name.
		$this->assertSame(expected: 'besluit.pdf', actual: $request['documentName'] ?? null);
		$this->assertSame(expected: 'Bea', actual: $signer['displayName'] ?? null);

	}//end testAnAgentRequestIsReadInTheToolsOwnWords()

	/**
	 * Filinq's own path never claims mcp, even when the request data asks it to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-agent-initiated-writes-are-attributable-req-ddhat-003
	 */
	public function testTheRequestDataCannotClaimMcpAttribution(): void {
		$captured = [];
		$this->captureTheCreatedRequest(captured: $captured);
		$this->persistAuditsThroughTheRealService();

		$this->service->createRequest(
			data: [
				'documentFileId' => '7',
				'documentName' => 'internal.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
				'initiatedVia' => 'mcp',
			]
		);

		$this->assertArrayNotHasKey('initiatedVia', $captured);
		$this->assertSame([], $this->persistedAudits[0][1]['extra']);

	}//end testTheRequestDataCannotClaimMcpAttribution()

	/**
	 * Issue #1209: a request that names nobody to sign is refused with a 400
	 * before anything is stored, instead of being saved as a PENDING request
	 * nobody can ever sign.
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsARequestWithoutSigners(): void {
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->expects($this->never())->method('saveObject');

		foreach ([[], [['displayName' => 'Nobody reachable']], [['userId' => '', 'email' => '  ']]] as $signers) {
			try {
				$this->service->createRequest(
					data: [
						'documentFileId' => '1001',
						'documentName' => 'besluit.pdf',
						'signatureLevel' => 'SES',
						'signingMode' => 'sequential',
						'signers' => $signers,
					]
				);
				$this->fail('createRequest() must refuse a request without a reachable signer: '.json_encode($signers));
			} catch (RuntimeException $e) {
				$this->assertSame(400, $e->getCode());
				$this->assertStringContainsString('signer', $e->getMessage());
			}
		}

	}//end testCreateRequestRejectsARequestWithoutSigners()

	/**
	 * Issue #1209: the signers sent with the form are stored as signer records
	 * linked to the new request.
	 *
	 * @return void
	 */
	public function testCreateRequestStoresTheSignersItIsGiven(): void {
		$saved = [];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-1209' : 'signer-'.count($saved);
				return $object;
			}
		);

		$result = $this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [
					['displayName' => 'Bea', 'email' => 'bea@example.org'],
					['displayName' => 'Carl', 'userId' => 'carl'],
				],
			]
		);

		$signerRecords = array_values(array_filter($saved, static fn (array $o) => isset($o['signingRequestId']) === true));
		$this->assertCount(2, $signerRecords);
		$this->assertSame('req-1209', $signerRecords[0]['signingRequestId']);
		$this->assertSame('bea@example.org', $signerRecords[0]['email']);
		$this->assertSame('carl', $signerRecords[1]['userId']);
		$this->assertCount(2, $result['signerIds']);

	}//end testCreateRequestStoresTheSignersItIsGiven()

	/**
	 * A parallel request stores a record for every signer at once, each with the
	 * signer's user id and outside any envelope, so the signerRecord
	 * `signingRequested` rule tells every one of them a document waits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-signer-hears-a-document-waits
	 */
	public function testAParallelRequestStoresEverySignerOutsideAnEnvelope(): void {
		$saved = [];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-1220' : 'signer-'.count($saved);
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'parallel',
				'signers' => [
					['displayName' => 'Anna', 'userId' => 'anna'],
					['displayName' => 'Bert', 'userId' => 'bert'],
					['displayName' => 'Cees', 'userId' => 'cees'],
				],
			]
		);

		$signerRecords = array_values(array_filter($saved, static fn (array $o) => isset($o['signingRequestId']) === true));
		$this->assertSame(['anna', 'bert', 'cees'], array_column($signerRecords, 'userId'));
		foreach ($signerRecords as $record) {
			$this->assertSame('PENDING', $record['status']);
			$this->assertSame('', (string) ($record['envelopeRef'] ?? ''));
		}

	}//end testAParallelRequestStoresEverySignerOutsideAnEnvelope()

	/**
	 * A signer named only by user id is stored without an e-mail key, and
	 * every field of every stored signer record validates against the real
	 * signerRecord fragment. Before this fix the record carried `email: ''`,
	 * which `format: email` refuses (it saved only because the register
	 * validates softly).
	 *
	 * @return void
	 */
	public function testAUserOnlySignerRecordValidatesAgainstTheRegister(): void {
		$saved = [];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-1' : 'signer-'.count($saved);
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [
					['displayName' => 'Carl', 'userId' => 'carl'],
					['displayName' => 'Bea', 'email' => 'bea@example.org'],
				],
			]
		);

		$signerRecords = array_values(array_filter($saved, static fn (array $o) => isset($o['signingRequestId']) === true));
		$this->assertCount(2, $signerRecords);
		$this->assertArrayNotHasKey('email', $signerRecords[0]);
		$this->assertSame('bea@example.org', $signerRecords[1]['email']);

		$descriptor = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'));
		$properties = $descriptor->components->schemas->signerRecord->properties;
		$validator = new \Opis\JsonSchema\Validator();
		foreach ($signerRecords as $record) {
			foreach ($record as $field => $value) {
				$this->assertObjectHasProperty($field, $properties, 'signerRecord declares ' . $field);
				$property = clone $properties->{$field};
				// A boolean `required` on a property is OpenRegister's, not JSON Schema's.
				unset($property->required);
				$result = $validator->validate(json_decode(json_encode($value)), json_encode($property));
				$this->assertTrue($result->isValid(), $field . ' = ' . json_encode($value) . ' must validate');
			}
		}

	}//end testAUserOnlySignerRecordValidatesAgainstTheRegister()

	/**
	 * createRequest() rejects missing documentFileId.
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsEmptyDocumentFileId(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Document file ID is required');

		$this->service->createRequest(
			data: [
				'documentFileId' => '',
				'documentName' => 'test.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
			]
		);

	}//end testCreateRequestRejectsEmptyDocumentFileId()

	/**
	 * createRequest() rejects an invalid signature level.
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsInvalidSignatureLevel(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid signature level');

		$this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'test.pdf',
				'signatureLevel' => 'INVALID',
				'signingMode' => 'sequential',
			]
		);

	}//end testCreateRequestRejectsInvalidSignatureLevel()

	/**
	 * createRequest() rejects an invalid signing mode.
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsInvalidSigningMode(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Invalid signing mode');

		$this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'test.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'unknown-mode',
			]
		);

	}//end testCreateRequestRejectsInvalidSigningMode()

	/**
	 * getRequest() returns the object when found.
	 *
	 * @return void
	 */
	public function testGetRequestReturnsObjectWhenFound(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
		];
		$this->objectService->method('find')->willReturn($requestData);

		$result = $this->service->getRequest(requestId: 'req-001');

		$this->assertSame('PENDING', $result['status']);

	}//end testGetRequestReturnsObjectWhenFound()

	/**
	 * getRequest() answers null for a request that does not exist, the same
	 * answer a caller gets for one that is not theirs.
	 *
	 * @return void
	 */
	public function testGetRequestReturnsNullWhenNotFound(): void {
		$this->objectService->method('find')->willReturn(null);

		$this->assertNull(actual: $this->service->getRequest(requestId: 'does-not-exist'));

	}//end testGetRequestReturnsNullWhenNotFound()

	/**
	 * listRequests() returns an array of request arrays when the paginated
	 * search surface yields plain associative arrays.
	 *
	 * Locks the register/schema-context refactor: listRequests() resolves
	 * results via buildSearchQuery()+searchObjectsPaginated() (not findAll),
	 * which return a ['results' => [...]] envelope.
	 *
	 * @return void
	 */
	public function testListRequestsReturnsArray(): void {
		$this->objectService->method('buildSearchQuery')->willReturn(['_limit' => 1000]);
		$this->objectService->method('searchObjectsPaginated')->willReturn(
			[
				'results' => [
					['id' => 'req-001', 'status' => 'PENDING'],
					['id' => 'req-002', 'status' => 'COMPLETED'],
				],
			]
		);

		$result = $this->service->listRequests();

		$this->assertCount(2, $result);
		$this->assertSame('req-001', $result[0]['id']);
		$this->assertSame('COMPLETED', $result[1]['status']);

	}//end testListRequestsReturnsArray()

	/**
	 * listRequests() serialises OpenRegister ObjectEntity results via
	 * jsonSerialize() rather than casting them to array.
	 *
	 * Regression lock for the signing Entity-vs-array bug: when
	 * searchObjectsPaginated() returns ObjectEntity instances (the real
	 * OpenRegister behaviour), listRequests() must call ->jsonSerialize()
	 * to obtain the flat record. A naive (array) cast would expose the
	 * entity's protected properties instead of the object data, dropping the
	 * 'id'/'status' fields the callers depend on.
	 *
	 * @return void
	 */
	public function testListRequestsSerialisesObjectEntitiesViaJsonSerialize(): void {
		$entityOne = $this->makeSigningRequestEntity(['id' => 'req-001', 'status' => 'PENDING']);
		$entityTwo = $this->makeSigningRequestEntity(['id' => 'req-002', 'status' => 'COMPLETED']);

		$this->objectService->method('buildSearchQuery')->willReturn(['_limit' => 1000]);
		$this->objectService->method('searchObjectsPaginated')->willReturn(
			['results' => [$entityOne, $entityTwo]]
		);

		$result = $this->service->listRequests();

		$this->assertCount(2, $result);
		// The flat record fields are present, proving jsonSerialize() was used.
		$this->assertSame('req-001', $result[0]['id']);
		$this->assertSame('PENDING', $result[0]['status']);
		$this->assertSame('req-002', $result[1]['id']);
		$this->assertSame('COMPLETED', $result[1]['status']);

	}//end testListRequestsSerialisesObjectEntitiesViaJsonSerialize()

	/**
	 * listRequests() applies the WF2 non-admin visibility filter so a caller
	 * only sees requests they initiated or are a signer on.
	 *
	 * @return void
	 */
	public function testListRequestsFiltersForNonAdminCaller(): void {
		$this->objectService->method('buildSearchQuery')->willReturnCallback(
			fn (array $requestParams = [], string $register = '', string $schema = ''): array => $requestParams
		);
		$this->objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query = []): array {
				if (isset($query['userId']) === true) {
					// The signer records of alice: one on req-002, one under someone else's id.
					return [
						'results' => [
							['id' => 'signer-1', 'signingRequestId' => 'req-002', 'userId' => 'alice'],
							['id' => 'signer-9', 'signingRequestId' => 'req-003', 'userId' => 'carol'],
						],
					];
				}

				return [
					'results' => [
						['id' => 'req-001', 'status' => 'PENDING', 'initiatorUserId' => 'alice'],
						['id' => 'req-002', 'status' => 'PENDING', 'initiatorUserId' => 'bob', 'signerIds' => ['signer-1']],
						['id' => 'req-003', 'status' => 'PENDING', 'initiatorUserId' => 'bob', 'signerIds' => ['signer-9']],
						// A request that lists alice's USER id where a signer record id belongs grants nothing.
						['id' => 'req-004', 'status' => 'PENDING', 'initiatorUserId' => 'bob', 'signerIds' => ['alice']],
					],
				];
			}
		);

		$result = $this->service->listRequests(callerUserId: 'alice');

		// alice initiated req-001 and signs req-002; req-003 is hidden.
		$this->assertCount(2, $result);
		$ids = array_column($result, 'id');
		$this->assertContains('req-001', $ids);
		$this->assertContains('req-002', $ids);
		$this->assertNotContains('req-003', $ids);
		$this->assertNotContains(needle: 'req-004', haystack: $ids);

	}//end testListRequestsFiltersForNonAdminCaller()

	/**
	 * listRequests() returns every request unfiltered for an UNSCOPED caller.
	 *
	 * callerUserId='' is the single explicit scoping bypass — the spelling an
	 * admin caller uses (SigningController::listRequests()).
	 *
	 * @return void
	 */
	public function testListRequestsReturnsAllForAdminCaller(): void {
		$this->objectService->method('buildSearchQuery')->willReturn(['_limit' => 1000]);
		$this->objectService->method('searchObjectsPaginated')->willReturn(
			[
				'results' => [
					['id' => 'req-001', 'status' => 'PENDING', 'initiatorUserId' => 'alice'],
					['id' => 'req-003', 'status' => 'PENDING', 'initiatorUserId' => 'bob', 'signerIds' => ['carol']],
				],
			]
		);

		$result = $this->service->listRequests(callerUserId: '');

		$this->assertCount(2, $result);

	}//end testListRequestsReturnsAllForAdminCaller()

	/**
	 * getRequest() denies a SCOPED caller who is neither initiator nor signer.
	 *
	 * NEGATIVE CONTROL for the WF2 / Wilco #6 caller-scoping contract. Before
	 * this test the single-record scoping in getRequest() was pinned by NOTHING
	 * — deleting the guard entirely left the whole suite green. Access denied
	 * must collapse to null, the SAME shape as not-found, so an unrelated user
	 * cannot probe request-ID existence.
	 *
	 * @return void
	 */
	public function testGetRequestReturnsNullForScopedCallerWhoIsNeitherInitiatorNorSigner(): void {
		$this->objectService->method('find')->willReturn(
			$this->makeSigningRequestEntity(
				[
					'id' => 'req-001',
					'status' => 'PENDING',
					'initiatorUserId' => 'bob',
					'signerIds' => ['carol'],
				]
			)
		);

		$result = $this->service->getRequest(requestId: 'req-001', callerUserId: 'mallory');

		$this->assertNull($result);

	}//end testGetRequestReturnsNullForScopedCallerWhoIsNeitherInitiatorNorSigner()

	/**
	 * getRequest() allows a SCOPED caller who is the initiator.
	 *
	 * Positive control for the test above: proves the scoped path can return a
	 * record at all, so the null assertion there is evidence about the GUARD
	 * and not about a broken fixture.
	 *
	 * @return void
	 */
	public function testGetRequestAllowsScopedInitiator(): void {
		$this->objectService->method('find')->willReturn(
			$this->makeSigningRequestEntity(
				[
					'id' => 'req-001',
					'status' => 'PENDING',
					'initiatorUserId' => 'bob',
					'signerIds' => ['carol'],
				]
			)
		);

		$result = $this->service->getRequest(requestId: 'req-001', callerUserId: 'bob');

		$this->assertIsArray($result);
		$this->assertSame('req-001', $result['id']);

	}//end testGetRequestAllowsScopedInitiator()

	/**
	 * getRequest() allows a SCOPED caller who is a listed signer.
	 *
	 * @return void
	 */
	public function testGetRequestAllowsScopedSigner(): void {
		$this->objectService->method('find')->willReturnCallback(
			fn (string $id = ''): mixed => match ($id) {
				'req-001' => $this->makeSigningRequestEntity(
					data: [
						'id' => 'req-001',
						'status' => 'PENDING',
						'initiatorUserId' => 'bob',
						'signerIds' => ['signer-1'],
					]
				),
				'signer-1' => ['id' => 'signer-1', 'signingRequestId' => 'req-001', 'userId' => 'carol'],
				default => null,
			}
		);

		$result = $this->service->getRequest(requestId: 'req-001', callerUserId: 'carol');

		$this->assertIsArray($result);
		$this->assertSame('req-001', $result['id']);
		$this->assertNull(actual: $this->service->getRequest(requestId: 'req-001', callerUserId: 'mallory'));
		$this->assertNull(actual: $this->service->getRequest(requestId: 'req-missing', callerUserId: 'carol'));

	}//end testGetRequestAllowsScopedSigner()

	/**
	 * getRequest() returns the record UNSCOPED for callerUserId=''.
	 *
	 * That is the single explicit bypass an admin caller uses — the caller
	 * would be denied by the scoped test above.
	 *
	 * @return void
	 */
	public function testGetRequestReturnsRecordForUnscopedCaller(): void {
		$this->objectService->method('find')->willReturn(
			$this->makeSigningRequestEntity(
				[
					'id' => 'req-001',
					'status' => 'PENDING',
					'initiatorUserId' => 'bob',
					'signerIds' => ['carol'],
				]
			)
		);

		$result = $this->service->getRequest(requestId: 'req-001', callerUserId: '');

		$this->assertIsArray($result);
		$this->assertSame('req-001', $result['id']);

	}//end testGetRequestReturnsRecordForUnscopedCaller()

	/**
	 * Build an ObjectEntity-like double whose jsonSerialize() returns the
	 * given flat record, mirroring OpenRegister's real return shape.
	 *
	 * @param array<string, mixed> $data The record to expose via jsonSerialize().
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity
	 */
	private function makeSigningRequestEntity(array $data): \OCA\OpenRegister\Db\ObjectEntity {
		return new class($data) extends \OCA\OpenRegister\Db\ObjectEntity {
			/**
			 * @var array<string, mixed>
			 */
			private array $record;

			/**
			 * @param array<string, mixed> $record The flat record.
			 */
			public function __construct(array $record) {
				$this->record = $record;
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->record;
			}
		};

	}//end makeSigningRequestEntity()

	/**
	 * sign() marks the signer SIGNED and logs the audit event.
	 *
	 * @return void
	 */
	public function testSignHappyPath(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'bob',
			'signerIds' => ['signer-001'],
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerData,
			$requestData,
			$requestData,
			$signerData
		);
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$this->persistAuditsThroughTheRealService();

		$result = $this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame('SIGNED', $result['status']);
		$this->assertArrayHasKey('signedAt', $result);
		$this->assertPersistedAudit(action: 'docudesk.signing.SIGNED', context: ['signRequestId' => 'req-001', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => 'SES', 'provider' => 'native', 'extraKeys' => ['identityEvidence']]);

	}//end testSignHappyPath()

	/**
	 * A portal signature records its assurance level, capped by the session
	 * trust and never QES (portal-signing-surface REQ-DDPSS-005).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md#scenario-a-substantial-trust-portal-signature-is-aes-never-qes
	 */
	public function testPortalSignatureRecordsAssuranceNoHigherThanTheSession(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'AES',
			'provider' => 'native',
			'initiatorUserId' => 'bob',
			'signerIds' => ['signer-001'],
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'email' => 'mark@home.example',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerData,
			$requestData,
			$requestData,
			$signerData
		);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;

				return $object;
			}
		);

		$result = $this->service->sign(
			requestId: 'req-001',
			signerId: 'signer-001',
			verifiedActor: [
				'email' => 'mark@home.example',
				'subjectRef' => 'sub-1',
				'identityRef' => 'sub-1',
				'trust' => 'low',
				'jti' => 'jti-1',
			]
		);

		$this->assertSame('SES', $result['signatureAssurance'] ?? null, 'A low session caps an AES request at SES.');
		$this->assertSame('SES', $saved[0]['signatureAssurance'] ?? null, 'The capped level is what is stored.');

	}//end testPortalSignatureRecordsAssuranceNoHigherThanTheSession()

	/**
	 * An in-app signature carries no portal assurance field.
	 *
	 * @return void
	 */
	public function testInAppSignatureRecordsNoPortalAssurance(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'bob',
			'signerIds' => ['signer-001'],
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerData,
			$requestData,
			$requestData,
			$signerData
		);
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$result = $this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertArrayNotHasKey('signatureAssurance', $result);

	}//end testInAppSignatureRecordsNoPortalAssurance()

	/**
	 * The signing lock is released before the signed file is written over the document.
	 *
	 * @return void
	 */
	public function testCompletingReleasesTheDocumentLockBeforeTheSignedFileIsWritten(): void {
		$request = ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'alice', 'documentFileId' => '42', 'signerIds' => ['signer-001']];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signerPending, $request, $signerSigned, $request);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturn('SIGNED-BYTES');
		$this->providerFactory->method('getProvider')->willReturn($provider);

		$order = [];
		$lock = $this->createMock(\OCA\Filinq\Service\Signing\SigningDocumentLock::class);
		$lock->method('release')->willReturnCallback(static function () use (&$order): bool {
			$order[] = 'release';
			return true;
		});
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$file->method('putContent')->willReturnCallback(static function () use (&$order): void {
			$order[] = 'write';
		});
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->rebuild(documentLock: $lock)->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame(['release', 'write'], $order);
	}//end testCompletingReleasesTheDocumentLockBeforeTheSignedFileIsWritten()

	/**
	 * The completing signature produces + stores a signed artifact and sets
	 * signedDocumentRef to that artifact (native-ses-signature-embedding).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-all-signers-complete
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-the-signed-reference-points-at-the-artifact-not-the-original
	 */
	public function testCompletingSignatureStoresArtifactAndSetsRef(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001'],
		];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerPending,
			$request,
			$signerSigned,
			$request
		);

		$captured = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured): array {
				if (($object['status'] ?? '') === 'COMPLETED') {
					$captured = $object;
				}

				return $object;
			}
		);

		// Provider produces signed bytes.
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturn('SIGNED-BYTES');
		$this->providerFactory->method('getProvider')->willReturn($provider);

		// File resolves through the initiator folder; putContent creates the version.
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$stored = null;
		$file->method('putContent')->willReturnCallback(function ($bytes) use (&$stored): void {
			$stored = $bytes;
		});

		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame('SIGNED-BYTES', $stored, 'The signed bytes must be stored as a new file version.');
		$this->assertSame('COMPLETED', $captured['status'] ?? null);
		$expectedRef = '42:signed:' . substr(hash('sha256', 'SIGNED-BYTES'), 0, 16);
		$this->assertSame($expectedRef, $captured['signedDocumentRef'] ?? null);
		$this->assertStringStartsWith('42:signed:', $captured['signedDocumentRef'] ?? '');
		$this->assertNotSame('42', $captured['signedDocumentRef'] ?? null, 'Ref must not be the unsigned original file id.');

	}//end testCompletingSignatureStoresArtifactAndSetsRef()

	/**
	 * A partial signature saves the request IN_PROGRESS and stops reading signers at the first unsigned one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-sequential-signing-progresses-through-signers
	 */
	public function testAPartialSignatureMovesTheRequestInProgressAndStopsAtTheFirstUnsigned(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001', 'signer-002'],
		];
		$found = [];
		$rows  = [
			'req-001' => $request,
			'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'],
			'signer-002' => ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'status' => 'PENDING'],
		];
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id) use (&$found, $rows): ?array {
				$found[] = $id;
				return ($rows[$id] ?? null);
			}
		);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved): array {
				$saved[] = [($object['id'] ?? ''), ($object['status'] ?? '')];
				return $object;
			}
		);

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertNotContains('signer-002', $found);
		$this->assertSame(['req-001', 'IN_PROGRESS'], end($saved));
		$this->assertNotContains(['req-001', 'COMPLETED'], $saved);

	}//end testAPartialSignatureMovesTheRequestInProgressAndStopsAtTheFirstUnsigned()

	/**
	 * Run alice's signature as the second signer of a two-signer request.
	 *
	 * @param array<string, mixed> $request The request fields over the defaults.
	 * @param array<string, mixed> $first   The first signer's fields over the defaults.
	 * @param array<string, mixed> $second  Alice's signer fields over the defaults.
	 *
	 * @return array<int, array{0: string, 1: string}> The saved [id, status] pairs.
	 */
	private function signAsSecond(array $request, array $first = [], array $second = []): array {
		$rows = [
			'req-001' => array_merge(
				['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'carol', 'documentFileId' => '42', 'signerIds' => ['signer-001', 'signer-002']],
				$request
			),
			'signer-001' => array_merge(['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'displayName' => 'Bob', 'status' => 'PENDING'], $first),
			'signer-002' => array_merge(['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'], $second),
		];
		$this->objectService->method('find')->willReturnCallback(static fn (string $id): ?array => ($rows[$id] ?? null));
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved): array {
				$saved[] = [($object['id'] ?? ''), ($object['status'] ?? '')];
				return $object;
			}
		);

		$this->service->sign(requestId: 'req-001', signerId: 'signer-002');

		return $saved;
	}//end signAsSecond()

	/**
	 * In sequential mode B cannot sign before A, and nothing is written.
	 *
	 * @return void
	 */
	public function testASequentialSignerCannotSignBeforeTheSignerBefore(): void {
		$this->auditService->expects($this->never())->method('logEvent');

		try {
			$this->signAsSecond(request: ['signingMode' => 'sequential']);
			$this->fail('The second signer signed first.');
		} catch (\RuntimeException $refusal) {
			$this->assertSame(
				"It is not this signer's turn yet: this request is signed in order, and Bob must sign first.",
				$refusal->getMessage()
			);
		}
	}//end testASequentialSignerCannotSignBeforeTheSignerBefore()

	/**
	 * A request that names no mode is sequential, the schema's default.
	 *
	 * @return void
	 */
	public function testARequestWithoutAModeIsSignedInOrder(): void {
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Bob must sign first');

		$this->signAsSecond(request: []);
	}//end testARequestWithoutAModeIsSignedInOrder()

	/**
	 * In parallel mode B may sign before A.
	 *
	 * @return void
	 */
	public function testAParallelSignerMaySignBeforeTheOthers(): void {
		$saved = $this->signAsSecond(request: ['signingMode' => 'parallel']);

		$this->assertSame(['signer-002', 'SIGNED'], $saved[0]);
	}//end testAParallelSignerMaySignBeforeTheOthers()

	/**
	 * Once A has signed, B may sign; and a signer ordered first may sign though listed second.
	 *
	 * @return void
	 */
	public function testASequentialSignerSignsOnceTheEarlierSignersHave(): void {
		$this->assertSame(['signer-002', 'SIGNED'], $this->signAsSecond(request: ['signingMode' => 'sequential'], first: ['status' => 'SIGNED'])[0]);
	}//end testASequentialSignerSignsOnceTheEarlierSignersHave()

	/**
	 * The order field, not the position in the list, places a signer.
	 *
	 * @return void
	 */
	public function testTheOrderFieldPlacesTheSigner(): void {
		$saved = $this->signAsSecond(request: ['signingMode' => 'sequential'], first: ['order' => 2], second: ['order' => 1]);

		$this->assertSame(['signer-002', 'SIGNED'], $saved[0]);
	}//end testTheOrderFieldPlacesTheSigner()

	/**
	 * A single-signer request still PENDING is saved IN_PROGRESS before it is saved COMPLETED.
	 *
	 * @return void
	 */
	public function testASingleSignerRequestStepsThroughInProgressToCompleted(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001'],
		];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned  = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signerPending, $request, $signerSigned, $request);

		$requestStatuses = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$requestStatuses): array {
				if (($object['id'] ?? '') === 'req-001') {
					$requestStatuses[] = ($object['status'] ?? '');
				}

				return $object;
			}
		);

		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturn('SIGNED-BYTES');
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame(['IN_PROGRESS', 'COMPLETED'], $requestStatuses);

	}//end testASingleSignerRequestStepsThroughInProgressToCompleted()

	/**
	 * A portal completion hands the verified actor to the artifact: the email is the signer and the portal evidence is bound.
	 *
	 * @return void
	 */
	public function testAPortalCompletionBindsThePortalActorInTheArtifact(): void {
		$store = [
			'req-001' => [
				'id' => 'req-001',
				'status' => 'IN_PROGRESS',
				'signatureLevel' => 'SES',
				'provider' => 'native',
				'initiatorUserId' => 'bob',
				'documentFileId' => '42',
				'signerIds' => ['signer-001'],
			],
			'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'email' => 'mark@home.example', 'status' => 'PENDING'],
		];
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id) use (&$store): ?array {
				return ($store[$id] ?? null);
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$store): array {
				if (isset($object['id']) === true) {
					$store[$object['id']] = $object;
				}

				return $object;
			}
		);

		$context  = null;
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturnCallback(
			static function (string $content, array $ctx) use (&$context): string {
				$context = $ctx;
				return 'SIGNED-BYTES';
			}
		);
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(
			requestId: 'req-001',
			signerId: 'signer-001',
			verifiedActor: [
				'email' => 'mark@home.example',
				'subjectRef' => 'sub-1',
				'identityRef' => 'id-1',
				'trust' => 'low',
				'jti' => 'jti-1',
			],
			signatureData: ['consent' => true]
		);

		$this->assertSame('COMPLETED', $store['req-001']['status']);
		$this->assertIsArray($context);
		$this->assertSame('mark@home.example', $context['signer']);
		$this->assertSame('sub-1', $context['portalSubjectRef'] ?? null);
		$this->assertSame('id-1', $context['portalIdentityRef'] ?? null);
		$this->assertSame('low', $context['portalTrust'] ?? null);
		$this->assertSame('jti-1', $context['portalJti'] ?? null);

	}//end testAPortalCompletionBindsThePortalActorInTheArtifact()

	/**
	 * Honest-completion gate: when the provider cannot produce an artifact the
	 * completing signature fails and the request is NOT marked COMPLETED.
	 *
	 * @return void
	 */
	public function testHonestCompletionGateWhenProviderCannotProduce(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001'],
		];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerPending,
			$request,
			$signerSigned,
			$request
		);

		$sawCompleted = false;
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$sawCompleted): array {
				if (($object['status'] ?? '') === 'COMPLETED') {
					$sawCompleted = true;
				}

				return $object;
			}
		);

		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willThrowException(
			new RuntimeException('signing_verification_secret is unset')
		);
		$this->providerFactory->method('getProvider')->willReturn($provider);

		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$threw = false;
		try {
			$this->service->sign(requestId: 'req-001', signerId: 'signer-001');
		} catch (RuntimeException $e) {
			$threw = true;
			$this->assertStringContainsString('secret', $e->getMessage());
		}

		$this->assertTrue($threw, 'The completing signature must fail loudly.');
		$this->assertFalse($sawCompleted, 'The request must NOT be marked COMPLETED without an artifact.');

	}//end testHonestCompletionGateWhenProviderCannotProduce()

	/**
	 * Live, a native request on a server with no signing secret stored the
	 * signature and its SIGNED audit entry, then failed at completion: the
	 * request stayed in progress and the signer could never sign again. The
	 * signature is now refused before anything is written.
	 *
	 * @return void
	 */
	public function testASignatureThatCouldNeverCompleteIsRefusedBeforeAnythingIsWritten(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'bob',
			'signerIds' => ['signer-001'],
		];
		$signer  = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signer, $request, $request, $signer);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->auditService->expects($this->never())->method('logEvent');

		$config = $this->createMock(originalClassName: \OCP\IAppConfig::class);
		$config->method('getValueString')->willReturn('');
		$native = new \OCA\Filinq\Service\Signing\NativeSigningProvider(
			logger: $this->createMock(originalClassName: \Psr\Log\LoggerInterface::class),
			settingsService: $this->settingsService,
			config: $config
		);
		$this->providerFactory->method('getProvider')->willReturn($native);

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'signing_verification_secret is unset');
		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testASignatureThatCouldNeverCompleteIsRefusedBeforeAnythingIsWritten()

	/**
	 * sign() throws when signer record belongs to a different request.
	 *
	 * @return void
	 */
	public function testSignThrowsOnSignerRequestMismatch(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-other',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signerData, $requestData);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('does not belong to this signing request');

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignThrowsOnSignerRequestMismatch()

	/**
	 * sign() throws when the authenticated user is not the signer.
	 *
	 * @return void
	 */
	public function testSignThrowsWhenUserIsNotSigner(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'charlie',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signerData, $requestData);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to sign as this signer');

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignThrowsWhenUserIsNotSigner()

	/**
	 * cancelRequest() transitions the request status to CANCELLED.
	 *
	 * @return void
	 */
	public function testCancelRequestTransitionsToCancel(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
		];

		$this->objectService->method('find')->willReturn($requestData);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$this->persistAuditsThroughTheRealService();

		$result = $this->service->cancelRequest(requestId: 'req-001');

		$this->assertSame('CANCELLED', $result['status']);
		$this->assertSame([['docudesk.signing.CANCELLED', ['signRequestId' => 'req-001', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => '', 'provider' => '', 'extra' => []]]], $this->persistedAudits);

	}//end testCancelRequestTransitionsToCancel()

	/**
	 * A new request locks its document.
	 *
	 * @return void
	 */
	public function testANewRequestLocksItsDocument(): void {
		$lock = $this->createMock(\OCA\Filinq\Service\Signing\SigningDocumentLock::class);
		$lock->expects($this->once())->method('lock')->with($this->callback(static fn (array $request): bool => ($request['documentFileId'] ?? '') === '1001'));
		$lock->expects($this->never())->method('release');
		$saved = ['id' => 'req-001', 'documentFileId' => '1001', 'documentName' => 'besluit.pdf', 'initiatorUserId' => 'alice', 'signatureLevel' => 'SES', 'signingMode' => 'sequential', 'status' => 'PENDING', 'provider' => 'native', 'signerIds' => []];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturn($saved);
		$this->persistAuditsThroughTheRealService();

		$this->rebuild(documentLock: $lock)->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);
	}//end testANewRequestLocksItsDocument()

	/**
	 * A cancelled request lets its document go.
	 *
	 * @return void
	 */
	public function testCancellingReleasesTheDocumentLock(): void {
		$lock = $this->createMock(\OCA\Filinq\Service\Signing\SigningDocumentLock::class);
		$lock->expects($this->once())->method('release')->with($this->callback(static fn (array $request): bool => ($request['status'] ?? '') === 'CANCELLED'));
		$this->objectService->method('find')->willReturn(['id' => 'req-001', 'status' => 'PENDING', 'documentFileId' => '1001']);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$this->persistAuditsThroughTheRealService();

		$this->rebuild(documentLock: $lock)->cancelRequest(requestId: 'req-001');
	}//end testCancellingReleasesTheDocumentLock()

	/**
	 * Cancelling a request moves its PENDING signer records to CANCELLED and leaves the others alone.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-initiator-cancels-a-signing-request
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-cancelled-request-stops-reminding
	 */
	public function testCancelRequestMarksPendingSignerRecordsCancelled(): void {
		$records = [
			'req-001' => ['id' => 'req-001', 'status' => 'PENDING', 'signerIds' => ['s1', 's2', 's3']],
			's1' => ['id' => 's1', 'status' => 'PENDING'],
			's2' => ['id' => 's2', 'status' => 'SIGNED'],
			's3' => ['id' => 's3', 'status' => 'PENDING'],
			's4' => ['id' => 's4', 'status' => 'PENDING'],
		];
		$records['req-001']['signerIds'][] = 's4';
		$records['req-001']['signerIds'][] = 's5';
		$this->objectService->method('find')->willReturnCallback(
			static function (mixed ...$args) use ($records): array {
				$id = $args['id'] ?? $args[0];
				if ($id === 's5') {
					throw new RuntimeException('signer record unreadable');
				}

				return $records[$id];
			}
		);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (mixed ...$args) use (&$saved): array {
				$object = $args['object'] ?? $args[0];
				$saved[] = [$object['id'] ?? '', $object['status'] ?? ''];
				return $object;
			}
		);
		$this->persistAuditsThroughTheRealService();

		$result = $this->service->cancelRequest(requestId: 'req-001');

		$this->assertSame('CANCELLED', $result['status']);
		$this->assertContains(['s1', 'CANCELLED'], $saved);
		$this->assertContains(['s3', 'CANCELLED'], $saved);
		$this->assertContains(['s4', 'CANCELLED'], $saved, 'An unreadable record does not stop the rest.');
		$this->assertNotContains(['s2', 'CANCELLED'], $saved);

	}//end testCancelRequestMarksPendingSignerRecordsCancelled()

	/**
	 * With OpenRegister's lifecycle engine, cancelRequest() applies the declared
	 * `cancel` transition on filinq's behalf instead of hand-setting the status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	public function testCancelRequestUsesTheDeclaredLifecycleTransition(): void {
		$engine = new class {
			/**
			 * @var array<int, array<int, string>>
			 */
			public array $calls = [];

			/**
			 * @param string $objectId The object.
			 * @param string $action   The transition.
			 * @param string $app      The app.
			 *
			 * @return null
			 */
			public function transitionAsSystem(string $objectId, string $action, string $app) {
				$this->calls[] = [$objectId, $action, $app];
				return null;
			}
		};
		$this->settingsService->method('getTransitionEngine')->willReturn($engine);
		$this->objectService->method('find')->willReturn(['id' => 'req-001', 'status' => 'PENDING']);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->persistAuditsThroughTheRealService();

		$result = $this->service->cancelRequest(requestId: 'req-001');

		$this->assertSame([['req-001', 'cancel', 'filinq']], $engine->calls);
		$this->assertSame('CANCELLED', $result['status']);
		$this->assertCount(1, $this->persistedAudits);

	}//end testCancelRequestUsesTheDeclaredLifecycleTransition()

	/**
	 * A transition the lifecycle refuses leaves no CANCELLED audit entry behind.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md#requirement-a-cancelled-request-must-be-visibly-cancelled-and-must-not-be-re-signable
	 */
	public function testARefusedTransitionRecordsNoCancellation(): void {
		$engine = new class {
			/**
			 * @param string $objectId The object.
			 * @param string $action   The transition.
			 * @param string $app      The app.
			 *
			 * @return never
			 */
			public function transitionAsSystem(string $objectId, string $action, string $app) {
				throw new RuntimeException('Transition "cancel" is not allowed from COMPLETED');
			}
		};
		$this->settingsService->method('getTransitionEngine')->willReturn($engine);
		$this->objectService->method('find')->willReturn(['id' => 'req-001', 'status' => 'PENDING']);
		$this->auditService->expects($this->never())->method('logEvent');

		try {
			$this->service->cancelRequest(requestId: 'req-001');
			$this->fail('the refusal must surface');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('not allowed', $e->getMessage());
		}

	}//end testARefusedTransitionRecordsNoCancellation()

	/**
	 * Cancel a request through the declared lifecycle and capture what the
	 * conclusion emitter dispatches.
	 *
	 * @param array<string, mixed> $request The stored request.
	 *
	 * @return array<int, object> The dispatched events.
	 */
	private function cancelAndCaptureEvents(array $request): array {
		$engine = new class {
			/**
			 * @param string $objectId The object.
			 * @param string $action   The transition.
			 * @param string $app      The app.
			 *
			 * @return null
			 */
			public function transitionAsSystem(string $objectId, string $action, string $app) {
				return null;
			}
		};
		$this->settingsService->method('getTransitionEngine')->willReturn($engine);
		$this->objectService->method('find')->willReturn($request);
		$dispatched = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$dispatched): void {
				$dispatched[] = $event;
			}
		);

		$this->service->cancelRequest(requestId: (string)$request['id']);

		return $dispatched;

	}//end cancelAndCaptureEvents()

	/**
	 * A cancelled request a consumer raised dispatches SigningConcludedEvent with
	 * status cancelled and the consumer's provenance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-a-declined-or-cancelled-delegated-request-emits-the-event
	 */
	public function testCancellingADelegatedRequestEmitsTheConclusion(): void {
		$events = $this->cancelAndCaptureEvents([
			'id' => 'req-001', 'status' => 'PENDING', 'initiatorUserId' => 'alice', 'signerIds' => ['bob'],
			'sourceApp' => 'shillinq', 'subjectRegister' => 'finance', 'subjectSchema' => 'invoice', 'subjectId' => 'inv-1',
			'externalReference' => 'INV-1', 'correlationId' => 'corr-1',
		]);

		$this->assertCount(expectedCount: 1, haystack: $events);
		$this->assertInstanceOf(SigningConcludedEvent::class, $events[0]);
		$this->assertSame(expected: 'cancelled', actual: $events[0]->getStatus());
		$this->assertSame(expected: 'req-001', actual: $events[0]->getSigningRequestId());
		$this->assertSame(expected: ['shillinq', 'finance', 'invoice', 'inv-1', 'INV-1', 'corr-1'], actual: [
			$events[0]->getSourceApp(), $events[0]->getSubjectRegister(), $events[0]->getSubjectSchema(),
			$events[0]->getSubjectId(), $events[0]->getExternalReference(), $events[0]->getCorrelationId(),
		]);

	}//end testCancellingADelegatedRequestEmitsTheConclusion()

	/**
	 * Cancelling an internal request (no sourceApp) dispatches no conclusion.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-an-internal-request-does-not-emit
	 */
	public function testCancellingAnInternalRequestEmitsNothing(): void {
		$events = $this->cancelAndCaptureEvents(['id' => 'req-002', 'status' => 'PENDING', 'initiatorUserId' => 'alice', 'signerIds' => ['bob']]);

		$this->assertSame(expected: [], actual: array_values(array_filter($events, static fn (object $e): bool => $e instanceof SigningConcludedEvent)));

	}//end testCancellingAnInternalRequestEmitsNothing()

	/**
	 * Completing a request a consumer raised dispatches SigningConcludedEvent
	 * with status signed, the provenance and the stored signed reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-a-completed-delegated-request-emits-the-event
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-the-signed-reference-points-at-the-artifact-not-the-original
	 */
	public function testCompletingADelegatedRequestEmitsTheSignedConclusion(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001'],
			'sourceApp' => 'shillinq',
			'externalReference' => 'INV-1',
		];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerPending,
			$request,
			$signerSigned,
			$request
		);

		$captured = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$captured): array {
				if (($object['status'] ?? '') === 'COMPLETED') {
					$captured = $object;
				}

				return $object;
			}
		);

		// Provider produces signed bytes.
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturn('SIGNED-BYTES');
		$this->providerFactory->method('getProvider')->willReturn($provider);

		// File resolves through the initiator folder; putContent creates the version.
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$stored = null;
		$file->method('putContent')->willReturnCallback(function ($bytes) use (&$stored): void {
			$stored = $bytes;
		});

		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$events = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$concluded = array_values(array_filter($events, static fn (object $e): bool => $e instanceof SigningConcludedEvent));
		$this->assertCount(expectedCount: 1, haystack: $concluded);
		$this->assertSame(expected: 'signed', actual: $concluded[0]->getStatus());
		$this->assertSame(expected: 'shillinq', actual: $concluded[0]->getSourceApp());
		$this->assertSame(expected: 'INV-1', actual: $concluded[0]->getExternalReference());
		$this->assertSame(expected: $captured['signedDocumentRef'] ?? null, actual: $concluded[0]->getSignedDocumentRef());

		$this->assertSame('SIGNED-BYTES', $stored, 'The signed bytes must be stored as a new file version.');
		$this->assertSame('COMPLETED', $captured['status'] ?? null);
		$expectedRef = '42:signed:' . substr(hash('sha256', 'SIGNED-BYTES'), 0, 16);
		$this->assertSame($expectedRef, $captured['signedDocumentRef'] ?? null);
		$this->assertStringStartsWith('42:signed:', $captured['signedDocumentRef'] ?? '');
		$this->assertNotSame('42', $captured['signedDocumentRef'] ?? null, 'Ref must not be the unsigned original file id.');

	}//end testCompletingADelegatedRequestEmitsTheSignedConclusion()

	/**
	 * Declining a request a consumer raised dispatches SigningConcludedEvent with
	 * status declined and the provenance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-a-declined-or-cancelled-delegated-request-emits-the-event
	 */
	public function testDecliningADelegatedRequestEmitsTheDeclinedConclusion(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'sourceApp' => 'shillinq',
			'correlationId' => 'corr-1',
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$this->persistAuditsThroughTheRealService();

		$events = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			static function (object $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$result = $this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'changed my mind');

		$concluded = array_values(array_filter($events, static fn (object $e): bool => $e instanceof SigningConcludedEvent));
		$this->assertCount(expectedCount: 1, haystack: $concluded);
		$this->assertSame(expected: 'declined', actual: $concluded[0]->getStatus());
		$this->assertSame(expected: 'shillinq', actual: $concluded[0]->getSourceApp());
		$this->assertSame(expected: 'corr-1', actual: $concluded[0]->getCorrelationId());

		$this->assertSame('DECLINED', $result['status']);
		$this->assertSame('changed my mind', $result['declineReason']);
		$this->assertPersistedAudit(action: 'docudesk.signing.DECLINED', context: ['signRequestId' => 'req-001', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => 'SES', 'provider' => 'native', 'extraKeys' => ['reason', 'identityEvidence']]);
		$this->assertSame('changed my mind', $this->persistedAudits[0][1]['extra']['reason']);

	}//end testDecliningADelegatedRequestEmitsTheDeclinedConclusion()

	/**
	 * cancelRequest() answers null for a request that does not exist, and writes nothing.
	 *
	 * @return void
	 */
	public function testCancelRequestAnswersNullForAMissingRequest(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertNull($this->service->cancelRequest(requestId: 'req-404'));

	}//end testCancelRequestAnswersNullForAMissingRequest()

	/**
	 * cancelRequest() throws when the request is in a terminal state.
	 *
	 * @return void
	 */
	public function testCancelRequestThrowsForTerminalStatus(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'COMPLETED',
		];

		$this->objectService->method('find')->willReturn($requestData);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot cancel request in status');

		$this->service->cancelRequest(requestId: 'req-001');

	}//end testCancelRequestThrowsForTerminalStatus()

	/**
	 * isValidTransition() returns true for allowed transitions.
	 *
	 * @return void
	 */
	public function testIsValidTransitionAllowedPaths(): void {
		$this->assertTrue($this->service->isValidTransition(currentStatus: 'PENDING', newStatus: 'IN_PROGRESS'));
		$this->assertTrue($this->service->isValidTransition(currentStatus: 'IN_PROGRESS', newStatus: 'COMPLETED'));
		$this->assertTrue($this->service->isValidTransition(currentStatus: 'PENDING', newStatus: 'CANCELLED'));
		$this->assertTrue($this->service->isValidTransition(currentStatus: 'IN_PROGRESS', newStatus: 'EXPIRED'));

	}//end testIsValidTransitionAllowedPaths()

	/**
	 * isValidTransition() returns false for disallowed transitions.
	 *
	 * @return void
	 */
	public function testIsValidTransitionBlockedPaths(): void {
		$this->assertFalse($this->service->isValidTransition(currentStatus: 'COMPLETED', newStatus: 'PENDING'));
		$this->assertFalse($this->service->isValidTransition(currentStatus: 'DECLINED', newStatus: 'IN_PROGRESS'));
		$this->assertFalse($this->service->isValidTransition(currentStatus: 'EXPIRED', newStatus: 'SIGNED'));
		$this->assertFalse($this->service->isValidTransition(currentStatus: 'CANCELLED', newStatus: 'IN_PROGRESS'));

	}//end testIsValidTransitionBlockedPaths()

	/**
	 * bulkSign() returns success/error results per request ID.
	 *
	 * @return void
	 */
	public function testBulkSignReturnsResultsPerRequest(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
			'signerIds' => [],
		];

		$this->objectService->method('find')->willReturn($requestData);

		$results = $this->service->bulkSign(requestIds: ['req-001']);

		$this->assertArrayHasKey('req-001', $results);
		// No signer record found for current user → error result.
		$this->assertFalse($results['req-001']['success']);

	}//end testBulkSignReturnsResultsPerRequest()

	/**
	 * A bulk sign runs each request in order, writes one SIGNED audit entry per signed request
	 * and answers success or failure for every request, whatever happened to the others.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-bulk-sign-multiple-documents
	 */
	public function testBulkSignSignsEachRequestAndAuditsEachOne(): void {
		$rows = [];
		foreach (['req-A' => 'sig-A', 'req-B' => 'sig-B'] as $requestId => $signerId) {
			$rows[$requestId] = ['id' => $requestId, 'status' => 'PENDING', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'bob', 'signerIds' => [$signerId]];
			$rows[$signerId] = ['id' => $signerId, 'signingRequestId' => $requestId, 'userId' => 'alice', 'status' => 'PENDING'];
		}

		// req-C names a signer record that belongs to someone else: no signer for alice.
		$rows['req-C'] = ['id' => 'req-C', 'status' => 'PENDING', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'alice', 'signerIds' => ['sig-C']];
		$rows['sig-C'] = ['id' => 'sig-C', 'signingRequestId' => 'req-C', 'userId' => 'carol', 'status' => 'PENDING'];

		$this->objectService->method('find')->willReturnCallback(static fn (string $id): ?array => ($rows[$id] ?? null));
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$audited = [];
		$this->auditService->method('logEvent')->willReturnCallback(
			static function (SigningAuditEvent $event) use (&$audited): array {
				$audited[] = [$event->request->id, $event->action];
				return [];
			}
		);

		$results = $this->service->bulkSign(requestIds: ['req-A', 'req-missing', 'req-C', 'req-B']);

		$this->assertSame(['req-A', 'req-missing', 'req-C', 'req-B'], array_keys($results));
		$this->assertTrue($results['req-A']['success']);
		$this->assertTrue($results['req-B']['success']);
		$this->assertFalse($results['req-missing']['success']);
		$this->assertFalse($results['req-C']['success']);
		$this->assertSame([['req-A', 'SIGNED'], ['req-B', 'SIGNED']], $audited);

	}//end testBulkSignSignsEachRequestAndAuditsEachOne()

	/**
	 * Build a permissive SigningProviderInterface double (supportsLevel: true).
	 *
	 * @return \OCA\Filinq\Service\Signing\SigningProviderInterface&MockObject
	 */
	private function makeSupportingProvider(): \OCA\Filinq\Service\Signing\SigningProviderInterface {
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('supportsLevel')->willReturn(true);

		return $provider;
	}//end makeSupportingProvider()

	/**
	 * Provider/level honesty (signing-trust-rebuild REQ-DDSTR-002 point 1):
	 * createRequest() rejects a provider/level pair the provider does not
	 * support with HTTP 400, before anything is persisted.
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsUnsupportedProviderLevelPair(): void {
		$refusingProvider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$refusingProvider->method('supportsLevel')->willReturn(false);
		$this->providerFactory->method('getProvider')->willReturn($refusingProvider);

		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$this->service->createRequest(
				data: [
					'documentFileId' => '1001',
					'documentName' => 'contract.pdf',
					'signatureLevel' => 'QES',
					'signingMode' => 'sequential',
					'provider' => 'native',
				]
			);
			$this->fail('createRequest() must reject an unsupported provider/level pair.');
		} catch (RuntimeException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringContainsString('does not support signature level', $e->getMessage());
		}

	}//end testCreateRequestRejectsUnsupportedProviderLevelPair()

	/**
	 * createRequest() rejects an unknown provider name with HTTP 400, before
	 * anything is persisted (signing-trust-rebuild REQ-DDSTR-002 point 1).
	 *
	 * @return void
	 */
	public function testCreateRequestRejectsUnknownProvider(): void {
		$this->providerFactory->method('getProvider')->willThrowException(
			new RuntimeException('Signing provider not available: bogus')
		);

		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$this->service->createRequest(
				data: [
					'documentFileId' => '1001',
					'documentName' => 'contract.pdf',
					'signatureLevel' => 'SES',
					'signingMode' => 'sequential',
					'provider' => 'bogus',
				]
			);
			$this->fail('createRequest() must reject an unknown provider.');
		} catch (RuntimeException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringContainsString('Unknown signing provider', $e->getMessage());
		}

	}//end testCreateRequestRejectsUnknownProvider()

	/**
	 * decline() rejects a COMPLETED request via the status machine — the
	 * stored status is unchanged and the signer record is NOT mutated
	 * (signing-trust-rebuild REQ-DDSTR-003, closing the #282 residual where
	 * decline() skipped isValidTransition() entirely).
	 *
	 * @return void
	 */
	public function testDeclineRejectedOnCompletedRequest(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'COMPLETED',
		];
		$signerData = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];

		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		// The gate must reject BEFORE any signer/request mutation.
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot decline request in status');

		$this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'changed my mind');

	}//end testDeclineRejectedOnCompletedRequest()

	/**
	 * decline() from a signable (IN_PROGRESS) state still works: the signer
	 * record becomes DECLINED with the reason and the request becomes
	 * DECLINED (signing-trust-rebuild REQ-DDSTR-003).
	 *
	 * @return void
	 */
	public function testDeclineHappyPathFromInProgress(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'native',
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$this->persistAuditsThroughTheRealService();

		$result = $this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'changed my mind');

		$this->assertSame('DECLINED', $result['status']);
		$this->assertSame('changed my mind', $result['declineReason']);
		$this->assertPersistedAudit(action: 'docudesk.signing.DECLINED', context: ['signRequestId' => 'req-001', 'actorUserId' => 'alice', 'actorDisplayName' => 'Alice', 'ipAddress' => '127.0.0.1', 'signatureLevel' => 'SES', 'provider' => 'native', 'extraKeys' => ['reason', 'identityEvidence']]);
		$this->assertSame('changed my mind', $this->persistedAudits[0][1]['extra']['reason']);

	}//end testDeclineHappyPathFromInProgress()

	/**
	 * A declined request lets its document go.
	 *
	 * @return void
	 */
	public function testDecliningReleasesTheDocumentLock(): void {
		$lock = $this->createMock(\OCA\Filinq\Service\Signing\SigningDocumentLock::class);
		$lock->expects($this->once())->method('release')->with($this->callback(static fn (array $request): bool => ($request['status'] ?? '') === 'DECLINED'));
		$this->stubFindById(
			rows: [
				'req-001' => ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'documentFileId' => '1001'],
				'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'],
			]
		);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$this->persistAuditsThroughTheRealService();

		$this->rebuild(documentLock: $lock)->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'changed my mind');
	}//end testDecliningReleasesTheDocumentLock()

	/**
	 * The first signer of a request nobody has signed yet (PENDING) can
	 * decline it: the signer record and the request both become DECLINED.
	 * Before this fix the status machine only allowed IN_PROGRESS -> DECLINED,
	 * so the first signer got "Cannot decline request in status: PENDING".
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-first-signer-declines-before-anybody-signed
	 */
	public function testFirstSignerCanDeclineAFreshPendingRequest(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'PENDING',
			'signatureLevel' => 'SES',
			'provider' => 'native',
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);

		$result = $this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'wrong document');

		$this->assertSame('DECLINED', $result['status']);
		$this->assertSame(['DECLINED', 'DECLINED'], array_column($saved, 'status'));
		$this->assertTrue($this->service->isValidTransition(currentStatus: 'PENDING', newStatus: 'DECLINED'));

	}//end testFirstSignerCanDeclineAFreshPendingRequest()

	/**
	 * decline() throws when signer record belongs to a different request
	 * (C4 check preserved by the rewritten decline()).
	 *
	 * @return void
	 */
	public function testDeclineThrowsOnSignerRequestMismatch(): void {
		$requestData = ['id' => 'req-001', 'status' => 'IN_PROGRESS'];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-other',
			'userId' => 'alice',
			'status' => 'PENDING',
		];

		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('does not belong to this signing request');

		$this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'no');

	}//end testDeclineThrowsOnSignerRequestMismatch()

	/**
	 * Someone who is not the signer learns nothing about the request's status:
	 * the signer check runs before the status check.
	 *
	 * @return void
	 */
	public function testDeclineByAnotherUserDoesNotRevealTheRequestStatus(): void {
		$requestData = ['id' => 'req-001', 'status' => 'COMPLETED'];
		$signerData = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'status' => 'PENDING'];
		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to decline as this signer');

		$this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'no');

	}//end testDeclineByAnotherUserDoesNotRevealTheRequestStatus()

	/**
	 * Someone who is not the signer learns nothing about whether a request id
	 * exists: an unknown request answers with the signer refusal too.
	 *
	 * @return void
	 */
	public function testDeclineByAnotherUserDoesNotRevealWhetherTheRequestExists(): void {
		$signerData = ['id' => 'signer-001', 'signingRequestId' => 'req-404', 'userId' => 'bob', 'status' => 'PENDING'];
		$this->stubFindById(rows: ['signer-001' => $signerData]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to decline as this signer');

		$this->service->decline(requestId: 'req-404', signerId: 'signer-001', reason: 'no');

	}//end testDeclineByAnotherUserDoesNotRevealWhetherTheRequestExists()

	/**
	 * Someone who is not the signer cannot learn a request's status by trying
	 * to sign it: the signer check runs before the status check.
	 *
	 * @return void
	 */
	public function testSignByAnotherUserDoesNotRevealTheRequestStatus(): void {
		$requestData = ['id' => 'req-001', 'status' => 'COMPLETED'];
		$signerData = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'status' => 'PENDING'];
		$this->stubFindById(rows: ['req-001' => $requestData, 'signer-001' => $signerData]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to sign as this signer');

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignByAnotherUserDoesNotRevealTheRequestStatus()

	/**
	 * Someone who is not the signer cannot learn whether a request id exists
	 * by trying to sign it.
	 *
	 * @return void
	 */
	public function testSignByAnotherUserDoesNotRevealWhetherTheRequestExists(): void {
		$signerData = ['id' => 'signer-001', 'signingRequestId' => 'req-404', 'userId' => 'bob', 'status' => 'PENDING'];
		$this->stubFindById(rows: ['signer-001' => $signerData]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to sign as this signer');

		$this->service->sign(requestId: 'req-404', signerId: 'signer-001');

	}//end testSignByAnotherUserDoesNotRevealWhetherTheRequestExists()

	/**
	 * Answer find() by object id, whatever order the service looks objects up in.
	 *
	 * @param array<string, array<string, mixed>> $rows The objects by id.
	 *
	 * @return void
	 */
	private function stubFindById(array $rows): void {
		$this->objectService->method('find')->willReturnCallback(
			static fn (string $id): ?array => ($rows[$id] ?? null)
		);

	}//end stubFindById()

	/**
	 * Provider/level honesty on the completion path (signing-trust-rebuild
	 * REQ-DDSTR-002 point 2): an unknown/unregistered provider name on a
	 * completing request fails loudly — NO fallback to getActiveProvider().
	 *
	 * @return void
	 */
	public function testCompletionFailsLoudlyOnUnknownProviderNoFallback(): void {
		$request = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'signatureLevel' => 'SES',
			'provider' => 'bogus',
			'initiatorUserId' => 'alice',
			'documentFileId' => '42',
			'signerIds' => ['signer-001'],
		];
		$signerPending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$signerSigned = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'SIGNED'];

		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerPending,
			$request,
			$signerSigned,
			$request
		);

		$sawCompleted = false;
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$sawCompleted): array {
				if (($object['status'] ?? '') === 'COMPLETED') {
					$sawCompleted = true;
				}

				return $object;
			}
		);

		$this->providerFactory->expects($this->once())
			->method('getProvider')
			->with($this->equalTo('bogus'))
			->willThrowException(new RuntimeException('Signing provider not available: bogus'));
		$this->providerFactory->expects($this->never())->method('getActiveProvider');

		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$threw = false;
		try {
			$this->service->sign(requestId: 'req-001', signerId: 'signer-001');
		} catch (RuntimeException $e) {
			$threw = true;
		}

		$this->assertTrue($threw, 'Completion must fail loudly for an unknown provider.');
		$this->assertFalse($sawCompleted, 'The request must NOT complete via a silently substituted provider.');

	}//end testCompletionFailsLoudlyOnUnknownProviderNoFallback()
	/**
	 * Keep step-up evidence for req-001 / signer-001, as the broker callback does.
	 *
	 * @param string $assurance The assurance.
	 * @param int $ageSeconds How long ago the signer authenticated.
	 *
	 * @return void
	 */
	private function keepStepUpEvidence(string $assurance, int $ageSeconds = 30): void {
		$this->evidenceStore()->put(
			requestId: 'req-001',
			signerId: 'signer-001',
			evidence: new IdentityEvidence(
				provider: 'oidc-broker',
				means: 'digid',
				assurance: $assurance,
				subjectPseudonym: 'ps-abcdef',
				authenticatedAt: (new DateTimeImmutable())->modify('-' . $ageSeconds . ' seconds'),
				evidenceHash: str_repeat('d', 64)
			)
		);

	}//end keepStepUpEvidence()

	/**
	 * A substantial request refuses a session-only signer: 403 with a step-up hint, nothing written.
	 *
	 * @return void
	 */
	public function testASubstantialRequestRefusesASessionOnlySignerWithoutMutation(): void {
		$request = ['id' => 'req-001', 'status' => 'PENDING', 'signatureLevel' => 'SES', 'requiredAssurance' => 'substantial', 'signerIds' => ['signer-001']];
		$signer = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signer, $request);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->auditService->expects($this->never())->method('logEvent');

		try {
			$this->service->sign(requestId: 'req-001', signerId: 'signer-001');
			$this->fail('A session-only signer must not sign a substantial request');
		} catch (StepUpRequiredException $e) {
			$this->assertSame(403, $e->getCode());
			$this->assertSame('substantial', $e->stepUp()['requiredAssurance']);
		}

	}//end testASubstantialRequestRefusesASessionOnlySignerWithoutMutation()

	/**
	 * Stale evidence does not carry over (REQ-DDSIR-003 "Stale evidence does not carry over").
	 *
	 * @return void
	 */
	public function testStaleEvidenceDoesNotCarryOver(): void {
		$this->keepStepUpEvidence(assurance: 'substantial', ageSeconds: 20 * 60);
		$request = ['id' => 'req-001', 'status' => 'PENDING', 'signatureLevel' => 'SES', 'requiredAssurance' => 'substantial', 'signerIds' => ['signer-001']];
		$signer = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signer, $request);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(StepUpRequiredException::class);

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testStaleEvidenceDoesNotCarryOver()

	/**
	 * After step-up the act is accepted and the evidence lands on the record and the audit entry.
	 *
	 * @return void
	 */
	public function testStepUpEvidenceLandsOnTheRecordAndTheAuditEntry(): void {
		$this->keepStepUpEvidence(assurance: 'substantial');
		$request = ['id' => 'req-001', 'status' => 'PENDING', 'signatureLevel' => 'SES', 'requiredAssurance' => 'substantial', 'signerIds' => ['signer-001', 'signer-002']];
		$signer = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$other = ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'status' => 'PENDING'];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signer, $request, $signer + ['status' => 'SIGNED'], $other, $request);
		$this->objectService->method('saveObject')->willReturnArgument(0);

		$metadata = null;
		$this->auditService->expects($this->once())->method('logEvent')->willReturnCallback(
			function (SigningAuditEvent $event) use (&$metadata): array {
				$metadata = $event->metadata;
				return [];
			}
		);

		$result = $this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame('SIGNED', $result['status']);
		$this->assertSame('oidc-broker', $result['identityEvidence']['provider']);
		$this->assertSame('substantial', $result['identityEvidence']['assurance']);
		$this->assertSame('ps-abcdef', $result['identityEvidence']['subjectPseudonym']);
		$this->assertSame($result['identityEvidence'], $metadata['identityEvidence'] ?? null);
		$this->assertNull($this->evidenceStore()->get(requestId: 'req-001', signerId: 'signer-001'), 'The act spends the evidence');

	}//end testStepUpEvidenceLandsOnTheRecordAndTheAuditEntry()

	/**
	 * decline() runs the same gate.
	 *
	 * @return void
	 */
	public function testDeclineIsGatedToo(): void {
		$request = ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'requiredAssurance' => 'high'];
		$signer = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];
		$this->stubFindById(rows: ['req-001' => $request, 'signer-001' => $signer]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(StepUpRequiredException::class);

		$this->service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'no');

	}//end testDeclineIsGatedToo()

	/**
	 * Completion writes the resolved assurance and each signer's evidence, and hands both to the artifact.
	 *
	 * @return void
	 */
	public function testCompletionRecordsTheResolvedAssuranceAndHandsTheEvidenceToTheArtifact(): void {
		$this->keepStepUpEvidence(assurance: 'substantial');
		$request = ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'requiredAssurance' => 'substantial', 'initiatorUserId' => 'alice', 'documentFileId' => '42', 'signerIds' => ['signer-001']];
		$pending = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'];

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);
		$this->objectService->method('find')->willReturnCallback(
			function (string $id) use ($request, $pending, &$saved): array {
				if ($id === 'req-001') {
					return $request;
				}

				foreach (array_reverse($saved) as $object) {
					if (($object['id'] ?? '') === $id) {
						return $object;
					}
				}

				return $pending;
			}
		);

		$context = null;
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturnCallback(
			function (string $bytes, array $ctx) use (&$context): string {
				$context = $ctx;
				return 'SIGNED-BYTES';
			}
		);
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

		$completed = array_values(array_filter($saved, static fn (array $o): bool => ($o['status'] ?? '') === 'COMPLETED'))[0] ?? [];
		$this->assertSame('substantial', $completed['resolvedAssurance'] ?? null);
		$this->assertSame('signer-001', $completed['signerEvidence'][0]['signerId'] ?? null);
		$this->assertSame('oidc-broker', $completed['signerEvidence'][0]['provider'] ?? null);
		$this->assertSame($completed['signerEvidence'], $context['signerEvidence'] ?? null);

	}//end testCompletionRecordsTheResolvedAssuranceAndHandsTheEvidenceToTheArtifact()

	/**
	 * The completion payload carries exactly the recorded assurance (REQ-DDSIR-007).
	 *
	 * @return void
	 */
	public function testTheCompletionPayloadCarriesTheRecordedAssurance(): void {
		$factory = new SigningConcludedEventFactory();

		$recorded = $factory->create(request: ['id' => 'r', 'provider' => 'native', 'signatureLevel' => 'SES', 'resolvedAssurance' => 'substantial'], status: 'signed');
		$this->assertSame('substantial', $recorded->getAssuranceLevel());

		$forged = $factory->create(request: ['id' => 'r', 'provider' => 'native', 'signatureLevel' => 'SES', 'resolvedAssurance' => 'ultra'], status: 'signed');
		$this->assertSame('low', $forged->getAssuranceLevel(), 'A value off the scale is never surfaced');

		$legacy = $factory->create(request: ['id' => 'r', 'provider' => 'native', 'signatureLevel' => 'SES'], status: 'declined');
		$this->assertSame('low', $legacy->getAssuranceLevel());

	}//end testTheCompletionPayloadCarriesTheRecordedAssurance()

	/**
	 * Creation holds a request at its floor and says so.
	 *
	 * @return void
	 */
	public function testCreateRequestHoldsTheAssuranceAtTheFloor(): void {
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$first = null;
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$first): array {
				$first ??= $object;
				return ['id' => $object['id'] ?? 'req-001'] + $object;
			}
		);

		$result = $this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'AdES',
				'provider' => 'validsign',
				'requiredAssurance' => 'low',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertSame('substantial', $first['requiredAssurance']);
		$this->assertSame('substantial', $result['requiredAssurance']);
		$this->assertSame('substantial', $result['assuranceFloor']);

	}//end testCreateRequestHoldsTheAssuranceAtTheFloor()

	/**
	 * A LibreSign request is handed to LibreSign before it is stored, with the
	 * document's bytes, and keeps LibreSign's uuid as its externalId.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 *
	 * @spec openspec/specs/libresign-signing-provider/spec.md#scenario-a-signing-request-is-delegated-to-libresign
	 */
	public function testALibreSignRequestIsDelegatedAndKeepsItsExternalId(): void {
		$client = new class implements \OCA\Filinq\Service\Signing\LibreSignClient {
			/**
			 * The requests LibreSign received.
			 *
			 * @var array<int, array<int, mixed>>
			 */
			public array $requests = [];

			public function requestSignature(array $file, string $name, array $signers): array {
				$this->requests[] = [$file, $name, $signers];
				return ['uuid' => 'ls-uuid-9', 'status' => 1];
			}

			public function validate(string $uuid): array {
				return ['uuid' => $uuid, 'status' => 1];
			}

			public function downloadSigned(string $uuid): string {
				return '';
			}

			public function deleteRequest(int $nodeId): void {
			}
		};
		$provider = new \OCA\Filinq\Service\Signing\LibreSignProvider(config: $this->config, client: $client);
		$this->providerFactory->method('getProvider')->with('libresign')->willReturn($provider);

		$document = $this->createMock(\OCP\Files\File::class);
		$document->method('getId')->willReturn(42);
		$document->method('getName')->willReturn('besluit.pdf');
		$document->method('getContent')->willReturn('%PDF-1.7 besluit');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->with(42)->willReturn([$document]);
		$this->userFolder = $folder;

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-ls' : 'signer-'.count($saved);
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '42',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'AdES',
				'provider' => 'libresign',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertSame('ls-uuid-9', $saved[0]['externalId']);
		$this->assertSame('libresign', $saved[0]['provider']);
		$this->assertCount(1, $client->requests);
		$this->assertSame(['base64' => base64_encode('%PDF-1.7 besluit'), 'name' => 'besluit.pdf'], $client->requests[0][0]);
		$this->assertSame('bea@example.org', $client->requests[0][2][0]['identifyMethods'][0]['value']);

	}//end testALibreSignRequestIsDelegatedAndKeepsItsExternalId()

	/**
	 * A native request is not handed to any provider at creation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 */
	public function testANativeRequestIsNotDelegated(): void {
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('supportsLevel')->willReturn(true);
		$provider->expects($this->never())->method('initiateSigning');
		$this->providerFactory->method('getProvider')->willReturn($provider);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = 'req-n';
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '42',
				'documentName' => 'besluit.pdf',
				'signers' => [['displayName' => 'Bea', 'email' => 'bea@example.org']],
			]
		);

		$this->assertArrayNotHasKey('externalId', $saved[0]);

	}//end testANativeRequestIsNotDelegated()

	/**
	 * At completion the provider is told which LibreSign request to take the signed file from.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 */
	public function testCompletionHandsTheProviderItsExternalId(): void {
		$contexts = [];
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturnCallback(
			function (string $content, array $context) use (&$contexts): string {
				$contexts[] = $context;
				return '%PDF-signed';
			}
		);
		$this->providerFactory->method('getProvider')->with('libresign')->willReturn($provider);

		$document = $this->createMock(\OCP\Files\File::class);
		$document->method('getId')->willReturn(42);
		$document->method('getName')->willReturn('besluit.pdf');
		$document->method('getContent')->willReturn('%PDF-original');
		$document->expects($this->once())->method('putContent')->with('%PDF-signed');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$document]);
		$this->userFolder = $folder;

		$producer = new SignedArtifactProducer(
			providerFactory: $this->providerFactory,
			userSession: $this->userSession,
			request: $this->request,
			rootFolder: $this->rootFolder,
			finalDocuments: $this->createMock(FinalDocumentService::class)
		);
		$producer->produce(
			request: [
				'documentFileId' => 42,
				'initiatorUserId' => 'alice',
				'provider' => 'libresign',
				'signatureLevel' => 'AdES',
				'externalId' => 'ls-uuid-9',
			]
		);

		$this->assertSame('ls-uuid-9', $contexts[0]['externalId']);
		$this->assertSame('AdES', $contexts[0]['level']);

	}//end testCompletionHandsTheProviderItsExternalId()
	/**
	 * A three-page PDF made in the test.
	 *
	 * @return string The bytes.
	 */
	private function threePagePdf(): string {
		$pdf = new \FPDF('P', 'pt', 'A4');
		foreach ([1, 2, 3] as $page) {
			$pdf->AddPage();
			unset($page);
		}

		return $pdf->Output('S');

	}//end threePagePdf()

	/**
	 * Create a request with placements over a three-page document.
	 *
	 * @param array<int, array<string, mixed>> $placements The placements.
	 * @param string                           $provider   The provider.
	 * @param array<int, array<string, mixed>> $saved      Collects what was saved.
	 * @param string|null                      $content    The document bytes (a three-page PDF when null).
	 *
	 * @return array<string, mixed> The created request.
	 */
	private function createWithPlacements(array $placements, string $provider, array &$saved, ?string $content = null): array {
		$supporting = $this->makeSupportingProvider();
		$this->providerFactory->method('getProvider')->willReturn($supporting);
		$document = $this->createMock(\OCP\Files\File::class);
		$document->method('getId')->willReturn(42);
		$document->method('getName')->willReturn('besluit.pdf');
		$document->method('getContent')->willReturn($content ?? $this->threePagePdf());
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$document]);
		$this->userFolder = $folder;
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-fp' : 'signer-'.count($saved);
				return $object;
			}
		);

		return $this->service->createRequest(
			data: [
				'documentFileId' => '42',
				'documentName' => 'besluit.pdf',
				'signatureLevel' => 'SES',
				'provider' => $provider,
				'signers' => [['displayName' => 'Anna', 'email' => 'anna@example.org'], ['displayName' => 'Bram', 'email' => 'bram@example.org']],
				'fieldPlacements' => $placements,
			]
		);

	}//end createWithPlacements()

	/**
	 * Placements are validated, normalised, stored, and the stored request
	 * validates against the real signingRequest schema fragment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function testCreateRequestStoresItsFieldPlacements(): void {
		$saved = [];
		$this->createWithPlacements(
			placements: [['signerIndex' => 1, 'page' => 3, 'x' => 0.6, 'y' => 0.8, 'width' => 0.3, 'height' => 0.05, 'type' => 'signature']],
			provider: 'native',
			saved: $saved
		);

		$this->assertSame(
			[['signerIndex' => 1, 'page' => 3, 'x' => 0.6, 'y' => 0.8, 'width' => 0.3, 'height' => 0.05, 'type' => 'signature']],
			$saved[0]['fieldPlacements'] ?? null
		);

		$descriptor = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$schema = $descriptor['components']['schemas']['signingRequest'];
		$properties = [];
		foreach ($schema['properties'] as $name => $property) {
			unset($property['required'], $property['visible'], $property['order'], $property['facetable'], $property['x-enum-labels']);
			$properties[$name] = $property;
		}

		$json = (string) json_encode(['type' => 'object', 'properties' => $properties, 'additionalProperties' => false]);
		foreach ([$saved[0], end($saved)] as $payload) {
			$result = (new \Opis\JsonSchema\Validator())->validate(json_decode((string) json_encode(array_diff_key($payload, ['id' => true]))), $json);
			$message = '';
			if ($result->isValid() === false) {
				$message = (string) json_encode((new \Opis\JsonSchema\Errors\ErrorFormatter())->format($result->error()));
			}

			$this->assertTrue($result->isValid(), $message);
		}

	}//end testCreateRequestStoresItsFieldPlacements()

	/**
	 * A placement the document cannot hold, or a signer that does not exist,
	 * is a 400 and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function testCreateRequestRefusesAPlacementPastTheLastPage(): void {
		$saved = [];
		try {
			$this->createWithPlacements(
				placements: [['signerIndex' => 0, 'page' => 4, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'date']],
				provider: 'native',
				saved: $saved
			);
			$this->fail('A field on page 4 of 3 was accepted');
		} catch (RuntimeException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertStringContainsString('page 4', $e->getMessage());
		}

		$this->assertSame([], $saved);

	}//end testCreateRequestRefusesAPlacementPastTheLastPage()

	/**
	 * A placement naming signer 3 of 2 is a 400 and nothing is stored.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function testCreateRequestRefusesAPlacementForAnAbsentSigner(): void {
		$saved = [];
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);
		try {
			$this->createWithPlacements(
				placements: [['signerIndex' => 2, 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'initials']],
				provider: 'native',
				saved: $saved
			);
		} finally {
			$this->assertSame([], $saved);
		}

	}//end testCreateRequestRefusesAPlacementForAnAbsentSigner()

	/**
	 * LibreSign's request-signature call has no field input, so a LibreSign
	 * request with placements is refused rather than signed without them.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function testCreateRequestRefusesPlacementsLibreSignCannotCarry(): void {
		$saved = [];
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);
		$this->createWithPlacements(
			placements: [['signerIndex' => 0, 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'signature']],
			provider: 'libresign',
			saved: $saved
		);

	}//end testCreateRequestRefusesPlacementsLibreSignCannotCarry()

	/**
	 * A document the renderer cannot read gets no placements: 400 at creation, not a failure at signing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.1
	 */
	public function testCreateRequestRefusesPlacementsOnADocumentThatIsNotAPdf(): void {
		$saved = [];
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);
		$this->createWithPlacements(
			placements: [['signerIndex' => 0, 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'signature']],
			provider: 'native',
			saved: $saved,
			content: 'plain text, not a PDF'
		);

	}//end testCreateRequestRefusesPlacementsOnADocumentThatIsNotAPdf()

	/**
	 * At completion the provider gets the placements and each signer's name,
	 * in the order of the request's signers.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.2
	 */
	public function testCompletionHandsThePlacementsAndSignerNamesToTheProvider(): void {
		$placements = [['signerIndex' => 1, 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'signature']];
		$request = ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'alice', 'documentFileId' => '42', 'signerIds' => ['signer-001', 'signer-002'], 'signingMode' => 'parallel', 'fieldPlacements' => $placements];
		$records = [
			'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'displayName' => 'Bob Smit', 'status' => 'SIGNED'],
			'signer-002' => ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'displayName' => 'Alice Jansen', 'status' => 'PENDING'],
		];

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);
		$this->objectService->method('find')->willReturnCallback(
			function (string $id) use ($request, $records, &$saved): array {
				if ($id === 'req-001') {
					return $request;
				}

				foreach (array_reverse($saved) as $object) {
					if (($object['id'] ?? '') === $id) {
						return $object;
					}
				}

				return $records[$id];
			}
		);
		$this->objectService->method('findAll')->willReturn(array_values($records));

		$context = null;
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturnCallback(
			function (string $bytes, array $ctx) use (&$context): string {
				$context = $ctx;
				return 'SIGNED-BYTES';
			}
		);
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(requestId: 'req-001', signerId: 'signer-002');

		$this->assertNotNull($context, 'The artifact was produced');
		$this->assertSame($placements, $context['fieldPlacements'] ?? null);
		$this->assertSame(['Bob Smit', 'Alice Jansen'], $context['signerLabels'] ?? null);

	}//end testCompletionHandsThePlacementsAndSignerNamesToTheProvider()

	/**
	 * A request whose second signer has a required "Reference" text field.
	 *
	 * @param string $firstStatus The first signer's status.
	 * @param array<int, array<string, mixed>> $firstValues What the first signer typed.
	 *
	 * @return array{request: array<string, mixed>, records: array<string, array<string, mixed>>}
	 */
	private function requestWithFields(string $firstStatus = 'PENDING', array $firstValues = []): array {
		$placements = [
			['signerIndex' => 0, 'page' => 1, 'x' => 0.1, 'y' => 0.1, 'width' => 0.2, 'height' => 0.1, 'type' => 'text', 'label' => 'Note'],
			['signerIndex' => 1, 'page' => 1, 'x' => 0.1, 'y' => 0.3, 'width' => 0.2, 'height' => 0.1, 'type' => 'text', 'label' => 'Reference', 'required' => true],
			['signerIndex' => 1, 'page' => 1, 'x' => 0.1, 'y' => 0.5, 'width' => 0.2, 'height' => 0.1, 'type' => 'signature'],
		];
		$first = ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'displayName' => 'Bob Smit', 'status' => $firstStatus];
		if ($firstValues !== []) {
			$first['fieldValues'] = $firstValues;
		}

		return [
			'request' => ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'alice', 'documentFileId' => '42', 'signerIds' => ['signer-001', 'signer-002'], 'signingMode' => 'parallel', 'fieldPlacements' => $placements],
			'records' => [
				'signer-001' => $first,
				'signer-002' => ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'displayName' => 'Alice Jansen', 'status' => 'PENDING'],
			],
		];

	}//end requestWithFields()

	/**
	 * Answer the object store from the given request and records, keeping every save.
	 *
	 * @param array<string, mixed>                $request The request.
	 * @param array<string, array<string, mixed>> $records The signer records.
	 *
	 * @return \ArrayObject<int, array<string, mixed>> The saved objects, in order.
	 */
	private function storeWith(array $request, array $records): \ArrayObject {
		$saved = new \ArrayObject();
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use ($saved): array {
				$saved->append($object);
				return $object;
			}
		);
		$this->objectService->method('find')->willReturnCallback(
			function (string $id) use ($request, $records, $saved): array {
				if ($id === 'req-001') {
					return $request;
				}

				foreach (array_reverse($saved->getArrayCopy()) as $object) {
					if (($object['id'] ?? '') === $id) {
						return $object;
					}
				}

				return $records[$id];
			}
		);
		$this->objectService->method('findAll')->willReturnCallback(
			function () use ($records, $saved): array {
				foreach ($saved as $object) {
					if (isset($records[$object['id'] ?? '']) === true) {
						$records[$object['id']] = $object;
					}
				}

				return array_values($records);
			}
		);

		return $saved;

	}//end storeWith()

	/**
	 * The values a signer typed are stored, normalised, in the same save as SIGNED.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.2
	 */
	public function testSignStoresTheTypedValuesWithTheSignature(): void {
		['request' => $request, 'records' => $records] = $this->requestWithFields();
		$saved = $this->storeWith(request: $request, records: $records);

		$signer = $this->service->sign(requestId: 'req-001', signerId: 'signer-002', fields: ['1' => '  ref-7 ', '0' => 'not mine']);

		$this->assertSame('SIGNED', $signer['status']);
		$this->assertSame([['placement' => 1, 'label' => 'Reference', 'value' => 'ref-7']], $signer['fieldValues']);
		$this->assertSame('SIGNED', $saved[0]['status']);
		$this->assertSame($signer['fieldValues'], $saved[0]['fieldValues']);

	}//end testSignStoresTheTypedValuesWithTheSignature()

	/**
	 * A refused value writes nothing: no signer record, no request, no audit entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.2
	 */
	public function testARefusedValueWritesNothing(): void {
		['request' => $request, 'records' => $records] = $this->requestWithFields();
		$saved = $this->storeWith(request: $request, records: $records);
		$this->auditService->expects($this->never())->method('logEvent');

		try {
			$this->service->sign(requestId: 'req-001', signerId: 'signer-002', fields: ['1' => '   ']);
			$this->fail('A required field left empty must refuse the signature');
		} catch (\OCA\Filinq\Exception\SigningFieldsRefusedException $e) {
			$this->assertSame(422, $e->getCode());
			$this->assertSame([1 => 'Fill in this field'], $e->fieldErrors());
		}

		$this->assertCount(0, $saved);

	}//end testARefusedValueWritesNothing()

	/**
	 * A sign act without fields, such as a folder selection, leaves a document with fields out.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-3.2
	 */
	public function testSigningWithoutFieldsIsRefusedWhenTheSignerHasSome(): void {
		['request' => $request, 'records' => $records] = $this->requestWithFields();
		$saved = $this->storeWith(request: $request, records: $records);
		$this->auditService->expects($this->never())->method('logEvent');

		try {
			$this->service->sign(requestId: 'req-001', signerId: 'signer-002');
			$this->fail('A document with fields must not be signed without them');
		} catch (RuntimeException $e) {
			$this->assertSame('This document has fields to fill in. Open it to sign.', $e->getMessage());
			$this->assertSame(422, $e->getCode());
		}

		$this->assertCount(0, $saved);

	}//end testSigningWithoutFieldsIsRefusedWhenTheSignerHasSome()

	/**
	 * At completion each typed value travels to the provider in its own field block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.4
	 */
	public function testCompletionHandsTheTypedValuesToTheProvider(): void {
		['request' => $request, 'records' => $records] = $this->requestWithFields(
			firstStatus: 'SIGNED',
			firstValues: [['placement' => 0, 'label' => 'Note', 'value' => 'from bob'], ['placement' => 1, 'label' => 'Reference', 'value' => 'not bob\'s field']]
		);
		$this->storeWith(request: $request, records: $records);

		$context = null;
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturnCallback(
			function (string $bytes, array $ctx) use (&$context): string {
				$context = $ctx;
				return 'SIGNED-BYTES';
			}
		);
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;

		$this->service->sign(requestId: 'req-001', signerId: 'signer-002', fields: [1 => 'ref-7']);

		$this->assertNotNull($context, 'The artifact was produced');
		$this->assertSame('from bob', $context['fieldPlacements'][0]['value'] ?? null);
		$this->assertSame('ref-7', $context['fieldPlacements'][1]['value'] ?? null);
		$this->assertArrayNotHasKey('value', $context['fieldPlacements'][2]);

	}//end testCompletionHandsTheTypedValuesToTheProvider()
	/**
	 * sign() refuses a request that does not exist, before any write.
	 *
	 * @return void
	 */
	public function testSignRefusesAMissingRequest(): void {
		$this->stubFindById(rows: ['signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-404', 'userId' => 'alice', 'status' => 'PENDING']]);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->auditService->expects($this->never())->method('logEvent');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Signing request not found: req-404');

		$this->service->sign(requestId: 'req-404', signerId: 'signer-001');

	}//end testSignRefusesAMissingRequest()

	/**
	 * sign() refuses a request that is no longer PENDING or IN_PROGRESS.
	 *
	 * @return void
	 */
	public function testSignRefusesARequestThatIsNotSignable(): void {
		$this->stubFindById(rows: ['req-001' => ['id' => 'req-001', 'status' => 'COMPLETED'], 'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING']]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Signing request is not in a signable state: COMPLETED');

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignRefusesARequestThatIsNotSignable()

	/**
	 * sign() refuses a cancelled request as withdrawn, with a 409, before any write.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 */
	public function testSignRefusesACancelledRequestAsWithdrawn(): void {
		$this->stubFindById(rows: ['req-001' => ['id' => 'req-001', 'status' => 'CANCELLED'], 'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING']]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(exception: \OCA\Filinq\Exception\SigningRequestWithdrawnException::class);
		$this->expectExceptionCode(code: 409);

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignRefusesACancelledRequestAsWithdrawn()

	/**
	 * sign() refuses a signer that already responded, before any write.
	 *
	 * @return void
	 */
	public function testSignRefusesASignerThatAlreadyResponded(): void {
		$requestData = ['id' => 'req-001', 'status' => 'IN_PROGRESS'];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'SIGNED',
		];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls($signerData, $requestData);
		$this->objectService->expects($this->never())->method('saveObject');
		$this->auditService->expects($this->never())->method('logEvent');

		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'Signer has already responded to this request');

		$this->service->sign(requestId: 'req-001', signerId: 'signer-001');

	}//end testSignRefusesASignerThatAlreadyResponded()

	/**
	 * sign() saves the signer with its evidence and logs the SIGNED event with
	 * the default level and provider when the request names none.
	 *
	 * @return void
	 */
	public function testSignRecordsSignatureDataAndAuditDefaults(): void {
		$requestData = [
			'id' => 'req-001',
			'status' => 'IN_PROGRESS',
			'initiatorUserId' => 'bob',
			'signerIds' => ['signer-001'],
		];
		$signerData = [
			'id' => 'signer-001',
			'signingRequestId' => 'req-001',
			'userId' => 'alice',
			'status' => 'PENDING',
		];
		$this->objectService->method('find')->willReturnOnConsecutiveCalls(
			$signerData,
			$requestData,
			$requestData,
			$signerData
		);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use (&$saved): array {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$saved[] = [$object, $register, $schema];
				return $object;
			}
		);

		$audit = [];
		$this->auditService->expects($this->once())->method('logEvent')->willReturnCallback(
			function (SigningAuditEvent $event) use (&$audit): array {
				[$signingRequestId, $action, $actorUserId, $actorDisplayName, $ipAddress, $signatureLevel, $provider, $metadata] = [$event->request->id, $event->action, $event->actor->userId, $event->actor->displayName, $event->actor->ipAddress, $event->request->signatureLevel, $event->request->provider, $event->metadata];
				$audit = compact('signingRequestId', 'action', 'actorUserId', 'actorDisplayName', 'ipAddress', 'signatureLevel', 'provider', 'metadata');
				return $audit;
			}
		);

		$evidence = ['consent' => true, 'drawn' => 'data:image/png;base64,AAAA'];
		$result = $this->service->sign(requestId: 'req-001', signerId: 'signer-001', signatureData: $evidence);

		$this->assertSame(expected: 'SIGNED', actual: $result['status']);
		$this->assertSame(expected: $evidence, actual: $result['signatureData']);
		$this->assertSame(expected: '127.0.0.1', actual: $result['ipAddress']);
		$this->assertArrayHasKey(key: 'identityEvidence', array: $result);
		$this->assertSame(expected: 'filinq', actual: $saved[0][1]);
		$this->assertSame(expected: 'signerRecord', actual: $saved[0][2]);
		$this->assertSame(expected: 'SIGNED', actual: $saved[0][0]['status']);

		$this->assertSame(expected: 'req-001', actual: $audit['signingRequestId']);
		$this->assertSame(expected: 'SIGNED', actual: $audit['action']);
		$this->assertSame(expected: 'alice', actual: $audit['actorUserId']);
		$this->assertSame(expected: 'Alice', actual: $audit['actorDisplayName']);
		$this->assertSame(expected: '127.0.0.1', actual: $audit['ipAddress']);
		$this->assertSame(expected: 'SES', actual: $audit['signatureLevel']);
		$this->assertSame(expected: 'native', actual: $audit['provider']);
		$this->assertSame(expected: $result['identityEvidence'], actual: $audit['metadata']['identityEvidence']);

	}//end testSignRecordsSignatureDataAndAuditDefaults()


	/**
	 * signing-accept-only-recipient: a mixed request stores the accept-only role,
	 * a signer entry stores none (it reads as signing).
	 *
	 * @return void
	 */
	public function testAMixedRequestStoresTheAcceptOnlyRole(): void {
		$saved = [];
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved): array {
				$saved[] = $object;
				$object['id'] = (isset($object['initiatorUserId']) === true) ? 'req-sao' : 'signer-'.count($saved);
				return $object;
			}
		);

		$this->service->createRequest(
			data: [
				'documentFileId' => '1001',
				'documentName' => 'huurovereenkomst.pdf',
				'signatureLevel' => 'SES',
				'signingMode' => 'sequential',
				'signers' => [
					['displayName' => 'Huurder', 'userId' => 'tenant', 'role' => 'sign'],
					['displayName' => 'Ambtenaar', 'userId' => 'officer', 'role' => 'accept'],
				],
			]
		);

		$records = array_values(array_filter($saved, static fn (array $o) => isset($o['signingRequestId']) === true));
		$this->assertSame('signer', ($records[0]['role'] ?? 'signer'));
		$this->assertSame('accept', $records[1]['role']);
		$this->assertSame('officer', $records[1]['userId']);

	}//end testAMixedRequestStoresTheAcceptOnlyRole()

	/**
	 * A request of accept-only recipients is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testARequestWhereNobodySignsIsRefused(): void {
		$this->providerFactory->method('getProvider')->willReturn($this->makeSupportingProvider());
		$this->objectService->expects($this->never())->method('saveObject');

		try {
			$this->service->createRequest(
				data: [
					'documentFileId' => '1001',
					'documentName' => 'huurovereenkomst.pdf',
					'signatureLevel' => 'SES',
					'signingMode' => 'parallel',
					'signers' => [['displayName' => 'Ambtenaar', 'userId' => 'officer', 'role' => 'accept']],
				]
			);
			$this->fail('a request without a signer must be refused');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertSame('A signing request needs at least one recipient who signs', $e->getMessage());
		}

	}//end testARequestWhereNobodySignsIsRefused()

	/**
	 * Rows of a request with a signer and an accept-only recipient, in this state.
	 *
	 * @param string $signerStatus    The signer's status.
	 * @param string $accepterStatus  The accepter's status.
	 * @param string $mode            The signing mode.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function acceptRows(string $signerStatus, string $accepterStatus = 'PENDING', string $mode = 'sequential'): array {
		return [
			'req-sao' => [
				'id' => 'req-sao', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native',
				'initiatorUserId' => 'carol', 'documentFileId' => '42', 'signingMode' => $mode,
				'signerIds' => ['signer-tenant', 'signer-officer'],
			],
			'signer-tenant' => ['id' => 'signer-tenant', 'signingRequestId' => 'req-sao', 'userId' => 'tenant', 'order' => 0, 'status' => $signerStatus],
			'signer-officer' => ['id' => 'signer-officer', 'signingRequestId' => 'req-sao', 'userId' => 'alice', 'order' => 1, 'role' => 'accept', 'status' => $accepterStatus],
		];

	}//end acceptRows()

	/**
	 * Serve these rows from find(), and record every save.
	 *
	 * @param array<string, array<string, mixed>> $rows  The rows by id.
	 * @param array<int, array<string, mixed>>    $saved Receives every saved object.
	 *
	 * @return void
	 */
	private function serveRows(array &$rows, array &$saved): void {
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id) use (&$rows): ?array {
				return ($rows[$id] ?? null);
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$saved, &$rows): array {
				$saved[] = $object;
				if (isset($object['id']) === true) {
					$rows[$object['id']] = $object;
				}

				return $object;
			}
		);

	}//end serveRows()

	/**
	 * The detail page's recipient list: every recipient in order, with role,
	 * state and the time they signed or accepted, and no address, IP or
	 * signature data of a co-recipient (task 4.2).
	 *
	 * @return void
	 */
	public function testRecipientsOfListsEachRecipientWithRoleAndState(): void {
		$rows = self::acceptRows(signerStatus: 'SIGNED', accepterStatus: 'ACCEPTED');
		$rows['signer-tenant'] += ['displayName' => 'Tenant', 'email' => 'tenant@example.org', 'signedAt' => '2026-11-01T10:00:00+00:00', 'ipAddress' => '10.0.0.1', 'signatureData' => ['consent' => true]];
		$rows['signer-officer'] += ['acceptedAt' => '2026-11-02T10:00:00+00:00'];
		$saved = [];
		$this->serveRows($rows, $saved);

		$recipients = $this->service->recipientsOf(request: $rows['req-sao']);

		$this->assertSame(
			[
				['id' => 'signer-tenant', 'name' => 'Tenant', 'role' => 'sign', 'status' => 'SIGNED', 'order' => 0, 'at' => '2026-11-01T10:00:00+00:00'],
				['id' => 'signer-officer', 'name' => 'alice', 'role' => 'accept', 'status' => 'ACCEPTED', 'order' => 1, 'at' => '2026-11-02T10:00:00+00:00'],
			],
			$recipients
		);
		$this->assertSame([], $saved, 'listing writes nothing');

	}//end testRecipientsOfListsEachRecipientWithRoleAndState()

	/**
	 * A recipient record that cannot be read keeps its place as UNREADABLE,
	 * and a request without recipients lists none.
	 *
	 * @return void
	 */
	public function testRecipientsOfKeepsAnUnreadableRecordsPlace(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('gone'));

		$this->assertSame(
			[['id' => 'signer-x', 'name' => '', 'role' => 'sign', 'status' => 'UNREADABLE', 'order' => 0, 'at' => '']],
			$this->service->recipientsOf(request: ['signerIds' => ['signer-x']])
		);
		$this->assertSame([], $this->service->recipientsOf(request: ['signerIds' => []]));

	}//end testRecipientsOfKeepsAnUnreadableRecordsPlace()

	/**
	 * The actor resolver reads a recipient's role from its record: `accept`
	 * for an accept-only recipient, `sign` otherwise and when unreadable.
	 *
	 * @return void
	 */
	public function testTheActorResolverReadsTheRecipientRole(): void {
		$rows = self::acceptRows(signerStatus: 'PENDING');
		$saved = [];
		$this->serveRows($rows, $saved);
		$resolver = new SigningActorResolver(
			settingsService: $this->settingsService,
			config: $this->config,
			userSession: $this->userSession,
			request: $this->request
		);

		$this->assertSame('accept', $resolver->recipientRole(signerId: 'signer-officer'));
		$this->assertSame('sign', $resolver->recipientRole(signerId: 'signer-tenant'));

	}//end testTheActorResolverReadsTheRecipientRole()

	/**
	 * An unreadable recipient record reads as `sign`.
	 *
	 * @return void
	 */
	public function testAnUnreadableRecipientReadsAsSign(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('gone'));
		$resolver = new SigningActorResolver(
			settingsService: $this->settingsService,
			config: $this->config,
			userSession: $this->userSession,
			request: $this->request
		);

		$this->assertSame('sign', $resolver->recipientRole(signerId: 'signer-x'));

	}//end testAnUnreadableRecipientReadsAsSign()

	/**
	 * The accept-only recipient accepts after the signer signed: ACCEPTED,
	 * acceptedAt, no signature data, the audit entry ACCEPTED, and the request completes.
	 *
	 * @return void
	 */
	public function testAnAcceptanceIsRecordedAndCompletesTheRequest(): void {
		$rows = self::acceptRows(signerStatus: 'SIGNED');
		$saved = [];
		$this->serveRows($rows, $saved);
		$provider = $this->createMock(\OCA\Filinq\Service\Signing\SigningProviderInterface::class);
		$provider->method('produceSignedArtifact')->willReturn('SIGNED-BYTES');
		$this->providerFactory->method('getProvider')->willReturn($provider);
		$file = $this->createMock(\OCP\Files\File::class);
		$file->method('getContent')->willReturn('original-bytes');
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->userFolder = $folder;
		$this->auditService->expects($this->once())->method('logEvent')->with(
			$this->callback(static fn (SigningAuditEvent $event): bool => $event->action === 'ACCEPTED')
		);

		$accepted = $this->service->accept(requestId: 'req-sao', signerId: 'signer-officer');

		$this->assertSame('ACCEPTED', $accepted['status']);
		$this->assertNotEmpty($accepted['acceptedAt']);
		$this->assertArrayNotHasKey('signatureData', $accepted);
		$this->assertArrayNotHasKey('signedAt', $accepted);
		$this->assertSame('COMPLETED', $rows['req-sao']['status']);

	}//end testAnAcceptanceIsRecordedAndCompletesTheRequest()

	/**
	 * In sequential mode an accepter placed after a signer who has not signed waits.
	 *
	 * @return void
	 */
	public function testASequentialRequestRefusesAnEarlyAcceptance(): void {
		$rows = self::acceptRows(signerStatus: 'PENDING');
		$saved = [];
		$this->serveRows($rows, $saved);

		try {
			$this->service->accept(requestId: 'req-sao', signerId: 'signer-officer');
			$this->fail('an early acceptance must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame(409, $e->getCode());
		}

		$this->assertSame([], $saved);

		// In parallel mode the order does not hold.
		$rows = self::acceptRows(signerStatus: 'PENDING', mode: 'parallel');
		$this->auditService->expects($this->once())->method('logEvent');
		$this->assertSame('ACCEPTED', $this->service->accept(requestId: 'req-sao', signerId: 'signer-officer')['status']);
		$this->assertSame('IN_PROGRESS', $rows['req-sao']['status'], 'the signer has not signed yet');

	}//end testASequentialRequestRefusesAnEarlyAcceptance()

	/**
	 * An accept-only recipient cannot sign, and a signer cannot accept; nothing is written.
	 *
	 * @return void
	 */
	public function testEachRoleIsRefusedTheOtherAct(): void {
		$rows = self::acceptRows(signerStatus: 'SIGNED');
		$rows['signer-tenant']['userId'] = 'alice';
		$saved = [];
		$this->serveRows($rows, $saved);

		foreach ([['sign', 'signer-officer', SigningService::ACCEPT_NOT_SIGN], ['accept', 'signer-tenant', SigningService::SIGN_NOT_ACCEPT]] as [$act, $signerId, $message]) {
			if ($act === 'sign') {
				$rows['signer-tenant']['status'] = 'SIGNED';
			} else {
				$rows['signer-tenant']['status'] = 'PENDING';
			}

			try {
				$this->service->{$act}(requestId: 'req-sao', signerId: $signerId);
				$this->fail($act . ' must be refused for ' . $signerId);
			} catch (RuntimeException $e) {
				$this->assertSame(422, $e->getCode());
				$this->assertSame($message, $e->getMessage());
			}
		}

		$this->assertSame([], $saved);

	}//end testEachRoleIsRefusedTheOtherAct()

	/**
	 * Another user cannot accept for the invited recipient.
	 *
	 * @return void
	 */
	public function testAnotherUserCannotAccept(): void {
		$rows = self::acceptRows(signerStatus: 'SIGNED');
		$rows['signer-officer']['userId'] = 'officer';
		$saved = [];
		$this->serveRows($rows, $saved);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Not authorized to accept as this signer');
		$this->service->accept(requestId: 'req-sao', signerId: 'signer-officer');

	}//end testAnotherUserCannotAccept()
	/**
	 * Rebuild the service with a mailer, a delegation service or other settings.
	 *
	 * @param \OCA\Filinq\Service\Signing\SigningMail|null              $mail        The mailer.
	 * @param \OCA\Filinq\Service\Signing\SigningDelegationService|null $delegations The delegations.
	 * @param SettingsService|null                                      $settings    Other settings.
	 *
	 * @return SigningService
	 */
	private function rebuild(
		?\OCA\Filinq\Service\Signing\SigningMail $mail = null,
		?\OCA\Filinq\Service\Signing\SigningDelegationService $delegations = null,
		?SettingsService $settings = null,
		?\OCA\Filinq\Service\Signing\SigningDocumentLock $documentLock = null,
	): SigningService {
		$settings = $settings ?? $this->settingsService;
		return new SigningService(
			settingsService: $settings,
			actorResolver: new SigningActorResolver(
				settingsService: $settings,
				config: $this->config,
				userSession: $this->userSession,
				request: $this->request
			),
			guards: new SigningGuards(
				validator: new SigningRequestValidator(providerFactory: $this->providerFactory),
				consentGuard: new GuardianConsentGuard(settingsService: $settings),
				assuranceGate: $this->assuranceGate(userSession: $this->userSession),
				delegations: $delegations
			),
			outputs: new SigningOutputs(
				auditService: $this->auditService,
				artifactProducer: new SignedArtifactProducer(
					providerFactory: $this->providerFactory,
					userSession: $this->userSession,
					request: $this->request,
					rootFolder: $this->rootFolder,
					finalDocuments: $this->createMock(FinalDocumentService::class)
				),
				emitter: new SigningConclusionEmitter(
					eventDispatcher: $this->createMock(IEventDispatcher::class),
					logger: $this->createMock(LoggerInterface::class),
					eventFactory: new SigningConcludedEventFactory()
				),
				mail: $mail,
				documentLock: $documentLock
			),
			files: $this->files
		);

	}//end rebuild()

	/**
	 * The rows of a two-signer request alice signs first.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function twoSignerRows(): array {
		return [
			'req-001' => ['id' => 'req-001', 'status' => 'PENDING', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'alice', 'documentFileId' => '42', 'signerIds' => ['signer-001', 'signer-002']],
			'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'],
			'signer-002' => ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'bob', 'status' => 'PENDING'],
		];

	}//end twoSignerRows()

	/**
	 * A delegated signature must name the signer it is for.
	 *
	 * @return void
	 */
	public function testSignOnBehalfOfRefusesAnEmptyDelegator(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('A delegated signature names the signer it is for');
		$this->service->signOnBehalfOf(requestId: 'req-001', signerId: 'signer-001', delegator: '  ');

	}//end testSignOnBehalfOfRefusesAnEmptyDelegator()

	/**
	 * Without a delegation service every delegated signature is refused.
	 *
	 * @return void
	 */
	public function testSignOnBehalfOfIsRefusedWithoutDelegationService(): void {
		$this->objectService->expects($this->never())->method('find');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('delegated signing is not available');
		$this->service->signOnBehalfOf(requestId: 'req-001', signerId: 'signer-001', delegator: 'bob');

	}//end testSignOnBehalfOfIsRefusedWithoutDelegationService()

	/**
	 * A covered delegate signs for the signer and both names are stamped.
	 *
	 * @return void
	 */
	public function testSignOnBehalfOfStampsBothNames(): void {
		$rows = self::twoSignerRows();
		$rows['signer-002']['userId'] = 'alice';
		$rows['signer-001']['userId'] = 'bob';
		$rows['signer-002']['status'] = 'SIGNED';
		$this->stubFindById(rows: $rows);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$delegations = $this->createMock(\OCA\Filinq\Service\Signing\SigningDelegationService::class);
		$delegations->expects($this->exactly(2))->method('assertMayActFor')
			->with('bob', 'alice', $this->anything());

		$signer = $this->rebuild(delegations: $delegations)
			->signOnBehalfOf(requestId: 'req-001', signerId: 'signer-001', delegator: 'bob');

		$this->assertSame('SIGNED', $signer['status']);
		$this->assertSame('alice', $signer['signedBy']);
		$this->assertSame('bob', $signer['signedOnBehalfOf']);

	}//end testSignOnBehalfOfStampsBothNames()

	/**
	 * An accept-only recipient who already responded cannot accept again.
	 *
	 * @return void
	 */
	public function testAnAccepterWhoAlreadyRespondedCannotAcceptAgain(): void {
		$rows  = self::acceptRows(signerStatus: 'SIGNED', accepterStatus: 'ACCEPTED');
		$saved = [];
		$this->serveRows($rows, $saved);

		try {
			$this->service->accept(requestId: 'req-sao', signerId: 'signer-officer');
			$this->fail('An accepter who already responded accepted again');
		} catch (RuntimeException $e) {
			$this->assertSame('Signer has already responded to this request', $e->getMessage());
		}

		$this->assertSame([], $saved);

	}//end testAnAccepterWhoAlreadyRespondedCannotAcceptAgain()

	/**
	 * Declining a request that cannot be read reports it as not found.
	 *
	 * @return void
	 */
	public function testDeclineOfAMissingRequestReportsNotFound(): void {
		$this->stubFindById(rows: ['signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-404', 'userId' => 'alice', 'status' => 'PENDING']]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Signing request not found: req-404');
		$this->service->decline(requestId: 'req-404', signerId: 'signer-001', reason: 'no');

	}//end testDeclineOfAMissingRequestReportsNotFound()

	/**
	 * A partial signature mails the signers whose turn it now is.
	 *
	 * @return void
	 */
	public function testAPartialSignatureMailsTheNextTurn(): void {
		$this->stubFindById(rows: self::twoSignerRows());
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$mail = $this->createMock(\OCA\Filinq\Service\Signing\SigningMail::class);
		$mail->expects($this->once())->method('turnStarted')->with(
			$this->callback(static fn (array $request): bool => $request['id'] === 'req-001' && $request['status'] === 'IN_PROGRESS'),
			$this->callback(static fn (array $signers): bool => array_keys($signers) === ['signer-001', 'signer-002'] && $signers['signer-002']['userId'] === 'bob'),
			$this->callback(static fn (\OCA\Filinq\Service\ObjectBoundMailTarget $target): bool => $target->uuid === 'req-001'),
			'signer-001'
		)->willReturn([]);

		$signer = $this->rebuild(mail: $mail)->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame('SIGNED', $signer['status']);

	}//end testAPartialSignatureMailsTheNextTurn()

	/**
	 * A failing mailer never stops the signature it follows.
	 *
	 * @return void
	 */
	public function testAFailingTurnMailDoesNotStopTheSignature(): void {
		$this->stubFindById(rows: self::twoSignerRows());
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$mail = $this->createMock(\OCA\Filinq\Service\Signing\SigningMail::class);
		$mail->expects($this->once())->method('turnStarted')->willThrowException(new RuntimeException('smtp down'));

		$signer = $this->rebuild(mail: $mail)->sign(requestId: 'req-001', signerId: 'signer-001');

		$this->assertSame('SIGNED', $signer['status']);

	}//end testAFailingTurnMailDoesNotStopTheSignature()

	/**
	 * A decline mails the initiator, naming the signer and the reason.
	 *
	 * @return void
	 */
	public function testADeclineMailsTheInitiator(): void {
		$this->stubFindById(
			rows: [
				'req-001' => ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native'],
				'signer-001' => ['id' => 'signer-001', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'displayName' => 'Alice A.', 'status' => 'PENDING'],
			]
		);
		$this->objectService->method('saveObject')->willReturnArgument(0);
		$mail = $this->createMock(\OCA\Filinq\Service\Signing\SigningMail::class);
		$mail->expects($this->once())->method('declined')->with(
			$this->callback(static fn (array $request): bool => $request['id'] === 'req-001' && $request['status'] === 'DECLINED'),
			'Alice A.',
			'not today',
			$this->callback(static fn (\OCA\Filinq\Service\ObjectBoundMailTarget $target): bool => $target->uuid === 'req-001')
		)->willReturn('sent');

		$signer = $this->rebuild(mail: $mail)->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'not today');

		$this->assertSame('DECLINED', $signer['status']);

	}//end testADeclineMailsTheInitiator()

	/**
	 * An earlier signer whose record cannot be read holds the turn.
	 *
	 * @return void
	 */
	public function testAnUnreadableEarlierSignerHoldsTheTurn(): void {
		$rows = [
			'req-001' => ['id' => 'req-001', 'status' => 'IN_PROGRESS', 'signatureLevel' => 'SES', 'provider' => 'native', 'initiatorUserId' => 'carol', 'documentFileId' => '42', 'signerIds' => ['signer-001', 'signer-002']],
			'signer-002' => ['id' => 'signer-002', 'signingRequestId' => 'req-001', 'userId' => 'alice', 'status' => 'PENDING'],
		];
		$this->objectService->method('find')->willReturnCallback(
			static function (string $id) use ($rows): ?array {
				if (isset($rows[$id]) === false) {
					throw new RuntimeException('unreadable');
				}

				return $rows[$id];
			}
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->service->sign(requestId: 'req-001', signerId: 'signer-002');

	}//end testAnUnreadableEarlierSignerHoldsTheTurn()

	/**
	 * Settings with the given bindings.
	 *
	 * @param array<string, string>|null $request The signing-request binding.
	 * @param array<string, string>|null $signer  The signer-record binding.
	 *
	 * @return SettingsService
	 */
	private function settingsWithBindings(?array $request, ?array $signer): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($this->objectService);
		$settings->method('resolveSigningRequestBinding')->willReturn($request);
		$settings->method('resolveSignerRecordBinding')->willReturn($signer);
		$settings->method('getFeatureToggles')->willReturn([]);
		return $settings;

	}//end settingsWithBindings()

	/**
	 * An unconfigured signer-record binding fails closed.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredSignerBindingFailsClosed(): void {
		$service = $this->rebuild(settings: $this->settingsWithBindings(request: ['register' => 'r', 'schema' => 's'], signer: null));
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(\OCA\Filinq\Exception\RegisterNotConfiguredException::class);
		$this->expectExceptionMessage('Signer record register/schema not configured');
		$service->decline(requestId: 'req-001', signerId: 'signer-001', reason: 'no');

	}//end testAnUnconfiguredSignerBindingFailsClosed()

	/**
	 * An unconfigured signing-request binding fails closed.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredRequestBindingFailsClosed(): void {
		$service = $this->rebuild(settings: $this->settingsWithBindings(request: null, signer: ['register' => 'r', 'schema' => 's']));
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(\OCA\Filinq\Exception\RegisterNotConfiguredException::class);
		$this->expectExceptionMessage('Signing request register/schema not configured');
		$service->cancelRequest(requestId: 'req-001');

	}//end testAnUnconfiguredRequestBindingFailsClosed()
}//end class
