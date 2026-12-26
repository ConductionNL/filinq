<?php

/**
 * Unit tests for ObjectBoundMailTarget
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

use OCA\Filinq\Service\ObjectBoundMailTarget;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ObjectBoundMailTarget
 *
 * @covers \OCA\Filinq\Service\ObjectBoundMailTarget
 */
class ObjectBoundMailTargetTest extends TestCase {

	/**
	 * The target keeps the uuid, register and schema of the object, in their own fields.
	 *
	 * @return void
	 */
	public function testItKeepsTheObjectItNames(): void {
		$target = new ObjectBoundMailTarget(uuid: 'u-1', register: 'filinq', schema: 'request');

		$this->assertSame('u-1', $target->uuid);
		$this->assertSame('filinq', $target->register);
		$this->assertSame('request', $target->schema);
	}//end testItKeepsTheObjectItNames()
}//end class
