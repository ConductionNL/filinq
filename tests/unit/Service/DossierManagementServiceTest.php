<?php

/**
 * Unit tests for DossierManagementService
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
 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\LegalHold\LegalHoldFanOut;
use OCA\Filinq\Service\DossierContextService;
use OCA\Filinq\Service\DossierFileService;
use OCA\Filinq\Service\DossierManagementService;
use OCA\Filinq\Service\DossierObjectReader;
use OCA\Filinq\Service\DossierObjectRepository;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Unit tests for DossierManagementService.
 *
 * The behaviours pinned here are the ones that fail SILENTLY when they regress:
 * a full-payload save that stops carrying a field, a lifecycle guard that stops
 * refusing, a membership union that quietly drops a reference it cannot
 * resolve, and a removal that trashes a file it should only have unlinked.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */
final class DossierManagementServiceTest extends TestCase {

	/**
	 * The repository the service reads OpenRegister through.
	 *
	 * @var DossierObjectRepository&MockObject
	 */
	private DossierObjectRepository&MockObject $repository;

	/**
	 * Nextcloud filesystem root.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $rootFolder;

	/**
	 * The current session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The service under test.
	 *
	 * @var DossierManagementService
	 */
	private DossierManagementService $service;

	/**
	 * Whether a dossier is under a legal hold.
	 *
	 * @var LegalHoldFanOut&MockObject
	 */
	private LegalHoldFanOut&MockObject $holds;

	/**
	 * Objects the fake ObjectService will return from findAll()/find().
	 *
	 * @var array<int, object>
	 */
	private array $objects = [];

	/**
	 * Payloads captured from saveObject(), in call order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * A refusal the fake ObjectService raises instead of saving.
	 *
	 * OpenRegister's lifecycle guard is what actually says this, and it says
	 * it in a sentence naming the states. The service has to carry that
	 * sentence out as a 409 rather than flattening it to a 500.
	 *
	 * @var string
	 */
	public string $saveRefusal = '';

	/**
	 * An object the fake find() answers for any id, when set.
	 *
	 * @var object|null
	 */
	public ?object $findAlways = null;

	/**
	 * Whether the fake findAll() fails.
	 *
	 * @var bool
	 */
	public bool $findAllThrows = false;

