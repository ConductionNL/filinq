<?php

/**
 * Unit tests for TemplateService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateVersionService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Unit tests for TemplateService
 *
 * This test class provides testing for the TemplateService functionality
 * including template creation, retrieval, updating, deletion, and validation.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 * @phpstan-extends TestCase
 */
class TemplateServiceTest extends TestCase {

	/**
	 * The TemplateService instance being tested
	 *
	 * @var TemplateService
	 */
	private TemplateService $templateService;

	/**
	 * Mocked ContainerInterface for dependency injection
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * Mocked IAppManager for app management
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Mocked OpenRegisterResolver for register/schema resolution
	 *
	 * @var OpenRegisterResolver|MockObject
	 */
	private OpenRegisterResolver|MockObject $mockRegisterResolver;

	/**
	 * Set up test environment before each test
	 *
	 * This method initializes the test environment by creating mock objects
	 * and setting up the TemplateService instance for testing.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockRegisterResolver = $this->createMock(OpenRegisterResolver::class);
		$mockVersionService = $this->createMock(TemplateVersionService::class);
		$mockUserSession = $this->createMock(IUserSession::class);

		// Default: getInstalledApps returns an empty array.
		$this->mockAppManager->method('getInstalledApps')
			->willReturn([]);

		$this->templateService = new TemplateService(
			new OpenRegisterAccess(apps: $this->mockAppManager, container: $this->mockContainer),
			$this->mockRegisterResolver,
			$mockVersionService,
			$mockUserSession,
			$this->createMock(IAppConfig::class)
		);

	}//end setUp()

	/**
	 * Clean up after each test
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		parent::tearDown();

	}//end tearDown()

	/**
	 * Helper to set up a TemplateService with OpenRegister available
	 *
	 * Reconfigures the mocks so that getInstalledApps returns openregister
	 * and the container returns the given mock ObjectService.
	 *
	 * @param ObjectService|MockObject $mockObjectService The mock ObjectService
	 *
	 * @return void
	 */
	private function setUpWithOpenRegister(ObjectService|MockObject $mockObjectService): void {
		// Recreate appManager mock that includes openregister.
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockAppManager->method('getInstalledApps')
			->willReturn(['openregister']);

		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockContainer->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->templateService = new TemplateService(
			new OpenRegisterAccess(apps: $this->mockAppManager, container: $this->mockContainer),
			$this->mockRegisterResolver,
			$this->createMock(TemplateVersionService::class),
			$this->createMock(IUserSession::class),
			$this->createMock(IAppConfig::class)
		);

	}//end setUpWithOpenRegister()

	/**
	 * Helper to set up a TemplateService with OpenRegister available and a
	 * caller-supplied TemplateVersionService mock.
	 *
	 * Mirrors setUpWithOpenRegister() but injects the given version service so
	 * tests can assert on the version-history side effects of update flows.
	 *
	 * @param ObjectService|MockObject $mockObjectService The mock ObjectService.
	 * @param TemplateVersionService|MockObject $mockVersionService The mock version service.
	 *
	 * @return void
	 */
	private function setUpWithOpenRegisterAndVersionService(
		ObjectService|MockObject $mockObjectService,
		TemplateVersionService|MockObject $mockVersionService,
	): void {
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockAppManager->method('getInstalledApps')
			->willReturn(['openregister']);

		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockContainer->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->templateService = new TemplateService(
			new OpenRegisterAccess(apps: $this->mockAppManager, container: $this->mockContainer),
			$this->mockRegisterResolver,
			$mockVersionService,
			$this->createMock(IUserSession::class),
			$this->configReturningDefaults()
		);

	}//end setUpWithOpenRegisterAndVersionService()

	/**
	 * An app config whose string reads answer with the default the caller passes.
	 *
	 * A bare mock answers '' and the lock timeout then reads as 0 minutes, so a
	 * lock created in the same test expires as soon as the clock ticks a second.
	 *
	 * @return IAppConfig|MockObject The config mock.
	 */
	private function configReturningDefaults(): IAppConfig|MockObject {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

		return $config;
	}//end configReturningDefaults()

	/**
	 * Test that createTemplate throws when namespace is missing
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-required-fields-validation
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-namespace-required-on-create
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-create-template-with-validation
	 */
	public function testCreateTemplateThrowsWhenNamespaceMissing(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Namespace is required');
		$this->expectExceptionCode(400);

		$this->templateService->createTemplate([
			'name' => 'Test Template',
			'content' => '<h1>Hello</h1>',
		]);

	}//end testCreateTemplateThrowsWhenNamespaceMissing()

