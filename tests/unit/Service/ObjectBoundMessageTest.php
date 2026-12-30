<?php

/**
 * Unit tests for ObjectBoundMessage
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

use OCA\Filinq\Service\ObjectBoundMessage;
use OCA\Filinq\Service\ObjectBoundMailTarget;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ObjectBoundMessage
 *
 * @covers \OCA\Filinq\Service\ObjectBoundMessage
 * @uses \OCA\Filinq\Service\ObjectBoundMailTarget
 */
class ObjectBoundMessageTest extends TestCase {

	/**
	 * The message keeps subject and body apart and holds the target it was given.
	 *
	 * @return void
	 */
	public function testItKeepsItsSubjectBodyAndObject(): void {
		$target  = new ObjectBoundMailTarget(uuid: 'u-2', register: 'filinq', schema: 'request');
		$message = new ObjectBoundMessage(subject: 'Ontvangstbevestiging', body: 'Wij hebben uw bezwaar ontvangen.', object: $target);

		$this->assertSame('Ontvangstbevestiging', $message->subject);
		$this->assertSame('Wij hebben uw bezwaar ontvangen.', $message->body);
		$this->assertSame($target, $message->object);
		$this->assertSame('u-2', $message->object->uuid);
	}//end testItKeepsItsSubjectBodyAndObject()
}//end class