	/**
	 * Build the service over fakes.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->repository = $this->createMock(DossierObjectRepository::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->holds = $this->createMock(LegalHoldFanOut::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		$this->repository->method('objectService')->willReturn($this->objectService());

		$files = new DossierFileService(
			$this->repository,
			$this->rootFolder,
			$this->userSession,
			$this->createMock(LoggerInterface::class),
		);
		$reader = new DossierObjectReader();

		// The collaborators are REAL here, not doubles. They were private
		// methods on this class until the decomposition, so every case below
		// was written against their behaviour; stubbing them now would keep
		// the tests green while proving nothing about the split.
		$this->service = new DossierManagementService(
			$this->repository,
			$files,
			new DossierContextService(
				$this->repository,
				$files,
				$reader,
				$this->createMock(LoggerInterface::class),
			),
			$reader,
			$this->createMock(LoggerInterface::class),
			$this->holds,
		);

	}//end setUp()

	/**
	 * A stand-in ObjectService with just the three methods the service calls.
	 *
	 * An anonymous class rather than a mock: `find`/`findAll`/`saveObject` are
	 * called with named arguments the real class declares, and a generic mock
	 * cannot express that shape without the real class being autoloadable.
	 *
	 * @return object The fake.
	 */
	private function objectService(): object {
		$test = $this;

		return new class($test) {

			/**
			 * Constructor.
			 *
			 * @param DossierManagementServiceTest $test The owning test.
			 */
			public function __construct(private readonly DossierManagementServiceTest $test) {
			}

			/**
			 * Find one object by uuid.
			 *
			 * @param string $id The uuid.
			 * @param string $register The register slug.
			 * @param string $schema The schema slug.
			 *
			 * @return object|null The object.
			 */
			public function find(string $id, ?ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?object {
				$register = $options?->register ?? '';
				$schema = $options?->schema ?? '';
				if ($this->test->findAlways !== null) {
					return $this->test->findAlways;
				}

				foreach ($this->test->objectsForTest() as $object) {
					if (($object->jsonSerialize()['@self']['id'] ?? '') === $id) {
						return $object;
					}
				}

				return null;
			}

			/**
			 * Every object matching a config.
			 *
			 * Mirrors the REAL `ObjectService::findAll()` signature: a config
			 * array, NOT `register:` / `schema:` named arguments. Those exist on
			 * `find()` and `saveObject()` but not here, and getting it wrong
			 * throws "Unknown named parameter $register" at runtime — which
			 * every guarded caller then swallows. A fake with the convenient
			 * signature would have hidden exactly that.
			 *
			 * @param array<string, mixed> $config The find config.
			 *
			 * @return array<int, object> The objects.
			 */
			public function findAll(array $config = []): array {
				if ($this->test->findAllThrows === true) {
					throw new RuntimeException('index unavailable');
				}

				if (($config['filters']['schema'] ?? '') !== 'dossier') {
					return [];
				}

				return $this->test->objectsForTest();
			}

			/**
			 * Record a save.
			 *
			 * @param array<string, mixed> $object The payload.
			 * @param string $register The register slug.
			 * @param string $schema The schema slug.
			 *
			 * @return object The saved object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options = new ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): object {
				$register = $options->target->register ?? '';
				$schema = $options->target->schema ?? '';
				if ($this->test->saveRefusal !== '') {
					throw new RuntimeException($this->test->saveRefusal);
				}

				$this->test->recordSave($object);

				return $this->test->makeObject($object);
			}
		};

	}//end objectService()

	/**
	 * The objects the fake should serve.
	 *
	 * @return array<int, object> The objects.
	 */
	public function objectsForTest(): array {
		return $this->objects;

	}//end objectsForTest()

	/**
	 * Record a captured save payload.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return void
	 */
	public function recordSave(array $payload): void {
		$this->saved[] = $payload;

	}//end recordSave()

	/**
	 * Wrap a payload as an OpenRegister-shaped object.
	 *
	 * @param array<string, mixed> $payload The payload.
	 *
	 * @return object The object.
	 */
	public function makeObject(array $payload): object {
		return new class($payload) {

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $payload The payload.
			 */
			public function __construct(private readonly array $payload) {
			}

			/**
			 * The payload.
			 *
			 * @return array<string, mixed> The payload.
			 */
			public function jsonSerialize(): array {
				return $this->payload;
			}
		};

	}//end makeObject()

	/**
	 * Seed one dossier.
	 *
	 * @param array<string, mixed> $payload Its fields.
	 *
	 * @return void
	 */
	private function seedDossier(array $payload): void {
		$this->objects[] = $this->makeObject($payload);

	}//end seedDossier()

	/**
	 * A dossier without a stored status reads as `open`, not as missing data.
	 *
	 * `status` was added optional and existing objects were deliberately not
	 * migrated, so every consumer has to agree on what absence means.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-register/spec.md#the-lifecycle-is-declared-on-the-schema
	 */
	public function testAbsentStatusReadsAsOpen(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
		]);

		$detail = $this->service->detail('d1');

		self::assertSame('open', $detail['status']);
		self::assertSame(['in-review'], $detail['availableTransitions']);

	}//end testAbsentStatusReadsAsOpen()

	/**
	 * Only the declared transitions are offered from a given status.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-register/spec.md#the-lifecycle-is-declared-on-the-schema
	 */
	public function testOnlyDeclaredTransitionsAreOffered(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'status' => 'in-review',
		]);

