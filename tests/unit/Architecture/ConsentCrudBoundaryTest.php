<?php

/**
 * Consent CRUD is served by the app-local consent services, not by OpenRegister's GDPR services.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/publication-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use OCA\Filinq\Controller\ConsentController;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every /api/consents route is served by ConsentController, which delegates to the
 * app-local ConsentCrudService and ConsentService; no OR GDPR service or bridge is used.
 */
#[CoversNothing]
class ConsentCrudBoundaryTest extends TestCase {

	/**
	 * The consent routes, the controller and its services form the app-local chain.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-consent-crud-stays-on-the-app-local-publication-consent-service
	 */
	public function testConsentCrudIsServedByTheAppLocalServices(): void {
		$root = dirname(__DIR__, 3);
		$routes = require $root . '/appinfo/routes.php';

		$consentRoutes = array_values(
			array_filter(
				$routes['routes'],
				static fn (array $route): bool => str_starts_with(haystack: (string) $route['url'], needle: 'api/consents')
			)
		);
		$this->assertNotEmpty(actual: $consentRoutes);
		foreach ($consentRoutes as $route) {
			$this->assertStringStartsWith(prefix: 'consent#', string: $route['name'], message: $route['url'] . ' must be served by ConsentController.');
		}

		foreach ($consentRoutes as $route) {
			$method = explode(separator: '#', string: $route['name'])[1];
			$this->assertTrue(condition: method_exists(object_or_class: ConsentController::class, method: $method), message: $method . ' exists on ConsentController.');
		}

		$controllerParams = array_map(
			static fn (\ReflectionParameter $param): string => (string) $param->getType(),
			(new ReflectionClass(objectOrClass: ConsentController::class))->getConstructor()->getParameters()
		);
		$this->assertContains(needle: ConsentCrudServiceInterface::class, haystack: $controllerParams);

		$this->assertTrue(condition: is_subclass_of(object_or_class: ConsentCrudService::class, class: ConsentCrudServiceInterface::class));
		$crudParams = array_map(
			static fn (\ReflectionParameter $param): string => (string) $param->getType(),
			(new ReflectionClass(objectOrClass: ConsentCrudService::class))->getConstructor()->getParameters()
		);
		$this->assertContains(needle: ConsentService::class, haystack: $crudParams);

	}//end testConsentCrudIsServedByTheAppLocalServices()

	/**
	 * Nothing in lib/ reaches for OpenRegister's data-subject-request service or a GDPR bridge.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-consent-crud-stays-on-the-app-local-publication-consent-service
	 */
	public function testNoOpenRegisterGdprServiceOrBridgeIsUsed(): void {
		$lib = dirname(__DIR__, 3) . '/lib';
		$hits = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($lib, \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}

			$code = (string) file_get_contents($file->getPathname());
			if (preg_match('/DataSubjectRequestService|OrGdprBridge|OCA\\\\OpenRegister\\\\Service\\\\Gdpr/', $code) === 1) {
				$hits[] = substr($file->getPathname(), strlen($lib) + 1);
			}
		}

		$this->assertSame(expected: [], actual: $hits);

	}//end testNoOpenRegisterGdprServiceOrBridgeIsUsed()
}//end class
