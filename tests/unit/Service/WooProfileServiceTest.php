<?php

/**
 * Unit tests for WooProfileService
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
 * @spec openspec/changes/archive/2026-06-14-unit-test-coverage-75/tasks.md#task-4.6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\WooProfileService;
use OCA\Filinq\Service\Redaction\EngineRedactionProfile;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for WooProfileService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class WooProfileServiceTest extends TestCase {

	/**
	 * @var WooProfileService
	 */
	private WooProfileService $service;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $mockAppConfig;

	protected function setUp(): void {
		parent::setUp();

		$this->mockAppConfig = $this->createMock(originalClassName: IAppConfig::class);
		$this->service = new WooProfileService(appConfig: $this->mockAppConfig);

	}//end setUp()

	/**
	 * Test getProfile returns default profile when nothing is configured.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-retrieve-default-woo-profile
	 */
	public function testGetProfileReturnsDefaultWhenNotConfigured(): void {
		$this->mockAppConfig->method('getValueString')->willReturn('');

		$profile = $this->service->getProfile();

		$this->assertArrayHasKey('anonymize', $profile);
		$this->assertArrayHasKey('keep', $profile);
		$this->assertSame(expected: ['PERSON', 'BSN', 'PHONE', 'EMAIL', 'IBAN', 'ADDRESS'], actual: $profile['anonymize']);
		$this->assertSame(expected: ['ORGANIZATION', 'LOCATION', 'DATE'], actual: $profile['keep']);

	}//end testGetProfileReturnsDefaultWhenNotConfigured()

	/**
	 * Test getProfile returns stored profile when configured.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-admin-updates-entity-profile
	 */
	public function testGetProfileReturnsStoredProfile(): void {
		$stored = json_encode(['anonymize' => ['PERSON', 'BSN'], 'keep' => ['DATE']]);
		$this->mockAppConfig->method('getValueString')->willReturn($stored);

		$profile = $this->service->getProfile();

		$this->assertSame(expected: ['PERSON', 'BSN'], actual: $profile['anonymize']);
		$this->assertSame(expected: ['DATE'], actual: $profile['keep']);

	}//end testGetProfileReturnsStoredProfile()

	/**
	 * Test shouldAnonymize returns true for types in the anonymize list.
	 *
	 * @return void
	 */
	public function testShouldAnonymizeReturnsTrueForAnonymizeType(): void {
		$this->mockAppConfig->method('getValueString')->willReturn('');

		$this->assertTrue(condition: $this->service->shouldAnonymize('PERSON'));

	}//end testShouldAnonymizeReturnsTrueForAnonymizeType()

	/**
	 * Test shouldAnonymize returns false for types in the keep list.
	 *
	 * @return void
	 */
	public function testShouldAnonymizeReturnsFalseForKeepType(): void {
		$this->mockAppConfig->method('getValueString')->willReturn('');

		$this->assertFalse(condition: $this->service->shouldAnonymize('ORGANIZATION'));

	}//end testShouldAnonymizeReturnsFalseForKeepType()

	/**
	 * Test saveProfile calls setValueString on appConfig.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-admin-updates-entity-profile
	 */
	public function testSaveProfileCallsSetValueString(): void {
		$profile = ['anonymize' => ['PERSON'], 'keep' => ['ORGANIZATION']];

		$this->mockAppConfig->expects($this->once())
			->method('setValueString')
			->with('filinq', 'filinq_woo_entity_profiles', json_encode($profile));

		$this->service->saveProfile($profile);

	}//end testSaveProfileCallsSetValueString()

	/**
	 * Test getProfile falls back to default on invalid JSON.
	 *
	 * @return void
	 */
	public function testGetProfileFallsBackOnInvalidJson(): void {
		$this->mockAppConfig->method('getValueString')->willReturn('not-valid-json');

		$profile = $this->service->getProfile();

		$this->assertContains(needle: 'PERSON', haystack: $profile['anonymize']);

	}//end testGetProfileFallsBackOnInvalidJson()
	/**
	 * Once the profile lives in OpenRegister it is read from there, and a save writes it there too.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function testTheEngineProfileIsReadAndWrittenThrough(): void {
		$engine = $this->createMock(originalClassName: EngineRedactionProfile::class);
		$engine->method('read')->willReturn(['anonymize' => ['EMAIL'], 'keep' => ['DATE']]);
		$engine->method('uuid')->willReturn('rp-1');
		$engine->expects($this->once())->method('write')
			->with(['anonymize' => ['PERSON'], 'keep' => ['ORGANIZATION']])
			->willReturn(true);
		$this->mockAppConfig->method('getValueString')->willReturn('{"anonymize":["PERSON"],"keep":["ORGANIZATION"]}');
		$service = new WooProfileService(appConfig: $this->mockAppConfig, engine: $engine);

		$this->assertSame(expected: ['anonymize' => ['EMAIL'], 'keep' => ['DATE']], actual: $service->getProfile());
		$this->assertTrue(condition: $service->shouldAnonymize(entityType: 'EMAIL'));
		$this->assertSame(expected: ['anonymize' => ['PERSON'], 'keep' => ['ORGANIZATION']], actual: $service->storedProfile());

		$service->saveProfile(['anonymize' => ['PERSON'], 'keep' => ['ORGANIZATION']]);

	}//end testTheEngineProfileIsReadAndWrittenThrough()

	/**
	 * Before the repair step created the profile in OpenRegister, a save stays in filinq only.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function testBeforeTheMoveASaveStaysInFilinq(): void {
		$engine = $this->createMock(originalClassName: EngineRedactionProfile::class);
		$engine->method('uuid')->willReturn('');
		$engine->method('read')->willReturn(null);
		$engine->expects($this->never())->method('write');
		$this->mockAppConfig->method('getValueString')->willReturn('');
		$service = new WooProfileService(appConfig: $this->mockAppConfig, engine: $engine);

		$service->saveProfile(['anonymize' => ['PERSON'], 'keep' => ['ORGANIZATION']]);
		$this->assertContains(needle: 'PERSON', haystack: $service->getProfile()['anonymize']);

	}//end testBeforeTheMoveASaveStaysInFilinq()
}//end class
