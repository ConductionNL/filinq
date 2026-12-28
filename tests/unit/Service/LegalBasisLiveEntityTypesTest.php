<?php

/**
 * The grondslag selector lists the entity types the backend reports
 * (propose-grondslag-per-entity-type 7.3), with the curated list as fallback.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/grondslag-proposal/spec.md#requirement-grondslag-selector-in-admin-settings
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\LegalBasisCatalog;
use OCA\Filinq\Service\LegalBasisProposalService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(LegalBasisProposalService::class)]
#[CoversClass(LegalBasisCatalog::class)]
class LegalBasisLiveEntityTypesTest extends TestCase {

	/**
	 * OpenRegister's handler class, as the catalog resolves it.
	 *
	 * @var string
	 */
	private const HANDLER = 'OCA\\OpenRegister\\Files\\Service\\TextExtraction\\EntityRecognitionHandler';

	/**
	 * Calls the handler double received.
	 *
	 * @var int
	 */
	private int $calls = 0;

	/**
	 * A service whose container answers the handler and the cache given.
	 *
	 * @param object|null    $handler      The OpenRegister handler double, or null.
	 * @param ICache|null    $cache        The cache, or null for no cache factory.
	 * @param string         $enabledJson  The stored enabled-types selection.
	 *
	 * @return LegalBasisProposalService
	 */
	private function service(?object $handler, ?ICache $cache=null, string $enabledJson=''): LegalBasisProposalService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default='') use ($enabledJson): string {
				if ($key === LegalBasisProposalService::ENABLED_TYPES_CONFIG_KEY) {
					return $enabledJson;
				}

				return $default;
			}
		);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);

		$factory = null;
		if ($cache !== null) {
			$factory = $this->createMock(ICacheFactory::class);
			$factory->method('createDistributed')->willReturn($cache);
		}

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($handler, $factory): mixed {
				if ($id === ICacheFactory::class) {
					if ($factory === null) {
						throw new RuntimeException('no cache');
					}

					return $factory;
				}

				if ($id === self::HANDLER && $handler !== null) {
					return $handler;
				}

				throw new RuntimeException('unknown service ' . $id);
			}
		);

		return new LegalBasisProposalService($config, $appManager, $container, $this->createMock(LoggerInterface::class));

	}//end service()

	/**
	 * A handler double answering the given list (or throwing it).
	 *
	 * @param array|\Throwable|null $answer The list, null, or an exception to throw.
	 *
	 * @return object
	 */
	private function handler(mixed $answer): object {
		$test = $this;
		return new class ($answer, $test) {

			/**
			 * Constructor.
			 *
			 * @param mixed                         $answer The answer.
			 * @param LegalBasisLiveEntityTypesTest $test   The test, to count calls.
			 */
			public function __construct(private mixed $answer, private LegalBasisLiveEntityTypesTest $test) {
			}

			/**
			 * The passthrough OpenRegister offers.
			 *
			 * @return array|null
			 */
			public function listOpenAnonymiserEntityTypes(): ?array {
				$this->test->countCall();
				if ($this->answer instanceof \Throwable) {
					throw $this->answer;
				}

				return $this->answer;
			}
		};

	}//end handler()

	/**
	 * Count one handler call.
	 *
	 * @return void
	 */
	public function countCall(): void {
		$this->calls++;

	}//end countCall()

	/**
	 * The backend's list replaces the curated one; the custom dictionary stays selectable.
	 *
	 * @return void
	 */
	public function testTheBackendsListIsSelectable(): void {
		$service = $this->service($this->handler(['PERSON', 'PHONE', 'BSN', 'CASE_NO', 'PERSON', '']));

		$this->assertSame(['PERSON', 'PHONE', 'BSN', 'CASE_NO', 'CUSTOM_DICTIONARY'], $service->getSelectableEntityTypes());
		$this->assertSame($service->getSelectableEntityTypes(), $service->getEnabledEntityTypes());
		$this->assertNull($service->getEntityTypeWhitelist());
		$this->assertSame(1, $this->calls, 'read once per request');

	}//end testTheBackendsListIsSelectable()

	/**
	 * A stored selection is sanitised against the backend's list.
	 *
	 * @return void
	 */
	public function testASelectionIsSanitisedAgainstTheBackendsList(): void {
		$service = $this->service($this->handler(['PERSON', 'CASE_NO', 'BSN']), null, '["BSN","KENTEKEN","PERSON"]');

		$this->assertSame(['PERSON', 'BSN'], $service->getEnabledEntityTypes());
		$this->assertSame(['PERSON', 'BSN'], $service->getEntityTypeWhitelist());

	}//end testASelectionIsSanitisedAgainstTheBackendsList()

	/**
	 * A cached list is used without asking OpenRegister; a fresh one is cached for an hour.
	 *
	 * @return void
	 */
	public function testTheListIsCached(): void {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturn(['IBAN']);
		$cache->expects($this->never())->method('set');

		$this->assertSame(['IBAN', 'CUSTOM_DICTIONARY'], $this->service($this->handler(['PERSON']), $cache)->getSelectableEntityTypes());
		$this->assertSame(0, $this->calls);

		$empty = $this->createMock(ICache::class);
		$empty->method('get')->willReturn(null);
		$empty->expects($this->once())->method('set')->with('backend', ['PERSON'], 3600);
		$this->assertSame(['PERSON', 'CUSTOM_DICTIONARY'], $this->service($this->handler(['PERSON']), $empty)->getSelectableEntityTypes());

	}//end testTheListIsCached()

	/**
	 * No handler, an older OpenRegister, no list or a failure keeps the curated list.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-kenteken-is-selectable-in-settings
	 */
	public function testTheCuratedListIsTheFallback(): void {
		$curated = $this->service(null)->getSelectableEntityTypes();
		$this->assertContains('KENTEKEN', $curated);
		$this->assertContains('CUSTOM_DICTIONARY', $curated);

		$older = new class () {
		};
		$this->assertSame($curated, $this->service($older)->getSelectableEntityTypes());
		$this->assertSame($curated, $this->service($this->handler(null))->getSelectableEntityTypes());
		$this->assertSame($curated, $this->service($this->handler([]))->getSelectableEntityTypes());
		$this->assertSame($curated, $this->service($this->handler(new RuntimeException('down')))->getSelectableEntityTypes());

	}//end testTheCuratedListIsTheFallback()

	/**
	 * With no stored selection every curated type is enabled, KENTEKEN included, and nothing narrows detection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-kenteken-is-enabled-by-default
	 */
	public function testKentekenIsEnabledByDefault(): void {
		$service = $this->service(null);

		$this->assertContains('KENTEKEN', $service->getEnabledEntityTypes());
		$this->assertSame($service->getSelectableEntityTypes(), $service->getEnabledEntityTypes());
		$this->assertNull($service->getEntityTypeWhitelist());

	}//end testKentekenIsEnabledByDefault()
}//end class