		self::assertSame(
			['processed', 'open'],
			$this->service->detail('d1')['availableTransitions'],
			'in-review must offer completing the review and reopening, and nothing else.'
		);

	}//end testOnlyDeclaredTransitionsAreOffered()

	/**
	 * An out-of-order transition is refused before it reaches OpenRegister.
	 *
	 * OpenRegister's lifecycle guard is the authority and would refuse this
	 * too; refusing here as well is what makes the rejection readable instead
	 * of a bare guard error.
	 *
	 * @return void
	 */
	public function testOutOfOrderTransitionIsRefused(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'status' => 'open',
		]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(409);

		$this->service->transition('d1', 'published');

	}//end testOutOfOrderTransitionIsRefused()

	/**
	 * A legal transition writes the status and carries every other field forward.
	 *
	 * OpenRegister saves are PUT-semantic. A transition that posted only
	 * `status` would null the bases, the review date and the membership list —
	 * the exact failure the full-payload rule exists to prevent.
	 *
	 * @return void
	 */
	public function testTransitionCarriesEveryOtherFieldForward(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'description' => 'Subsidies',
			'bases' => ['persoonsgegevens'],
			'checkedOn' => '2026-03-14T10:22:00+00:00',
			'documents' => ['42'],
			'status' => 'open',
		]);

		$this->service->transition('d1', 'in-review');

		self::assertCount(1, $this->saved);
		$payload = $this->saved[0];

		self::assertSame('in-review', $payload['status']);
		self::assertSame('Woo 2026-001', $payload['name']);
		self::assertSame('Subsidies', $payload['description']);
		self::assertSame(['persoonsgegevens'], $payload['bases']);
		self::assertSame('2026-03-14T10:22:00+00:00', $payload['checkedOn']);
		self::assertSame(['42'], $payload['documents']);

	}//end testTransitionCarriesEveryOtherFieldForward()

	/**
	 * A rename carries every other field forward too.
	 *
	 * @return void
	 */
	public function testRenameCarriesEveryOtherFieldForward(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Handhaving 2024',
			'bases' => ['persoonsgegevens'],
			'checkedOn' => '2026-01-20T11:00:00+00:00',
			'status' => 'in-review',
		]);

		$this->service->rename('d1', 'Handhaving 2025');

		$payload = $this->saved[0];
		self::assertSame('Handhaving 2025', $payload['name']);
		self::assertSame(['persoonsgegevens'], $payload['bases']);
		self::assertSame('2026-01-20T11:00:00+00:00', $payload['checkedOn']);
		self::assertSame('in-review', $payload['status']);

	}//end testRenameCarriesEveryOtherFieldForward()

	/**
	 * An empty rename is refused rather than written.
	 *
	 * @return void
	 */
	public function testEmptyRenameIsRefused(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Handhaving 2024',
		]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);

		$this->service->rename('d1', '   ');

	}//end testEmptyRenameIsRefused()

	/**
	 * An unreadable dossier is refused, not returned empty.
	 *
	 * @return void
	 */
	public function testUnknownDossierIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);

		$this->service->detail('nope');

	}//end testUnknownDossierIsRefused()

	/**
	 * A membership reference that cannot be resolved is SHOWN, not dropped.
	 *
	 * A dossier that quietly lists four of its five documents is worse than one
	 * that says the fifth is missing — the operator has no way to notice the
	 * former, and this is Woo evidence.
	 *
	 * @return void
	 */
	public function testUnresolvableMembershipReferenceIsSurfaced(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'documents' => ['999'],
		]);

		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no view'));

		$detail = $this->service->detail('d1');

		self::assertCount(1, $detail['documents']);
		self::assertTrue($detail['documents'][0]['missing']);
		self::assertSame(999, $detail['documents'][0]['id']);

	}//end testUnresolvableMembershipReferenceIsSurfaced()

	/**
	 * A dossier the caller cannot read is refused before any file is looked at.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-the-detail-reads-only-what-the-caller-may-read
	 */
	public function testAnUnreadableDossierIsRefusedBeforeAnyFileIsRead(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		try {
			$this->service->detail('nope');
			self::fail('expected a refusal');
		} catch (RuntimeException $e) {
			self::assertSame(404, $e->getCode());
		}

	}//end testAnUnreadableDossierIsRefusedBeforeAnyFileIsRead()

	/**
	 * Documents resolve through the caller's own user folder; a file the caller cannot see keeps no name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-the-detail-reads-only-what-the-caller-may-read
	 */
	public function testADocumentTheCallerCannotSeeIsListedWithoutItsName(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'documents' => ['42'],
		]);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->expects($this->once())->method('getById')->with(42)->willReturn([]);
		$this->rootFolder->expects($this->once())->method('getUserFolder')->with('alice')->willReturn($userFolder);

		$documents = $this->service->detail('d1')['documents'];

		self::assertSame([['id' => 42, 'name' => '', 'missing' => true, 'referenced' => true]], $documents);

	}//end testADocumentTheCallerCannotSeeIsListedWithoutItsName()

	/**
	 * The index reports the missing count separately from the total.
	 *
	 * Folding it into the total would make a dossier that has lost a document
	 * look intact.
	 *
	 * @return void
	 */
	public function testIndexReportsMissingSeparately(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'documents' => ['999', '998'],
		]);

		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no view'));

		$rows = $this->service->index();

		self::assertCount(1, $rows);
		self::assertSame(2, $rows[0]['documentCount']);
		self::assertSame(2, $rows[0]['missingCount']);
		self::assertSame('', $rows[0]['basesText']);

	}//end testIndexReportsMissingSeparately()

	/**
	 * The index row carries the labels of its legal bases as one text, in the
	 * order the dossier stores them, so a list column can show them.
	 *
	 * @return void
	 */
	public function testIndexJoinsTheBaseLabelsAsText(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-002',
			'bases' => ['persoonsgegevens', 'bedrijfsgegevens'],
		]);

		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no view'));

		$rows = $this->service->index();

		self::assertCount(1, $rows);
		self::assertSame(['persoonsgegevens', 'bedrijfsgegevens'], array_column($rows[0]['bases'], 'label'));
		self::assertSame('persoonsgegevens, bedrijfsgegevens', $rows[0]['basesText']);

	}//end testIndexJoinsTheBaseLabelsAsText()

	/**
	 * The index row and the detail both carry the dossier's own name, description and check date.
	 *
	 * @return void
	 */
	public function testTheIndexAndTheDetailCarryTheDossiersOwnFields(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-007',
			'description' => 'Verzoek van de krant',
			'checkedOn' => '2026-11-30',
		]);

		$row    = $this->service->index()[0];
		$detail = $this->service->detail('d1');

		foreach ([$row, $detail] as $shape) {
			self::assertSame('Woo 2026-007', $shape['name']);
			self::assertSame('Verzoek van de krant', $shape['description']);
			self::assertSame('2026-11-30', $shape['checkedOn']);
		}

		self::assertFalse($detail['capabilities']['reviewWorkbench']);

	}//end testTheIndexAndTheDetailCarryTheDossiersOwnFields()

	/**
	 * A new dossier is saved with its description and its bases as a plain list.
	 *
	 * @return void
	 */
	public function testCreateStoresTheDescriptionAndTheBasesAsAList(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn(4243);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Woo 2026-003', 'Een omschrijving', ['x' => 'Wet open overheid', 'y' => 'AVG']);
		} catch (RuntimeException $e) {
			// The re-read in detail() does not serve the new object; the save is what counts.
		}

		self::assertSame('Een omschrijving', $this->saved[0]['description']);
		self::assertSame(['Wet open overheid', 'AVG'], $this->saved[0]['bases']);

	}//end testCreateStoresTheDescriptionAndTheBasesAsAList()

	/**
	 * Linking a document appends a reference and moves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-the-membership-api-adds-by-upload-or-by-reference
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-files-land-in-the-home-folder-existing-files-are-linked
	 */
	public function testLinkingAppendsAReferenceWithoutMoving(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'documents' => ['42'],
		]);

		$node = $this->createMock(\OCP\Files\File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getName')->willReturn('bijlage.pdf');
		$node->method('getPath')->willReturn('/alice/files/Elders/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->service->linkDocument('d1', 77);

		self::assertCount(1, $this->saved);
		self::assertSame(['42', '77'], $this->saved[0]['documents']);

	}//end testLinkingAppendsAReferenceWithoutMoving()

	/**
	 * Linking the same document twice does not duplicate the reference.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-files-land-in-the-home-folder-existing-files-are-linked
	 */
	public function testLinkingIsIdempotent(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
			'documents' => ['77'],
		]);

		$node = $this->createMock(\OCP\Files\File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getName')->willReturn('bijlage.pdf');
		$node->method('getPath')->willReturn('/alice/files/Elders/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		$this->service->linkDocument('d1', 77);

		self::assertSame([], $this->saved, 'An already-linked document must not be written again.');

	}//end testLinkingIsIdempotent()

	/**
	 * A document another dossier also references is UNLINKED, never trashed.
	 *
	 * Trashing a file and dropping a link are different operations behind one
	 * verb. Getting this wrong deletes a file the other dossier still needs.
	 *
	 * @return void
	 */
	public function testRemovalUnlinksWhenAnotherDossierReferencesTheFile(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Dossier A',
			'documents' => ['77'],
		]);
		$this->seedDossier([
			'@self' => ['id' => 'd2', 'folder' => null],
			'name' => 'Dossier B',
			'documents' => ['77'],
		]);

		$node = $this->createMock(\OCP\Files\File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getPath')->willReturn('/alice/files/Elders/bijlage.pdf');
		// The file must NOT be deleted.
		$node->expects(self::never())->method('delete');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		self::assertSame('unlink', $this->service->removalMode('d1', 77));

	}//end testRemovalUnlinksWhenAnotherDossierReferencesTheFile()

	/**
	 * A file the caller cannot resolve is unlinked rather than trashed.
	 *
	 * Fail safe: unable to prove the file is exclusively this dossier's, the
	 * service must not delete it.
	 *
	 * @return void
	 */
	public function testRemovalOfAnUnresolvableFileUnlinks(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Dossier A',
			'documents' => ['999'],
		]);

		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no view'));

		self::assertSame('unlink', $this->service->removalMode('d1', 999));

	}//end testRemovalOfAnUnresolvableFileUnlinks()

	/**
	 * Removing drops only this dossier's reference.
	 *
	 * @return void
	 */
	public function testRemovalDropsOnlyThisDossiersReference(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Dossier A',
			'documents' => ['42', '77'],
		]);

		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no view'));

		$this->service->removeDocument('d1', 77);

		self::assertCount(1, $this->saved);
		self::assertSame(['42'], $this->saved[0]['documents']);

	}//end testRemovalDropsOnlyThisDossiersReference()

	/**
	 * A dossier under a legal hold keeps its documents, whatever the page shows.
	 *
	 * @return void
	 */
	public function testRemovalIsRefusedWhileTheDossierIsHeld(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Dossier A',
			'documents' => ['42', '77'],
		]);
		$this->holds->method('heldAsSeenBy')->willReturn(true);

		try {
			$this->service->removeDocument(dossierId: 'd1', fileId: 77);
			self::fail(message: 'A held dossier lost a document.');
		} catch (\RuntimeException $e) {
			self::assertSame(expected: 423, actual: $e->getCode());
		}

		self::assertSame(expected: [], actual: $this->saved);

	}//end testRemovalIsRefusedWhileTheDossierIsHeld()

	/**
	 * Creating without a name is refused before any folder is made.
	 *
	 * @return void
	 */
	public function testCreateWithoutANameIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);

		$this->service->create('  ');

	}//end testCreateWithoutANameIsRefused()

	/**
	 * A new dossier is stored WITH its initial status, not left to the reader.
	 *
	 * OpenRegister's lifecycle guard compares the STORED value, and an absent
	 * status is `""` to it — from which no transition is declared. Without this,
	 * a brand-new dossier could never take its first transition: the UI offered
	 * "Start review" and the save came back 409 "No transition allows moving
	 * from ''". Measured against a live instance on 2026-09-07.
	 *
	 * @return void
	 */
	public function testCreateStoresTheInitialStatus(): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn(4242);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($folder);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Woo 2026-002');
		} catch (RuntimeException $e) {
			// The re-read in detail() goes through the fake, which does not
			// serve the new object. The SAVE is what this test is about.
		}

		self::assertNotSame([], $this->saved, 'create() must write the object');
		self::assertSame(
			DossierManagementService::DEFAULT_STATUS,
			$this->saved[0]['status'],
			'A new dossier must carry its initial status explicitly.'
		);

	}//end testCreateStoresTheInitialStatus()

	/**
	 * A dossier stored before `status` existed is settled before it transitions.
	 *
	 * Reading absent as `open` is a CONSUMER convention; the lifecycle guard
	 * does not share it. Every legacy dossier would otherwise be frozen — its
	 * first transition refused forever — so the initial state is written once
	 * before the requested move.
	 *
	 * @return void
	 */
	public function testLegacyDossierIsSettledBeforeItsFirstTransition(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Legacy dossier',
			'bases' => ['persoonsgegevens'],
		]);

		$this->service->transition('d1', 'in-review');

		self::assertCount(2, $this->saved, 'settle then transition — two writes');
		self::assertSame('open', $this->saved[0]['status']);
		self::assertSame('in-review', $this->saved[1]['status']);
		// Neither write may drop the rest of the object.
		self::assertSame(['persoonsgegevens'], $this->saved[1]['bases']);

	}//end testLegacyDossierIsSettledBeforeItsFirstTransition()

	/**
	 * The detail names the dossier's home folder, so the AI companion can
	 * scope a question to it; a dossier without one names none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/companion-page-context/spec.md#scenario-a-dossier-with-and-without-a-folder
	 */
	public function testDetailNamesTheHomeFolder(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => 4242],
			'name' => 'Dossier A',
		]);
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn(4242);
		$folder->method('getDirectoryListing')->willReturn([]);
		$this->repository->method('resolveDossierFolder')->willReturn($folder);

		self::assertSame(4242, $this->service->detail('d1')['folderId']);

	}//end testDetailNamesTheHomeFolder()

	/**
	 * A dossier without a home folder names none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/companion-page-context/spec.md#scenario-a-dossier-with-and-without-a-folder
	 */
	public function testDetailWithoutAHomeFolderNamesNone(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
		]);

		self::assertNull($this->service->detail('d1')['folderId']);

	}//end testDetailWithoutAHomeFolderNamesNone()

	/**
	 * The publication section reports the pipeline as absent, and is gated on it.
	 *
	 * Presence-gated capabilities must be HIDDEN when absent, never
	 * offered-and-broken.
	 *
	 * @return void
	 */
	public function testPublicationIsPresenceGated(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => null],
			'name' => 'Woo 2026-001',
		]);

		$detail = $this->service->detail('d1');

		self::assertFalse($detail['capabilities']['publicationPipeline']);
		self::assertFalse($detail['publication']['installed']);

	}//end testPublicationIsPresenceGated()

	/**
	 * The Filinq directory is created when it is not there yet, and the dossier
	 * folder is made inside it.
	 *
	 * This used to read `newFolder()`'s answer directly. Ensure-then-read is
	 * one statement longer and pins the same result, so the case is worth a
	 * test of its own rather than being assumed from the create() test above,
	 * which only ever ran the branch where Filinq already exists.
	 *
	 * @return void
	 */
	public function testTheFilinqDirectoryIsCreatedWhenItIsAbsent(): void {
		$made = $this->createMock(Folder::class);
		$made->method('getId')->willReturn(4242);

		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(false);
		$parent->expects(self::once())->method('newFolder')->with('Woo 2026-003')->willReturn($made);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->with('Filinq')->willReturn(false);
		$userFolder->expects(self::once())->method('newFolder')->with('Filinq');
		$userFolder->method('get')->with('Filinq')->willReturn($parent);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Woo 2026-003');
		} catch (RuntimeException $e) {
			// The re-read in detail() goes through the fake, which does not
			// serve the new object. The FOLDER is what this test is about.
		}

		self::assertNotSame([], $this->saved, 'create() must write the object');
		self::assertSame(4242, $this->saved[0]['@self']['folder']);

	}//end testTheFilinqDirectoryIsCreatedWhenItIsAbsent()

	/**
	 * An existing dossier folder is reused rather than created a second time.
	 *
	 * @return void
	 */
	public function testAnExistingDossierFolderIsReused(): void {
		$existing = $this->createMock(Folder::class);
		$existing->method('getId')->willReturn(77);

		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(true);
		$parent->method('get')->with('Woo 2026-004')->willReturn($existing);
		$parent->expects(self::never())->method('newFolder');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($parent);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Woo 2026-004');
		} catch (RuntimeException $e) {
			// As above: the save is what matters here.
		}

		self::assertNotSame([], $this->saved, 'create() must write the object');
		self::assertSame(77, $this->saved[0]['@self']['folder']);

	}//end testAnExistingDossierFolderIsReused()

	/**
	 * A FILE occupying the dossier name says so, rather than reporting a
	 * failure to create the folder.
	 *
	 * A user who saved "Mijn dossier" into Filinq/ occupies that name. `get()`
	 * answers a Node, so returning it against a `: Folder` signature is a
	 * TypeError, and the catch around it rewrites every TypeError into "Could
	 * not create the dossier folder" - which names the wrong cause and sends
	 * the reader looking at permissions.
	 *
	 * @return void
	 */
	public function testAFileOccupyingTheDossierNameIsNamedAsSuch(): void {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(true);
		$parent->method('get')->willReturn($this->createMock(File::class));

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($parent);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Mijn dossier');
			self::fail('a file in the way must be refused');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('is a file, not a folder', $e->getMessage());
		}

		self::assertSame([], $this->saved, 'nothing may be stored when the folder cannot be made');

	}//end testAFileOccupyingTheDossierNameIsNamedAsSuch()

	/**
	 * A FILE named Filinq is refused for the same reason, one level up.
	 *
	 * @return void
	 */
	public function testAFileNamedFilinqIsRefused(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($this->createMock(File::class));
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->create('Woo 2026-005');
			self::fail('a file named Filinq must be refused');
		} catch (RuntimeException $e) {
			self::assertStringContainsString('Filinq is not a folder', $e->getMessage());
		}

		self::assertSame([], $this->saved);

	}//end testAFileNamedFilinqIsRefused()

	/**
	 * 🔴 THE ONLY PATH THAT DELETES. A file that lives in this dossier's own
	 * folder and is referenced by no other dossier is trashed rather than
	 * unlinked, because unlinking it would leave a file nothing admits to
	 * holding.
	 *
	 * The existing removal tests all seed `folder: null`, so every one of them
	 * short-circuits before the exclusivity check and none of them reaches
	 * this branch. That is why it is here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-removal-trashes-an-owned-file-and-unlinks-a-referenced-one
	 */
	public function testAFileOnlyThisDossierHoldsIsTrashed(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => 4242],
			'name' => 'Dossier A',
			'documents' => ['77'],
		]);
		$this->seedDossier([
			'@self' => ['id' => 'd2', 'folder' => null],
			'name' => 'Dossier B',
			'documents' => ['999'],
		]);

		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files/Filinq/Dossier A');
		$this->repository->method('resolveDossierFolder')->willReturn($folder);

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getPath')->willReturn('/alice/files/Filinq/Dossier A/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		self::assertSame('trash', $this->service->removalMode('d1', 77));

	}//end testAFileOnlyThisDossierHoldsIsTrashed()

	/**
	 * The same file, once a SECOND dossier references it, is unlinked. The
	 * exclusivity check is what separates this from the case above, and both
	 * are needed: a test of only one of them passes on a check that always
	 * answers the same way.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-removal-trashes-an-owned-file-and-unlinks-a-referenced-one
	 */
	public function testAFileAnotherDossierAlsoHoldsIsUnlinkedEvenFromItsOwnFolder(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => 4242],
			'name' => 'Dossier A',
			'documents' => ['77'],
		]);
		$this->seedDossier([
			'@self' => ['id' => 'd2', 'folder' => null],
			'name' => 'Dossier B',
			'documents' => ['77'],
		]);

		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files/Filinq/Dossier A');
		$this->repository->method('resolveDossierFolder')->willReturn($folder);

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getPath')->willReturn('/alice/files/Filinq/Dossier A/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		self::assertSame('unlink', $this->service->removalMode('d1', 77));

	}//end testAFileAnotherDossierAlsoHoldsIsUnlinkedEvenFromItsOwnFolder()

	/**
	 * A file sitting OUTSIDE the dossier's folder is unlinked, however
	 * exclusively this dossier references it. The dossier does not own a file
	 * it never held.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-removal-trashes-an-owned-file-and-unlinks-a-referenced-one
	 */
	public function testAFileOutsideTheDossierFolderIsUnlinked(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1', 'folder' => 4242],
			'name' => 'Dossier A',
			'documents' => ['77'],
		]);

		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files/Filinq/Dossier A');
		$this->repository->method('resolveDossierFolder')->willReturn($folder);

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getPath')->willReturn('/alice/files/Elders/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		self::assertSame('unlink', $this->service->removalMode('d1', 77));

	}//end testAFileOutsideTheDossierFolderIsUnlinked()

	/**
	 * A dossier the caller cannot read answers `unlink`, which is the safe
	 * side of a question it could not resolve.
	 *
	 * @return void
	 */
	public function testRemovalModeForAnUnknownDossierIsUnlink(): void {
		self::assertSame('unlink', $this->service->removalMode('no-such-dossier', 77));

	}//end testRemovalModeForAnUnknownDossierIsUnlink()

	/**
	 * 🔴 A LIFECYCLE REFUSAL KEEPS ITS MESSAGE. OpenRegister's guard rejects
	 * an illegal transition with a sentence naming the states; a bare 500
	 * here would leave the operator with nothing to act on.
	 *
	 * @return void
	 */
	public function testALifecycleRefusalIsSurfacedAsA409WithItsReason(): void {
		$this->seedDossier([
			'@self' => ['id' => 'd1'],
			'name' => 'Dossier A',
			'status' => 'open',
		]);
		$this->saveRefusal = 'No transition allows moving from "open"';

		try {
			$this->service->rename('d1', 'Nieuwe naam');
			self::fail('a refused save must not read as success');
		} catch (RuntimeException $e) {
			self::assertSame(409, $e->getCode());
			self::assertStringContainsString('No transition allows moving from', $e->getMessage());
		}

	}//end testALifecycleRefusalIsSurfacedAsA409WithItsReason()

	/**
	 * The service over a repository of the caller's choosing.
	 *
	 * @param DossierObjectRepository $repository The repository.
	 *
	 * @return DossierManagementService The service.
	 */
	private function serviceOver(DossierObjectRepository $repository): DossierManagementService {
		$files = new DossierFileService($repository, $this->rootFolder, $this->userSession, $this->createMock(LoggerInterface::class));
		$reader = new DossierObjectReader();

		return new DossierManagementService(
			$repository,
			$files,
			new DossierContextService($repository, $files, $reader, $this->createMock(LoggerInterface::class)),
			$reader,
			$this->createMock(LoggerInterface::class),
			$this->holds,
		);

	}//end serviceOver()

	/**
	 * Wire a node and a home folder so that file 77 sits inside dossier d1's folder.
	 *
	 * @return File&MockObject The node.
	 */
	private function fileInsideTheDossierFolder(): File&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files/Filinq/Dossier A');
		$this->repository->method('resolveDossierFolder')->willReturn($folder);

		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(77);
		$node->method('getPath')->willReturn('/alice/files/Filinq/Dossier A/bijlage.pdf');

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$node]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		return $node;

	}//end fileInsideTheDossierFolder()

	/**
	 * The index skips an object without a uuid.
	 *
	 * @return void
	 */
	public function testTheIndexSkipsAnObjectWithoutAUuid(): void {
		$this->seedDossier(['name' => 'Nameless']);
		$this->seedDossier(['@self' => ['id' => 'd1', 'folder' => null], 'name' => 'Dossier A', 'documents' => []]);

		$rows = $this->service->index();

		self::assertSame(['d1'], array_column($rows, 'id'));

	}//end testTheIndexSkipsAnObjectWithoutAUuid()

	/**
	 * Linking a file the caller cannot resolve is refused with 404 and saves nothing.
	 *
	 * @return void
	 */
	public function testLinkingAnUnreadableFileIsRefused(): void {
		$this->seedDossier(['@self' => ['id' => 'd1', 'folder' => null], 'name' => 'Dossier A', 'documents' => []]);
		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);

		try {
			$this->service->linkDocument('d1', 5);
			self::fail('An unreadable file must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame(404, $e->getCode());
			self::assertSame('That file does not exist or you cannot read it.', $e->getMessage());
		}

		self::assertSame([], $this->saved);

	}//end testLinkingAnUnreadableFileIsRefused()

	/**
	 * Removing a file only this dossier holds from its own folder trashes it.
	 *
	 * @return void
	 */
	public function testRemovingAnExclusiveFileTrashesIt(): void {
		$this->seedDossier(['@self' => ['id' => 'd1', 'folder' => 4242], 'name' => 'Dossier A', 'documents' => ['77']]);
		$node = $this->fileInsideTheDossierFolder();
		$node->expects(self::once())->method('delete');

		$this->service->removeDocument('d1', 77);

		self::assertSame([], $this->saved[0]['documents']);

	}//end testRemovingAnExclusiveFileTrashesIt()

	/**
	 * Without OpenRegister every operation is refused with 503.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheIndexIsRefused(): void {
		$repository = $this->createMock(DossierObjectRepository::class);
		$repository->method('objectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(503);
		$this->serviceOver($repository)->index();

	}//end testWithoutOpenRegisterTheIndexIsRefused()

	/**
	 * A legacy dossier whose `@self` is not an array is saved with a fresh `@self`.
	 *
	 * @return void
	 */
	public function testANonArraySelfIsReplacedOnSave(): void {
		$this->findAlways = $this->makeObject(['@self' => 'legacy', 'id' => 'd1', 'name' => 'Old', 'documents' => []]);

		$this->service->rename('d1', 'New');

		self::assertSame(['register' => 'filinq', 'schema' => 'dossier'], $this->saved[0]['@self']);
		self::assertSame('New', $this->saved[0]['name']);

	}//end testANonArraySelfIsReplacedOnSave()

	/**
	 * When the dossier index cannot be read, the file is treated as referenced elsewhere and unlinked.
	 *
	 * @return void
	 */
	public function testAnUnreadableIndexUnlinks(): void {
		$this->seedDossier(['@self' => ['id' => 'd1', 'folder' => 4242], 'name' => 'Dossier A', 'documents' => ['77']]);
		$this->fileInsideTheDossierFolder();
		$this->findAllThrows = true;

		self::assertSame('unlink', $this->service->removalMode('d1', 77));

	}//end testAnUnreadableIndexUnlinks()

	/**
	 * When OpenRegister disappears between reading the dossier and the exclusivity check, the
	 * check answers "not referenced elsewhere" and the file is trashed. This pins current
	 * behaviour; it differs from the fail-safe unlink an unreadable index gets.
	 *
	 * @return void
	 */
	public function testAVanishedObjectServiceCountsAsNotReferencedElsewhere(): void {
		$this->seedDossier(['@self' => ['id' => 'd1', 'folder' => 4242], 'name' => 'Dossier A', 'documents' => ['77']]);
		$this->fileInsideTheDossierFolder();

		$service = $this->objectService();
		$repository = $this->createMock(DossierObjectRepository::class);
		$repository->method('objectService')->willReturnOnConsecutiveCalls($service, null);
		$folder = $this->createMock(Folder::class);
		$folder->method('getPath')->willReturn('/alice/files/Filinq/Dossier A');
		$repository->method('resolveDossierFolder')->willReturn($folder);

		self::assertSame('trash', $this->serviceOver($repository)->removalMode('d1', 77));

	}//end testAVanishedObjectServiceCountsAsNotReferencedElsewhere()
}//end class
