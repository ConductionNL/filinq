<?php

/**
 * Unit tests for the failure SofficeCommand builds when soffice exits non-zero.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Conversion
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Conversion;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\Conversion\SofficeCommand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The exception a failed soffice run turns into.
 */
#[CoversClass(SofficeCommand::class)]
#[UsesClass(ConversionFailedException::class)]
class SofficeCommandFailureTest extends TestCase {

	/**
	 * The message and the single attempt record both carry the backend and the exit code.
	 *
	 * @return void
	 */
	public function testFailureNamesTheExitCodeAndTheBackend(): void {
		$command = new SofficeCommand(binary: '/usr/bin/soffice', timeout: 30);

		$failure = $command->failure(backend: 'libreoffice-headless', exitCode: 77);

		self::assertSame('soffice exited with code 77.', $failure->getMessage());
		self::assertSame(
			[
				[
					'name' => 'libreoffice-headless',
					'available' => true,
					'supports' => true,
					'reason' => 'soffice non-zero exit: 77',
				],
			],
			$failure->getAttempts()
		);
	}//end testFailureNamesTheExitCodeAndTheBackend()
}//end class
