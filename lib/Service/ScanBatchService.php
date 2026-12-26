<?php

/**
 * Scan Batch Service
 *
 * A scanner delivers one PDF per batch. This cuts it at the separator sheets
 * filinq printed and hands every segment to the intake inbox as its own
 * document.
 *
 * It ASSIGNS NOTHING. A separator that names a case number puts that number on
 * the intake document as its `sourceRef`, and the inbox offers it to the clerk;
 * the clerk decides. A splitter that filed documents on the strength of a
 * number somebody wrote on a sheet would file them on a typo just as readily.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\Filinq\Event\IntakeDocumentReceivedEvent;
use OCA\Filinq\Event\Support\IntakeArrival;
use OCA\Filinq\Exception\ScanSplitFailedException;
use OCA\Filinq\Kernel\Contracts\ScanBatchServiceInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Receives a scanned batch and cuts it into documents.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Cutting a batch needs the
 * profile, the separator reader, the page reader, the store and the file tree,
 * and each is already its own class. The coupling is the composition, not a
 * class doing several jobs; splitting it further would only move the same five
 * collaborators behind a sixth.
 */
class ScanBatchService implements ScanBatchServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param ScanBatchRepository $batches The batch store.
	 * @param ScanPageReader $pages Reads the batch page by page.
	 * @param SeparatorSheetService $separators Knows what a separator says.
	 * @param PdfDocumentFactory $documents Assembles each segment.
	 * @param IEventDispatcher $events Where every segment is announced.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param PaperOriginalFiling|null $originals Files the scan of a paper original on its project's record.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ScanBatchRepository $batches,
		private readonly ScanPageReader $pages,
		private readonly SeparatorSheetService $separators,
		private readonly PdfDocumentFactory $documents,
		private readonly IEventDispatcher $events,
		private readonly LoggerInterface $logger,
		private readonly ?PaperOriginalFiling $originals = null,
	) {

	}//end __construct()

	/**
	 * Take in one batch a scanner delivered.
	 *
	 * @param File $file The PDF the scanner wrote.
	 * @param array<string, mixed> $profile The scan profile whose folder it landed in.
	 *
	 * @return array<string, mixed> The stored batch, in `received`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function receive(File $file, array $profile): array {
		return $this->batches->save(
			batch: [
				'file' => $file->getId(),
				'scannerId' => (string)($profile['id'] ?? ''),
				'receivedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
				'separatorMode' => $this->mode(profile: $profile),
				'status' => self::STATUS_RECEIVED,
			]
		);

	}//end receive()

	/**
	 * Take one batch in and cut it: receive it when it is new, then split it into its own folder.
	 *
	 * The one intake path every caller goes through, the split route and a
	 * watched folder alike. A batch already stored for the file is cut again
	 * from that record, so the same scan is never received twice.
	 *
	 * @param File $file The PDF the scanner wrote.
	 * @param array<string, mixed> $profile The scan profile to cut it with.
	 *
	 * @return array<string, mixed> The batch, `split` or `failed`.
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md
	 */
	public function take(File $file, array $profile): array {
		// Asked first: a node that cannot name its folder throws here, before
		// anything is received, so a batch is never stored without a place to cut it to.
		$target = $file->getParent();

		$batch = $this->storedFor(fileId: (int)$file->getId());
		if ($batch === null) {
			$batch = $this->receive(file: $file, profile: $profile);
		}

		return $this->split(batch: $batch, profile: $profile, file: $file, target: $target);
	}//end take()

	/**
	 * The batch already stored for a file, whatever state it is in.
	 *
	 * @param int $fileId The Nextcloud file id of the batch PDF.
	 *
	 * @return array<string, mixed>|null The batch, or null when the file is none.
	 *
	 * @spec openspec/changes/archive/2026-11-28-scan-intake-from-a-watched-folder/specs/scan-intake/spec.md#requirement-filinq-accepts-only-what-it-stored-and-each-file-once-req-scw-002
	 */
	public function storedFor(int $fileId): ?array {
		return $this->batches->findByFile(fileId: $fileId);
	}//end storedFor()

	/**
	 * Cut one batch into documents and announce every one of them.
	 *
	 * @param array<string, mixed> $batch The batch, as received.
	 * @param array<string, mixed> $profile The scan profile.
	 * @param File $file The batch file.
	 * @param Folder $target The folder the segments are written to.
	 *
	 * @return array<string, mixed> The batch, `split` or `failed`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function split(array $batch, array $profile, File $file, Folder $target): array {
		$mode = $this->mode(profile: $profile);

		try {
			$pages = $this->readPages(file: $file, mode: $mode);
			$batch['pageCount'] = count($pages);
			$segments = $this->segmentsOf(pages: $pages, mode: $mode, profile: $profile);
			$this->requireSegments(pages: $pages, segments: $segments);
			$delivery = new ScanDelivery(
				scannerId: (string)($batch['scannerId'] ?? ($profile['id'] ?? '')),
				target: $target,
				batchId: (string)($batch['uuid'] ?? '')
			);
			$batch['segments'] = $this->deliverAll(segments: $segments, delivery: $delivery);
		} catch (ScanSplitFailedException $e) {
			return $this->fail(batch: $batch, reason: $e->getMessage());
		}

		$batch['status'] = self::STATUS_SPLIT;

		return $this->batches->save(batch: $batch, uuid: (string)($batch['uuid'] ?? ''));
	}//end split()

	/**
	 * Read the batch page by page.
	 *
	 * @param File $file The batch file.
	 * @param string $mode The separator mode.
	 *
	 * @return array<int, string> The pages, in order.
	 *
	 * @throws ScanSplitFailedException When no page can be read, or separators cannot be seen in QR mode.
	 */
	private function readPages(File $file, string $mode): array {
		if ($mode === self::MODE_QR && $this->pages->isAvailable() === false) {
			// FAIL, do not deliver. Without a reader every page reads empty,
			// every separator goes unseen, and a forty-page batch would arrive
			// as one document that nobody has any reason to look at twice.
			throw new ScanSplitFailedException(
				message: 'This instance cannot read text off a scanned page, so the separator sheets in this batch could not be seen. Nothing was delivered.'
			);
		}

		try {
			return $this->pages->pages(batch: (string)$file->getContent());
		} catch (Throwable $e) {
			throw new ScanSplitFailedException(message: $e->getMessage(), code: 0, previous: $e);
		}

	}//end readPages()

	/**
	 * Refuse a batch without pages, or one with nothing between its separators.
	 *
	 * @param array<int, string> $pages The pages.
	 * @param array<int, array<string, mixed>> $segments The segments cut from them.
	 *
	 * @return void
	 *
	 * @throws ScanSplitFailedException When there is nothing to deliver.
	 */
	private function requireSegments(array $pages, array $segments): void {
		if ($pages === []) {
			throw new ScanSplitFailedException(message: 'The batch holds no pages.');
		}

		if ($segments === []) {
			throw new ScanSplitFailedException(message: 'Every page in this batch is a separator, so there is nothing between them to deliver.');
		}

	}//end requireSegments()

	/**
	 * Write and announce every segment, in order.
	 *
	 * @param array<int, array<string, mixed>> $segments The segments.
	 * @param ScanDelivery $delivery The scanner and the target folder.
	 *
	 * @return array<int, array<string, mixed>> What the batch records about each segment.
	 *
	 * @throws ScanSplitFailedException When a segment cannot be written; it names the segment.
	 */
	private function deliverAll(array $segments, ScanDelivery $delivery): array {
		$written = [];
		foreach ($segments as $index => $segment) {
			try {
				$written[] = $this->deliver(segment: $segment + ['position' => $index], delivery: $delivery);
			} catch (Throwable $e) {
				throw new ScanSplitFailedException(
					message: 'Segment ' . ($index + 1) . ' could not be written: ' . $e->getMessage(),
					code: 0,
					previous: $e
				);
			}
		}

		return $written;
	}//end deliverAll()

	/**
	 * Cut a list of pages into segments at the separators.
	 *
	 * A separator belongs to NEITHER side: it is a sheet of paper somebody put
	 * in the stack, not part of the document before it or after it. A run of
	 * separators with nothing between them produces no empty segment.
	 *
	 * @param array<int, string> $pages The pages, in order.
	 * @param string $mode The separator mode.
	 * @param array<string, mixed> $profile The scan profile.
	 *
	 * @return array<int, array<string, mixed>> The segments, each with its pages and the case its separator named.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	public function segmentsOf(array $pages, string $mode, array $profile): array {
		if ($mode === self::MODE_NONE) {
			// One document per batch: no page is read as a separator, so a
			// blank or unreadable page stays inside the document.
			return $this->wholeBatch(pages: $pages);
		}

		$rule = new SeparatorRule(mode: $mode, inkThreshold: (int)($profile['inkThreshold'] ?? 4096));

		return $this->cutSegments(pages: $pages, rule: $rule);
	}//end segmentsOf()

	/**
	 * Cut the pages into segments at every separator page.
	 *
	 * @param array<int, string> $pages The pages, in order.
	 * @param SeparatorRule      $rule  What counts as a separator.
	 *
	 * @return array<int, array<string, mixed>> The segments, each with its pages and the case its separator named.
	 */
	private function cutSegments(array $pages, SeparatorRule $rule): array {
		$segments = [];
		$current = $this->openSegment(firstPage: 1, caseNumber: '');

		foreach ($pages as $index => $page) {
			$separator = $this->separatorOf(page: $page, rule: $rule);
			if ($separator === null) {
				$current = $this->appended(segment: $current, entry: [$index => $page]);
				continue;
			}

			$segments = $this->closed(segments: $segments, segment: $current);
			$current = $this->openSegment(firstPage: ($index + 2), caseNumber: $separator);
		}

		return $this->closed(segments: $segments, segment: $current);
	}//end cutSegments()

	/**
	 * A segment with no pages yet.
	 *
	 * @param int    $firstPage  The page number its first page will have.
	 * @param string $caseNumber The case its separator named, or empty.
	 *
	 * @return array<string, mixed> The empty segment.
	 */
	private function openSegment(int $firstPage, string $caseNumber): array {
		return ['pages' => [], 'firstPage' => $firstPage, 'caseNumber' => $caseNumber];
	}//end openSegment()

	/**
	 * The segment with one more page, which fixes its first page number when it was empty.
	 *
	 * @param array<string, mixed> $segment The segment.
	 * @param array<int, string>   $entry   The page, keyed by its zero-based index.
	 *
	 * @return array<string, mixed> The segment with the page added.
	 */
	private function appended(array $segment, array $entry): array {
		if ($segment['pages'] === []) {
			$segment['firstPage'] = ((int)array_key_first($entry) + 1);
		}

		$segment['pages'][] = reset($entry);
		return $segment;
	}//end appended()

	/**
	 * The segments with this one added, unless it holds no pages.
	 *
	 * @param array<int, array<string, mixed>> $segments The segments so far.
	 * @param array<string, mixed>             $segment  The segment to close.
	 *
	 * @return array<int, array<string, mixed>> The segments.
	 */
	private function closed(array $segments, array $segment): array {
		if ($segment['pages'] !== []) {
			$segments[] = $segment;
		}

		return $segments;
	}//end closed()

	/**
	 * The whole batch as one segment, for a profile that does not cut.
	 *
	 * @param array<int, string> $pages The batch's pages.
	 *
	 * @return array<int, array{pages: array<int, string>, firstPage: int, caseNumber: string}> One segment, or none for an empty batch.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md#requirement-a-scanner-profile-is-saved-per-source-and-reused-req-sci-05
	 */
	private function wholeBatch(array $pages): array {
		if ($pages === []) {
			return [];
		}

		return [['pages' => array_values($pages), 'firstPage' => 1, 'caseNumber' => '']];

	}//end wholeBatch()

	/**
	 * What one page is: a separator naming a case, a separator naming none, or
	 * an ordinary page.
	 *
	 * @param string $page The page as PDF bytes.
	 * @param SeparatorRule $rule The separator mode and ink threshold.
	 *
	 * @return string|null The case number the separator named, an empty string when it named none, or null for an ordinary page.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	private function separatorOf(string $page, SeparatorRule $rule): ?string {
		if ($rule->mode === self::MODE_BLANK) {
			if ($this->pages->weight(page: $page) > $rule->inkThreshold) {
				return null;
			}

			if (trim($this->pages->text(page: $page)) !== '') {
				return null;
			}

			return '';
		}

		return $this->separators->readPayload(payload: $this->pages->text(page: $page));
	}//end separatorOf()

	/**
	 * Write one segment and announce it to the intake inbox.
	 *
	 * @param array<string, mixed> $segment The segment, with its `position` in the batch from 0.
	 * @param ScanDelivery $delivery The scanner and the folder it is written to.
	 *
	 * @return array<string, mixed> What the batch records about this segment.
	 *
	 * @throws RuntimeException When the segment cannot be assembled or written.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	private function deliver(array $segment, ScanDelivery $delivery): array {
		$place = $this->placeOf(segment: $segment);
		if ($place !== null) {
			return $this->deliverOriginal(segment: $segment, delivery: $delivery, place: $place);
		}

		$scannerId = $delivery->scannerId;
		$name = $delivery->target->getNonExistingName(
			sprintf('scan-%s-%02d.pdf', $scannerId, ($segment['position'] + 1))
		);
		$file = $delivery->target->newFile($name, $this->assemble(segment: $segment));

		// The event carries the case number the SEPARATOR named, as a source
		// reference. It is a suggestion for the clerk, never an assignment.
		$this->events->dispatchTyped(
			new IntakeDocumentReceivedEvent(
				channel: IntakeDocumentReceivedEvent::CHANNEL_SCAN,
				fileId: $file->getId(),
				fileName: $name,
				subject: $name,
				sender: $scannerId,
				arrival: new IntakeArrival(sourceRef: (string)($segment['caseNumber'] ?? ''))
			)
		);

		return $this->delivered(segment: $segment, stored: ['scannerId' => $scannerId, 'fileId' => $file->getId(), 'name' => $name]);

	}//end deliver()

	/**
	 * Log a delivered segment and say what the batch records about it.
	 *
	 * @param array<string, mixed> $segment The segment.
	 * @param array<string, mixed> $stored  The scanner id, the written file's id and its name.
	 *
	 * @return array<string, mixed> What the batch records about this segment.
	 */
	private function delivered(array $segment, array $stored): array {
		$this->logDelivered(stored: $stored, pages: count($segment['pages']));

		return [
			'fileId' => $stored['fileId'],
			'name' => $stored['name'],
			'firstPage' => (int)($segment['firstPage'] ?? 0),
			'pages' => count($segment['pages']),
			'sourceRef' => (string)($segment['caseNumber'] ?? ''),
		];
	}//end delivered()

	/**
	 * Log that a segment of a scanned batch reached the intake inbox.
	 *
	 * @param array<string, mixed> $stored The scanner id, the written file's id and its name.
	 * @param int                  $pages  How many pages the segment holds.
	 *
	 * @return void
	 */
	private function logDelivered(array $stored, int $pages): void {
		$this->logger->info(
			message: '[ScanBatchService] a segment of a scanned batch reached the intake inbox',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'scannerId' => $stored['scannerId'],
				'fileId' => $stored['fileId'],
				'pages' => $pages,
			]
		);
	}//end logDelivered()

	/**
	 * The segment's pages as one PDF.
	 *
	 * @param array<string, mixed> $segment The segment.
	 *
	 * @return string The PDF bytes.
	 */
	private function assemble(array $segment): string {
		$document = $this->documents->create();
		foreach ($segment['pages'] as $page) {
			$this->documents->appendPages(document: $document, pdf: $page);
		}

		return $this->documents->output(document: $document);

	}//end assemble()

	/**
	 * Where the scan of the paper original a segment's separator named is
	 * filed, or null for a segment that goes to the inbox: one whose
	 * separator named a case or nothing, or an original that cannot be found.
	 *
	 * @param array<string, mixed> $segment The segment.
	 *
	 * @return array{original: array<string, mixed>, project: array<string, mixed>, folder: \OCP\Files\Folder}|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-paper-archive-digitisation/specs/paper-archive-digitisation/spec.md#requirement-a-scan-of-an-original-is-filed-on-the-projects-record-req-pad-003
	 */
	private function placeOf(array $segment): ?array {
		$reference = (string)($segment['caseNumber'] ?? '');
		if ($this->originals === null || str_starts_with($reference, SeparatorSheetService::ORIGINAL_MARKER) === false) {
			return null;
		}

		return $this->originals->placeFor(originalId: substr($reference, strlen(SeparatorSheetService::ORIGINAL_MARKER)));

	}//end placeOf()

	/**
	 * File the scan of a paper original on its project's record and record
	 * it on the original; it does not pass the intake inbox (design D3).
	 *
	 * @param array<string, mixed> $segment  The segment, with its `position`.
	 * @param ScanDelivery         $delivery The scanner and the batch.
	 * @param array{original: array<string, mixed>, project: array<string, mixed>, folder: \OCP\Files\Folder} $place Where it goes.
	 *
	 * @return array<string, mixed> What the batch records about this segment.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-paper-archive-digitisation/specs/paper-archive-digitisation/spec.md#requirement-a-scan-of-an-original-is-filed-on-the-projects-record-req-pad-003
	 */
	private function deliverOriginal(array $segment, ScanDelivery $delivery, array $place): array {
		$name = $place['folder']->getNonExistingName($this->originals->fileName(original: $place['original']));
		$file = $place['folder']->newFile($name, $this->assemble(segment: $segment));
		$original = $this->originals->markScanned(
			place: $place,
			scan: ['fileId' => (int)$file->getId(), 'pages' => count($segment['pages']), 'batchId' => $delivery->batchId]
		);

		$this->logger->info(
			message: '[ScanBatchService] the scan of a paper original was filed on its project record',
			context: ['scannerId' => $delivery->scannerId, 'fileId' => $file->getId(), 'pages' => count($segment['pages'])]
		);

		return [
			'fileId' => $file->getId(),
			'name' => $name,
			'firstPage' => (int)($segment['firstPage'] ?? 0),
			'pages' => count($segment['pages']),
			'sourceRef' => (string)($segment['caseNumber'] ?? ''),
			'paperOriginal' => (string)($place['original']['id'] ?? ''),
			'originalStatus' => (string)($original['status'] ?? ''),
		];

	}//end deliverOriginal()

	/**
	 * Stop a batch, saying why, having delivered nothing.
	 *
	 * @param array<string, mixed> $batch The batch as it stands.
	 * @param string $reason What went wrong.
	 *
	 * @return array<string, mixed> The failed batch.
	 *
	 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/specs/scan-intake/spec.md
	 */
	private function fail(array $batch, string $reason): array {
		$uuid = (string)($batch['uuid'] ?? '');
		$batch['status'] = self::STATUS_FAILED;
		$batch['lastError'] = $reason;

		$this->logger->error(
			message: '[ScanBatchService] a scanned batch could not be cut, and nothing was delivered',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $uuid, 'reason' => $reason]
		);

		return $this->batches->save(batch: $batch, uuid: $uuid);
	}//end fail()

	/**
	 * The separator mode one profile asks for.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string The mode.
	 *
	 * @spec exclude Reads one declared value with a default.
	 */
	private function mode(array $profile): string {
		$mode = (string)($profile['separatorMode'] ?? self::MODE_QR);
		if ($mode === self::MODE_BLANK || $mode === self::MODE_NONE) {
			return $mode;
		}

		return self::MODE_QR;
	}//end mode()
}//end class
