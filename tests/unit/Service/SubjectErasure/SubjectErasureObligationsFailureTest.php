<?php

/**
 * Unit tests for the read failures of SubjectErasureObligations.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\SubjectErasure
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-4.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\SubjectErasure;

use OCA\Filinq\Service\FinalDocumentRepository;
use OCA\Filinq\Service\LegalHold\LegalHoldCaseRepository;
use OCA\Filinq\Service\LegalHold\LegalHoldFileFreeze;
use OCA\Filinq\Service\LegalHold\LegalHoldRecordFreeze;
use OCA\Filinq\Service\SubjectErasure\SubjectErasureObligations;
use OCA\Filinq\Service\SubjectErasure\SubjectErasureRecordStanding;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Every read that fails makes the document unerasable or held, never erasable.
 */
#[CoversClass(SubjectErasureObligations::class)]
class SubjectErasureObligationsFailureTest extends TestCase {

	/**
	 * Unreadable hold register, finalisation record and node lookup each fail closed.
	 *
	 * @return void
	 */
	public function testEveryUnreadableSourceFailsClosed(): void {
		$file = $this->createMock(File::class);
		$file->method('getName')->willReturn('aanvraag.txt');
		$file->method('isUpdateable')->willReturn(true);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getFirstNodeById')->willReturnCallback(
			static function (int $id) use ($file): File {
				if ($id === 11) {
					return $file;
				}

				throw new RuntimeException('storage offline');
			}
		);

		$holdCases = $this->createMock(LegalHoldCaseRepository::class);
		$holdCases->method('search')->willThrowException(new RuntimeException('register down'));
		$finals = $this->createMock(FinalDocumentRepository::class);
		$finals->method('findCurrent')->willThrowException(new RuntimeException('register down'));
		$records = $this->createMock(SubjectErasureRecordStanding::class);
		$records->method('forFile')->willReturn(['legal_hold' => false, 'retention' => null]);

		$obligations = new SubjectErasureObligations(
			$root,
			$holdCases,
			$finals,
			$this->createMock(LegalHoldRecordFreeze::class),
			$this->createMock(LegalHoldFileFreeze::class),
			$records
		);

		$documents = array_column(
			$obligations->assess(
				located: [
					['fileId' => 11, 'occurrences' => 1, 'values' => ['Jan']],
					['fileId' => 66, 'occurrences' => 2, 'values' => ['Jan']],
				]
			),
			null,
			'id'
		);

		$held = 'the hold register could not be read, so every document counts as held';
		$this->assertSame('The finalisation record of this document could not be read.', $documents['11']['unreadable']);
		$this->assertFalse($documents['11']['finalVersion']);
		$this->assertSame($held, $documents['11']['legal_hold']);
		$this->assertSame('The file no longer exists.', $documents['66']['unreadable']);
		$this->assertSame($held, $documents['66']['legal_hold']);
		$this->assertNull($obligations->file(fileId: 66));

	}//end testEveryUnreadableSourceFailsClosed()
}//end class
