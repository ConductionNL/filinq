<?php

/**
 * Unit tests for TemplateSlugResolver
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

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\Filinq\Service\TemplateSlugResolver;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for TemplateSlugResolver::resolve() and ::assertAvailable(),
 * added for openspec/changes/filinq-configurable-report-templates.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#requirement-template-slug-resolution-req-tmpl-13
 *
 * @psalm-suppress PropertyNotSetInConstructor
 * @phpstan-extends TestCase
 */
class TemplateSlugResolverTest extends TestCase {

	/**
	 * Mocked OpenRegisterResolver for register/schema resolution.
	 *
	 * @var OpenRegisterResolver|MockObject
	 */
	private OpenRegisterResolver|MockObject $mockRegisterResolver;

	/**
	 * Build a TemplateSlugResolver wired to a mocked ObjectService.
	 *
	 * @param ObjectService|MockObject $mockObjectService The OpenRegister object-service mock.
	 *
	 * @return TemplateSlugResolver
	 */
	private function buildResolver(ObjectService|MockObject $mockObjectService): TemplateSlugResolver {
		$mockAppManager = $this->createMock(IAppManager::class);
		$mockAppManager->method('getInstalledApps')->willReturn(['openregister']);

		$mockContainer = $this->createMock(ContainerInterface::class);
		$mockContainer->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->mockRegisterResolver = $this->createMock(OpenRegisterResolver::class);
		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		return new TemplateSlugResolver(
			$mockContainer,
			$mockAppManager,
			$this->mockRegisterResolver,
		);
	}//end buildResolver()

	/**
	 * A tenant-specific match is returned without a fallback lookup.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#scenario-resolve-a-tenant-specific-template
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-render-with-a-tenant-specific-template
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-resolve-a-tenant-specific-template
	 */
	public function testResolveReturnsTenantSpecificMatch(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturn([
				'results' => [
					['id' => 'tenant-tpl', 'namespace' => 'learniq', 'slug' => 'report-card', 'tenantId' => 'school-a'],
				],
				'total' => 1,
			]);

		$resolver = $this->buildResolver($mockObjectService);

		$result = $resolver->resolve('learniq', 'report-card', 'school-a');

		$this->assertEquals('tenant-tpl', $result['id']);

	}//end testResolveReturnsTenantSpecificMatch()

	/**
	 * No tenant-specific template exists: falls back to the namespace-wide
	 * default (the same slug, no tenantId).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#scenario-fall-back-to-the-namespace-wide-default
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-render-falls-back-to-the-namespace-wide-default
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-fall-back-to-the-namespace-wide-default
	 */
	public function testResolveFallsBackToNamespaceDefault(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturnOnConsecutiveCalls(
				['results' => [], 'total' => 0],
				[
					'results' => [
						['id' => 'default-tpl', 'namespace' => 'learniq', 'slug' => 'report-card', 'tenantId' => null],
					],
					'total' => 1,
				]
			);

		$resolver = $this->buildResolver($mockObjectService);

		$result = $resolver->resolve('learniq', 'report-card', 'school-b');

		$this->assertEquals('default-tpl', $result['id']);

	}//end testResolveFallsBackToNamespaceDefault()

