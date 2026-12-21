<?php

/**
 * Unit tests for the Service value carriers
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

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\BulkJobStatus;
use OCA\Filinq\Service\ConsentOfficers;
use OCA\Filinq\Service\Editing\DocumentKind;
use OCA\Filinq\Service\Editing\DocumentListing;
use OCA\Filinq\Service\OcrOptions;
use OCA\Filinq\Service\Pdfa3Job;
use OCA\Filinq\Service\ProhibitionMatchRun;
use OCA\Filinq\Service\ScanDelivery;
use OCA\Filinq\Service\SeparatorRule;
use OCA\Filinq\Kernel\SignerAcrMapping;
use OCP\Files\Folder;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for the small value carriers and constant tables of the Service namespace
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\BulkJobStatus
 * @covers \OCA\Filinq\Service\ConsentOfficers
 * @covers \OCA\Filinq\Service\Editing\DocumentKind
 * @covers \OCA\Filinq\Service\Editing\DocumentListing
 * @covers \OCA\Filinq\Service\OcrOptions
 * @covers \OCA\Filinq\Service\Pdfa3Job
 * @covers \OCA\Filinq\Service\ProhibitionMatchRun
 * @covers \OCA\Filinq\Service\ScanDelivery
 * @covers \OCA\Filinq\Service\SeparatorRule
 * @covers \OCA\Filinq\Kernel\SignerAcrMapping
 */
class ValueCarriersTest extends TestCase {

	/**
	 * A queued bulk job starts empty and counts the objects it was given.
	 *
	 * @return void
	 */
	public function testBulkJobStatusQueuedStartsEmpty(): void {
		$status = (new BulkJobStatus())->queued(['jobId' => 'j1', 'objectIds' => ['a', 'b', 'c'], 'options' => ['x' => 1]]);
		$this->assertSame(
			['jobId' => 'j1', 'status' => 'queued', 'total' => 3, 'completed' => 0, 'errors' => 0, 'results' => [], 'options' => ['x' => 1]],
			$status
		);
	}//end testBulkJobStatusQueuedStartsEmpty()

	/**
	 * The consent officers are the woo officers and the policy admins.
	 *
	 * @return void
	 */
	public function testConsentOfficerGroups(): void {
		$this->assertSame(['filinq-woo-officers', 'filinq-policy-admins'], ConsentOfficers::GROUPS);
	}//end testConsentOfficerGroups()

	/**
	 * Document kind keeps its predicate and formats.
	 *
	 * @return void
	 */
	public function testDocumentKindKeepsPredicateAndFormats(): void {
		$kind = new DocumentKind(static fn (string $m): bool => $m === 'application/pdf', 'pdf');
		$this->assertTrue(($kind->supports)('application/pdf'));
		$this->assertFalse(($kind->supports)('text/plain'));
		$this->assertSame('pdf', $kind->formats);
	}//end testDocumentKindKeepsPredicateAndFormats()

	/**
	 * Document listing keeps its keys and reader.
	 *
	 * @return void
	 */
	public function testDocumentListingKeepsKeysAndReader(): void {
		$listing = new DocumentListing('total', 'items', static fn (): array => ['x']);
		$this->assertSame('total', $listing->countKey);
		$this->assertSame('items', $listing->itemsKey);
		$this->assertSame(['x'], ($listing->read)());
	}//end testDocumentListingKeepsKeysAndReader()

	/**
	 * OCR options keep languages and dpi.
	 *
	 * @return void
	 */
	public function testOcrOptions(): void {
		$options = new OcrOptions('nld+eng', 300);
		$this->assertSame('nld+eng', $options->languages);
		$this->assertSame(300, $options->dpi);
	}//end testOcrOptions()

	/**
	 * A PDF/A-3 job defaults metadata, attachments and options to empty.
	 *
	 * @return void
	 */
	public function testPdfa3JobDefaultsToEmptyLists(): void {
		$job = new Pdfa3Job(static fn (): string => 'page', 12.5, 'Title');
		$this->assertSame('page', ($job->pageBuilder)());
		$this->assertSame(12.5, $job->deadline);
		$this->assertSame('Title', $job->defaultTitle);
		$this->assertSame([], $job->metadata);
		$this->assertSame([], $job->attachments);
		$this->assertSame([], $job->options);
	}//end testPdfa3JobDefaultsToEmptyLists()

	/**
	 * A prohibition match run starts open (not fail-closed) with no policy service.
	 *
	 * @return void
	 */
	public function testProhibitionMatchRunStartsOpen(): void {
		$run = new ProhibitionMatchRun();
		$this->assertNull($run->policyService);
		$this->assertFalse($run->failClosed);
	}//end testProhibitionMatchRunStartsOpen()

	/**
	 * A scan delivery defaults to no batch id.
	 *
	 * @return void
	 */
	public function testScanDeliveryDefaultsToNoBatch(): void {
		$folder = $this->createMock(Folder::class);
		$delivery = new ScanDelivery('scanner-1', $folder);
		$this->assertSame('scanner-1', $delivery->scannerId);
		$this->assertSame($folder, $delivery->target);
		$this->assertSame('', $delivery->batchId);
		$this->assertSame('b9', (new ScanDelivery('s', $folder, 'b9'))->batchId);
	}//end testScanDeliveryDefaultsToNoBatch()

	/**
	 * A separator rule keeps its mode and ink threshold.
	 *
	 * @return void
	 */
	public function testSeparatorRule(): void {
		$rule = new SeparatorRule('blank', 5);
		$this->assertSame('blank', $rule->mode);
		$this->assertSame(5, $rule->inkThreshold);
	}//end testSeparatorRule()

	/**
	 * Every default ACR maps to a known means and assurance level.
	 *
	 * @return void
	 */
	public function testSignerAcrMappingDefaultsAreWellFormed(): void {
		$this->assertCount(8, SignerAcrMapping::DEFAULT);
		foreach (SignerAcrMapping::DEFAULT as $acr => $entry) {
			$this->assertNotSame('', $acr);
			$this->assertContains($entry['means'], ['digid', 'eherkenning', 'idin']);
			$this->assertContains($entry['assurance'], ['low', 'substantial', 'high']);
		}

		$this->assertSame(
			['means' => 'idin', 'assurance' => 'substantial'],
			SignerAcrMapping::DEFAULT['urn:nl:idin:bank-verified']
		);
	}//end testSignerAcrMappingDefaultsAreWellFormed()
}//end class