	/**
	 * Test that createTemplate throws when namespace is invalid
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-namespace-validation-delegation
	 */
	public function testCreateTemplateThrowsWhenNamespaceInvalid(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Invalid namespace');

		$this->mockRegisterResolver->method('validateNamespace')
			->willThrowException(new \Exception('Invalid namespace: must be lowercase alphanumeric only', 400));

		$this->templateService->createTemplate([
			'namespace' => 'INVALID-NS!',
			'name' => 'Test Template',
			'content' => '<h1>Hello</h1>',
		]);

	}//end testCreateTemplateThrowsWhenNamespaceInvalid()

	/**
	 * Test that createTemplate throws when name is missing
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-required-fields-validation
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-create-template-with-validation
	 */
	public function testCreateTemplateThrowsWhenNameMissing(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Name is required');
		$this->expectExceptionCode(400);

		$this->templateService->createTemplate([
			'namespace' => 'testapp',
			'content' => '<h1>Hello</h1>',
		]);

	}//end testCreateTemplateThrowsWhenNameMissing()

	/**
	 * Test that createTemplate throws when content is missing
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-required-fields-validation
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-create-template-with-validation
	 */
	public function testCreateTemplateThrowsWhenContentMissing(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Content is required');
		$this->expectExceptionCode(400);

		$this->templateService->createTemplate([
			'namespace' => 'testapp',
			'name' => 'Test Template',
		]);

	}//end testCreateTemplateThrowsWhenContentMissing()

	/**
	 * Test that getObjectService throws when OpenRegister is not installed
	 *
	 * This indirectly tests getObjectService by calling a public method
	 * that depends on it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-openregister-unavailable
	 */
	public function testGetTemplatesThrowsWhenOpenRegisterNotAvailable(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister service is not available');

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$this->templateService->getTemplates();

	}//end testGetTemplatesThrowsWhenOpenRegisterNotAvailable()

	/**
	 * Test that getTemplates throws when template register/schema not configured
	 *
	 * @return void
	 */
	public function testGetTemplatesThrowsWhenNotConfigured(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Template register/schema not configured');

		// Need OpenRegister available to pass getObjectService check.
		$mockObjectService = $this->createMock(ObjectService::class);
		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willThrowException(new \Exception('Template register/schema not configured', 500));

		$this->templateService->getTemplates();

	}//end testGetTemplatesThrowsWhenNotConfigured()

	/**
	 * Test that getTemplate throws when template not found
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-delete-a-template
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-get-template-with-not-found-handling
	 */
	public function testGetTemplateThrowsWhenNotFound(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Template not found');
		$this->expectExceptionCode(404);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('find')
			->willReturn(null);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$this->templateService->getTemplate('non-existent-uuid');

	}//end testGetTemplateThrowsWhenNotFound()

	/**
	 * Test createTemplate with valid data succeeds
	 *
	 * @return void
	 */
	public function testCreateTemplateWithValidData(): void {
		$mockEntity = $this->createMock(ObjectEntity::class);
		$mockEntity->method('jsonSerialize')
			->willReturn([
				'id' => 'uuid-123',
				'namespace' => 'testapp',
				'name' => 'Test',
				'content' => '<p>Test</p>',
			]);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('saveObject')
			->willReturn($mockEntity);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$result = $this->templateService->createTemplate([
			'namespace' => 'testapp',
			'name' => 'Test',
			'content' => '<p>Test</p>',
		]);

		$this->assertIsArray($result);
		$this->assertEquals('uuid-123', $result['id']);

	}//end testCreateTemplateWithValidData()

