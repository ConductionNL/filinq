<?php

/**
 * Unit tests for the reminder fields SignerRecordWriter copies onto a signer record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\Signing\SignerEntries;
use OCA\Filinq\Service\Signing\SignerRecordWriter;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;

/**
 * The signer reminder is rendered from the signer record alone, so the writer
 * puts the request's document name and deadline on every record it saves.
 *
 * @covers \OCA\Filinq\Service\Signing\SignerRecordWriter
 * @uses \OCA\Filinq\Service\Signing\PortalAddress
 * @uses \OCA\Filinq\Service\Signing\RecipientRole
 * @uses \OCA\Filinq\Service\Signing\SignerEntries
 * @uses \OCA\Filinq\Service\Signing\SigningRecordReader
 *
 * @spec openspec/specs/document-signing/spec.md#requirement-a-pending-signer-is-reminded-until-they-sign-req-scr-001
 */
class SignerRecordWriterReminderFieldsTest extends TestCase {

	/**
	 * The records the writer saved, in order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $saved = [];

	/**
	 * Run persistSigners for two signers against a recording object service.
	 *
	 * @param array<string, mixed> $request The request being stored.
	 *
	 * @return void
	 */
	private function persist(array $request): void {
		$this->saved = [];
		$objects = $this->getMockBuilder(ObjectService::class)->disableOriginalConstructor()->getMock();
		$objects->method('saveObject')->willReturnCallback(
			function (array $object): array {
				$this->saved[] = $object;

				return ['id' => 'signer-'.$object['order']];
			}
		);

		$settings = $this->getMockBuilder(\OCA\Filinq\Service\SettingsService::class)->disableOriginalConstructor()->getMock();
		$settings->method('getObjectService')->willReturn($objects);
		$settings->method('resolveSignerRecordBinding')->willReturn(['register' => 'r', 'schema' => 's']);

		$entries = new SignerEntries(
			entries: [['userId' => 'alice', 'displayName' => 'Alice'], ['userId' => 'bob', 'displayName' => 'Bob']],
			prepared: ['fields' => [], 'links' => []]
		);
		(new SignerRecordWriter(settingsService: $settings, request: $request))->persistSigners(requestId: 'req-1', entries: $entries);
	}//end persist()

	/**
	 * Every signer record carries the document name and the deadline.
	 *
	 * @return void
	 */
	public function testEverySignerRecordCarriesTheDocumentNameAndDeadline(): void {
		$this->persist(request: ['documentName' => 'Lease.pdf', 'deadline' => '2027-01-15T12:00:00+00:00']);

		$this->assertCount(2, $this->saved);
		foreach ($this->saved as $record) {
			$this->assertSame('Lease.pdf', $record['documentName']);
			$this->assertSame('2027-01-15T12:00:00+00:00', $record['deadline']);
			$this->assertSame('PENDING', $record['status']);
		}
	}//end testEverySignerRecordCarriesTheDocumentNameAndDeadline()

	/**
	 * A request without a deadline leaves the field off the record.
	 *
	 * @return void
	 */
	public function testARequestWithoutADeadlineLeavesTheFieldOff(): void {
		$this->persist(request: ['documentName' => 'Lease.pdf']);

		$this->assertSame('Lease.pdf', $this->saved[0]['documentName']);
		$this->assertArrayNotHasKey('deadline', $this->saved[0]);
	}//end testARequestWithoutADeadlineLeavesTheFieldOff()
}//end class
