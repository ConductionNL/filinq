<?php

/**
 * PortalSigningScopeTest
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Portal
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Portal;

use OCA\Filinq\Portal\PortalSigningScope;
use PHPUnit\Framework\TestCase;

/**
 * The signing receiver's audience and trust check.
 *
 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
 */
final class PortalSigningScopeTest extends TestCase {

	/**
	 * The signer and client audiences pass at substantial or high trust.
	 *
	 * @return void
	 */
	public function testSigningAudiencesPassAtSubstantialTrust(): void {
		$scope = new PortalSigningScope();

		$this->assertTrue($scope->allows(['audience' => 'signer', 'trust' => 'substantial']));
		$this->assertTrue($scope->allows(['audience' => 'client', 'trust' => 'substantial']));
		$this->assertTrue($scope->allows(['audience' => 'client', 'trust' => 'high']));

	}//end testSigningAudiencesPassAtSubstantialTrust()

	/**
	 * Any other audience, a low or unknown trust, or missing claims are refused.
	 *
	 * @return void
	 */
	public function testEverythingElseIsRefused(): void {
		$scope = new PortalSigningScope();

		$this->assertFalse($scope->allows(['audience' => 'data-subject', 'trust' => 'high']));
		$this->assertFalse($scope->allows(['audience' => 'client', 'trust' => 'low']));
		$this->assertFalse($scope->allows(['audience' => 'signer', 'trust' => 'very-high']));
		$this->assertFalse($scope->allows([]));

	}//end testEverythingElseIsRefused()

	/**
	 * The trust scale is ordered low, substantial, high; an unknown level never passes.
	 *
	 * @return void
	 */
	public function testTheTrustScaleIsOrdered(): void {
		$scope = new PortalSigningScope();

		$this->assertTrue($scope->trustAtLeast('high', 'substantial'));
		$this->assertTrue($scope->trustAtLeast('low', 'low'));
		$this->assertFalse($scope->trustAtLeast('low', 'substantial'));
		$this->assertFalse($scope->trustAtLeast('substantial', 'unknown'));

	}//end testTheTrustScaleIsOrdered()
}//end class
