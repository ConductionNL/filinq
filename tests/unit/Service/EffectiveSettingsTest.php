<?php

/**
 * Unit tests for EffectiveSettings and the consumers that read through it.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/tasks.md#task-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\EffectiveSettings;
use OCA\Filinq\Service\ObjectionDeadlineChecker;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\WooProfileService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * REQ-DDMTH-008: organisation override, then instance setting, then code default.
 */
#[CoversClass(EffectiveSettings::class)]
#[CoversClass(ObjectionDeadlineChecker::class)]
#[CoversClass(WooProfileService::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class EffectiveSettingsTest extends TestCase {

	private const ORG_A = '11111111-1111-4111-8111-111111111111';

	private const ORG_DEFAULT = '33333333-3333-4333-8333-333333333333';

	private const ORG_OTHER = '44444444-4444-4444-8444-444444444444';


	/**
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objects;

	/**
	 * The instance settings, by key.
	 *
	 * @var array<string, string>
	 */
	private array $instance = [];

	/**
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objects = $this->createMock(ObjectService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * OpenRegister's organisation service, answering the given active organisation.
	 *
	 * @param string|null $active The active organisation's uuid; null for none.
	 *
	 * @return ContainerInterface
	 */
	private function organisations(?string $active = self::ORG_A): ContainerInterface {
		$organisation = null;
		if ($active !== null) {
			$organisation = new class($active) {
				/**
				 * The organisation.
				 *
				 * @param string $uuid Its uuid.
				 */
				public function __construct(private string $uuid) {
				}

				/**
				 * Its uuid.
				 *
				 * @return string
				 */
				public function getUuid(): string {
					return $this->uuid;
				}
			};
		}

		$service = new class($organisation) {
			/**
			 * The organisation service.
			 *
			 * @param object|null $organisation The active organisation.
			 */
			public function __construct(private ?object $organisation) {
			}

			/**
			 * The active organisation.
			 *
			 * @return object|null
			 */
			public function getActiveOrganisation(): ?object {
				return $this->organisation;
			}
		};

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Service\OrganisationService')->willReturn($service);

		return $container;
	}//end organisations()

	/**
	 * The resolver under test, over the current object service double.
	 *
	 * @param string|null $active The active organisation's uuid; null for none.
	 *
	 * @return EffectiveSettings
	 */
	private function effective(?string $active = self::ORG_A): EffectiveSettings {
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$apps = $this->createMock(type: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return new EffectiveSettings(
			objectResolver: new DocumentObjectServiceResolver(container: $container, appManager: $apps),
			config: $this->config(),
			logger: $this->logger,
			container: $this->organisations(active: $active)
		);
	}//end effective()

	/**
	 * The instance settings double.
	 *
	 * @return IAppConfig
	 */
	private function config(): IAppConfig {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->instance[$key] ?? $default)
		);

		return $config;
	}//end config()

	/**
	 * The resolver over the given visible organisation settings rows.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows OpenRegister answers for the active organisation.
	 *
	 * @return EffectiveSettings
	 */
	private function settings(array $rows): EffectiveSettings {
		$this->objects->method('searchObjectsBySlug')->willReturnCallback(
			function (string $registerSlug, string $schemaSlug, array $filters) use ($rows): array {
				$this->assertSame(['filinq', 'organisationSettings', []], [$registerSlug, $schemaSlug, $filters]);
				return array_map(fn (array $row): array => $row + ['@self' => ['organisation' => self::ORG_A]], $rows);
			}
		);

		return $this->effective();
	}//end settings()

	/**
	 * Demostad's 42 days win over the instance's 35; without an override the instance holds; without either, 28.
	 *
	 * @return void
	 */
	public function testTheOrganisationOverridesTheInstanceWhichOverridesTheCode(): void {
		$this->instance = ['publication_objection_period_days' => '35'];
		$this->assertSame(42, $this->settings(rows: [['uuid' => 'os-1', 'name' => 'Demostad', 'consentPeriodDays' => 42]])->consentPeriodDays());

		$this->objects = $this->createMock(ObjectService::class);
		$this->assertSame(35, $this->settings(rows: [['uuid' => 'os-2', 'name' => 'Voorbeeld', 'consentPeriodDays' => null]])->consentPeriodDays());

		$this->objects = $this->createMock(ObjectService::class);
		$this->instance = [];
		$this->assertSame(28, $this->settings(rows: [])->consentPeriodDays());
	}//end testTheOrganisationOverridesTheInstanceWhichOverridesTheCode()

	/**
	 * The instance period ignores the organisation's override and falls back on an unusable setting.
	 *
	 * @return void
	 */
	public function testTheInstancePeriodIgnoresTheOverride(): void {
		$this->instance = ['publication_objection_period_days' => '35'];
		$this->objects->expects($this->never())->method('searchObjectsBySlug');
		$settings = $this->effective();

		$this->assertSame(35, $settings->instanceConsentPeriodDays());

		foreach (['0', '366', '4.5', 'x', ''] as $unusable) {
			$this->instance = ['publication_objection_period_days' => $unusable];
			$this->assertSame(28, $settings->instanceConsentPeriodDays(), 'instance setting ' . var_export($unusable, true));
		}
	}//end testTheInstancePeriodIgnoresTheOverride()

	/**
	 * An out-of-range period is not used; an unknown setting resolves to null.
	 *
	 * @return void
	 */
	public function testAnUnusablePeriodFallsBackAndAnUnknownNameIsNull(): void {
		$this->instance = ['publication_objection_period_days' => '900'];
		$settings = $this->settings(rows: [['uuid' => 'os-1', 'consentPeriodDays' => 0]]);

		$this->assertSame(28, $settings->consentPeriodDays());
		$this->assertNull($settings->get(name: 'signingProvider'));
	}//end testAnUnusablePeriodFallsBackAndAnUnknownNameIsNull()

	/**
	 * The default huisstijl comes from the organisation only; the store is read once.
	 *
	 * @return void
	 */
	public function testTheDefaultHuisstijlComesFromTheOrganisationAndIsReadOnce(): void {
		$row = ['uuid' => 'os-1', 'defaultHuisstijl' => ' hs-demostad ', '@self' => ['organisation' => self::ORG_A]];
		$this->objects->expects($this->once())->method('searchObjectsBySlug')->willReturn([$row]);
		$settings = $this->effective();

		$this->assertSame('hs-demostad', $settings->defaultHuisstijl());
		$this->assertSame('hs-demostad', $settings->defaultHuisstijl());
	}//end testTheDefaultHuisstijlComesFromTheOrganisationAndIsReadOnce()

	/**
	 * Two visible objects mean the scope did not hold: none is applied. An unreadable store inherits.
	 *
	 * @return void
	 */
	public function testTwoVisibleObjectsOrAnUnreadableStoreApplyNoOverride(): void {
		$this->instance = ['publication_objection_period_days' => '35'];
		$this->logger->expects($this->exactly(2))->method('warning');

		$two = $this->settings(rows: [['uuid' => 'a', 'consentPeriodDays' => 10], ['uuid' => 'b', 'consentPeriodDays' => 20]]);
		$this->assertSame(35, $two->consentPeriodDays());
		$this->assertNull($two->defaultHuisstijl());

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException('store down'));
		$down = $this->effective();
		$this->assertSame(35, $down->consentPeriodDays());
	}//end testTwoVisibleObjectsOrAnUnreadableStoreApplyNoOverride()

	/**
	 * Only the object stamped with the active organisation applies: the default
	 * organisation's seeds the caller also sees are never applied, and without
	 * an active organisation no override is.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#requirement-per-organisation-settings-are-stored-as-organisationsettings-objects-req-ddmth-007
	 */
	public function testOnlyTheActiveOrganisationsObjectApplies(): void {
		$this->instance = ['publication_objection_period_days' => '35'];
		$rows = [
			['uuid' => 'seed-1', 'consentPeriodDays' => 42, '@self' => ['organisation' => self::ORG_DEFAULT]],
			['uuid' => 'seed-2', 'consentPeriodDays' => 21, '@self' => ['organisation' => self::ORG_DEFAULT]],
			['uuid' => 'own', 'consentPeriodDays' => 14, '@self' => ['organisation' => self::ORG_A]],
		];
		$this->objects->method('searchObjectsBySlug')->willReturn($rows);
		$own = $this->effective();
		$this->assertSame(expected: 14, actual: $own->consentPeriodDays());

		$stranger = $this->effective(active: self::ORG_OTHER);
		$this->assertSame(expected: 35, actual: $stranger->consentPeriodDays());

		$none = $this->effective(active: null);
		$this->assertSame(expected: 35, actual: $none->consentPeriodDays());
	}//end testOnlyTheActiveOrganisationsObjectApplies()

	/**
	 * The objection deadline and the WOO profile read the organisation's values.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-the-consuming-paths-read-the-effective-value
	 */
	public function testTheConsumersReadTheOrganisationsValues(): void {
		$this->instance = [
			'publication_objection_period_days' => '28',
			'filinq_woo_entity_profiles' => json_encode(['anonymize' => ['BSN'], 'keep' => ['DATE']]),
		];
		$settings = $this->settings(
			rows: [['uuid' => 'os-1', 'consentPeriodDays' => 42, 'anonymizationProfile' => ['anonymize' => ['PERSON', 'IBAN'], 'keepVisible' => ['ORGANIZATION']]]]
		);

		$checker = new ObjectionDeadlineChecker(
			logger: $this->logger,
			container: $this->createMock(ContainerInterface::class),
			appManager: $this->createMock(IAppManager::class),
			config: $this->config(),
			effective: $settings
		);
		$this->assertSame(42, $checker->getObjectionPeriodDays());

		$woo = new WooProfileService(appConfig: $this->config(), effective: $settings);
		$this->assertSame(['anonymize' => ['PERSON', 'IBAN'], 'keep' => ['ORGANIZATION']], $woo->getProfile());

		$instanceOnly = new WooProfileService(appConfig: $this->config());
		$this->assertSame(['anonymize' => ['BSN'], 'keep' => ['DATE']], $instanceOnly->getProfile());
	}//end testTheConsumersReadTheOrganisationsValues()
	/**
	 * Organisation A keeps ORGANIZATION visible and anonymizes PERSON and BSN: those decide the pre-selection of entities.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/admin-settings/spec.md#scenario-effective-anonymization-profile-drives-entity-pre-selection
	 */
	public function testTheOrganisationsProfileDecidesWhichEntitiesArePreselected(): void {
		$this->instance = ['filinq_woo_entity_profiles' => json_encode(['anonymize' => ['ORGANIZATION'], 'keep' => ['PERSON', 'BSN']])];
		$settings = $this->settings(
			rows: [['uuid' => 'os-1', 'anonymizationProfile' => ['anonymize' => ['PERSON', 'BSN'], 'keepVisible' => ['ORGANIZATION']]]]
		);

		$woo = new WooProfileService(appConfig: $this->config(), effective: $settings);
		$this->assertTrue($woo->shouldAnonymize(entityType: 'PERSON'));
		$this->assertTrue($woo->shouldAnonymize(entityType: 'BSN'));
		$this->assertFalse($woo->shouldAnonymize(entityType: 'ORGANIZATION'));

		$instanceOnly = new WooProfileService(appConfig: $this->config());
		$this->assertFalse($instanceOnly->shouldAnonymize(entityType: 'PERSON'));
		$this->assertTrue($instanceOnly->shouldAnonymize(entityType: 'ORGANIZATION'));
	}//end testTheOrganisationsProfileDecidesWhichEntitiesArePreselected()

	/**
	 * The organisation's anonymization profile is returned as stored; an empty one, or none, is null.
	 *
	 * @return void
	 */
	public function testTheOrganisationAnonymizationProfileIsNullWhenEmpty(): void {
		$profile = ['anonymize' => ['BSN'], 'keepVisible' => ['DATE']];
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[['uuid' => 'os-1', 'anonymizationProfile' => $profile, '@self' => ['organisation' => self::ORG_A]]]
		);
		$this->assertSame($profile, $this->effective()->organisationAnonymizationProfile());

		$this->objects = $this->createMock(ObjectService::class);
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[['uuid' => 'os-1', 'anonymizationProfile' => [], '@self' => ['organisation' => self::ORG_A]]]
		);
		$this->assertNull($this->effective()->organisationAnonymizationProfile());
	}//end testTheOrganisationAnonymizationProfileIsNullWhenEmpty()

	/**
	 * An organisation service that throws, or an organisation with a blank uuid, applies no override.
	 *
	 * @return void
	 */
	public function testAnUnresolvableOrBlankOrganisationAppliesNoOverride(): void {
		$this->instance = ['publication_objection_period_days' => '35'];
		$this->objects->method('searchObjectsBySlug')->willReturn(
			[['uuid' => 'own', 'consentPeriodDays' => 14, '@self' => ['organisation' => '']]]
		);
		$this->assertSame(35, $this->effective(active: '  ')->consentPeriodDays());

		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);
		$apps = $this->createMock(type: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$organisations = $this->createMock(type: ContainerInterface::class);
		$organisations->method('get')->willThrowException(new RuntimeException('no organisations'));
		$this->logger->expects($this->once())->method('warning')->with('The active organisation could not be resolved');

		$settings = new EffectiveSettings(
			objectResolver: new DocumentObjectServiceResolver(container: $container, appManager: $apps),
			config: $this->config(),
			logger: $this->logger,
			container: $organisations
		);
		$this->assertSame(35, $settings->consentPeriodDays());
	}//end testAnUnresolvableOrBlankOrganisationAppliesNoOverride()
}//end class
