<?php

/**
 * Unit tests for EmlTemplateLoader: templates load from the template root only.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\EmlTemplateLoader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A shipped template loads; a missing one or a path out of the root is refused.
 */
#[CoversClass(EmlTemplateLoader::class)]
class EmlTemplateLoaderTest extends TestCase {

	/**
	 * A shipped template loads with its bytes.
	 *
	 * @return void
	 */
	public function testAShippedTemplateLoads(): void {
		$expected = (string) file_get_contents(__DIR__ . '/../../../lib/Resources/templates/eml/email_envelope.twig');

		$this->assertSame($expected, (new EmlTemplateLoader())->load(name: 'eml/email_envelope.twig'));
	}//end testAShippedTemplateLoads()

	/**
	 * Names that are missing or leave the template root are refused.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function refused(): array {
		return [
			'missing' => ['eml/no-such.twig'],
			'out of the root' => ['../../../composer.json'],
		];
	}//end refused()

	/**
	 * A missing template, or one outside the root, is refused by name.
	 *
	 * @param string $name The template name.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('refused')]
	public function testMissingOrEscapingNamesAreRefused(string $name): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Template not found or outside template root: ' . $name);

		(new EmlTemplateLoader())->load(name: $name);
	}//end testMissingOrEscapingNamesAreRefused()
}//end class
