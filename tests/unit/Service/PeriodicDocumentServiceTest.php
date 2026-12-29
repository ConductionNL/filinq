<?php

/**
 * Tests for PeriodicDocumentService (periodic-documents-on-a-schedule).
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use Exception;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\PageLayoutService;
use OCA\Filinq\Service\PeriodicCadence;
use OCA\Filinq\Service\PeriodicDocumentService;
use OCA\Filinq\Service\SavedViewReader;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * The besluitenlijst makes itself as a stored PDF, last week's list is
 * untouched, and a broken schedule says so on the schedule.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PeriodicDocumentServiceTest extends TestCase {

	/**
	 * Schedule writes: [uuid, fields].
	 *
	 * @var array<int, array{0: string|null, 1: array<string, mixed>}>
	 */
	private array $scheduleWrites = [];

	/**
	 * The generateDocument calls: [templateId, options, recordFields].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>, 2: array<string, mixed>}>
	 */
	private array $generations = [];

	/**
	 * The stored schedules searchObjectsBySlug answers with.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * What searchObjectsBySlug throws, if anything.
	 *
	 * @var Exception|null
	 */
	private ?Exception $searchFails = null;

	/**
	 * What saveObject throws, if anything.
	 *
	 * @var Exception|null
	 */
	private ?Exception $saveFails = null;

	/**
	 * Build the service.
	 *
	 * @param array<int, mixed>|null    $records  What the view returns, or null when it is gone.
	 * @param array<string, mixed>|null $layout   The layout the schedule names.
	 * @param Exception|null            $failWith What generation throws, if anything.
	 *
	 * @return PeriodicDocumentService
	 */
	private function service(?array $records, ?array $layout = null, ?Exception $failWith = null, ?LoggerInterface $logger = null): PeriodicDocumentService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$arguments): array {
				if ($this->saveFails !== null) {
					throw $this->saveFails;
				}

				$arguments = LegacyObjectArgs::positional(method: 'saveObject', args: $arguments);
				$this->scheduleWrites[] = [($arguments[3] ?? null), ($arguments[0] ?? [])];
				return ($arguments[0] ?? []);
			}
		);
		$objectService->method('searchObjectsBySlug')->willReturnCallback(
			function (): array {
				if ($this->searchFails !== null) {
					throw $this->searchFails;
				}

				return $this->stored;
			}
		);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);

		$views = $this->createMock(SavedViewReader::class);
		$views->method('records')->willReturn($records);

		$layouts = $this->createMock(PageLayoutService::class);
		$layouts->method('resolve')->willReturn($layout);
		$layouts->method('stamp')->willReturnCallback(
			static function (array $document, ?array $resolved): array {
				if ($resolved !== null) {
					$document['layoutId'] = (string)$resolved['uuid'];
					$document['layoutVersion'] = (int)$resolved['layoutVersion'];
				}
				return $document;
			}
		);

		$documents = $this->createMock(DocumentService::class);
		$documents->method('generateDocument')->willReturnCallback(
			function (string $templateId, array $dataRefs, array $options = [], array $recordFields = []) use ($failWith): array {
				$this->generations[] = [$templateId, $options, $recordFields];
				if ($failWith !== null) {
					throw $failWith;
				}
				return [
					'metadata' => ['uuid' => 'document-new', 'status' => 'generated', 'templateId' => $templateId] + $recordFields,
					'output' => ['mode' => 'files', 'fileId' => 991, 'path' => '/x'],
				];
			}
		);

		return new PeriodicDocumentService(
			$resolver,
			$views,
			$layouts,
			($logger ?? $this->createMock(LoggerInterface::class)),
			$documents,
			new PeriodicCadence()
		);

	}//end service()

	/**
	 * The besluitenlijst schedule as OpenRegister stores it.
	 *
	 * @param array<string, mixed> $overrides Fields to change.
	 *
	 * @return array<string, mixed>
	 */
	private function schedule(array $overrides = []): array {
		return $overrides + [
			'uuid' => 'schedule-1',
			'name' => 'Besluitenlijst',
			'viewSlug' => 'besluiten-deze-maand',
			'templateId' => 'template-1',
			'layout' => 'Gemeente, besluit',
			'cadence' => 'weekly',
			'active' => true,
			'lastRunDocument' => 'document-last-week',
			'@self' => ['owner' => 'griffier'],
		];

	}//end schedule()

	public function testARunRendersTheViewIntoAStoredPdfInTheOwnersFiles(): void {
		$service = $this->service(
			records: [['id' => 'a'], ['id' => 'b'], ['id' => 'c']],
			layout: ['uuid' => 'layout-2', 'layoutVersion' => 2]
		);

		$document = $service->run(schedule: $this->schedule());

		[$templateId, $options, $recordFields] = $this->generations[0];
		$this->assertSame('template-1', $templateId);
		$this->assertSame('pdf', $options['format']);
		$this->assertSame(['mode' => 'files'], $options['output']);
		$this->assertSame('griffier', $options['userId']);
		$this->assertSame([['id' => 'a'], ['id' => 'b'], ['id' => 'c']], $options['adHocData']['records']);
		$this->assertSame('besluiten-deze-maand', $options['adHocData']['view']);
		$this->assertStringStartsWith('Besluitenlijst ', $options['filename']);
		$this->assertSame(['viewSlug' => 'besluiten-deze-maand', 'recordCount' => 3, 'layoutId' => 'layout-2', 'layoutVersion' => 2], $recordFields);

		$this->assertSame(991, $document['fileId']);
		$this->assertSame(3, $document['recordCount']);
	}

	public function testTheScheduleNowPointsAtTheNewDocumentAndLastWeeksIsUntouched(): void {
		$service = $this->service(records: [['id' => 'a']]);

		$service->run(schedule: $this->schedule(['lastRunError' => 'old trouble']));

		$this->assertCount(1, $this->scheduleWrites, 'Only the schedule is written here; the document entry is the generation path\'s.');
		[$uuid, $fields] = $this->scheduleWrites[0];
		$this->assertSame('schedule-1', $uuid);
		$this->assertSame('document-new', $fields['lastRunDocument']);
		$this->assertSame(1, $fields['lastRunRecords']);
		$this->assertSame('', $fields['lastRunError']);
		$this->assertArrayNotHasKey('@self', $fields);
	}

	public function testOnDemandTheCallerReceivesThePdf(): void {
		$service = $this->service(records: []);

		$service->run(schedule: $this->schedule(), userId: 'handler');

		$this->assertSame('handler', $this->generations[0][1]['userId']);
	}

	public function testADeletedViewFailsNamingItAndGeneratesNothing(): void {
		$service = $this->service(records: null);

		$failure = null;
		try {
			$service->run(schedule: $this->schedule());
		} catch (RuntimeException $caught) {
			$failure = $caught;
		}

		$this->assertNotNull($failure);
		$this->assertStringContainsString('besluiten-deze-maand', $failure->getMessage());
		$this->assertSame([], $this->generations);
		$this->assertSame([], $this->scheduleWrites);
	}

	public function testAnEmptyViewIsAQuietWeekAndStillADocument(): void {
		$service = $this->service(records: []);

		$document = $service->run(schedule: $this->schedule());

		$this->assertSame(0, $document['recordCount']);
		$this->assertCount(1, $this->generations);
	}

	public function testAScheduleWithoutAViewIsRefused(): void {
		$service = $this->service(records: []);
		$schedule = $this->schedule();
		unset($schedule['viewSlug']);

		$this->expectException(RuntimeException::class);
		$service->run(schedule: $schedule);
	}

	/**
	 * The sweep runs what is due and skips the rest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-the-weekly-besluitenlijst-appears-on-monday
	 */
	public function testTheSweepRunsWhatIsDueAndSkipsTheRest(): void {
		$this->stored = [
			$this->schedule(['uuid' => 'due', 'lastRunAt' => '2026-09-21T09:00:00+00:00']),
			$this->schedule(['uuid' => 'fresh', 'lastRunAt' => '2026-09-27T09:00:00+00:00']),
			$this->schedule(['uuid' => 'manual', 'cadence' => 'onDemand']),
		];
		$service = $this->service(records: [['id' => 'a']]);

		$summary = $service->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(['ran' => 1, 'failed' => 0, 'skipped' => 2], $summary);
		$this->assertCount(1, $this->generations);
		$this->assertSame('due', $this->scheduleWrites[0][0]);
	}

	/**
	 * A broken view is written on the schedule, and last week's document stays.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-a-broken-view-is-visible-on-the-schedule
	 */
	public function testABrokenViewIsWrittenOnTheScheduleAndLastWeeksDocumentStays(): void {
		$this->stored = [$this->schedule(['lastRunAt' => '2026-09-21T09:00:00+00:00'])];
		$service = $this->service(records: null);

		$summary = $service->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(1, $summary['failed']);
		[$uuid, $fields] = $this->scheduleWrites[0];
		$this->assertSame('schedule-1', $uuid);
		$this->assertStringContainsString('no longer exists', $fields['lastRunError']);
		$this->assertSame('2026-09-28T10:00:00+00:00', $fields['lastRunErrorAt']);
		$this->assertSame('document-last-week', $fields['lastRunDocument']);
		$this->assertSame('2026-09-21T09:00:00+00:00', $fields['lastRunAt']);
	}

	public function testAFailedGenerationIsRecordedAndTheNextScheduleStillRuns(): void {
		$this->stored = [
			$this->schedule(['uuid' => 'one']),
			$this->schedule(['uuid' => 'two']),
		];
		$service = $this->service(records: [], failWith: new Exception('Template not found', 404));

		$summary = $service->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(['ran' => 0, 'failed' => 2, 'skipped' => 0], $summary);
		$this->assertStringContainsString('Template not found', $this->scheduleWrites[1][1]['lastRunError']);
	}

	public function testAScheduleWithoutAnOwnerIsAFailureNotAFileInNobodysFolder(): void {
		$this->stored = [$this->schedule(['@self' => []])];
		$service = $this->service(records: []);

		$service->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame([], $this->generations);
		$this->assertStringContainsString('no owner', $this->scheduleWrites[0][1]['lastRunError']);
	}
	public function testAFailedOnDemandRunNamesTheCauseAndKeepsIt(): void {
		$cause = new Exception('Template not found', 404);
		$service = $this->service(records: [['id' => 'a']], failWith: $cause);

		$failure = null;
		try {
			$service->run(schedule: $this->schedule());
		} catch (RuntimeException $caught) {
			$failure = $caught;
		}

		$this->assertNotNull($failure);
		$this->assertSame('The document could not be generated: Template not found', $failure->getMessage());
		$this->assertSame(0, $failure->getCode());
		$this->assertSame($cause, $failure->getPrevious());
		$this->assertSame([], $this->scheduleWrites);
	}

	public function testTheRunCarriesItsNameAndMomentIntoTheTemplateAndTheFileName(): void {
		$service = $this->service(records: [['id' => 'a']]);

		$document = $service->run(schedule: $this->schedule(['name' => 'Besluiten: week/39!', 'layout' => '  ']));

		[, $options, $recordFields] = $this->generations[0];
		$ranAt = $options['adHocData']['periodic']['ranAt'];
		$this->assertSame('Besluiten: week/39!', $options['adHocData']['periodic']['name']);
		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/', $ranAt);
		$this->assertSame('Besluiten week39 ' . substr($ranAt, 0, 10), $options['filename']);
		$this->assertSame([['id' => 'a']], $options['adHocData']['records']);
		$this->assertSame(['viewSlug' => 'besluiten-deze-maand', 'recordCount' => 1], $recordFields);
		$this->assertSame(['uuid' => 'document-new', 'status' => 'generated', 'templateId' => 'template-1', 'viewSlug' => 'besluiten-deze-maand', 'recordCount' => 1, 'fileId' => 991], $document);
		$this->assertSame($ranAt, $this->scheduleWrites[0][1]['lastRunAt']);
	}

	public function testAnUnnamedScheduleStillGetsAFileName(): void {
		$service = $this->service(records: []);

		$service->run(schedule: $this->schedule(['name' => '!!!']));

		$this->assertStringStartsWith('periodic-document ', $this->generations[0][1]['filename']);
	}
	/**
	 * A failing schedule search runs nothing and is logged as a warning.
	 *
	 * @return void
	 */
	public function testAFailingScheduleSearchRunsNothing(): void {
		$this->searchFails = new Exception('register down');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[PeriodicDocumentService] could not list the periodic documents',
			$this->callback(static fn (array $context): bool => $context['error'] === 'register down')
		);

		$summary = $this->service(records: [], logger: $logger)->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(['ran' => 0, 'failed' => 0, 'skipped' => 0], $summary);
		$this->assertSame([], $this->generations);
	}

	/**
	 * Serialisable entities are read as their fields; inactive and non-array results are passed over.
	 *
	 * @return void
	 */
	public function testEntitiesAreReadAsFieldsAndInactiveOnesPassedOver(): void {
		$fields = $this->schedule(['@self' => ['id' => 'from-self', 'owner' => 'griffier']]);
		unset($fields['uuid']);
		$this->stored = [
			new class($fields) implements \JsonSerializable {
				/**
				 * @param array<string, mixed> $fields The fields.
				 */
				public function __construct(private array $fields) {
				}

				/**
				 * @return array<string, mixed> The fields.
				 */
				public function jsonSerialize(): array {
					return $this->fields;
				}
			},
			$this->schedule(['uuid' => 'paused', 'active' => false]),
			'not a schedule',
		];

		$summary = $this->service(records: [['id' => 'a']])->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(['ran' => 1, 'failed' => 0, 'skipped' => 0], $summary);
		$this->assertSame('from-self', $this->scheduleWrites[0][0]);
	}

	/**
	 * A schedule carrying only a plain `id` is written back under that id.
	 *
	 * @return void
	 */
	public function testAScheduleWithOnlyAPlainIdIsWrittenBackUnderIt(): void {
		$fields = $this->schedule(['id' => 'plain-id']);
		unset($fields['uuid']);
		$this->stored = [$fields];

		$summary = $this->service(records: [['id' => 'a']])->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame(['ran' => 1, 'failed' => 0, 'skipped' => 0], $summary);
		$this->assertSame('plain-id', $this->scheduleWrites[0][0]);
	}

	/**
	 * An owner that is not a string counts as no owner.
	 *
	 * @return void
	 */
	public function testANonStringOwnerIsNoOwner(): void {
		$this->stored = [$this->schedule(['@self' => ['owner' => ['griffier']]])];

		$this->service(records: [])->runDue(now: new DateTimeImmutable('2026-09-28T10:00:00+00:00'));

		$this->assertSame([], $this->generations);
		$this->assertStringContainsString('no owner', $this->scheduleWrites[0][1]['lastRunError']);
	}

	/**
	 * A schedule without any id runs, but nothing can be written back on it.
	 *
	 * @return void
	 */
	public function testAScheduleWithoutAnIdIsNotWrittenBack(): void {
		$schedule = $this->schedule();
		unset($schedule['uuid']);

		$document = $this->service(records: [['id' => 'a']])->run(schedule: $schedule);

		$this->assertSame('document-new', $document['uuid']);
		$this->assertSame([], $this->scheduleWrites);
	}

	/**
	 * A run whose result cannot be written on the schedule still returns the document, and logs an error.
	 *
	 * @return void
	 */
	public function testAFailedScheduleWriteIsLoggedNotThrown(): void {
		$this->saveFails = new Exception('locked');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[PeriodicDocumentService] could not record the run on the schedule',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'schedule-1' && $context['error'] === 'locked')
		);

		$document = $this->service(records: [['id' => 'a']], logger: $logger)->run(schedule: $this->schedule());

		$this->assertSame('document-new', $document['uuid']);
	}
}//end class
