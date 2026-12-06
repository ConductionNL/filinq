<?php

/**
 * Tests for PortalAddress.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/signing-turn-mail-carries-a-link/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use OCA\Filinq\Service\Signing\PortalAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Only an absolute http(s) address with a host is kept.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class PortalAddressTest extends TestCase {

	/**
	 * Values and what is kept of them.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function values(): array {
		return [
			'https' => ['https://portaal.example.nl/klant', 'https://portaal.example.nl/klant'],
			'http, trimmed' => ['  http://localhost:8080/portal  ', 'http://localhost:8080/portal'],
			'relative' => ['/portal/sign', ''],
			'javascript' => ['javascript:alert(1)', ''],
			'mailto' => ['mailto:a@x.nl', ''],
			'no host' => ['https:///path', ''],
			'whitespace inside' => ["https://portaal.example.nl/a\nb", ''],
			'too long' => ['https://portaal.example.nl/' . str_repeat('a', 2048), ''],
			'empty' => ['', ''],
			'not a string' => [['https://x.nl'], ''],
			'null' => [null, ''],
		];

	}//end values()

	/**
	 * What PortalAddress keeps.
	 *
	 * @param mixed  $value    The input.
	 * @param string $expected What is kept.
	 *
	 * @return void
	 */
	#[DataProvider('values')]
	public function testKeepsOnlyAnAbsoluteHttpAddress(mixed $value, string $expected): void {
		$this->assertSame(expected: $expected, actual: PortalAddress::of(value: $value));

	}//end testKeepsOnlyAnAbsoluteHttpAddress()
}//end class
