<?php

/**
 * Unit tests for MissingRecord.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller\Support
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

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use Exception;
use OCA\Filinq\Controller\Support\MissingRecord;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A not-found failure anywhere in the chain answers 404; anything else is
 * left to the caller's own failure answer.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(MissingRecord::class)]
class MissingRecordTest extends TestCase {

	/**
	 * OpenRegister's unknown-id failure answers 404 with the given message.
	 *
	 * @return void
	 */
	public function testDoesNotExistAnswers404(): void {
		$answer = (new MissingRecord())->answer(exception: new DoesNotExistException('Object not found'), message: 'Envelope not found');

		$this->assertNotNull($answer);
		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Envelope not found'], $answer->getData());

	}//end testDoesNotExistAnswers404()

	/**
	 * A not-found wrapped by a service still answers 404.
	 *
	 * @return void
	 */
	public function testWrappedNotFoundIsRecognised(): void {
		$wrapped = new RuntimeException('The batch could not be read', 0, new DoesNotExistException('gone'));
		$this->assertTrue((new MissingRecord())->isMissing(exception: $wrapped));

		$file = new RuntimeException('read failed', 0, new NotFoundException('no file'));
		$this->assertTrue((new MissingRecord())->isMissing(exception: $file));

	}//end testWrappedNotFoundIsRecognised()

	/**
	 * A failure carrying code 404 counts as not found.
	 *
	 * @return void
	 */
	public function testCode404IsRecognised(): void {
		$this->assertTrue((new MissingRecord())->isMissing(exception: new RuntimeException('File not found: 0', 404)));

	}//end testCode404IsRecognised()

	/**
	 * Any other failure gives no answer, so the caller keeps its 500.
	 *
	 * @return void
	 */
	public function testOtherFailuresGiveNoAnswer(): void {
		$failure = new RuntimeException('database down', 500, new Exception('connection refused'));

		$this->assertFalse((new MissingRecord())->isMissing(exception: $failure));
		$this->assertNull((new MissingRecord())->answer(exception: $failure));

	}//end testOtherFailuresGiveNoAnswer()
}//end class
