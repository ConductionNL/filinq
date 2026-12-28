<?php

/**
 * Legal Hold Fan Out Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\LegalHold
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\LegalHold;

use DateTime;
use OCA\Filinq\Service\LegalHold\LegalHoldFanOut;
use OCA\Filinq\Service\LegalHold\LegalHoldFileFreeze;
use OCA\Filinq\Service\LegalHold\LegalHoldRecordFreeze;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * One reference's freeze and release report failures per half instead of throwing.
 */
#[CoversClass(LegalHoldFanOut::class)]
class LegalHoldFanOutTest extends TestCase {

	/**
	 * The record half.
	 *
	 * @var LegalHoldRecordFreeze&MockObject
	 */
	private LegalHoldRecordFreeze&MockObject $records;

	/**
	 * The file half.
	 *
	 * @var LegalHoldFileFreeze&MockObject
	 */
	private LegalHoldFileFreeze&MockObject $files;

	/**
	 * The fan-out under test.
	 *
	 * @var LegalHoldFanOut
	 */
	private LegalHoldFanOut $fanOut;

	/**
	 * Build the fan-out over mocked halves and a fixed clock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->records = $this->createMock(LegalHoldRecordFreeze::class);
		$this->files = $this->createMock(LegalHoldFileFreeze::class);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-01T10:00:00+00:00'));
		$this->fanOut = new LegalHoldFanOut(records: $this->records, files: $this->files, time: $time);
	}//end setUp()

	/**
	 * A record that cannot be loaded fails the freeze with the cause and locks no file.
	 *
	 * @return void
	 */
	public function testAFreezeOfAnUnloadableRecordReportsTheCause(): void {
		$this->records->method('load')->willThrowException(new RuntimeException('db down'));
		$this->files->expects(self::never())->method('lock');

		$result = $this->fanOut->freeze(ref: 'r-1', kind: 'document', caseUuid: 'case-1');

		self::assertSame('', $result['owner']);
		self::assertSame('failed', $result['entry']['record']);
		self::assertSame('db down', $result['entry']['recordError']);
		self::assertSame('2026-12-01T10:00:00+00:00', $result['entry']['at']);
	}//end testAFreezeOfAnUnloadableRecordReportsTheCause()

	/**
	 * A record that cannot be loaded fails the release with the cause and unlocks no file.
	 *
	 * @return void
	 */
	public function testAReleaseOfAnUnloadableRecordReportsTheCause(): void {
		$this->records->method('load')->willThrowException(new RuntimeException(str_repeat('x', 600)));
		$this->files->expects(self::never())->method('unlock');

		$result = $this->fanOut->unfreeze(ref: 'r-1', kind: 'document', survivorUuid: null, releaseReason: 'done');

		self::assertSame('failed', $result['entry']['record']);
		self::assertSame(500, mb_strlen($result['entry']['recordError']));
	}//end testAReleaseOfAnUnloadableRecordReportsTheCause()

	/**
	 * A refused record release is reported, the files are still unlocked, and an owner-less entity has no owner.
	 *
	 * @return void
	 */
	public function testARefusedReleaseStillUnlocksTheFiles(): void {
		$entity = new \stdClass();
		$this->records->method('load')->willReturn($entity);
		$this->records->method('release')->willThrowException(new RuntimeException('locked'));
		$this->files->expects(self::once())->method('unlock')->with($entity, 'case-2')->willReturn(['file' => 'released']);

		$result = $this->fanOut->unfreeze(ref: 'r-1', kind: 'document', survivorUuid: 'case-2', releaseReason: 'done');

		self::assertSame('failed', $result['entry']['record']);
		self::assertSame('locked', $result['entry']['recordError']);
		self::assertSame('released', $result['entry']['file']);
		self::assertSame('', $result['owner']);
	}//end testARefusedReleaseStillUnlocksTheFiles()
}//end class
