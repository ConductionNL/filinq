<?php

/**
 * Unit tests for the publication pipeline
 *
 * Real store, readiness, map and clearance over an in-memory OpenRegister;
 * every payload written is validated against the real schema it goes into.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Publication
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/woo-publicatie-pipeline/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Publication;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\RedactionAccessibilityService;
use OCA\Filinq\Service\Publication\ConsentClearance;
use OCA\Filinq\Service\Publication\OpenCatalogiPlatform;
use OCA\Filinq\Service\Publication\OpenCatalogiPublicationMap;
use OCA\Filinq\Exception\PublicationNotReadyException;
use OCA\Filinq\Service\Publication\DiwooMissingFields;
use OCA\Filinq\Service\Publication\PublicationPipelineService;
use OCA\Filinq\Service\Publication\PublicationPipelineSources;
use OCA\Filinq\Service\RetentionSurfaceService;
use OCA\Filinq\Service\Publication\PublicationReadiness;
use OCA\Filinq\Service\Publication\PublicationStore;
use OCA\Filinq\Service\Redaction\RedactionReviewMarkRepository;
use OCA\OpenRegister\Exception\HookStoppedException;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The pipeline from a document to OpenCatalogi.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Publication
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PublicationPipelineServiceTest extends TestCase {

	/**
	 * Stored objects per schema slug, by uuid.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $rows = [];

	/**
	 * Every save, in order: [schema, object].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $saves = [];

	/**
	 * Files attached to platform publications: [uuid, name, share].
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $attached = [];

	/**
	 * The consent records of the document.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $consents = [];

	/**
	 * Whether a review mark exists.
	 *
	 * @var bool
	 */
	private bool $reviewed = true;

	/**
	 * Whether OpenCatalogi is enabled.
	 *
	 * @var bool
	 */
	private bool $platform = true;

	/**
	 * The properties OpenCatalogi's publication schema declares; null reads as a schema that cannot be found.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $publicationProperties = null;

	/**
	 * Whether OpenCatalogi's pre-save listener refuses the publication's document type.
	 *
	 * @var bool
	 */
	private bool $refuseDocumentType = false;

	/**
	 * The accessibility gate mode (filinq.redaction.accessibility_gate).
	 *
	 * @var string
	 */
	private string $accessibilityGate = 'warn';

	/**
	 * The admin's default publisher; '' when none is set.
	 *
	 * @var string
	 */
	private string $defaultPublisher = '';

	/**
	 * What the retention surface answers for the document; false gives the pipeline no retention surface.
	 *
	 * @var array{date: string, source: string}|null|false
	 */
	private array|null|false $destruction = false;

	/**
	 * The pipeline over the in-memory world.
	 *
	 * @param bool $withSources Whether the optional sources (config, retention) are wired.
	 *
	 * @return PublicationPipelineService
	 */
	private function pipeline(bool $withSources = true): PublicationPipelineService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object = [], ObjectSaveOptions $options = new ObjectSaveOptions()): array {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				if ($schema === OpenCatalogiPublicationMap::SCHEMA && $this->refuseDocumentType === true) {
					throw new HookStoppedException(
						'documentsoort: "' . ($object['documentsoort'] ?? '') . '" is not on the national list of document types',
						['documentsoort' => 'not on the national list']
					);
				}

				$uuid = $options->uuid;
				$this->saves[] = [$schema, $object];
				$uuid = $uuid ?? ($schema . '-' . (count($this->rows[$schema] ?? []) + 1));
				$this->rows[$schema][$uuid] = array_merge($object, ['uuid' => $uuid]);
				return $this->rows[$schema][$uuid];
			}
		);
		$objects->method('find')->willReturnCallback(
			fn (string $id = '', ?ObjectFindOptions $options = null): ?array => $this->rows[($options?->schema)][$id] ?? null
		);
		$objects->method('searchObjectsBySlug')->willReturnCallback(
			fn (string $registerSlug, string $schemaSlug, array $filters = []): array => array_values(
				array_filter(
					$this->rows[$schemaSlug] ?? [],
					static function (array $row) use ($filters): bool {
						foreach ($filters as $key => $value) {
							if (($row[$key] ?? null) !== $value) {
								return false;
							}
						}

						return true;
					}
				)
			)
		);
		$this->rows['anonymizationLink']['link-1'] = ['sourceFileId' => '42', 'anonymizedFileId' => '43', 'verificationVerdict' => 'clean'];

		$fileService = new class ($this) {
			/**
			 * Constructor.
			 *
			 * @param PublicationPipelineServiceTest $test The test that records the attachment
			 */
			public function __construct(private PublicationPipelineServiceTest $test) {
			}

			public function addFile(string $objectEntity, string $fileName, mixed $content, bool $share = false): void {
				$this->test->recordAttachment(uuid: $objectEntity, name: $fileName, share: $share);
			}
		};
		$tooi = new class {
			/**
			 * Two entries in OpenCatalogi's shape.
			 *
			 * @return array<string, array{uri: string, label: string}>
			 */
			public function informatiecategorieList(): array {
				return [
					'infocat001' => ['uri' => 'https://identifier.overheid.nl/tooi/def/thes/kern/c_139c6280', 'label' => 'Wetten en algemeen verbindende voorschriften'],
					'infocat009' => ['uri' => 'https://identifier.overheid.nl/tooi/def/thes/kern/c_8c840238', 'label' => 'Adviezen'],
				];
			}
		};
		$this->publicationProperties ??= json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/opencatalogi-publication-schema.json'), true)['properties'];
		$registers = new class {
			/**
			 * OpenCatalogi's register, holding schema 7, as RegisterMapper::find() answers it.
			 *
			 * @param string|int $id            The register id or slug
			 * @param bool       $_rbac         Ignored
			 * @param bool       $_multitenancy Ignored
			 *
			 * @return object The register.
			 */
			public function find(string|int $id, bool $_rbac = true, bool $_multitenancy = true): object {
				if ($id !== 'publication') {
					throw new RuntimeException('Register not found');
				}

				return new class {
					/**
					 * @return array<int, int>
					 */
					public function getSchemas(): array {
						return [7];
					}
				};
			}
		};
		$schemas = new class ($this) {
			/**
			 * Constructor.
			 *
			 * @param PublicationPipelineServiceTest $test The test that holds the schema's properties
			 */
			public function __construct(private PublicationPipelineServiceTest $test) {
			}

			/**
			 * The schema with this slug among the ids, as SchemaMapper::findBySlugInIds() answers it.
			 *
			 * @param string          $slug      The schema slug
			 * @param array<int, int> $schemaIds The register's schema ids
			 *
			 * @return object|null The schema.
			 */
			public function findBySlugInIds(string $slug, array $schemaIds): ?object {
				$properties = $this->test->publicationProperties();
				if ($slug !== 'publication' || in_array(7, $schemaIds, true) === false || $properties === null) {
					return null;
				}

				return new class ($properties) {
					/**
					 * Constructor.
					 *
					 * @param array<string, mixed> $properties The declared properties
					 */
					public function __construct(private array $properties) {
					}

					/**
					 * @return array<string, mixed>
					 */
					public function getProperties(): array {
						return $this->properties;
					}
				};
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCA\OpenRegister\Service\FileService' => $fileService,
				'OCA\OpenCatalogi\Service\TooiVocabularyService' => $tooi,
				'OCA\OpenRegister\Db\RegisterMapper' => $registers,
				'OCA\OpenRegister\Db\SchemaMapper' => $schemas,
				default => $objects,
			}
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$apps->method('isEnabledForAnyone')->willReturnCallback(fn (string $app): bool => $app === 'opencatalogi' && $this->platform);
		$store = new PublicationStore(objects: new DocumentObjectServiceResolver($container, $apps));

		$consentService = $this->createMock(ConsentService::class);
		$consentService->method('getConsentsByDocument')->willReturnCallback(fn (): array => $this->consents);
		$consentService->method('isDocumentConsentClear')->willReturnCallback(
			fn (string $documentId, string $register, string $schema, DateTimeImmutable $now): array => (new ConsentClearance())->evaluate(consents: $this->consents, now: $now)
		);
		$consentConfig = $this->createMock(ConsentCrudService::class);
		$consentConfig->method('getConsentConfig')->willReturn(['register' => 'filinq', 'schema' => 'publicationConsent']);
		$policies = $this->createMock(PolicyMatchService::class);
		$policies->method('matchProhibition')->willReturnCallback(
			static fn (string $entityText): ?array => ($entityText === 'Verboden Persoon') ? ['uuid' => 'prohibition-7', 'kind' => 'prohibition', 'entityType' => 'PERSON', 'primaryName' => 'x'] : null
		);
		$marks = $this->createMock(RedactionReviewMarkRepository::class);
		$marks->method('findFor')->willReturnCallback(fn (): ?array => $this->reviewed ? ['detectionRun' => 'run-1'] : null);

		$copy = $this->createMock(File::class);
		$copy->method('getName')->willReturn('besluit-geanonimiseerd.pdf');
		$copy->method('getContent')->willReturn('%PDF-redacted');
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnCallback(static fn (int $id): array => ($id === 43) ? [$copy] : []);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => match ($key) {
				RedactionAccessibilityService::CFG_GATE => $this->accessibilityGate,
				PublicationPipelineService::CFG_DEFAULT_PUBLISHER => $this->defaultPublisher,
				default => $default,
			}
		);

		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getTime')->willReturn((new DateTimeImmutable('2026-09-29T12:00:00+00:00'))->getTimestamp());

		return new PublicationPipelineService(
			store: $store,
			readiness: new PublicationReadiness(consents: $consentService, consentConfig: $consentConfig, policies: $policies, marks: $marks, store: $store, accessibility: new RedactionAccessibilityService($appConfig)),
			map: new OpenCatalogiPublicationMap(),
			platform: new OpenCatalogiPlatform(appManager: $apps, container: $container, rootFolder: $root),
			clock: $clock,
			sources: $withSources === true ? new PublicationPipelineSources(config: $appConfig, retention: $this->retentionSurface()) : null
		);

	}//end pipeline()

	/**
	 * The retention surface double, or none.
	 *
	 * @return RetentionSurfaceService|null
	 */
	private function retentionSurface(): ?RetentionSurfaceService {
		if ($this->destruction === false) {
			return null;
		}

		$surface = $this->createMock(originalClassName: RetentionSurfaceService::class);
		$surface->method('destructionDateFor')->willReturnCallback(fn (array $record): ?array => $this->destruction);

		return $surface;

	}//end retentionSurface()

	/**
	 * Called by the fake schema mapper.
	 *
	 * @return array<string, mixed>|null The publication schema's properties, null when there is no schema.
	 */
	public function publicationProperties(): ?array {
		return $this->publicationProperties;

	}//end publicationProperties()

	/**
	 * Called by the fake file service.
	 *
	 * @param string $uuid  The publication
	 * @param string $name  The file name
	 * @param bool   $share Whether it is public
	 *
	 * @return void
	 */
	public function recordAttachment(string $uuid, string $name, bool $share): void {
		$this->attached[] = [$uuid, $name, $share];

	}//end recordAttachment()

	/**
	 * A record with complete metadata that passes every check.
	 *
	 * @param PublicationPipelineService $pipeline The pipeline
	 *
	 * @return array<string, mixed> The ready record.
	 */
	private function readyRecord(PublicationPipelineService $pipeline): array {
		$record = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: 'woo-2025-017', actor: 'anna');

		return $pipeline->updateMetadata(
			record: $record,
			metadata: ['officieleTitel' => 'Besluit 2025-017', 'wooCategory' => 'infocat009', 'documentsoort' => 'besluit', 'publicatiedatum' => '2026-09-29'],
			actor: 'anna'
		);

	}//end readyRecord()

	/**
	 * A document that is not ready says why, and stays draft.
	 *
	 * @return void
	 */
	public function testANotReadyDocumentSaysWhy(): void {
		$this->reviewed = false;
		$this->consents = [
			['id' => 'c-1', 'consentStatus' => 'no_response', 'publicationDecision' => 'pending', 'objectionDeadline' => '2026-10-27T00:00:00+00:00', 'entityText' => 'Piet'],
			['id' => 'c-2', 'consentStatus' => 'consent_given', 'publicationDecision' => 'publish_with_consent', 'entityText' => 'Verboden Persoon'],
		];

		$record = $this->pipeline()->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->assertSame('draft', $record['status']);
		$this->assertFalse($record['entitiesReviewed']);
		$this->assertFalse($record['consentClear']);
		$this->assertFalse($record['prohibitionsClear']);
		$this->assertSame('43', $record['redactedFileRef']);
		$reasons = implode(' | ', $record['readinessReasons']);
		$this->assertStringContainsString('checked the detected entities', $reasons);
		$this->assertStringContainsString('c-1', $reasons);
		$this->assertStringContainsString('prohibition-7', $reasons);
		$this->assertStringNotContainsString('Piet', $reasons);
		$this->assertStringNotContainsString('Verboden', $reasons);
		$this->assertSame(['created', 'readiness_evaluated'], array_column($this->rows['publicationLogEntry'], 'action'));

	}//end testANotReadyDocumentSaysWhy()

	/**
	 * A redacted copy written onto the record is ignored: readiness derives it again.
	 *
	 * @return void
	 */
	public function testAStoredRedactedCopyIsNotTrusted(): void {
		$record = $this->pipeline()->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$record['redactedFileRef'] = '42';

		$evaluated = $this->pipeline()->evaluate(record: $record, actor: 'anna');

		$this->assertSame(expected: '43', actual: $evaluated['redactedFileRef']);

	}//end testAStoredRedactedCopyIsNotTrusted()

	/**
	 * A ready document is handed to OpenCatalogi with its redacted copy, and is published on its date.
	 *
	 * @return void
	 */
	public function testAReadyDocumentIsHandedOffWithTheRedactedCopy(): void {
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);
		$this->assertSame('ready', $record['status']);

		$record = $pipeline->handoff(record: $record, actor: 'anna');

		$this->assertSame('published', $record['status']);
		$platform = $this->rows['publication'][$record['endpointPublicationRef']];
		$this->assertSame('Besluit 2025-017', $platform['title']);
		$this->assertSame('2026-09-29T00:00:00+00:00', $platform['publicationDate']);
		$this->assertSame([[$record['endpointPublicationRef'], 'besluit-geanonimiseerd.pdf', true]], $this->attached);
		$this->assertSame(
			['created', 'readiness_evaluated', 'metadata_assembled', 'readiness_evaluated', 'handed_off', 'published'],
			array_column($this->rows['publicationLogEntry'], 'action')
		);

	}//end testAReadyDocumentIsHandedOffWithTheRedactedCopy()

	/**
	 * Readiness is checked again at hand-off: a new objection sends it back to draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publicatie-pipeline/spec.md#scenario-direct-status-write-cannot-skip-the-gate
	 */
	public function testAHandoffChecksAgainAndDemotes(): void {
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);
		$this->consents = [['id' => 'c-9', 'consentStatus' => 'objection_received', 'publicationDecision' => 'pending']];

		try {
			$pipeline->handoff(record: $record, actor: 'anna');
			$this->fail('A document with an open objection must not be handed off');
		} catch (PublicationNotReadyException $e) {
			$this->assertStringContainsString('c-9', implode(' ', $e->getReasons()));
			$this->assertSame(409, $e->getCode());
		}

		$this->assertSame('draft', end($this->rows['publicationRecord'])['status']);
		$this->assertArrayNotHasKey('publication', $this->rows);
		$this->assertSame([], $this->attached);

	}//end testAHandoffChecksAgainAndDemotes()

	/**
	 * A copy that lost its accessibility is flagged on the record and, by
	 * default, still handed off.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-4.1
	 */
	public function testADegradedCopyWarnsAndIsStillHandedOff(): void {
		$pipeline = $this->pipeline();
		$this->rows['anonymizationLink']['link-1']['structurePreservation'] = ['state' => 'degraded', 'requested' => true, 'preserved' => false, 'tagCountBefore' => 12, 'tagCountAfter' => 0, 'lossReasons' => ['structtreeroot-dropped-on-rebuild']];

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$this->assertSame('published', $record['status']);
		$this->assertSame('degraded', $record['accessibilityState'], 'The flag is recorded on the decision.');

	}//end testADegradedCopyWarnsAndIsStillHandedOff()

	/**
	 * In block mode a copy that lost its accessibility waits for a reason,
	 * and the reason is recorded on the record and in the log.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-4.1
	 *
	 * @spec openspec/specs/accessible-redaction-output/spec.md#scenario-block-mode-stops-clearance-until-a-reasoned-override
	 */
	public function testBlockModeWaitsForAReasonedOverride(): void {
		$this->accessibilityGate = 'block';
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);

		$this->assertSame('draft', $record['status'], 'Unknown counts as degraded: the old link recorded nothing.');
		$this->assertSame('unknown', $record['accessibilityState']);
		$this->assertStringContainsString('lost its accessibility', implode(' ', $record['readinessReasons']));
		try {
			$pipeline->handoff(record: $record, actor: 'anna');
			$this->fail('A blocked copy must not be handed off without a reason');
		} catch (PublicationNotReadyException $e) {
			$this->assertSame(409, $e->getCode());
		}

		$record = $pipeline->updateMetadata(record: end($this->rows['publicationRecord']), metadata: ['accessibilityOverrideReason' => 'Origineel was al ontoegankelijk; toegankelijke versie volgt binnen 2 weken.'], actor: 'anna');
		$record = $pipeline->handoff(record: $record, actor: 'anna');

		$this->assertSame('published', $record['status']);
		$this->assertStringContainsString('accessibility override: Origineel', implode(' ', array_column($this->rows['publicationLogEntry'], 'details')));
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/filinq_register.json'), true);
		foreach ($this->saves as [$schema, $object]) {
			if ($schema === 'publicationRecord') {
				$this->assertValid(schema: $register['components']['schemas']['publicationRecord'], payload: $object, label: $schema);
			}
		}

	}//end testBlockModeWaitsForAReasonedOverride()

	/**
	 * Missing Woo metadata blocks the hand-off, and so does a missing platform.
	 *
	 * @return void
	 */
	public function testMissingMetadataOrPlatformBlocks(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		try {
			$pipeline->handoff(record: $record, actor: 'anna');
			$this->fail('Metadata is missing');
		} catch (PublicationNotReadyException $e) {
			$this->assertStringContainsString('officieleTitel, wooCategory, publicatiedatum', implode(' ', $e->getReasons()));
		}

		$this->platform = false;
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(503);
		$pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

	}//end testMissingMetadataOrPlatformBlocks()

	/**
	 * The category is one of OpenCatalogi's TOOI categories, never free text.
	 *
	 * @return void
	 */
	public function testTheCategoryComesFromOpenCatalogisList(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->assertSame('infocat009', $pipeline->updateMetadata(record: $record, metadata: ['wooCategory' => 'infocat009'], actor: 'anna')['wooCategory']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode(400);
		$pipeline->updateMetadata(record: $record, metadata: ['wooCategory' => 'besluiten'], actor: 'anna');

	}//end testTheCategoryComesFromOpenCatalogisList()

	/**
	 * One value on three records: the two queued ones change and each gets its
	 * own log entry with the coordinator's name; the published one is skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
	 */
	public function testABulkValueReachesEveryQueuedRecordAndSkipsAHandedOffOne(): void {
		$pipeline = $this->pipeline();
		$first = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$second = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$published = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$published['status'] = 'published';
		$logBefore = count($this->rows['publicationLogEntry'] ?? []);

		$outcome = $pipeline->updateMetadataMany(
			records: [$first, $second, $published],
			values: ['publisher' => ' https://identifier.overheid.nl/tooi/id/gemeente/gm0363 '],
			actor: 'woo-coordinator'
		);

		$this->assertSame([(string) $first['uuid'], (string) $second['uuid']], array_column($outcome['updated'], 'uuid'));
		$this->assertSame([['uuid' => (string) $published['uuid'], 'reason' => 'already handed off']], $outcome['skipped']);
		$this->assertSame('https://identifier.overheid.nl/tooi/id/gemeente/gm0363', $this->rows['publicationRecord'][$first['uuid']]['publisher']);
		$this->assertArrayNotHasKey('publisher', $this->rows['publicationRecord'][$published['uuid']]);

		$entries = array_slice(array_values($this->rows['publicationLogEntry']), $logBefore);
		$this->assertSame(['metadata_assembled', 'metadata_assembled'], array_column($entries, 'action'));
		$this->assertSame(['woo-coordinator', 'woo-coordinator'], array_column($entries, 'actor'));
		$this->assertSame([(string) $first['uuid'], (string) $second['uuid']], array_column($entries, 'publicationRecordRef'));

	}//end testABulkValueReachesEveryQueuedRecordAndSkipsAHandedOffOne()

	/**
	 * A bulk change is checked before any record is touched: an unknown
	 * category, a field that is not bulk-settable or a blank value changes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-a-coordinator-fills-one-value-on-a-selection-req-wmw-002
	 */
	public function testABulkChangeIsRefusedWholeBeforeAnyRecordChanges(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$saves = count($this->saves);

		foreach (
			[
				[['wooCategory' => 'besluiten'], 'Unknown Woo information category: besluiten'],
				[['officieleTitel' => 'Nieuw'], 'This field cannot be set on a selection: officieleTitel'],
				[['documentsoort' => '  '], 'A value for documentsoort is required'],
				[[], 'Name at least one field to set'],
			] as [$values, $message]
		) {
			try {
				$pipeline->updateMetadataMany(records: [$record], values: $values, actor: 'anna');
				$this->fail('refused: ' . $message);
			} catch (InvalidArgumentException $e) {
				$this->assertSame($message, $e->getMessage());
				$this->assertSame(400, $e->getCode());
			}
		}

		$this->assertCount($saves, $this->saves, 'a refused bulk change writes nothing');

	}//end testABulkChangeIsRefusedWholeBeforeAnyRecordChanges()

	/**
	 * A new record starts with the admin's default publisher, and without one
	 * when none is set.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-woo-metadata-worklist/specs/woo-metadata-worklist/spec.md#requirement-new-records-start-with-the-organisations-publisher-req-wmw-003
	 */
	public function testANewRecordStartsWithTheDefaultPublisher(): void {
		$pipeline = $this->pipeline();
		$without = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$this->assertArrayNotHasKey('publisher', $this->rows['publicationRecord'][$without['uuid']]);

		$this->defaultPublisher = ' https://identifier.overheid.nl/tooi/id/gemeente/gm0363 ';
		$with = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->assertSame('https://identifier.overheid.nl/tooi/id/gemeente/gm0363', $with['publisher']);
		$this->assertNotContains('publisher', (new DiwooMissingFields())->missingIn(record: $with));

	}//end testANewRecordStartsWithTheDefaultPublisher()

	/**
	 * The hand-off files the publication under OpenCatalogi's code for its category.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-woo-hand-off-files-its-category/tasks.md#task-1.2
	 */
	public function testTheHandOffFilesTheCategoryCode(): void {
		$pipeline = $this->pipeline();

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$this->assertSame('infocat009', $this->rows['publication'][$record['endpointPublicationRef']]['wooCategory']);

	}//end testTheHandOffFilesTheCategoryCode()

	/**
	 * A record that still holds the TOOI basename hands off under the code of that category.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-woo-hand-off-files-its-category/tasks.md#task-1.2
	 */
	public function testARecordFromBeforeTheCodesIsTranslated(): void {
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);
		$record['wooCategory'] = 'c_8c840238';

		$record = $pipeline->handoff(record: $record, actor: 'anna');

		$this->assertSame('infocat009', $this->rows['publication'][$record['endpointPublicationRef']]['wooCategory']);
		$this->assertSame('c_8c840238', $record['wooCategory'], 'the stored record is not migrated');

	}//end testARecordFromBeforeTheCodesIsTranslated()

	/**
	 * The document type travels in its own field and the summary stays empty.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-diwoo-documentsoort-to-opencatalogi/tasks.md#task-1
	 */
	public function testTheHandOffWritesTheDocumentTypeToItsOwnField(): void {
		$pipeline = $this->pipeline();

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$publication = $this->rows['publication'][$record['endpointPublicationRef']];
		$this->assertSame('besluit', $publication['documentsoort']);
		$this->assertArrayNotHasKey('summary', $publication);
		$this->assertContains('handed_off', array_column($this->rows['publicationLogEntry'], 'action'));

	}//end testTheHandOffWritesTheDocumentTypeToItsOwnField()

	/**
	 * An OpenCatalogi whose publication has no documentsoort refuses the hand-off, names the update and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-diwoo-documentsoort-to-opencatalogi/tasks.md#task-2
	 */
	public function testAnOpenCatalogiWithoutTheFieldRefusesTheHandoff(): void {
		$properties = json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/opencatalogi-publication-schema.json'), true)['properties'];
		unset($properties['documentsoort']);
		$this->publicationProperties = $properties;
		$pipeline = $this->pipeline();
		$ready = $this->readyRecord(pipeline: $pipeline);

		try {
			$pipeline->handoff(record: $ready, actor: 'anna');
			$this->fail('An OpenCatalogi without documentsoort must not take the hand-off');
		} catch (RuntimeException $e) {
			$this->assertSame(PublicationPipelineService::NEEDS_DOCUMENT_TYPE_FIELD, $e->getMessage());
			$this->assertStringContainsString('update OpenCatalogi', $e->getMessage());
			$this->assertSame(409, $e->getCode());
		}

		$this->assertArrayNotHasKey('publication', $this->rows);
		$this->assertSame([], $this->attached);
		$this->assertSame('ready', $this->rows['publicationRecord'][$ready['uuid']]['status']);

	}//end testAnOpenCatalogiWithoutTheFieldRefusesTheHandoff()

	/**
	 * OpenCatalogi refusing the document type reaches the operator and leaves the record ready.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-diwoo-documentsoort-to-opencatalogi/tasks.md#task-2
	 */
	public function testARefusedDocumentTypeLeavesTheRecordReady(): void {
		$this->refuseDocumentType = true;
		$pipeline = $this->pipeline();
		$ready = $this->readyRecord(pipeline: $pipeline);

		try {
			$pipeline->handoff(record: $ready, actor: 'anna');
			$this->fail('A refused document type must not hand off');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('documentsoort', $e->getMessage());
			$this->assertInstanceOf(HookStoppedException::class, $e->getPrevious());
		}

		$this->assertArrayNotHasKey('publication', $this->rows);
		$this->assertSame([], $this->attached);
		$this->assertSame('ready', $this->rows['publicationRecord'][$ready['uuid']]['status']);
		$this->assertNotContains('handed_off', array_column($this->rows['publicationLogEntry'] ?? [], 'action'));

	}//end testARefusedDocumentTypeLeavesTheRecordReady()

	/**
	 * A category that is neither a code nor a known basename blocks the hand-off and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-woo-hand-off-files-its-category/tasks.md#task-1.2
	 */
	public function testAnUnknownCategoryBlocksTheHandOff(): void {
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);
		$record['wooCategory'] = 'notacategory';

		try {
			$pipeline->handoff(record: $record, actor: 'anna');
			$this->fail('An unknown category must not be handed off');
		} catch (PublicationNotReadyException $e) {
			$this->assertSame(['Unknown Woo category'], $e->getReasons());
		}

		$this->assertArrayNotHasKey('publication', $this->rows);
		$this->assertSame([], $this->attached);

	}//end testAnUnknownCategoryBlocksTheHandOff()

	/**
	 * Changing the category of a handed-off record moves its publication; a record not handed off moves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-woo-hand-off-files-its-category/tasks.md#task-1.3
	 *
	 * @spec openspec/specs/woo-publicatie-pipeline/spec.md#scenario-changing-the-category-moves-the-publication
	 */
	public function testChangingTheCategoryMovesThePublication(): void {
		$pipeline = $this->pipeline();
		$draft = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');
		$pipeline->updateMetadata(record: $draft, metadata: ['wooCategory' => 'infocat001'], actor: 'anna');
		$this->assertArrayNotHasKey('publication', $this->rows);

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');
		$ref = $record['endpointPublicationRef'];

		$pipeline->updateMetadata(record: $record, metadata: ['officieleTitel' => 'Besluit 2025-017 (herzien)'], actor: 'anna');
		$this->assertSame('infocat009', $this->rows['publication'][$ref]['wooCategory'], 'no category in the edit, no move');

		$pipeline->updateMetadata(record: $record, metadata: ['wooCategory' => 'infocat001'], actor: 'anna');
		$this->assertSame('infocat001', $this->rows['publication'][$ref]['wooCategory']);

	}//end testChangingTheCategoryMovesThePublication()

	/**
	 * Withdrawing needs a reason, sets the depublication date and never deletes.
	 *
	 * @return void
	 */
	public function testWithdrawalSetsTheDepublicationDate(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		try {
			$pipeline->withdraw(record: $record, reason: ' ', actor: 'anna');
			$this->fail('A withdrawal without a reason');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(400, $e->getCode());
		}

		$record = $pipeline->withdraw(record: $record, reason: 'Wrong version published', actor: 'anna');

		$this->assertSame('depublished', $record['status']);
		$this->assertSame('Wrong version published', $record['depublicationReason']);
		$platform = $this->rows['publication'][$record['endpointPublicationRef']];
		$this->assertSame('2026-09-29T12:00:00+00:00', $platform['depublicationDate']);
		$this->assertSame('Besluit 2025-017', $platform['title']);
		$this->assertSame(['depublication_requested', 'depublished'], array_slice(array_column($this->rows['publicationLogEntry'], 'action'), -2));

	}//end testWithdrawalSetsTheDepublicationDate()

	/**
	 * A destruction date reaches the platform with the note OpenCatalogi requires.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-opencatalogi-propagation-keeps-the-ret-003-retentionnote
	 *
	 * @spec openspec/specs/woo-publicatie-pipeline/spec.md#scenario-destruction-date-reaches-the-endpoint
	 */
	public function testADestructionDateReachesThePlatform(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$record = $pipeline->setDestructionDate(record: $record, date: '2034-11-03', source: 'selectielijst 2020, procestype 6', actor: 'anna');

		$platform = $this->rows['publication'][$record['endpointPublicationRef']];
		$this->assertSame('2034-11-03T00:00:00+00:00', $platform['retentionExpiresAt']);
		$this->assertStringContainsString('selectielijst 2020', $platform['retentionNote']);
		$this->assertSame('destruction_date_propagated', end($this->rows['publicationLogEntry'])['action']);

	}//end testADestructionDateReachesThePlatform()

	/**
	 * Every object the pipeline wrote validates against the schema it went
	 * into, and every status change is a declared lifecycle edge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/woo-publicatie-pipeline/spec.md#scenario-register-import-creates-the-pipeline-schemas
	 *
	 * @spec openspec/specs/woo-publicatie-pipeline/spec.md#scenario-direct-status-write-cannot-skip-the-gate
	 */
	public function testEveryPayloadValidatesAndEveryMoveIsDeclared(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');
		$record = $pipeline->setDestructionDate(record: $record, date: '2034-11-03', source: 'selectielijst', actor: 'anna');
		$pipeline->withdraw(record: $record, reason: 'Wrong version', actor: 'anna');

		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../../lib/Settings/filinq_register.json'), true);
		$platform = json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/opencatalogi-publication-schema.json'), true);
		$schemas = [
			'publicationRecord' => $register['components']['schemas']['publicationRecord'],
			'publicationLogEntry' => $register['components']['schemas']['publicationLogEntry'],
			'publication' => $platform,
		];
		$edges = [];
		foreach ($register['components']['schemas']['publicationRecord']['x-openregister-lifecycle']['transitions'] as $t) {
			$edges[] = $t['from'] . '>' . $t['to'];
		}

		$this->assertNotContains('draft>handed_off', $edges, 'A draft must not jump to the platform');
		$this->assertNotContains('draft>published', $edges);

		$status = [];
		foreach ($this->saves as [$schema, $object]) {
			$this->assertValid(schema: $schemas[$schema], payload: $object, label: $schema);
			if ($schema === 'publicationRecord') {
				$status[] = $object['status'];
			}
		}

		$previous = 'draft';
		foreach ($status as $next) {
			if ($next !== $previous) {
				$this->assertContains($previous . '>' . $next, $edges);
			}

			$previous = $next;
		}

		$this->assertSame('depublished', $previous);

	}//end testEveryPayloadValidatesAndEveryMoveIsDeclared()

	/**
	 * OpenCatalogi still has every field Filinq writes, with the type Filinq writes.
	 *
	 * @return void
	 */
	public function testTheFieldMapMatchesOpenCatalogi(): void {
		$platform = json_decode((string) file_get_contents(__DIR__ . '/../../../fixtures/opencatalogi-publication-schema.json'), true);
		foreach (OpenCatalogiPublicationMap::FIELDS as $field) {
			$this->assertArrayHasKey($field, $platform['properties'], 'OpenCatalogi no longer has ' . $field);
			$this->assertSame('string', $platform['properties'][$field]['type'], $field);
		}

		$this->assertSame(['title'], $platform['required']);
		$this->assertSame('date-time', $platform['properties']['publicationDate']['format']);
		$this->assertSame('date-time', $platform['properties']['depublicationDate']['format']);

	}//end testTheFieldMapMatchesOpenCatalogi()

	/**
	 * Validate one payload against a register schema.
	 *
	 * @param array<string, mixed> $schema  The schema as the register declares it
	 * @param array<string, mixed> $payload The payload
	 * @param string               $label   For the message
	 *
	 * @return void
	 */
	private function assertValid(array $schema, array $payload, string $label): void {
		$properties = [];
		foreach ($schema['properties'] as $name => $property) {
			unset($property['required'], $property['visible'], $property['order'], $property['facetable'], $property['x-enum-labels']);
			$properties[$name] = $property;
		}

		$json = (string) json_encode(['type' => 'object', 'required' => ($schema['required'] ?? []), 'properties' => (object) $properties, 'additionalProperties' => false]);
		$result = (new Validator())->validate(json_decode((string) json_encode($payload)), $json);
		$message = '';
		if ($result->isValid() === false) {
			$message = $label . ': ' . (string) json_encode((new ErrorFormatter())->format($result->error()));
		}

		$this->assertTrue($result->isValid(), $message);

	}//end assertValid()

	/**
	 * A destroyed source takes its handed-off publication offline, with the
	 * destruction as the logged reason; a publication that never left stays.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/woo-publicatie-pipeline/spec.md#requirement-a-publication-goes-offline-when-its-source-document-is-destroyed-req-scr-009
	 */
	public function testADestroyedSourceWithdrawsItsPublication(): void {
		$pipeline = $this->pipeline();
		$published = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');
		$draft = $pipeline->create(documentFileRef: '77', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->assertSame([], $pipeline->withdrawDestroyedSource(sourceRefs: ['77'], detail: '(object d-77)'));
		$this->assertSame([], $pipeline->withdrawDestroyedSource(sourceRefs: ['', 'unknown'], detail: ''));

		$withdrawn = $pipeline->withdrawDestroyedSource(sourceRefs: ['obj-1', '42'], detail: '(object obj-1)');

		$this->assertCount(1, $withdrawn);
		$this->assertSame($published['uuid'], $withdrawn[0]['uuid']);
		$this->assertSame('depublished', $withdrawn[0]['status']);
		$this->assertSame('Source document destroyed (object obj-1)', $withdrawn[0]['depublicationReason']);
		$this->assertSame('2026-09-29T12:00:00+00:00', $this->rows['publication'][$published['endpointPublicationRef']]['depublicationDate']);
		$log = array_values(array_filter($this->rows['publicationLogEntry'], static fn (array $e): bool => $e['action'] === 'depublication_requested'));
		$this->assertSame('Source document destroyed (object obj-1)', $log[0]['details']);
		$this->assertSame('system', $log[0]['actor']);
		$this->assertSame('draft', $this->rows['publicationRecord'][$draft['uuid']]['status']);

	}//end testADestroyedSourceWithdrawsItsPublication()
	/**
	 * A hand-off carries the destruction date the retention surface finds to the platform, and logs it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-destruction-dates-propagate-to-the-publication-pipeline-with-source-precedence-req-ddare-007
	 */
	public function testAHandoffCarriesTheDestructionDateTheRetentionSurfaceFinds(): void {
		$this->destruction = ['date' => '2033-10-01', 'source' => 'Archiefwet 1995, selectielijst categorie 11.1.2'];
		$pipeline = $this->pipeline();

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$this->assertSame(expected: '2033-10-01', actual: $record['destructionDate']);
		$this->assertSame(expected: 'Archiefwet 1995, selectielijst categorie 11.1.2', actual: $record['destructionDateSource']);
		$platform = $this->rows['publication'][$record['endpointPublicationRef']];
		$this->assertSame(expected: '2033-10-01T00:00:00+00:00', actual: $platform['retentionExpiresAt']);
		$this->assertSame(
			expected: [
				'created',
				'readiness_evaluated',
				'metadata_assembled',
				'readiness_evaluated',
				'handed_off',
				'destruction_date_propagated',
				'published',
			],
			actual: array_column($this->rows['publicationLogEntry'], 'action')
		);

	}//end testAHandoffCarriesTheDestructionDateTheRetentionSurfaceFinds()

	/**
	 * Without a date the hand-off goes on and nothing about destruction is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-destruction-dates-propagate-to-the-publication-pipeline-with-source-precedence-req-ddare-007
	 */
	public function testAHandoffWithoutADestructionDateIsNotBlocked(): void {
		$this->destruction = null;
		$pipeline = $this->pipeline();

		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');

		$this->assertSame(expected: 'published', actual: $record['status']);
		$this->assertSame(expected: '', actual: (string) ($record['destructionDate'] ?? ''));
		$this->assertNotContains(needle: 'destruction_date_propagated', haystack: array_column($this->rows['publicationLogEntry'], 'action'));

	}//end testAHandoffWithoutADestructionDateIsNotBlocked()

	/**
	 * The same date from the same source is not written or logged a second time.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-destruction-dates-propagate-to-the-publication-pipeline-with-source-precedence-req-ddare-007
	 */
	public function testAnUnchangedDestructionDateIsNotPropagatedAgain(): void {
		$this->destruction = ['date' => '2033-10-01', 'source' => 'Zaaksysteem'];
		$pipeline = $this->pipeline();
		$record = $this->readyRecord(pipeline: $pipeline);
		$record['destructionDate'] = '2033-10-01';
		$record['destructionDateSource'] = 'Zaaksysteem';

		$pipeline->handoff(record: $record, actor: 'anna');

		$this->assertNotContains(needle: 'destruction_date_propagated', haystack: array_column($this->rows['publicationLogEntry'], 'action'));

	}//end testAnUnchangedDestructionDateIsNotPropagatedAgain()
	/**
	 * A publication without a document is refused; a dossier subject is kept.
	 *
	 * @return void
	 */
	public function testCreateNeedsADocumentAndKeepsADossierSubject(): void {
		$pipeline = $this->pipeline();

		try {
			$pipeline->create(documentFileRef: '', subjectType: 'document', dossierRef: '', actor: 'anna');
			$this->fail('A publication without a document');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertSame('A publication needs a document', $e->getMessage());
		}

		$record = $pipeline->create(documentFileRef: '42', subjectType: 'dossier', dossierRef: 'woo-1', actor: '');

		$this->assertSame('dossier', $this->rows['publicationRecord'][$record['uuid']]['subjectType']);
		$this->assertSame('system', $this->rows['publicationLogEntry'][array_key_first($this->rows['publicationLogEntry'])]['actor']);

	}//end testCreateNeedsADocumentAndKeepsADossierSubject()

	/**
	 * Without the optional sources a new record has no default publisher.
	 *
	 * @return void
	 */
	public function testWithoutSourcesThereIsNoDefaultPublisher(): void {
		$this->defaultPublisher = 'https://example.org/publisher';

		$record = $this->pipeline(withSources: false)->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->assertArrayNotHasKey('publisher', $this->rows['publicationRecord'][$record['uuid']]);

	}//end testWithoutSourcesThereIsNoDefaultPublisher()

	/**
	 * A handed-off record whose category is cleared does not move its publication.
	 *
	 * @return void
	 */
	public function testAClearedCategoryDoesNotMoveThePublication(): void {
		$pipeline = $this->pipeline();
		$record = $pipeline->handoff(record: $this->readyRecord(pipeline: $pipeline), actor: 'anna');
		$ref = $record['endpointPublicationRef'];

		$pipeline->updateMetadata(record: $record, metadata: ['wooCategory' => ''], actor: 'anna');

		$this->assertSame('infocat009', $this->rows['publication'][$ref]['wooCategory']);

	}//end testAClearedCategoryDoesNotMoveThePublication()

	/**
	 * Only a handed-off publication can be withdrawn; a draft is refused with 409.
	 *
	 * @return void
	 */
	public function testADraftCannotBeWithdrawn(): void {
		$pipeline = $this->pipeline();
		$draft = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionCode(409);
		$pipeline->withdraw(record: $draft, reason: 'Wrong', actor: 'anna');

	}//end testADraftCannotBeWithdrawn()

	/**
	 * No usable source refs withdraws nothing and reads no record.
	 *
	 * @return void
	 */
	public function testNoSourceRefsWithdrawNothing(): void {
		$this->assertSame([], $this->pipeline()->withdrawDestroyedSource(sourceRefs: ['', ''], detail: 'x'));
		$this->assertSame([], $this->saves);

	}//end testNoSourceRefsWithdrawNothing()

	/**
	 * A destruction date that is not YYYY-MM-DD, or has no source, is refused.
	 *
	 * @return void
	 */
	public function testAMalformedDestructionDateIsRefused(): void {
		$pipeline = $this->pipeline();
		$draft = $pipeline->create(documentFileRef: '42', subjectType: 'document', dossierRef: '', actor: 'anna');

		foreach ([['2034-1-3', 'selectielijst'], ['2034-11-03', ' ']] as [$date, $source]) {
			try {
				$pipeline->setDestructionDate(record: $draft, date: $date, source: $source, actor: 'anna');
				$this->fail('A malformed destruction date');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(400, $e->getCode());
			}
		}

	}//end testAMalformedDestructionDateIsRefused()

	/**
	 * Syncing a draft leaves it as it is and stores nothing.
	 *
	 * @return void
	 */
	public function testSyncingADraftChangesNothing(): void {
		$record = ['uuid' => 'r-1', 'status' => 'draft'];
		$before = count($this->saves);

		$this->assertSame($record, $this->pipeline()->sync(record: $record));
		$this->assertCount($before, $this->saves);

	}//end testSyncingADraftChangesNothing()
}//end class
