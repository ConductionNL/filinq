<?php

/**
 * Unit tests for ScanBatchService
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
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Event\IntakeDocumentReceivedEvent;
use OCA\Filinq\Service\PaperOriginalFiling;
use OCA\Filinq\Service\PdfDocumentFactory;
use OCA\Filinq\Service\ScanBatchRepository;
use OCA\Filinq\Service\ScanBatchService;
use OCA\Filinq\Service\ScanPageReader;
use OCA\Filinq\Service\SeparatorSheetService;
use OCP\EventDispatcher\IEventDispatcher;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Asserts where a batch is cut, what reaches the inbox, and what happens when
 * the instance cannot read a page at all.
 *
 * The pages are REAL: the fixture batches are built by the same document
 * factory the splitter uses, so the segments are assembled out of genuine PDF
 * pages. What is doubled is the page READER, because reading text off a scan
 * needs tesseract and imagick, and a unit test that needed those would be
 * skipped exactly where the interesting cases are.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ScanBatchServiceTest extends TestCase {

	/**
	 * Batches the fake register was asked to store.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $stored = [];

	/**
	 * The segments written to the target folder, in order.
	 *
	 * @var array<int, string>
	 */
	private array $written = [];

	/**
	 * The intake events that were dispatched, in order.
	 *
	 * @var array<int, IntakeDocumentReceivedEvent>
	 */
	private array $dispatched = [];

	/**
	 * The batch the fake register already holds for the file, if any.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $existing = null;

	/**
	 * The file ids the fake register was asked to look a batch up by.
	 *
	 * @var array<int, int>
	 */
	private array $lookedUp = [];

	/**
	 * A one-page PDF carrying the given text.
	 *
	 * @param string $text What the page says.
	 *
	 * @return string The PDF bytes.
	 */
	private function page(string $text): string {
		$factory = new PdfDocumentFactory();
		$document = $factory->create();
		$document->AddPage();
		$document->SetFont('Helvetica', '', 14);
		$document->Cell(0, 10, $text);

		return $factory->output(document: $document);

	}//end page()

	/**
	 * Build the service over a batch whose pages read as the given texts.
	 *
	 * @param array<int, string> $texts What each page reads as, in order.
	 * @param bool $readerAvailable Whether the instance can read a scanned page at all.
	 * @param array<int, int> $weights The byte weight each page reports, for blank-page mode.
	 *
	 * @return ScanBatchService The service under test.
	 */
	private function service(
		array $texts,
		bool $readerAvailable = true,
		array $weights = [],
		?\Throwable $readFails = null,
		?PaperOriginalFiling $originals = null,
	): ScanBatchService {
		$pagesByBytes = [];
		$pages = [];
		foreach ($texts as $index => $text) {
			$pdf = $this->page(text: ($text === '' ? ' ' : $text));
			$pages[] = $pdf;
			$pagesByBytes[$pdf] = ['text' => $text, 'weight' => ($weights[$index] ?? strlen($pdf))];
		}

		$reader = $this->createMock(ScanPageReader::class);
		$reader->method('isAvailable')->willReturn($readerAvailable);
		if ($readFails !== null) {
			$reader->method('pages')->willThrowException($readFails);
		} else {
			$reader->method('pages')->willReturn($pages);
		}
		$reader->method('text')->willReturnCallback(
			static fn (string $page): string => (string)($pagesByBytes[$page]['text'] ?? '')
		);
		$reader->method('weight')->willReturnCallback(
			static fn (string $page): int => (int)($pagesByBytes[$page]['weight'] ?? strlen($page))
		);

		$repository = $this->createMock(ScanBatchRepository::class);
		$repository->method('save')->willReturnCallback(
			function (array $batch, string $uuid = ''): array {
				$batch['uuid'] = ($uuid === '' ? 'batch-1' : $uuid);
				$this->stored[] = $batch;

				return $batch;
			}
		);

		$repository->method('findByFile')->willReturnCallback(
			function (int $fileId): ?array {
				$this->lookedUp[] = $fileId;

				return $this->existing;
			}
		);

		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(
			function (object $event): void {
				if ($event instanceof IntakeDocumentReceivedEvent) {
					$this->dispatched[] = $event;
				}
			}
		);

		return new ScanBatchService(
			$repository,
			$reader,
			new SeparatorSheetService($this->createMock(\OCA\Filinq\Service\PdfService::class)),
			new PdfDocumentFactory(),
			$events,
			$this->createMock(LoggerInterface::class),
			$originals
		);

	}//end service()

	/**
	 * The batch file double.
	 *
	 * @return File The double.
	 */
	private function batchFile(): File {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(4711);
		$file->method('getName')->willReturn('batch.pdf');
		$file->method('getContent')->willReturn('%PDF-1.4 fixture');

		return $file;

	}//end batchFile()

	/**
	 * The target folder double, recording what is written to it.
	 *
	 * @return Folder The double.
	 */
	private function targetFolder(): Folder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getNonExistingName')->willReturnArgument(0);
		$folder->method('newFile')->willReturnCallback(
			function (string $name, string $content): File {
				$this->written[] = $name;
				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn((9000 + count($this->written)));
				$file->method('getName')->willReturn($name);
				$file->method('getContent')->willReturn($content);

				return $file;
			}
		);

		return $folder;

	}//end targetFolder()

	/**
	 * The stored batch after a split.
	 *
	 * @return array<string, mixed> The last batch that was stored.
	 */
	private function lastBatch(): array {
		return $this->stored[(count($this->stored) - 1)];

	}//end lastBatch()

	/**
	 * Nine pages with separators on four and seven become three documents.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testABatchWithTwoSeparatorsYieldsThreeDocuments(): void {
		$service = $this->service(
			texts: [
				'aanvraag 1',
				'aanvraag 2',
				'aanvraag 3',
				'filinq:sep:v1:postkamer',
				'bijlage 1',
				'bijlage 2',
				'filinq:sep:v1:postkamer:2026-0042',
				'besluit 1',
				'besluit 2',
			]
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('split', $batch['status']);
		$this->assertCount(3, $batch['segments']);
		$this->assertSame([3, 2, 2], array_column($batch['segments'], 'pages'));
		$this->assertCount(3, $this->dispatched);

		// The case number on the SECOND separator belongs to the third segment.
		$this->assertSame('', $this->dispatched[0]->getSourceRef());
		$this->assertSame('', $this->dispatched[1]->getSourceRef());
		$this->assertSame('2026-0042', $this->dispatched[2]->getSourceRef());

		foreach ($this->dispatched as $event) {
			$this->assertSame('scan', $event->getChannel());
			$this->assertSame('postkamer', $event->getSender());
		}

	}//end testABatchWithTwoSeparatorsYieldsThreeDocuments()

	/**
	 * A batch with no separator is one document, not zero.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testABatchWithoutSeparatorsIsOneDocument(): void {
		$service = $this->service(texts: ['blad 1', 'blad 2', 'blad 3', 'blad 4']);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('split', $batch['status']);
		$this->assertCount(1, $batch['segments']);
		$this->assertSame(4, $batch['segments'][0]['pages']);
		$this->assertCount(1, $this->dispatched);

	}//end testABatchWithoutSeparatorsIsOneDocument()

	/**
	 * The separator itself is in neither segment.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testTheSeparatorBelongsToNeitherSide(): void {
		$service = $this->service(
			texts: ['een', 'filinq:sep:v1:postkamer', 'twee']
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame([1, 1], array_column($batch['segments'], 'pages'));
		$this->assertSame([1, 3], array_column($batch['segments'], 'firstPage'));

	}//end testTheSeparatorBelongsToNeitherSide()

	/**
	 * Two separators in a row produce no empty document.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testTwoSeparatorsInARowProduceNoEmptyDocument(): void {
		$service = $this->service(
			texts: ['een', 'filinq:sep:v1:postkamer', 'filinq:sep:v1:postkamer:2026-0001', 'twee']
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertCount(2, $batch['segments']);
		$this->assertSame('2026-0001', $this->dispatched[1]->getSourceRef(), 'The LAST separator before the pages is the one that names them.');

	}//end testTwoSeparatorsInARowProduceNoEmptyDocument()

	/**
	 * In blankPage mode a light page separates and belongs to neither side.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testABlankPageSeparatesInBlankPageMode(): void {
		$service = $this->service(
			texts: ['een', 'twee', '', 'vier', 'vijf'],
			weights: [90000, 90000, 100, 90000, 90000]
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'blankPage', 'inkThreshold' => 4096],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('split', $batch['status']);
		$this->assertSame([2, 2], array_column($batch['segments'], 'pages'));
		$this->assertSame([1, 4], array_column($batch['segments'], 'firstPage'));

	}//end testABlankPageSeparatesInBlankPageMode()

	/**
	 * A page with text is not blank, however light it is.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testALightPageWithTextIsNotBlank(): void {
		$service = $this->service(
			texts: ['een', 'een enkel woord', 'drie'],
			weights: [90000, 100, 90000]
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'blankPage', 'inkThreshold' => 4096],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertCount(1, $batch['segments']);
		$this->assertSame(3, $batch['segments'][0]['pages']);

	}//end testALightPageWithTextIsNotBlank()

	/**
	 * An instance that cannot read a page FAILS the batch rather than
	 * delivering it whole with its separators unread.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testAnInstanceThatCannotReadAPageFailsTheBatch(): void {
		$service = $this->service(
			texts: ['een', 'filinq:sep:v1:postkamer', 'twee'],
			readerAvailable: false
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('failed', $batch['status']);
		$this->assertStringContainsString('separator sheets', $batch['lastError']);
		$this->assertSame([], $this->dispatched, 'A failed batch delivers nothing.');
		$this->assertSame([], $this->written);

	}//end testAnInstanceThatCannotReadAPageFailsTheBatch()

	/**
	 * A batch that is nothing but separators fails rather than delivering nothing quietly.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testABatchOfNothingButSeparatorsFails(): void {
		$service = $this->service(
			texts: ['filinq:sep:v1:postkamer', 'filinq:sep:v1:postkamer']
		);

		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('failed', $batch['status']);
		$this->assertSame([], $this->dispatched);

	}//end testABatchOfNothingButSeparatorsFails()

	/**
	 * Every segment is written as its own file, named after the scanner.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testEverySegmentIsWrittenAsItsOwnFile(): void {
		$service = $this->service(
			texts: ['een', 'filinq:sep:v1:postkamer', 'twee']
		);

		$service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame(['scan-postkamer-01.pdf', 'scan-postkamer-02.pdf'], $this->written);

	}//end testEverySegmentIsWrittenAsItsOwnFile()

	/**
	 * Nothing is assigned: that stays the clerk's decision.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testTheSplitterAssignsNothing(): void {
		$service = $this->service(
			texts: ['filinq:sep:v1:postkamer:2026-0042', 'stuk']
		);

		$service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'postkamer'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		// The case number travels as a SOURCE REFERENCE. The event carries no
		// target, and there is nowhere in it to put one.
		$this->assertSame('2026-0042', $this->dispatched[0]->getSourceRef());
		$this->assertSame('scan', $this->dispatched[0]->getChannel());

	}//end testTheSplitterAssignsNothing()

	/**
	 * Receiving a batch stores one the `scanBatch` schema admits, in `received`,
	 * with the scanner and the separator mode of its profile.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-5.1
	 */
	public function testReceiveStoresABatchTheSchemaAdmits(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);

		$stored = $this->service(texts: [])->receive(file: $file, profile: ['id' => 'postkamer', 'separatorMode' => 'blankPage']);

		$this->assertSame('received', $stored['status']);
		$this->assertSame(42, $stored['file']);
		$this->assertSame('postkamer', $stored['scannerId']);
		$this->assertSame('blankPage', $stored['separatorMode']);
		$this->assertValidScanBatch(batch: $this->stored[0]);

	}//end testReceiveStoresABatchTheSchemaAdmits()

	/**
	 * A profile naming no known mode falls back to QR, a value the schema admits.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-5.1
	 */
	public function testAnUnknownModeIsReceivedAsQr(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(7);

		$stored = $this->service(texts: [])->receive(file: $file, profile: ['id' => 'balie', 'separatorMode' => 'barcode']);

		$this->assertSame('qr', $stored['separatorMode']);
		$this->assertValidScanBatch(batch: $this->stored[0]);

	}//end testAnUnknownModeIsReceivedAsQr()

	/**
	 * A `none` profile stores a batch the schema admits and delivers the whole
	 * batch as one document, a separator sheet inside it included.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md#requirement-a-scanner-profile-is-saved-per-source-and-reused-req-sci-05
	 */
	public function testANoSplitProfileDeliversTheBatchAsOneDocument(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(9);
		$received = $this->service(texts: [])->receive(file: $file, profile: ['id' => 'balie', 'separatorMode' => 'none']);
		$this->assertSame('none', $received['separatorMode']);
		$this->assertValidScanBatch(batch: $this->stored[0]);

		$batch = $this->service(texts: ['blad 1', 'filinq:sep:v1:balie:ZAAK-1', 'blad 3'])->split(
			batch: $received + ['uuid' => 'batch-9'],
			profile: ['id' => 'balie', 'separatorMode' => 'none'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame('split', $batch['status']);
		$this->assertCount(1, $batch['segments']);
		$this->assertSame(3, $batch['segments'][0]['pages']);
		$this->assertValidScanBatch(batch: $batch);

	}//end testANoSplitProfileDeliversTheBatchAsOneDocument()

	/**
	 * Every batch a split stores, split or failed, is one the schema admits.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-5.1
	 */
	public function testEveryBatchASplitStoresIsOneTheSchemaAdmits(): void {
		$this->service(texts: ['een', 'filinq:sep:v1:postkamer', 'twee'])->split(
			batch: ['uuid' => 'batch-1', 'file' => 42, 'scannerId' => 'postkamer', 'status' => 'received'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);
		$this->service(texts: ['een'], readerAvailable: false)->split(
			batch: ['uuid' => 'batch-2', 'file' => 43, 'scannerId' => 'postkamer', 'status' => 'received'],
			profile: ['id' => 'postkamer', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertNotSame([], $this->stored);
		foreach ($this->stored as $batch) {
			$this->assertValidScanBatch(batch: $batch);
		}

	}//end testEveryBatchASplitStoresIsOneTheSchemaAdmits()

	/**
	 * Validate a stored batch against the real `scanBatch` fragment of the register.
	 *
	 * @param array<string, mixed> $batch The batch as it would be saved.
	 *
	 * @return void
	 */
	private function assertValidScanBatch(array $batch): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'));
		$schema = $register->components->schemas->scanBatch;
		$properties = new \stdClass();
		foreach ($schema->properties as $name => $property) {
			$copy = clone $property;
			// A boolean `required` on a property is OpenRegister's, not JSON Schema's.
			unset($copy->required);
			$properties->{$name} = $copy;
		}

		$jsonSchema = (object)[
			'type' => 'object',
			'required' => $schema->required,
			'properties' => $properties,
			'additionalProperties' => false,
		];
		unset($batch['uuid']);
		$result = (new Validator())->validate(json_decode((string)json_encode($batch)), json_encode($jsonSchema));
		$message = '';
		if ($result->isValid() === false) {
			$message = (string)json_encode((new ErrorFormatter())->format($result->error()));
		}

		$this->assertTrue($result->isValid(), 'scanBatch payload refused: ' . $message);

	}//end assertValidScanBatch()

	/**
	 * A split stores exactly this batch and announces every segment with
	 * exactly these values; the profile names the scanner when the batch does not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testASplitStoresAndAnnouncesExactlyThis(): void {
		$service = $this->service(texts: ['een', 'twee', 'filinq:sep:v1:postkamer:2026-0042', 'drie']);

		$batch = $service->split(
			batch: ['uuid' => 'batch-7', 'status' => 'received'],
			profile: ['id' => 'balie', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame(
			[
				'uuid' => 'batch-7',
				'status' => 'split',
				'pageCount' => 4,
				'segments' => [
					['fileId' => 9001, 'name' => 'scan-balie-01.pdf', 'firstPage' => 1, 'pages' => 2, 'sourceRef' => ''],
					['fileId' => 9002, 'name' => 'scan-balie-02.pdf', 'firstPage' => 4, 'pages' => 1, 'sourceRef' => '2026-0042'],
				],
			],
			$batch
		);
		$this->assertCount(1, $this->stored);
		$announced = array_map(
			static fn (IntakeDocumentReceivedEvent $event): array => [$event->getFileId(), $event->getFileName(), $event->getSubject(), $event->getSender(), $event->getSourceRef()],
			$this->dispatched
		);
		$this->assertSame(
			[
				[9001, 'scan-balie-01.pdf', 'scan-balie-01.pdf', 'balie', ''],
				[9002, 'scan-balie-02.pdf', 'scan-balie-02.pdf', 'balie', '2026-0042'],
			],
			$announced
		);

	}//end testASplitStoresAndAnnouncesExactlyThis()

	/**
	 * Every way a split fails stores the batch once, failed, with exactly this reason.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testEveryFailureStoresExactlyThisReason(): void {
		$cases = [
			'no reader' => [
				$this->service(texts: ['een'], readerAvailable: false),
				['uuid' => 'b', 'status' => 'failed', 'lastError' => 'This instance cannot read text off a scanned page, so the separator sheets in this batch could not be seen. Nothing was delivered.'],
			],
			'unreadable' => [
				$this->service(texts: ['een'], readFails: new \RuntimeException('not a PDF')),
				['uuid' => 'b', 'status' => 'failed', 'lastError' => 'not a PDF'],
			],
			'empty' => [
				$this->service(texts: []),
				['uuid' => 'b', 'pageCount' => 0, 'status' => 'failed', 'lastError' => 'The batch holds no pages.'],
			],
			'only separators' => [
				$this->service(texts: ['filinq:sep:v1:postkamer', 'filinq:sep:v1:postkamer']),
				['uuid' => 'b', 'pageCount' => 2, 'status' => 'failed', 'lastError' => 'Every page in this batch is a separator, so there is nothing between them to deliver.'],
			],
		];

		foreach ($cases as $name => [$service, $expected]) {
			$this->stored = [];
			$batch = $service->split(batch: ['uuid' => 'b'], profile: ['id' => 'p'], file: $this->batchFile(), target: $this->targetFolder());
			$this->assertSame($expected, $batch, $name);
			$this->assertSame([$expected], $this->stored, $name);
		}

	}//end testEveryFailureStoresExactlyThisReason()

	/**
	 * A segment that cannot be written fails the batch, naming the segment, and records no segments.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function testASegmentThatCannotBeWrittenFailsTheBatch(): void {
		$service = $this->service(texts: ['een', 'filinq:sep:v1:postkamer', 'twee']);
		$folder = $this->createMock(Folder::class);
		$folder->method('getNonExistingName')->willReturnArgument(0);
		$calls = 0;
		$folder->method('newFile')->willReturnCallback(
			function (string $name) use (&$calls): File {
				$calls++;
				if ($calls === 2) {
					throw new \RuntimeException('disk full');
				}

				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn(42);

				return $file;
			}
		);

		$batch = $service->split(batch: ['uuid' => 'b', 'scannerId' => 's'], profile: [], file: $this->batchFile(), target: $folder);

		$this->assertSame(['uuid' => 'b', 'scannerId' => 's', 'pageCount' => 3, 'status' => 'failed', 'lastError' => 'Segment 2 could not be written: disk full'], $batch);
		$this->assertCount(1, $this->dispatched);

	}//end testASegmentThatCannotBeWrittenFailsTheBatch()

	/**
	 * A batch with one v2 and one v1 separator: the original's scan is filed
	 * on the project record and recorded on the original; the other segment
	 * goes to the inbox as before (REQ-PAD-003).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-paper-archive-digitisation/specs/paper-archive-digitisation/spec.md#requirement-a-scan-of-an-original-is-filed-on-the-projects-record-req-pad-003
	 *
	 * @spec openspec/specs/paper-archive-digitisation/spec.md#scenario-a-scanned-box-lands-on-the-dossier
	 */
	public function testAV2SegmentIsFiledOnTheProjectAndAV1SegmentGoesToTheInbox(): void {
		$projectFiles = [];
		$projectFolder = $this->createMock(Folder::class);
		$projectFolder->method('getNonExistingName')->willReturnArgument(0);
		$projectFolder->method('newFile')->willReturnCallback(
			function (string $name, string $content) use (&$projectFiles): File {
				$projectFiles[] = $name;
				$file = $this->createMock(File::class);
				$file->method('getId')->willReturn(777);
				return $file;
			}
		);
		$place = ['original' => ['id' => 'po-1', 'shelfMark' => 'Doos 12 / 3'], 'project' => ['id' => 'prj-1', 'checkShare' => 10], 'folder' => $projectFolder];
		$originals = $this->createMock(PaperOriginalFiling::class);
		$originals->expects($this->once())->method('placeFor')->with('po-1')->willReturn($place);
		$originals->method('fileName')->willReturn('Doos 12 - 3.pdf');
		$originals->expects($this->once())->method('markScanned')
			->with($place, ['fileId' => 777, 'pages' => 2, 'batchId' => 'batch-1'])
			->willReturn(['id' => 'po-1', 'status' => 'scanned']);

		$service = $this->service(
			texts: ['filinq:sep:v2:archief:po:po-1', 'akte 1', 'akte 2', 'filinq:sep:v1:archief', 'brief'],
			originals: $originals
		);
		$batch = $service->split(
			batch: ['uuid' => 'batch-1', 'scannerId' => 'archief'],
			profile: ['id' => 'archief', 'separatorMode' => 'qr'],
			file: $this->batchFile(),
			target: $this->targetFolder()
		);

		$this->assertSame(['Doos 12 - 3.pdf'], $projectFiles);
		$this->assertCount(1, $this->written, 'only the v1 segment reaches the inbox folder');
		$this->assertCount(1, $this->dispatched, 'only the v1 segment is announced to the inbox');
		$this->assertSame('po:po-1', $batch['segments'][0]['sourceRef']);
		$this->assertSame('po-1', $batch['segments'][0]['paperOriginal']);
		$this->assertSame('scanned', $batch['segments'][0]['originalStatus']);
		$this->assertSame(2, $batch['segments'][0]['pages']);
		$this->assertArrayNotHasKey('paperOriginal', $batch['segments'][1]);
	}//end testAV2SegmentIsFiledOnTheProjectAndAV1SegmentGoesToTheInbox()

	/**
	 * An original that cannot be found, or no filing at all, leaves the segment in the inbox.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-paper-archive-digitisation/specs/paper-archive-digitisation/spec.md#requirement-a-scan-of-an-original-is-filed-on-the-projects-record-req-pad-003
	 */
	public function testAnOriginalThatCannotBePlacedGoesToTheInbox(): void {
		$originals = $this->createMock(PaperOriginalFiling::class);
		$originals->method('placeFor')->willReturn(null);
		$originals->expects($this->never())->method('markScanned');

		foreach ([$originals, null] as $filing) {
			$this->service(texts: ['filinq:sep:v2:archief:po:po-9', 'akte'], originals: $filing)->split(
				batch: ['uuid' => 'batch-1', 'scannerId' => 'archief'],
				profile: ['id' => 'archief', 'separatorMode' => 'qr'],
				file: $this->batchFile(),
				target: $this->targetFolder()
			);
		}

		$this->assertCount(2, $this->written);
		$this->assertCount(2, $this->dispatched);
	}//end testAnOriginalThatCannotBePlacedGoesToTheInbox()
	/**
	 * The batch file double sitting in the given folder.
	 *
	 * @param Folder $parent The folder it sits in.
	 *
	 * @return File The double.
	 */
	private function batchFileIn(Folder $parent): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn(4711);
		$file->method('getName')->willReturn('batch.pdf');
		$file->method('getContent')->willReturn('%PDF-1.4 fixture');
		$file->method('getParent')->willReturn($parent);

		return $file;

	}//end batchFileIn()

	/**
	 * A new batch is received once and then cut into its own folder.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md
	 */
	public function testTakeReceivesOnceAndSplits(): void {
		$service = $this->service(texts: ['aanvraag 1', 'aanvraag 2']);

		$batch = $service->take(
			file: $this->batchFileIn(parent: $this->targetFolder()),
			profile: ['id' => 'postkamer', 'separatorMode' => 'none']
		);

		$this->assertSame(expected: [4711], actual: $this->lookedUp);
		$this->assertCount(expectedCount: 2, haystack: $this->stored, message: 'received once, then stored split');
		$this->assertSame(expected: 'received', actual: $this->stored[0]['status']);
		$this->assertSame(expected: 4711, actual: $this->stored[0]['file']);
		$this->assertSame(expected: 'postkamer', actual: $this->stored[0]['scannerId']);
		$this->assertSame(expected: 'split', actual: $batch['status']);
		$this->assertSame(expected: 'batch-1', actual: $batch['uuid']);
		$this->assertCount(expectedCount: 1, haystack: $this->written);
		$this->assertCount(expectedCount: 1, haystack: $this->dispatched);
	}//end testTakeReceivesOnceAndSplits()

	/**
	 * A batch already stored for the file is cut from that record, not received again.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md
	 */
	public function testTakeReusesAStoredBatch(): void {
		$this->existing = ['uuid' => 'batch-7', 'file' => 4711, 'scannerId' => 'postkamer', 'status' => 'received'];
		$service = $this->service(texts: ['aanvraag 1']);

		$batch = $service->take(
			file: $this->batchFileIn(parent: $this->targetFolder()),
			profile: ['id' => 'postkamer', 'separatorMode' => 'none']
		);

		$this->assertCount(expectedCount: 1, haystack: $this->stored, message: 'only the split is stored; nothing is received');
		$this->assertSame(expected: 'batch-7', actual: $this->stored[0]['uuid']);
		$this->assertSame(expected: 'split', actual: $batch['status']);
		$this->assertSame(expected: 'batch-7', actual: $batch['uuid']);
	}//end testTakeReusesAStoredBatch()

	/**
	 * The batch stored for a file is read from the store, and a file without one answers null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md#requirement-filinq-accepts-only-what-it-stored-and-each-file-once-req-scw-002
	 */
	public function testStoredForAnswersTheStoredBatch(): void {
		$service = $this->service(texts: ['aanvraag 1']);
		$this->assertNull(actual: $service->storedFor(fileId: 4711));

		$this->existing = ['uuid' => 'batch-7', 'file' => 4711, 'status' => 'failed'];
		$this->assertSame(expected: 'batch-7', actual: $service->storedFor(fileId: 4711)['uuid'] ?? null);
		$this->assertCount(expectedCount: 0, haystack: $this->stored, message: 'reading the batch stores nothing');
	}//end testStoredForAnswersTheStoredBatch()

	/**
	 * A batch whose folder cannot be read is refused before anything is received or cut.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md
	 */
	public function testTakeReceivesNothingWhenTheFolderCannotBeRead(): void {
		$service = $this->service(texts: ['aanvraag 1']);
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn(4711);
		$file->method('getParent')->willThrowException(new \RuntimeException('no parent'));

		try {
			$service->take(file: $file, profile: ['id' => 'postkamer', 'separatorMode' => 'none']);
			$this->fail(message: 'a batch without a readable folder was taken');
		} catch (\RuntimeException $e) {
			$this->assertSame(expected: 'no parent', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->lookedUp);
		$this->assertSame(expected: [], actual: $this->stored);
		$this->assertSame(expected: [], actual: $this->dispatched);
	}//end testTakeReceivesNothingWhenTheFolderCannotBeRead()
}//end class
