<?php

/**
 * The shipped register carries no GL-account mapping rules and no booking history.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/ai-gl-account-suggestion/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Filinq ships no chart of accounts: the register an install imports seeds no
 * glAccountMappingRule or glAccountBooking objects. Demo data (the mock register)
 * is opt-in and not part of an install.
 */
#[CoversNothing]
class GlAccountNoBuiltInChartTest extends TestCase {

	/**
	 * The register imported on install.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/filinq_register.json';

	/**
	 * The install register declares the two schemas but seeds no objects for them.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/ai-gl-account-suggestion/spec.md#scenario-no-built-in-mapping-rules-ship-with-the-app
	 */
	public function testTheInstallRegisterSeedsNoMappingRulesOrBookings(): void {
		$register = json_decode((string)file_get_contents(self::REGISTER), true, 512, JSON_THROW_ON_ERROR);

		$this->assertArrayHasKey(key: 'glAccountMappingRule', array: $register['components']['schemas']);
		$this->assertArrayHasKey(key: 'glAccountBooking', array: $register['components']['schemas']);

		$seeded = [];
		foreach (($register['components']['objects'] ?? []) as $object) {
			$schema = (string)($object['@self']['schema'] ?? '');
			if ($schema === 'glAccountMappingRule' || $schema === 'glAccountBooking') {
				$seeded[] = $object;
			}
		}

		$this->assertSame(expected: [], actual: $seeded);

	}//end testTheInstallRegisterSeedsNoMappingRulesOrBookings()
}//end class