	/**
	 * Test that updateTemplate snapshots the current state into version history
	 * before persisting the new state.
	 *
	 * Regression lock for the template versioning fix: updateTemplate() must
	 * call TemplateVersionService::createVersion() with the *existing* template
	 * state (fetched via getTemplate) before saving the merged update, so the
	 * pre-edit content is recoverable. The snapshot must use the prior state,
	 * not the incoming payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-template-version-on-update
	 */
	public function testUpdateTemplateSnapshotsExistingStateIntoVersionHistory(): void {
		$existing = [
			'id' => 'uuid-123',
			'namespace' => 'testapp',
			'name' => 'Original',
			'content' => '<p>Original</p>',
		];

		$savedEntity = $this->createMock(ObjectEntity::class);
		$savedEntity->method('jsonSerialize')
			->willReturn([
				'id' => 'uuid-123',
				'namespace' => 'testapp',
				'name' => 'Updated',
				'content' => '<p>Updated</p>',
			]);

		$mockObjectService = $this->createMock(ObjectService::class);
		// find() backs getTemplate(): returns the pre-edit state.
		$mockObjectService->method('find')->willReturn($existing);
		$mockObjectService->expects($this->once())
			->method('saveObject')
			->willReturn($savedEntity);

		$mockVersionService = $this->createMock(TemplateVersionService::class);
		// The version snapshot must capture the EXISTING (pre-edit) state.
		$mockVersionService->expects($this->once())
			->method('createVersion')
			->with(
				$this->equalTo('uuid-123'),
				$this->equalTo($existing),
				$this->anything(),
				$this->anything()
			);

		$this->setUpWithOpenRegisterAndVersionService($mockObjectService, $mockVersionService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$result = $this->templateService->updateTemplate('uuid-123', [
			'name' => 'Updated',
			'content' => '<p>Updated</p>',
		]);

		$this->assertIsArray($result);
		$this->assertEquals('Updated', $result['name']);

	}//end testUpdateTemplateSnapshotsExistingStateIntoVersionHistory()

	/**
	 * An update that names a new namespace and only a new name keeps the namespace and every field it did not send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#namespace-immutable-on-update
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-update-a-template
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-update-template-preserves-existing-data
	 */
	public function testAnUpdateKeepsTheNamespaceAndTheFieldsNotSent(): void {
		$existing = [
			'id' => 'abc-123',
			'namespace' => 'larpingapp',
			'name' => 'Original',
			'content' => '<p>Original</p>',
			'description' => 'A description',
		];
		$saved = null;
		$savedEntity = $this->createMock(ObjectEntity::class);
		$savedEntity->method('jsonSerialize')->willReturn(['id' => 'abc-123']);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($existing);
		$mockObjectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved, $savedEntity) {
				$saved = $object;
				return $savedEntity;
			}
		);
		$this->setUpWithOpenRegisterAndVersionService($mockObjectService, $this->createMock(TemplateVersionService::class));
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->templateService->updateTemplate('abc-123', ['namespace' => 'other', 'name' => 'Updated']);