	/**
	 * No match in either form raises a 404.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#scenario-no-match-at-all
	 *
	 * @spec openspec/specs/report-render-api/spec.md#scenario-unknown-slug-returns-404
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-no-match-at-all
	 */
	public function testResolveThrows404WhenNothingMatches(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 0]);

		$resolver = $this->buildResolver($mockObjectService);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(404);

		$resolver->resolve('learniq', 'does-not-exist', null);

	}//end testResolveThrows404WhenNothingMatches()

	/**
	 * Resolution without a tenantId goes straight to the namespace lookup.
	 *
	 * @return void
	 */
	public function testResolveWithoutTenantIdSkipsTenantLookup(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturn([
				'results' => [
					['id' => 'default-tpl', 'namespace' => 'learniq', 'slug' => 'report-card', 'tenantId' => null],
				],
				'total' => 1,
			]);

		$resolver = $this->buildResolver($mockObjectService);

		$result = $resolver->resolve('learniq', 'report-card');

		$this->assertEquals('default-tpl', $result['id']);

	}//end testResolveWithoutTenantIdSkipsTenantLookup()

	/**
	 * The render endpoint's lookup runs as the system, through the logged seam
	 * with a literal reason, and passes no bypass flag itself.
	 *
	 * The render endpoint has no Nextcloud session (the shared secret admits
	 * it); under the template schema's `read: authenticated` rule the scoped
	 * search found nothing and every render answered 404 (seen live).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#requirement-single-document-render-by-template-slug-req-rra-01
	 */
	public function testTheRenderEndpointLookupRunsThroughTheSeam(): void {
		$inSystem = false;
		$contract = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$contract->expects($this->once())->method('runAsSystem')->willReturnCallback(
			function (callable $operation) use (&$inSystem): mixed {
				$inSystem = true;
				$answer = $operation();
				$inSystem = false;
				return $answer;
			}
		);

		$mockObjectService = $this->createMock(originalClassName: ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn(['q' => 'x']);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturnCallback(
				function (...$args) use (&$inSystem): array {
					$this->assertTrue(condition: $inSystem, message: 'The search runs inside runAsSystem()');
					$this->assertSame(
						expected: [['q' => 'x'], true, true],
						actual: array_slice(array_values($args), 0, 3),
						message: 'RBAC and multitenancy stay on'
					);
					return [
						'results' => [
							['id' => 'results-tpl', 'namespace' => 'learniq', 'slug' => 'results-overview', 'tenantId' => null],
						],
						'total' => 1,
					];
				}
			);

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			$this->anything(),
			$this->callback(callback: fn (array $context): bool => str_contains((string) $context['reason'], 'render endpoint'))
		);
		$seam = new SystemContextSeam(logger: $logger);

		$objectServiceCalls = 0;
		$mockContainer = $this->createMock(originalClassName: ContainerInterface::class);
		$mockContainer->method('get')->willReturnCallback(
			function (string $id) use ($seam, $contract, $mockObjectService, &$objectServiceCalls): object {
				if ($id === SystemContextSeam::class) {
					return $seam;
				}

				// The seam takes the contract first; the lookup then asks for the service.
				$objectServiceCalls++;
				if ($objectServiceCalls === 1) {
					return $contract;
				}

				return $mockObjectService;
			}
		);
		$mockAppManager = $this->createMock(originalClassName: IAppManager::class);
		$mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$registerResolver = $this->createMock(originalClassName: OpenRegisterResolver::class);
		$registerResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$resolver = new TemplateSlugResolver(container: $mockContainer, appManager: $mockAppManager, registerResolver: $registerResolver);

		$result = $resolver->resolveForRenderEndpoint(namespace: 'learniq', slug: 'results-overview');

		$this->assertEquals(expected: 'results-tpl', actual: $result['id']);
		$this->assertFalse(condition: $inSystem);
	}//end testTheRenderEndpointLookupRunsThroughTheSeam()

	/**
	 * Every other caller keeps the scoped lookup: resolve() never runs as the system.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/report-render-api/spec.md#requirement-single-document-render-by-template-slug-req-rra-01
	 */
	public function testResolveStaysUnderTheCascade(): void {
		$mockObjectService = $this->createMock(originalClassName: ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn(['q' => 'x']);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturnCallback(
				function (...$args): array {
					$this->assertSame(
						expected: [['q' => 'x'], true, true],
						actual: array_slice(array_values($args), 0, 3),
						message: 'RBAC and multitenancy stay on'
					);
					return ['results' => [['id' => 'tpl', 'tenantId' => null]], 'total' => 1];
				}
			);

		$resolver = $this->buildResolver(mockObjectService: $mockObjectService);

		$this->assertEquals(expected: 'tpl', actual: $resolver->resolve(namespace: 'learniq', slug: 'report-card')['id']);
	}//end testResolveStaysUnderTheCascade()

	/**
	 * assertAvailable() rejects a slug already claimed by the same
	 * (namespace, tenantId) pair.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#scenario-duplicate-slug-within-the-same-namespace-and-tenant-is-rejected
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-duplicate-slug-within-the-same-namespace-and-tenant-is-rejected
	 */
	public function testAssertAvailableRejectsDuplicateSlugForSameTenant(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn([
				'results' => [
					['id' => 'existing-tpl', 'namespace' => 'learniq', 'slug' => 'report-card', 'tenantId' => 'school-a'],
				],
				'total' => 1,
			]);

		$resolver = $this->buildResolver($mockObjectService);

		$this->expectException(Exception::class);
		$this->expectExceptionCode(400);
		$this->expectExceptionMessage('report-card');

		$resolver->assertAvailable('learniq', 'report-card', 'school-a');

	}//end testAssertAvailableRejectsDuplicateSlugForSameTenant()

	/**
	 * A different tenant may reuse the same slug within the same namespace.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-filinq-configurable-report-templates/specs/template-management/spec.md#scenario-slug-is-optional-and-namespace-scoped
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-slug-is-optional-and-namespace-scoped
	 */
	public function testAssertAvailableAllowsSameSlugForDifferentTenant(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn([
				'results' => [
					['id' => 'existing-tpl', 'namespace' => 'learniq', 'slug' => 'report-card', 'tenantId' => 'school-a'],
				],
				'total' => 1,
			]);

		$resolver = $this->buildResolver($mockObjectService);

		// No exception expected.
		$resolver->assertAvailable('learniq', 'report-card', 'school-b');
		$this->addToAssertionCount(1);

	}//end testAssertAvailableAllowsSameSlugForDifferentTenant()

	/**
	 * The same slug in another namespace is free: the availability search is
	 * scoped to the namespace asked for, and an empty answer accepts the slug.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-slug-is-optional-and-namespace-scoped
	 */
	public function testAssertAvailableSearchesOnlyTheNamespaceAskedFor(): void {
		$asked = [];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturnCallback(
			function (array $requestParams) use (&$asked): array {
				$asked[] = $requestParams;
				return [];
			}
		);
		// "learniq" holds report-card; "billing" holds nothing under that slug.
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 0]);

		$resolver = $this->buildResolver($mockObjectService);
		$resolver->assertAvailable('billing', 'report-card', null);

		$this->assertCount(expectedCount: 1, haystack: $asked);
		$this->assertSame(expected: 'billing', actual: $asked[0]['namespace']);
		$this->assertSame(expected: 'report-card', actual: $asked[0]['slug']);

	}//end testAssertAvailableSearchesOnlyTheNamespaceAskedFor()
}//end class
