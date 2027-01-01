<?php

/**
 * Unit tests for LegalBasesSummaryService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

use OCA\Filinq\Service\DossierSummaryDataService;
use OCA\Filinq\Service\LegalBasesSummaryService;
use OCA\Filinq\Service\GrondslagenPdfWriter;
use OCP\App\IAppManager;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Cover the deterministic helpers of LegalBasesSummaryService.
 *
 * The public methods touch OpenRegister via the container and the
 * Nextcloud filesystem, which are out of scope for unit tests; Newman
 * integration tests in phase 9 cover the end-to-end happy paths. This
 * suite exercises the pure-data helpers (`resolveBaseLabels`,
 * `countDistinctBases`, `aggregateForDossier`) through reflection plus
 * the construction smoke test.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class LegalBasesSummaryServiceTest extends TestCase {

	/**
	 * Service under test.
	 *
	 * @var LegalBasesSummaryService
	 */
	private LegalBasesSummaryService $service;

	/**
	 * Mock logger.
	 *
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * Mock GrondslagenPdfWriter.
	 *
	 * @var GrondslagenPdfWriter|MockObject
	 */
	private GrondslagenPdfWriter|MockObject $mockPdfWriter;

	/**
	 * Mock root folder.
	 *
	 * @var IRootFolder|MockObject
	 */
	private IRootFolder|MockObject $mockRootFolder;

	/**
	 * Mock user session.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession|MockObject $mockUserSession;

	/**
	 * Mock app manager.
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Mock DI container.
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(type: LoggerInterface::class);
		$this->mockPdfWriter = $this->createMock(type: GrondslagenPdfWriter::class);
		$this->mockRootFolder = $this->createMock(type: IRootFolder::class);
		$this->mockUserSession = $this->createMock(type: IUserSession::class);
		$this->mockAppManager = $this->createMock(type: IAppManager::class);
		$this->mockContainer = $this->createMock(type: ContainerInterface::class);

		$this->service = new LegalBasesSummaryService(
			logger: $this->mockLogger,
			pdfWriter: $this->mockPdfWriter,
			userSession: $this->mockUserSession,
			data: $this->dataService()
		);

	}//end setUp()

	/**
	 * Service instantiates with all six DI dependencies.
	 *
	 * @return void
	 */
	public function testServiceCanBeInstantiated(): void {
		$this->assertInstanceOf(
			expected: LegalBasesSummaryService::class,
			actual: $this->service
		);

	}//end testServiceCanBeInstantiated()

	/**
	 * `resolveBaseLabels` produces a placeholder entry for every input ref.
	 *
	 * When OpenRegister's ObjectService is unavailable (the case here — the
	 * test stubs no installed apps), `resolveBaseLabels` is best-effort: it
	 * returns one `{name, description}` entry per ref with `name` set to the
	 * raw ref (so the operator sees the slug rather than a dangling label).
	 *
	 * @return void
	 */
	public function testResolveBaseLabelsFallsBackToRawRef(): void {
		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'resolveBaseLabels'
		);
		$method->setAccessible(accessible: true);

		$result = $method->invoke($this->service, ['persoonsgegevens', 'long-uuid-12345']);

		$this->assertCount(expectedCount: 2, haystack: $result);
		$this->assertArrayHasKey(key: 'persoonsgegevens', array: $result);
		$this->assertArrayHasKey(key: 'long-uuid-12345', array: $result);
		// ObjectService unavailable → each ref maps to {name: <raw ref>, description: ''}.
		$this->assertSame(expected: 'persoonsgegevens', actual: $result['persoonsgegevens']['name']);
		$this->assertSame(expected: '', actual: $result['persoonsgegevens']['description']);

	}//end testResolveBaseLabelsFallsBackToRawRef()

	/**
	 * `countDistinctBases` deduplicates the union of `bases` arrays across rows.
	 *
	 * @return void
	 */
	public function testCountDistinctBases(): void {
		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'countDistinctBases'
		);
		$method->setAccessible(accessible: true);

		$entities = [
			['bases' => ['persoonsgegevens', 'strafrechtelijk']],
			['bases' => ['persoonsgegevens']],
			['bases' => []],
			['bases' => null],
			['bases' => ['nationale-veiligheid']],
		];

		$count = $method->invoke($this->service, $entities);

		$this->assertSame(expected: 3, actual: $count);

	}//end testCountDistinctBases()

	/**
	 * `aggregateForDossier` DEDUPS to one row per distinct entity
	 * (entityType:entityId): the same entity across files yields a single row
	 * with the occurrence count summed, the files comma-joined, and the
	 * grondslagen unioned. Rows are ordered by TYPE then NUMERIC id ascending.
	 *
	 * @return void
	 */
	public function testAggregateForDossier(): void {
		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'aggregateForDossier'
		);
		$method->setAccessible(accessible: true);

		// PERSON:1 appears in BOTH files (must dedup to one row); DATE:2 and
		// LOCATION:10 are distinct. Numbers chosen so a lexical sort (10<2)
		// would mis-order — the numeric sort must put 2 before 10.
		$perFile = [
			[
				'fileId' => 10,
				'filename' => 'verslag-1.pdf',
				'entities' => [
					[
						'placeholder' => '[PERSOON: 1]',
						'entityType' => 'PERSON',
						'entityId' => 1,
						'count' => 1,
						'bases' => ['persoonsgegevens'],
						'baseLabels' => ['Persoonsgegevens'],
					],
					[
						'placeholder' => '[DATUM: 2]',
						'entityType' => 'DATE',
						'entityId' => 2,
						'count' => 1,
						'bases' => ['strafrechtelijk'],
						'baseLabels' => ['Strafrechtelijke gegevens'],
					],
				],
			],
			[
				'fileId' => 11,
				'filename' => 'verslag-2.pdf',
				'entities' => [
					[
						'placeholder' => '[PERSOON: 1]',
						'entityType' => 'PERSON',
						'entityId' => 1,
						'count' => 2,
						'bases' => ['persoonsgegevens'],
						'baseLabels' => ['Persoonsgegevens'],
					],
					[
						'placeholder' => '[LOCATIE: 10]',
						'entityType' => 'LOCATION',
						'entityId' => 10,
						'count' => 1,
						'bases' => ['nationale-veiligheid'],
						'baseLabels' => ['Nationale veiligheid'],
					],
				],
			],
		];

		$result = $method->invoke($this->service, $perFile, []);

		// Totals.
		$this->assertSame(expected: 2, actual: $result['totals']['documentCount']);
		// Total occurrences across files: 1 + 1 (file 10) + 2 + 1 (file 11) = 5.
		$this->assertSame(expected: 5, actual: $result['totals']['entityCount']);
		$this->assertSame(expected: 3, actual: $result['totals']['distinctEntityCount']);
		$this->assertSame(expected: 3, actual: $result['totals']['distinctBasesCount']);

		// Deduped: one row per distinct entity, numeric order DATE 2 → LOCATION 10 → PERSON 1.
		$rows = $result['rows'];
		$this->assertCount(expectedCount: 3, haystack: $rows);
		$this->assertSame(expected: '[DATUM: 2]', actual: $rows[0]['placeholder']);
		$this->assertSame(expected: '[LOCATIE: 10]', actual: $rows[1]['placeholder']);
		$this->assertSame(expected: '[PERSOON: 1]', actual: $rows[2]['placeholder']);

		// PERSON:1 merged across both files: count summed, files joined.
		$this->assertSame(expected: 3, actual: $rows[2]['count']);
		$this->assertSame(expected: 'verslag-1.pdf, verslag-2.pdf', actual: $rows[2]['filename']);

	}//end testAggregateForDossier()

	/**
	 * A basis proposed at detection time is listed like one assigned by hand, with no proposed marker.
	 *
	 * Both reach the summary as the same `bases` list on the entity relation, so the rows
	 * carry the same keys and the same label text, and no key or value says proposed or confirmed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/grondslag-proposal/spec.md#scenario-proposed-bases-appear-in-the-grondslagen-summary
	 */
	public function testAProposedBasisIsListedLikeAnAssignedOne(): void {
		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'aggregateForDossier'
		);
		$method->setAccessible(accessible: true);

		$entity = static fn (int $id, string $placeholder): array => [
			'placeholder' => $placeholder,
			'entityType' => 'PERSON',
			'entityId' => $id,
			'count' => 1,
			'bases' => ['persoonsgegevens'],
			'baseLabels' => ['Persoonsgegevens'],
		];
		$perFile = [
			[
				'fileId' => 10,
				'filename' => 'verslag.pdf',
				'entities' => [$entity(1, '[PERSOON: 1]'), $entity(2, '[PERSOON: 2]')],
			],
		];

		$rows = $method->invoke($this->service, $perFile, [])['rows'];

		$this->assertCount(expectedCount: 2, haystack: $rows);
		$this->assertSame(expected: array_keys($rows[0]), actual: array_keys($rows[1]));
		$this->assertSame(expected: $rows[0]['basesText'], actual: $rows[1]['basesText']);
		$this->assertSame(expected: 'Persoonsgegevens', actual: $rows[0]['basesText']);
		$this->assertSame(
			expected: [],
			actual: preg_grep(pattern: '/propos|confirm/i', array: array_merge(array_keys($rows[0]), array_map('strval', array_filter($rows[0], 'is_scalar'))))
		);

	}//end testAProposedBasisIsListedLikeAnAssignedOne()

	/**
	 * The summary localises the placeholder TYPE to the acting user's language
	 * (PERSON → PERSOON) so the legend matches OpenRegister's redacted output;
	 * an unknown type falls back to its raw label.
	 *
	 * @return void
	 */
	public function testLocalizeEntityTypeTranslatesKnownTypesAndFallsBack(): void {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static function (string $text): string {
				$map = ['PERSON' => 'PERSOON', 'ORGANIZATION' => 'ORGANISATIE'];
				return ($map[$text] ?? $text);
			}
		);

		$service = new LegalBasesSummaryService(
			logger: $this->mockLogger,
			pdfWriter: $this->mockPdfWriter,
			userSession: $this->mockUserSession,
			data: $this->dataService(),
			l10n: $l10n
		);

		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'localizeEntityType'
		);
		$method->setAccessible(accessible: true);

		$this->assertSame(expected: 'PERSOON', actual: $method->invoke($service, 'PERSON'));
		$this->assertSame(expected: 'ORGANISATIE', actual: $method->invoke($service, 'ORGANIZATION'));
		// Unknown / free-form type → raw label unchanged.
		$this->assertSame(expected: 'CUSTOM_THING', actual: $method->invoke($service, 'CUSTOM_THING'));

	}//end testLocalizeEntityTypeTranslatesKnownTypesAndFallsBack()

	/**
	 * With no IL10N injected the raw English label is emitted.
	 *
	 * @return void
	 */
	public function testLocalizeEntityTypeWithoutL10nReturnsRaw(): void {
		// $this->service was constructed without an IL10N (l10n defaults null).
		$method = new ReflectionMethod(
			objectOrMethod: LegalBasesSummaryService::class,
			method: 'localizeEntityType'
		);
		$method->setAccessible(accessible: true);

		$this->assertSame(expected: 'PERSON', actual: $method->invoke($this->service, 'PERSON'));

	}//end testLocalizeEntityTypeWithoutL10nReturnsRaw()
	/**
	 * The report data source over the mocked file tree, session and OpenRegister.
	 *
	 * @return DossierSummaryDataService The data source.
	 */
	private function dataService(): DossierSummaryDataService {
		return new DossierSummaryDataService(
			folders: new \OCA\Filinq\Service\DossierFolderResolver($this->mockRootFolder, $this->mockUserSession),
			appManager: $this->mockAppManager,
			container: $this->mockContainer,
			logger: $this->mockLogger
		);

	}//end dataService()
	/**
	 * The service over a mocked data service.
	 *
	 * @param DossierSummaryDataService&MockObject $data The data service.
	 *
	 * @return LegalBasesSummaryService
	 */
	private function serviceOver(DossierSummaryDataService&MockObject $data): LegalBasesSummaryService {
		return new LegalBasesSummaryService(
			logger: $this->mockLogger,
			pdfWriter: $this->mockPdfWriter,
			userSession: $this->mockUserSession,
			data: $data
		);

	}//end serviceOver()

	/**
	 * A beside-file summary totals occurrences, skips non-list bases, lists the
	 * assigned bases and logs a refresh.
	 *
	 * @return void
	 */
	public function testBesideFileSummaryTotalsAndRefreshes(): void {
		$data = $this->createMock(DossierSummaryDataService::class);
		$data->method('loadAnonymisedEntitiesForFile')->with(7, ['41' => '[X]'])->willReturn(
			[
				['count' => 2, 'bases' => ['persoonsgegevens']],
				['count' => 1, 'bases' => []],
			]
		);
		$data->method('resolveBaseLabels')->with(['persoonsgegevens'])->willReturn(['persoonsgegevens' => ['name' => 'Persoonsgegevens', 'description' => 'Art. 5.1.2.e']]);
		$data->method('groupBasesByName')->willReturn([['name' => 'Persoonsgegevens', 'description' => 'Art. 5.1.2.e']]);
		$captured = null;
		$this->mockPdfWriter->method('renderPerDocumentPdf')->willReturnCallback(
			static function (array $pdfData) use (&$captured): string {
				$captured = $pdfData;
				return '%PDF';
			}
		);
		$anonymised = $this->createMock(\OCP\Files\File::class);
		$anonymised->method('getName')->willReturn('besluit.pdf');
		$summary = $this->createMock(\OCP\Files\File::class);
		$summary->method('getId')->willReturn(99);
		$summary->method('getPath')->willReturn('/alice/files/besluit_grondslagen.pdf');
		$this->mockPdfWriter->method('writeBesideFile')->willReturn(['file' => $summary, 'refreshed' => true]);
		$this->mockLogger->expects($this->once())->method('info')
			->with('LegalBasesSummaryService: refreshed beside-file summary', ['fileId' => 99, 'path' => '/alice/files/besluit_grondslagen.pdf']);

		$result = $this->serviceOver($data)->renderSummaryBesideFile($anonymised, 7, ['41' => '[X]']);

		$this->assertSame($summary, $result);
		$this->assertSame(['entityCount' => 3, 'distinctEntityCount' => 2, 'distinctBasesCount' => 1], $captured['totals']);
		$this->assertSame([['name' => 'Persoonsgegevens', 'description' => 'Art. 5.1.2.e']], $captured['bases']);
		$this->assertSame('system', $captured['document']['operator']);

	}//end testBesideFileSummaryTotalsAndRefreshes()

	/**
	 * A preserve-format summary is written under the anonymised file's own name
	 * plus `_grondslagen.pdf`, so `foo_anonymized.docx` gets
	 * `foo_anonymized_grondslagen.pdf` beside it.
	 *
	 * @return void
	 */
	public function testThePreserveFormatSummaryNameIsTheAnonymisedNameWithTheSuffix(): void {
		$data = $this->createMock(DossierSummaryDataService::class);
		$data->method('loadAnonymisedEntitiesForFile')->willReturn([['count' => 1, 'bases' => ['persoonsgegevens']]]);
		$data->method('resolveBaseLabels')->willReturn(['persoonsgegevens' => ['name' => 'Persoonsgegevens', 'description' => 'Art. 5.1.2.e']]);
		$data->method('groupBasesByName')->willReturn([['name' => 'Persoonsgegevens', 'description' => 'Art. 5.1.2.e']]);
		$this->mockPdfWriter->method('renderPerDocumentPdf')->willReturn('%PDF');
		$anonymised = $this->createMock(\OCP\Files\File::class);
		$anonymised->method('getName')->willReturn('foo_anonymized.docx');
		$summary = $this->createMock(\OCP\Files\File::class);
		$this->mockPdfWriter->expects($this->once())->method('writeBesideFile')
			->with($anonymised, 'foo_anonymized_grondslagen.pdf', '%PDF')
			->willReturn(['file' => $summary, 'refreshed' => false]);

		$this->assertSame($summary, $this->serviceOver($data)->renderSummaryBesideFile($anonymised, 7));

	}//end testThePreserveFormatSummaryNameIsTheAnonymisedNameWithTheSuffix()

	/**
	 * A dossier summary localises the ranking into the placeholder map, collects
	 * the bases of every file and orders equal placeholders by file name.
	 *
	 * @return void
	 */
	public function testDossierSummaryUsesTheRankingAndEveryFilesBases(): void {
		$folder = $this->createMock(\OCP\Files\Folder::class);
		$data = $this->createMock(DossierSummaryDataService::class);
		$data->method('loadDossier')->willReturn(['context' => ['name' => 'Dossier A'], 'folder' => $folder]);
		$data->method('placeholderRanking')->willReturn(['ranks' => [41 => 1, 42 => 2], 'types' => ['41' => 'PERSON', '42' => 'DATE']]);
		$data->expects($this->once())->method('walkDossierFiles')
			->with($folder, ['41' => '[PERSON: 1]', '42' => '[DATE: 2]'])
			->willReturn(
				[
					['fileId' => 2, 'filename' => 'b.pdf', 'entities' => [['placeholder' => '[PERSON: 1]', 'entityType' => 'PERSON', 'entityId' => 1, 'count' => 1, 'bases' => ['x'], 'baseLabels' => ['X']]]],
					['fileId' => 1, 'filename' => 'a.pdf', 'entities' => [['placeholder' => '[PERSON: 1]', 'entityType' => 'PERSON', 'entityId' => 2, 'count' => 1, 'bases' => ['y'], 'baseLabels' => ['Y']]]],
				]
			);
		$data->method('placeholderSortKey')->willReturn(['PERSON', 1]);
		$data->expects($this->once())->method('resolveBaseLabels')->with(['x', 'y'])->willReturn([]);
		$data->method('groupBasesByName')->willReturn([['name' => 'X', 'description' => ''], ['name' => 'Y', 'description' => '']]);
		$captured = null;
		$this->mockPdfWriter->method('renderDossierPdf')->willReturnCallback(
			static function (array $pdfData) use (&$captured): string {
				$captured = $pdfData;
				return '%PDF';
			}
		);
		$summary = $this->createMock(\OCP\Files\File::class);
		$summary->method('getId')->willReturn(500);
		$this->mockPdfWriter->method('saveDossierSummary')->willReturn($summary);
		$data->expects($this->once())->method('updateDossierConfiguration')->with('d-1', 500);
		$this->mockLogger->expects($this->once())->method('info')->with(
			'LegalBasesSummaryService: rendered per-dossier summary',
			['dossierUuid' => 'd-1', 'summaryFileId' => 500, 'fileCount' => 2, 'totalEntities' => 2]
		);

		$this->assertSame($summary, $this->serviceOver($data)->renderDossierSummary('d-1'));
		$this->assertSame(['a.pdf', 'b.pdf'], array_column($captured['rows'], 'filename'));
		$this->assertCount(2, $captured['bases']);
		$this->assertSame('Dossier A', $captured['dossier']['name']);

	}//end testDossierSummaryUsesTheRankingAndEveryFilesBases()
	/**
	 * `countDistinctBases` skips a row whose bases are not a list.
	 *
	 * @return void
	 */
	public function testCountDistinctBasesSkipsNonListBases(): void {
		$method = new ReflectionMethod(objectOrMethod: LegalBasesSummaryService::class, method: 'countDistinctBases');

		$this->assertSame(1, $method->invoke($this->service, [['bases' => 'persoonsgegevens'], ['bases' => ['strafrechtelijk']]]));

	}//end testCountDistinctBasesSkipsNonListBases()

	/**
	 * `collectAssignedBases` skips a row whose bases are not a list, like `countDistinctBases`.
	 *
	 * @return void
	 */
	public function testCollectAssignedBasesSkipsNonListBases(): void {
		$data = $this->createMock(type: DossierSummaryDataService::class);
		$data->expects($this->once())
			->method('resolveBaseLabels')
			->with(['strafrechtelijk'])
			->willReturn([]);
		$data->method('groupBasesByName')->willReturn([['name' => 'Strafrechtelijk', 'description' => '']]);

		$method = new ReflectionMethod(objectOrMethod: LegalBasesSummaryService::class, method: 'collectAssignedBases');
		$bases = $method->invoke($this->serviceOver(data: $data), [['bases' => 'persoonsgegevens'], ['bases' => ['strafrechtelijk']]]);

		$this->assertSame(expected: [['name' => 'Strafrechtelijk', 'description' => '']], actual: $bases);

	}//end testCollectAssignedBasesSkipsNonListBases()
}//end class
