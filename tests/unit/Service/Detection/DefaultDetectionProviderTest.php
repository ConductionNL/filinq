<?php

/**
 * Tests for DefaultDetectionProvider: OpenRegister's own detection, unchanged.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Detection
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/llm-entity-detection-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Detection;

use OCA\Filinq\Service\Detection\DefaultDetectionProvider;
use OCA\Filinq\Service\Detection\DetectionMode;
use OCA\Filinq\Service\Detection\DetectionRequest;
use OCA\Filinq\Service\Detection\DetectionResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DefaultDetectionProvider::class)]
#[UsesClass(DetectionRequest::class)]
#[UsesClass(DetectionResult::class)]
class DefaultDetectionProviderTest extends TestCase {

	/**
	 * Default provider reproduces current detection: it adds and drops nothing,
	 * so the entities read back are exactly those OpenRegister's own path wrote.
	 *
	 * @return void
	 */
	public function testDetectAddsNothingToOpenRegistersEntities(): void {
		$provider = new DefaultDetectionProvider();

		foreach ([new DetectionRequest(fileId: 42), new DetectionRequest(fileId: 7, entityTypes: ['PERSON', 'EMAIL'], mode: DetectionMode::Reanalyse)] as $request) {
			$result = $provider->detect($request, 'Jan Jansen, jan@example.nl, 06-12345678');

			$this->assertSame([], $result->entities);
			$this->assertSame('default', $result->providerUsed);
			$this->assertFalse($result->fellBack);
			$this->assertNull($result->warning);
		}
	}//end testDetectAddsNothingToOpenRegistersEntities()

	/**
	 * The default provider reports the stable id `default` and is always available,
	 * which makes it the safe fallback target.
	 *
	 * @return void
	 */
	public function testIdAndAvailability(): void {
		$provider = new DefaultDetectionProvider();

		$this->assertSame('default', $provider->providerId());
		$this->assertSame(DefaultDetectionProvider::ID, $provider->providerId());
		$this->assertTrue($provider->isAvailable());
	}//end testIdAndAvailability()
}//end class
