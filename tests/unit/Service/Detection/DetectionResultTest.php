<?php

/**
 * Unit tests for DetectionResult
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Detection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Detection;

use OCA\Filinq\Service\Detection\DetectionResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DetectionResult
 */
#[CoversClass(DetectionResult::class)]
class DetectionResultTest extends TestCase {

	/**
	 * The payload carries the provider, fallback flag and warning.
	 *
	 * @return void
	 */
	public function testToPayloadCarriesProviderFallbackAndWarning(): void {
		$result = new DetectionResult(entities: [['text' => 'Jan']], providerUsed: 'llm', warning: 'fell back');

		$this->assertSame(['text' => 'Jan'], $result->entities[0]);
		$this->assertSame(
			['detectionProvider' => 'llm', 'detectionFellBack' => true, 'detectionWarning' => 'fell back'],
			$result->toPayload()
		);
	}//end testToPayloadCarriesProviderFallbackAndWarning()

	/**
	 * The defaults are no fallback and no warning.
	 *
	 * @return void
	 */
	public function testDefaultsAreNoFallbackAndNoWarning(): void {
		$result = new DetectionResult(entities: [], providerUsed: 'default');

		$this->assertSame(
			['detectionProvider' => 'default', 'detectionFellBack' => false, 'detectionWarning' => null],
			$result->toPayload()
		);
	}//end testDefaultsAreNoFallbackAndNoWarning()
}//end class
