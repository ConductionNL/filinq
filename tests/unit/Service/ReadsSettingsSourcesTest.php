<?php

/**
 * Tests for the ReadsSettingsSources trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterAvailabilityService;
use OCA\Filinq\Service\ReadsSettingsSources;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * The settings read OpenRegister through its availability service, and show where the review gate is set.
 */
class ReadsSettingsSourcesTest extends TestCase {

	/**
	 * The availability, the transition engine and the object service come from OpenRegister's availability service.
	 *
	 * @return void
	 */
	public function testOpenRegisterIsReadThroughTheAvailabilityService(): void {
		$engine       = new stdClass();
		$openRegister = $this->createMock(originalClassName: OpenRegisterAvailabilityService::class);
		$openRegister->method('isInstalled')->willReturn(true);
		$openRegister->method('getTransitionEngine')->willReturn($engine);
		$openRegister->method('getObjectService')->willReturn(null);
		$host = new ReadsSettingsSourcesHost(openRegister: $openRegister);

		$this->assertTrue($host->installed());
		$this->assertSame(expected: $engine, actual: $host->getTransitionEngine());
		$this->assertNull($host->getObjectService());
	}//end testOpenRegisterIsReadThroughTheAvailabilityService()

	/**
	 * Without OpenRegister's object service there is no slug search.
	 *
	 * @return void
	 */
	public function testNoObjectServiceMeansNoSlugSearch(): void {
		$openRegister = $this->createMock(originalClassName: OpenRegisterAvailabilityService::class);
		$openRegister->method('getObjectService')->willReturn(null);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister ObjectService is not available.');

		(new ReadsSettingsSourcesHost(openRegister: $openRegister))->slugSearch();
	}//end testNoObjectServiceMeansNoSlugSearch()

	/**
	 * The review gate reads enforced or advisory from OpenRegister and names where it is set; unknown shows nothing.
	 *
	 * @return void
	 */
	public function testTheReviewGateComesFromOpenRegister(): void {
		$source = ['app' => 'openregister', 'setting' => 'anonymisation.requireReview', 'url' => '/settings/admin/openregister'];

		$this->assertSame(
			expected: ['filinq.review.checked_gate' => 'enforced', 'filinq.review.checked_gate_source' => $source],
			actual: $this->hostRequiring(required: true)->checkedGate()
		);
		$this->assertSame(expected: 'advisory', actual: $this->hostRequiring(required: false)->checkedGate()['filinq.review.checked_gate']);
		$this->assertSame(expected: [], actual: $this->hostRequiring(required: null)->checkedGate());
	}//end testTheReviewGateComesFromOpenRegister()

	/**
	 * A host whose OpenRegister answers the review requirement.
	 *
	 * @param bool|null $required Whether OpenRegister requires review, null when unknown.
	 *
	 * @return ReadsSettingsSourcesHost
	 */
	private function hostRequiring(?bool $required): ReadsSettingsSourcesHost {
		$openRegister = $this->createMock(originalClassName: OpenRegisterAvailabilityService::class);
		$openRegister->method('requiresReview')->willReturn($required);

		return new ReadsSettingsSourcesHost(openRegister: $openRegister);
	}//end hostRequiring()
}//end class

/**
 * A host for the trait with only OpenRegister's availability service.
 */
class ReadsSettingsSourcesHost {
	use ReadsSettingsSources;

	/**
	 * Hold the availability service.
	 *
	 * @param OpenRegisterAvailabilityService $openRegister OpenRegister's availability.
	 */
	public function __construct(private OpenRegisterAvailabilityService $openRegister) {
	}

	/**
	 * Whether OpenRegister is installed.
	 *
	 * @return bool
	 */
	public function installed(): bool {
		return $this->isOpenRegisterInstalled();
	}

	/**
	 * The review gate settings.
	 *
	 * @return array<string, mixed>
	 */
	public function checkedGate(): array {
		return $this->checkedGateFromTheEngine();
	}
}//end class
