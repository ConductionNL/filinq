<?php

/**
 * Unit tests for the Service ACR mapping and organisation profile precedence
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

use OCA\Filinq\Service\EffectiveSettings;
use OCA\Filinq\Service\SignerAuth\AssuranceLevel;
use OCA\Filinq\Service\SignerAuth\SignerAuthSettings;
use OCA\Filinq\Service\WooProfileService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for SignerAuthSettings::acrMapping and WooProfileService::getProfile
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(SignerAuthSettings::class)]
#[CoversClass(WooProfileService::class)]
#[UsesClass(AssuranceLevel::class)]
class AcrMappingAndProfileTest extends TestCase {

	/**
	 * Build settings whose stored ACR mapping is the given raw string.
	 *
	 * @param string $raw The stored value.
	 *
	 * @return SignerAuthSettings
	 */
	private function settings(string $raw): SignerAuthSettings {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($raw);
		return new SignerAuthSettings($config);
	}//end settings()

	/**
	 * Entries get a default means and a normalised assurance, and non-array entries are dropped.
	 *
	 * @return void
	 */
	public function testAcrMappingNormalisesEntries(): void {
		$raw = json_encode(
			[
				'urn:a'  => ['means' => 'digid', 'assurance' => 'high'],
				'urn:b'  => ['assurance' => 'bogus'],
				'urn:c'  => 'not an entry',
				'urn:d'  => [],
			]
		);

		$this->assertSame(
			[
				'urn:a' => ['means' => 'digid', 'assurance' => 'high'],
				'urn:b' => ['means' => 'oidc', 'assurance' => 'low'],
				'urn:d' => ['means' => 'oidc', 'assurance' => 'low'],
			],
			$this->settings($raw)->acrMapping()
		);
	}//end testAcrMappingNormalisesEntries()

	/**
	 * An undecodable mapping reads as empty.
	 *
	 * @return void
	 */
	public function testAcrMappingUndecodableIsEmpty(): void {
		$this->assertSame([], $this->settings('{not json')->acrMapping());
		$this->assertSame([], $this->settings('"text"')->acrMapping());
	}//end testAcrMappingUndecodableIsEmpty()

	/**
	 * Build a Woo profile service.
	 *
	 * @param string     $stored   The stored profile JSON.
	 * @param array|null $override The organisation override, or null for none.
	 *
	 * @return WooProfileService
	 */
	private function profiles(string $stored, ?array $override): WooProfileService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($stored);
		$effective = $this->createMock(EffectiveSettings::class);
		$effective->method('organisationAnonymizationProfile')->willReturn($override);
		return new WooProfileService($config, $effective);
	}//end profiles()

	/**
	 * The organisation's profile wins and reads its visible list from keepVisible, then keep.
	 *
	 * @return void
	 */
	public function testOrganisationProfileWins(): void {
		$stored = json_encode(['anonymize' => ['x'], 'keep' => ['y']]);

		$this->assertSame(
			['anonymize' => ['a', '2'], 'keep' => ['b']],
			$this->profiles($stored, ['anonymize' => ['a', 2], 'keepVisible' => ['b'], 'keep' => ['ignored']])->getProfile()
		);
		$this->assertSame(
			['anonymize' => ['a'], 'keep' => ['c']],
			$this->profiles($stored, ['anonymize' => ['a'], 'keep' => ['c']])->getProfile()
		);
	}//end testOrganisationProfileWins()

	/**
	 * An unusable organisation override falls through to the stored profile.
	 *
	 * @return void
	 */
	public function testUnusableOrganisationProfileFallsThrough(): void {
		$stored = json_encode(['anonymize' => ['x'], 'keep' => ['y']]);

		$this->assertSame(['anonymize' => ['x'], 'keep' => ['y']], $this->profiles($stored, null)->getProfile());
		$this->assertSame(['anonymize' => ['x'], 'keep' => ['y']], $this->profiles($stored, ['anonymize' => ['a']])->getProfile());
		$this->assertSame(['anonymize' => ['x'], 'keep' => ['y']], $this->profiles($stored, ['keepVisible' => 'nope', 'anonymize' => ['a']])->getProfile());
	}//end testUnusableOrganisationProfileFallsThrough()
}//end class
