<?php

/**
 * What a generation hands to the case-system delivery.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\CaseSystemDeliveryService;
use OCA\Filinq\Service\DeliveryRequestReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeliveryRequestReader::class)]
class DeliveryRequestReaderTest extends TestCase {

	/**
	 * A document that was not stored is refused first, whatever its row says.
	 *
	 * @return void
	 */
	public function testAnUnstoredDocumentIsRefusedAsNotStored(): void {
		$reader = new DeliveryRequestReader();

		$this->assertSame(
			expected: CaseSystemDeliveryService::NOT_STORED,
			actual: $reader->refusalOf(stored: [], document: ['id' => 'doc-1'])
		);
	}//end testAnUnstoredDocumentIsRefusedAsNotStored()

	/**
	 * A stored file without a recorded row is refused as unrecorded.
	 *
	 * @return void
	 */
	public function testAStoredDocumentWithoutARowIsRefusedAsUnrecorded(): void {
		$reader = new DeliveryRequestReader();

		$this->assertSame(
			expected: CaseSystemDeliveryService::NO_RECORD,
			actual: $reader->refusalOf(stored: ['fileId' => 12], document: ['id' => ''])
		);
	}//end testAStoredDocumentWithoutARowIsRefusedAsUnrecorded()

	/**
	 * A stored and recorded document has no refusal.
	 *
	 * @return void
	 */
	public function testAStoredAndRecordedDocumentIsNotRefused(): void {
		$reader = new DeliveryRequestReader();

		$this->assertNull(actual: $reader->refusalOf(stored: ['fileId' => 12], document: ['id' => 'doc-1']));
	}//end testAStoredAndRecordedDocumentIsNotRefused()

	/**
	 * The override is the case-system entry of the output options, and only when it is an array.
	 *
	 * @return void
	 */
	public function testTheOverrideIsTheCaseSystemEntryWhenItIsAnArray(): void {
		$reader = new DeliveryRequestReader();

		$this->assertSame(
			expected: ['destinationId' => 'd-1'],
			actual: $reader->overrideOf(options: ['output' => ['caseSystem' => ['destinationId' => 'd-1']]])
		);
		$this->assertNull(actual: $reader->overrideOf(options: ['output' => ['caseSystem' => true]]));
		$this->assertNull(actual: $reader->overrideOf(options: []));
	}//end testTheOverrideIsTheCaseSystemEntryWhenItIsAnArray()
}//end class