		$this->assertSame('larpingapp', $saved['namespace']);
		$this->assertSame('Updated', $saved['name']);
		$this->assertSame('<p>Original</p>', $saved['content']);
		$this->assertSame('A description', $saved['description']);

	}//end testAnUpdateKeepsTheNamespaceAndTheFieldsNotSent()

	/**
	 * A save while another user holds a live lock is refused, and leaves no version.
	 *
	 * @return void
	 */
	public function testUpdateTemplateRefusesASaveUnderSomebodyElsesLock(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn(
			['id' => 'uuid-123', 'name' => 'Original', 'lockedBy' => 'bob', 'lockedAt' => (new \DateTime())->format(format: 'c')]
		);
		$mockObjectService->expects($this->never())->method('saveObject');
		$mockVersionService = $this->createMock(TemplateVersionService::class);
		$mockVersionService->expects($this->never())->method('createVersion');
		$this->setUpWithOpenRegisterAndVersionService($mockObjectService, $mockVersionService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->expectExceptionCode(409);
		$this->templateService->updateTemplate(id: 'uuid-123', data: ['name' => 'Overwritten']);

	}//end testUpdateTemplateRefusesASaveUnderSomebodyElsesLock()

	/**
	 * A save OpenRegister refuses adds no version row.
	 *
	 * @return void
	 */
	public function testARefusedSaveAddsNoVersion(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn(['id' => 'uuid-123', 'name' => 'Original']);
		$mockObjectService->method('saveObject')->willThrowException(new \RuntimeException('refused', 403));
		$mockVersionService = $this->createMock(TemplateVersionService::class);
		$mockVersionService->expects($this->never())->method('createVersion');
		$this->setUpWithOpenRegisterAndVersionService($mockObjectService, $mockVersionService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->expectException(\RuntimeException::class);
		$this->templateService->updateTemplate(id: 'uuid-123', data: ['name' => 'Updated']);

	}//end testARefusedSaveAddsNoVersion()

	/**
	 * Test deleteTemplate returns true on success
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-delete-a-template
	 */
	public function testDeleteTemplateReturnsTrue(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('deleteObject');

		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$result = $this->templateService->deleteTemplate('uuid-to-delete');

		$this->assertTrue($result);

	}//end testDeleteTemplateReturnsTrue()

	/**
	 * deleteTemplate scopes the delete to the template register and schema, so
	 * it cannot reach an object of another schema.
	 *
	 * @return void
	 */
	public function testDeleteTemplateIsScopedToTheTemplateSchema(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('deleteObject')
			->with(...LegacyObjectArgs::with(method: 'deleteObject', expected: [
					'uuid' => 'uuid-to-delete',
					'register' => 'reg-1',
					'schema' => 'schema-1',
				]))
			->willReturn(true);

		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->assertTrue($this->templateService->deleteTemplate('uuid-to-delete'));

	}//end testDeleteTemplateIsScopedToTheTemplateSchema()

	/**
	 * An id outside the template schema answers 404, like getTemplate.
	 *
	 * @return void
	 */
	public function testDeleteTemplateOutsideTheTemplateSchemaIsNotFound(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('deleteObject')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Object not found'));

		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Template not found');
		$this->expectExceptionCode(404);

		$this->templateService->deleteTemplate('uuid-of-another-schema');

	}//end testDeleteTemplateOutsideTheTemplateSchemaIsNotFound()

	/**
	 * Test getTemplatesByNamespace delegates to getTemplates with namespace filter
	 *
	 * @return void
	 */
	public function testGetTemplatesByNamespaceDelegatesToGetTemplates(): void {
		$expectedResults = [
			['id' => '1', 'name' => 'Template 1'],
			['id' => '2', 'name' => 'Template 2'],
		];

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('buildSearchQuery')
			->willReturn([]);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturn(['results' => $expectedResults, 'total' => 2]);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$result = $this->templateService->getTemplatesByNamespace('larpingapp');

		$this->assertCount(2, $result);
		$this->assertEquals('Template 1', $result[0]['name']);

	}//end testGetTemplatesByNamespaceDelegatesToGetTemplates()

	/**
	 * A consumer app's lookup is scoped to its namespace and asks for up to 100 templates.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-list-templates-with-namespace-filter
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-consumer-app-fetches-templates
	 */
	public function testGetTemplatesByNamespaceFiltersOnTheNamespaceAndAsksForAHundred(): void {
		$asked = null;
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturnCallback(
			function (mixed ...$args) use (&$asked): array {
				$asked = $args[0];
				return [];
			}
		);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(['results' => [['id' => '1', 'namespace' => 'larpingapp']], 'total' => 1]);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$result = $this->templateService->getTemplatesByNamespace('larpingapp');

		$this->assertSame('larpingapp', $asked['namespace']);
		$this->assertSame(100, $asked['_limit']);
		$this->assertSame(0, $asked['_offset']);
		$this->assertSame([['id' => '1', 'namespace' => 'larpingapp']], $result);

	}//end testGetTemplatesByNamespaceFiltersOnTheNamespaceAndAsksForAHundred()

	/**
	 * The listing hands the namespace, the search text, the limit and the offset to the query builder and answers the page with its total.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-email-templates-listed-by-namespace
	 * @spec openspec/specs/template-management/spec.md#scenario-list-templates-with-namespace-filter
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-paginated-listing
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-search-by-text
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-combined-filter-and-search
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-search-results-serialization
	 */
	public function testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal(): void {
		$asked = null;
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturnCallback(
			function (mixed ...$args) use (&$asked): array {
				$asked = $args;
				return ['built' => true];
			}
		);
		$page = ['results' => [['id' => 'c-1', 'name' => 'Character Sheet', 'namespace' => 'larpingapp']], 'total' => 50];
		$mockObjectService->expects($this->once())->method('searchObjectsPaginated')->with(['built' => true])->willReturn($page);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$result = $this->templateService->getTemplates(filters: ['namespace' => 'larpingapp', '_search' => 'character'], limit: 10, offset: 20);

		$this->assertSame($page, $result);
		$this->assertSame(
			['namespace' => 'larpingapp', '_search' => 'character', '_limit' => 10, '_offset' => 20],
			$asked[0] ?? $asked['requestParams']
		);
	}//end testGetTemplatesForwardsFiltersSearchAndPaginationAndKeepsTheTotal()

	/**
	 * Test getTemplatesByNamespace returns empty array when no results key
	 *
	 * @return void
	 */
	public function testGetTemplatesByNamespaceReturnsEmptyWhenNoResults(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())
			->method('buildSearchQuery')
			->willReturn([]);
		$mockObjectService->expects($this->once())
			->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 0]);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockRegisterResolver->method('getRegisterAndSchema')
			->willReturn([
				'register' => 'reg-1',
				'schema' => 'schema-1',
			]);

		$result = $this->templateService->getTemplatesByNamespace('emptyns');

		$this->assertEmpty($result);

	}//end testGetTemplatesByNamespaceReturnsEmptyWhenNoResults()

	/**
	 * A duplicate of an office template carries its type, source, binding,
	 * tags, mapping and report (office-template-authoring REQ-DDOTA-007).
	 *
	 * @return void
	 */
	public function testADuplicateOfAnOfficeTemplateCarriesItsSource(): void {
		$original = [
			'id' => 't-1', 'name' => 'Brief', 'namespace' => 'filinq', 'content' => 'tekst',
			'templateType' => 'office', 'sourceFileId' => 9, 'contentHash' => 'abc', 'boundRegister' => 'dossier', 'boundSchema' => 'dossier',
			'mergeFields' => [['path' => 'naam']], 'fieldMap' => ['naam' => 'aanvrager.naam'], 'tagReport' => ['unknown' => []], 'lockedBy' => 'x',
		];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($original);
		$mockObjectService->expects($this->once())->method('saveObject')
			->with($this->callback(
				static fn (array $object): bool => $object['name'] === 'Brief (kopie)'
					&& $object['templateType'] === 'office'
					&& $object['sourceFileId'] === 9
					&& $object['contentHash'] === 'abc'
					&& $object['boundSchema'] === 'dossier'
					&& $object['fieldMap'] === ['naam' => 'aanvrager.naam']
					&& $object['mergeFields'] === [['path' => 'naam']]
					&& isset($object['lockedBy']) === false
			))
			->willReturn(['id' => 't-2']);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'templates', 'schema' => 'template']);

		$this->assertSame(['id' => 't-2'], $this->templateService->duplicateTemplate(id: 't-1'));
	}//end testADuplicateOfAnOfficeTemplateCarriesItsSource()

	/**
	 * Rendering an older version of an office template uses that version's
	 * source file.
	 *
	 * @return void
	 */
	public function testAnOlderOfficeVersionRendersItsOwnSource(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn(['id' => 't-1', 'content' => 'nieuw', 'templateType' => 'office', 'sourceFileId' => 22, 'contentHash' => 'bbb']);
		$versions = $this->createMock(TemplateVersionService::class);
		$versions->method('getNextVersionNumber')->willReturn(3);
		$versions->method('findVersionByNumber')->with('t-1', 1)->willReturn(['content' => 'oud', 'sourceFileId' => 11, 'contentHash' => 'aaa', 'editor' => 'x']);
		$this->setUpWithOpenRegisterAndVersionService($mockObjectService, $versions);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'templates', 'schema' => 'template']);

		$template = $this->templateService->getTemplateAtVersion(id: 't-1', version: 1);

		$this->assertSame(['oud', 11, 'aaa', 1, 'office'], [$template['content'], $template['sourceFileId'], $template['contentHash'], $template['version'], $template['templateType']]);
		$this->assertArrayNotHasKey('editor', $template);
	}//end testAnOlderOfficeVersionRendersItsOwnSource()

	/**
	 * Reading one template answers every field of the stored object.
	 *
	 * Scenario: Get single template (template-management).
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-get-single-template
	 */
	public function testGetTemplateAnswersEveryFieldOfTheStoredObject(): void {
		$stored = ['id' => 'abc-123', 'namespace' => 'larpingapp', 'name' => 'Sheet', 'content' => '<p>x</p>', 'description' => 'd'];
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('jsonSerialize')->willReturn($stored);
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->once())->method('find')->willReturn($entity);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->assertSame($stored, $this->templateService->getTemplate('abc-123'));
	}//end testGetTemplateAnswersEveryFieldOfTheStoredObject()

	/**
	 * A raw array from the object service is answered as it is, with no error.
	 *
	 * Scenario: Non-object results (template-management).
	 *
	 * @spec openspec/specs/template-management/spec.md
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-non-object-results
	 */
	public function testARawArrayFromTheObjectServiceIsAnsweredAsItIs(): void {
		$stored = ['id' => 'abc-123', 'namespace' => 'larpingapp', 'name' => 'Sheet', 'content' => '<p>x</p>'];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($stored);
		$mockObjectService->method('saveObject')->willReturn($stored);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockRegisterResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg-1', 'schema' => 'schema-1']);

		$this->assertSame($stored, $this->templateService->getTemplate('abc-123'));
		$this->assertSame($stored, $this->templateService->createTemplate(['namespace' => 'larpingapp', 'name' => 'Sheet', 'content' => '<p>x</p>']));
	}//end testARawArrayFromTheObjectServiceIsAnsweredAsItIs()
}//end class
