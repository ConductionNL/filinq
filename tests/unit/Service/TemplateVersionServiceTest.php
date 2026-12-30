<?php

/**
 * Unit tests for TemplateVersionService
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
 * @spec openspec/changes/advanced-template-management/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\TemplateService;
use OCA\Filinq\Service\TemplateVersionService;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Unit tests for TemplateVersionService
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class TemplateVersionServiceTest extends TestCase {

	/**
	 * The TemplateVersionService instance under test
	 *
	 * @var TemplateVersionService
	 */
	private TemplateVersionService $versionService;

	/**
	 * Mock ContainerInterface
	 *
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * Mock IAppManager
	 *
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * Mock OpenRegisterResolver
	 *
	 * @var OpenRegisterResolver|MockObject
	 */
	private OpenRegisterResolver|MockObject $mockResolver;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockResolver = $this->createMock(OpenRegisterResolver::class);

		// Default: no openregister installed.
		$this->mockAppManager->method('getInstalledApps')->willReturn([]);

		$this->versionService = new TemplateVersionService(
			new DocumentObjectServiceResolver(container: $this->mockContainer, appManager: $this->mockAppManager),
			$this->mockResolver
		);

	}//end setUp()

	/**
	 * Helper: re-build service with OpenRegister available
	 *
	 * @param ObjectService|MockObject $mockObjectService Mock ObjectService
	 *
	 * @return void
	 */
	private function setUpWithOpenRegister(ObjectService|MockObject $mockObjectService): void {
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);

		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockContainer->method('get')
			->with('OCA\OpenRegister\Service\ObjectService')
			->willReturn($mockObjectService);

		$this->versionService = new TemplateVersionService(
			new DocumentObjectServiceResolver(container: $this->mockContainer, appManager: $this->mockAppManager),
			$this->mockResolver
		);

	}//end setUpWithOpenRegister()

	/**
	 * Test createVersion throws when OpenRegister is not available
	 *
	 * @return void
	 */
	public function testCreateVersionThrowsWhenOpenRegisterUnavailable(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister service is not available');

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'schema']);

		$this->versionService->createVersion(
			templateId: 'tmpl-1',
			templateState: ['content' => '<p>Hi</p>', 'name' => 'T'],
			editor: 'admin'
		);

	}//end testCreateVersionThrowsWhenOpenRegisterUnavailable()

	/**
	 * Test createVersion saves version object and returns array
	 *
	 * @return void
	 */
	public function testCreateVersionSavesObjectAndReturnsArray(): void {
		$mockEntity = $this->createMock(ObjectEntity::class);
		$mockEntity->method('jsonSerialize')->willReturn(
			[
				'id' => 'ver-1',
				'templateId' => 'tmpl-1',
				'version' => 1,
				'editor' => 'admin',
			]
		);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 0]);
		$mockObjectService->expects($this->once())
			->method('saveObject')
			->willReturn($mockEntity);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$result = $this->versionService->createVersion(
			templateId: 'tmpl-1',
			templateState: [
				'content' => '<p>Hello</p>',
				'name' => 'Test Template',
				'description' => 'Desc',
				'format' => 'A4',
				'orientation' => 'P',
			],
			editor: 'admin',
			changelog: 'Initial version'
		);

		$this->assertIsArray($result);
		$this->assertEquals('ver-1', $result['id']);
		$this->assertEquals(1, $result['version']);

	}//end testCreateVersionSavesObjectAndReturnsArray()

	/**
	 * Test getVersions returns paginated result
	 *
	 * @return void
	 */
	public function testGetVersionsReturnsPaginatedResult(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(
				[
					'results' => [
						['id' => 'ver-2', 'version' => 2],
						['id' => 'ver-1', 'version' => 1],
					],
					'total' => 2,
				]
			);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$result = $this->versionService->getVersions(templateId: 'tmpl-1');

		$this->assertIsArray($result);
		$this->assertEquals(2, $result['total']);
		$this->assertCount(2, $result['results']);

	}//end testGetVersionsReturnsPaginatedResult()

	/**
	 * A snapshot stores the captured fields, the editor and the changelog, numbered one above the existing total.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-snapshotting-creates-a-numbered-version
	 */
	public function testASnapshotIsNumberedAboveTheExistingTotalAndStoresEditorAndChangelog(): void {
		$saved = [];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 4]);
		$mockObjectService->expects($this->exactly(2))
			->method('saveObject')
			->willReturnCallback(
				function (mixed ...$args) use (&$saved) {
					$saved[] = $args[0];
					return ['id' => 'ver-x'];
				}
			);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$this->versionService->createVersion(
			templateId: 'tmpl-1',
			templateState: ['content' => '<p>Hi</p>', 'name' => 'Brief', 'description' => 'D', 'format' => 'A5', 'orientation' => 'L'],
			editor: 'alice',
			changelog: 'Fixed the greeting'
		);
		$this->versionService->createVersion(templateId: 'tmpl-1', templateState: [], editor: 'bob');

		$this->assertSame(5, $saved[0]['version']);
		$this->assertSame('tmpl-1', $saved[0]['templateId']);
		$this->assertSame('<p>Hi</p>', $saved[0]['content']);
		$this->assertSame('Brief', $saved[0]['name']);
		$this->assertSame('D', $saved[0]['description']);
		$this->assertSame('A5', $saved[0]['format']);
		$this->assertSame('L', $saved[0]['orientation']);
		$this->assertSame('alice', $saved[0]['editor']);
		$this->assertSame('Fixed the greeting', $saved[0]['changelog']);
		$this->assertSame('', $saved[1]['changelog'], 'An omitted changelog is stored as an empty string.');
		$this->assertSame('bob', $saved[1]['editor']);

	}//end testASnapshotIsNumberedAboveTheExistingTotalAndStoresEditorAndChangelog()

	/**
	 * The history is asked newest first, with a limit of 20 and an offset of 0 unless the caller says otherwise.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-paginated-version-history
	 */
	public function testTheHistoryIsOrderedNewestFirstAndPaginatedWithDefaults(): void {
		$asked = [];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturnCallback(
			function (mixed ...$args) use (&$asked): array {
				$asked[] = $args[0];
				return [];
			}
		);
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [['id' => 'v3'], ['id' => 'v2']], 'total' => 7]);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$default = $this->versionService->getVersions(templateId: 'tmpl-1');
		$this->versionService->getVersions(templateId: 'tmpl-1', limit: 5, offset: 10);

		$this->assertSame(['version' => 'desc'], $asked[0]['_order']);
		$this->assertSame(20, $asked[0]['_limit']);
		$this->assertSame(0, $asked[0]['_offset']);
		$this->assertSame('tmpl-1', $asked[0]['templateId']);
		$this->assertSame(5, $asked[1]['_limit']);
		$this->assertSame(10, $asked[1]['_offset']);
		$this->assertSame(7, $default['total']);
		$this->assertCount(2, $default['results']);

	}//end testTheHistoryIsOrderedNewestFirstAndPaginatedWithDefaults()

	/**
	 * Test getVersion throws when version not found
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-single-version-lookup
	 */
	public function testGetVersionThrowsWhenNotFound(): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Version not found');
		$this->expectExceptionCode(404);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn(null);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$this->versionService->getVersion(versionId: 'nonexistent');

	}//end testGetVersionThrowsWhenNotFound()

	/**
	 * Test getVersion returns array when found
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-template-version-on-update
	 */
	public function testGetVersionReturnsArrayWhenFound(): void {
		$mockEntity = $this->createMock(ObjectEntity::class);
		$mockEntity->method('jsonSerialize')->willReturn(
			[
				'id' => 'ver-1',
				'version' => 1,
				'content' => '<p>v1</p>',
			]
		);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($mockEntity);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$result = $this->versionService->getVersion(versionId: 'ver-1');

		$this->assertIsArray($result);
		$this->assertEquals('ver-1', $result['id']);

	}//end testGetVersionReturnsArrayWhenFound()

	/**
	 * Test getNextVersionNumber returns count + 1
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#scenario-template-version-on-update
	 */
	public function testGetNextVersionNumberReturnsCountPlusOne(): void {
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 3]);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$result = $this->versionService->getNextVersionNumber(templateId: 'tmpl-1');

		$this->assertEquals(4, $result);

	}//end testGetNextVersionNumberReturnsCountPlusOne()

	/**
	 * Test getDiff returns both versions
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-versioning-diff-and-locking
	 */
	public function testGetDiffReturnsBothVersions(): void {
		$entityFrom = $this->createMock(ObjectEntity::class);
		$entityFrom->method('jsonSerialize')
			->willReturn(['id' => 'ver-1', 'version' => 1, 'content' => '<p>v1</p>']);

		$entityTo = $this->createMock(ObjectEntity::class);
		$entityTo->method('jsonSerialize')
			->willReturn(['id' => 'ver-2', 'version' => 2, 'content' => '<p>v2</p>']);

		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->expects($this->exactly(2))
			->method('find')
			->willReturnOnConsecutiveCalls($entityFrom, $entityTo);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$result = $this->versionService->getDiff(
			versionIdFrom: 'ver-1',
			versionIdTo: 'ver-2'
		);

		$this->assertArrayHasKey('from', $result);
		$this->assertArrayHasKey('to', $result);
		$this->assertEquals('ver-1', $result['from']['id']);
		$this->assertEquals('ver-2', $result['to']['id']);

	}//end testGetDiffReturnsBothVersions()

	/**
	 * Test restoreVersion creates snapshot and updates template
	 *
	 * @return void
	 */
	public function testRestoreVersionCreatesSnapshotAndUpdatesTemplate(): void {
		$currentState = [
			'id' => 'tmpl-1',
			'content' => '<p>current</p>',
			'name' => 'Current Name',
		];

		$targetVersionData = [
			'id' => 'ver-2',
			'templateId' => 'tmpl-1',
			'version' => 2,
			'content' => '<p>v2 content</p>',
			'name' => 'Old Name',
			'description' => '',
			'format' => 'A4',
			'orientation' => 'P',
		];

		$restoredTemplate = array_merge(
			$currentState,
			[
				'content' => $targetVersionData['content'],
				'name' => $targetVersionData['name'],
			]
		);

		$targetEntity = $this->createMock(ObjectEntity::class);
		$targetEntity->method('jsonSerialize')->willReturn($targetVersionData);

		$snapshotEntity = $this->createMock(ObjectEntity::class);
		$snapshotEntity->method('jsonSerialize')
			->willReturn(['id' => 'ver-3', 'version' => 3]);

		$mockObjectService = $this->createMock(ObjectService::class);
		// First call: find target version; second call: paginated count for next version number.
		$mockObjectService->method('find')->willReturn($targetEntity);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')
			->willReturn(['results' => [], 'total' => 2]);
		$mockObjectService->method('saveObject')->willReturn($snapshotEntity);

		$this->setUpWithOpenRegister($mockObjectService);

		$this->mockResolver->method('getVersionRegisterAndSchema')
			->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$mockTemplateService = $this->createMock(TemplateService::class);
		$mockTemplateService->method('getTemplate')->willReturn($currentState);
		$mockTemplateService->method('updateTemplateWithoutVersion')
			->willReturn($restoredTemplate);

		$result = $this->versionService->restoreVersion(
			templateId: 'tmpl-1',
			versionId: 'ver-2',
			editor: 'admin',
			service: $mockTemplateService
		);

		$this->assertIsArray($result);
		$this->assertEquals('<p>v2 content</p>', $result['content']);

	}//end testRestoreVersionCreatesSnapshotAndUpdatesTemplate()

	/**
	 * A restore first saves the current state as a version saying which version it restores, then writes the target's fields back.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-restore-writes-auto-snapshot-then-overwrites-template
	 */
	public function testARestoreSnapshotsTheCurrentStateBeforeWritingTheTargetBack(): void {
		$target = $this->createMock(originalClassName: ObjectEntity::class);
		$target->method('jsonSerialize')->willReturn(
			[
				'id'          => 'ver-2',
				'templateId'  => 'tmpl-1',
				'version'     => 2,
				'content'     => '<p>v2</p>',
				'name'        => 'Old Name',
				'description' => 'Old',
				'format'      => 'A3',
				'orientation' => 'L',
			]
		);
		$snapshot = $this->createMock(originalClassName: ObjectEntity::class);
		$snapshot->method('jsonSerialize')->willReturn(['id' => 'ver-3', 'version' => 3]);

		$order = [];
		$saved = [];
		$objects = $this->createMock(originalClassName: ObjectService::class);
		$objects->method('find')->willReturn($target);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 2]);
		$objects->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$order, &$saved, $snapshot): ObjectEntity {
				$order[] = 'snapshot';
				$saved[] = $object;
				return $snapshot;
			}
		);
		$this->setUpWithOpenRegister(mockObjectService: $objects);
		$this->mockResolver->method('getVersionRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$templates = $this->createMock(originalClassName: TemplateService::class);
		$templates->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'content' => '<p>current</p>', 'name' => 'Current Name']);
		$templates->expects($this->once())->method('updateTemplateWithoutVersion')->willReturnCallback(
			static function (string $id, array $data) use (&$order): array {
				$order[] = 'restore';
				return array_merge(['id' => $id], $data);
			}
		);

		$result = $this->versionService->restoreVersion(templateId: 'tmpl-1', versionId: 'ver-2', editor: 'admin', service: $templates);

		$this->assertSame(expected: ['snapshot', 'restore'], actual: $order);
		$this->assertCount(expectedCount: 1, haystack: $saved);
		$this->assertSame(expected: 'Auto-saved before restore to version 2', actual: $saved[0]['changelog']);
		$this->assertSame(expected: '<p>current</p>', actual: $saved[0]['content']);
		$this->assertSame(expected: '<p>v2</p>', actual: $result['content']);
		$this->assertSame(expected: 'Old Name', actual: $result['name']);
		$this->assertSame(expected: 'Old', actual: $result['description']);
		$this->assertSame(expected: 'A3', actual: $result['format']);
		$this->assertSame(expected: 'L', actual: $result['orientation']);

	}//end testARestoreSnapshotsTheCurrentStateBeforeWritingTheTargetBack()

	/**
	 * Restoring writes back the page setup of the stored version, not the defaults.
	 *
	 * @return void
	 */
	public function testRestoreVersionWritesBackThePageSetup(): void {
		$target = [
			'id' => 'ver-5',
			'templateId' => 'tmpl-1',
			'version' => 5,
			'content' => '<p>v5</p>',
			'name' => 'Landscape',
			'description' => 'Wide',
			'format' => 'A3',
			'orientation' => 'L',
		];
		$targetEntity = $this->createMock(ObjectEntity::class);
		$targetEntity->method('jsonSerialize')->willReturn($target);
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($targetEntity);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 5]);
		$mockObjectService->method('saveObject')->willReturn($targetEntity);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockResolver->method('getVersionRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$templates = $this->createMock(TemplateService::class);
		$templates->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'content' => 'now', 'name' => 'Now']);
		$templates->expects($this->once())->method('updateTemplateWithoutVersion')
			->with('tmpl-1', ['content' => '<p>v5</p>', 'name' => 'Landscape', 'description' => 'Wide', 'format' => 'A3', 'orientation' => 'L'])
			->willReturn(['id' => 'tmpl-1']);

		$this->versionService->restoreVersion(templateId: 'tmpl-1', versionId: 'ver-5', editor: 'admin', service: $templates);

	}//end testRestoreVersionWritesBackThePageSetup()

	/**
	 * An office template's snapshot names its source file and checksum, and
	 * restoring it re-points the template at both
	 * (office-template-authoring REQ-DDOTA-006).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/template-management/spec.md#scenario-versioning-diff-and-locking
	 */
	public function testAnOfficeVersionKeepsAndRestoresItsSource(): void {
		$saved = [];
		$target = ['id' => 'ver-1', 'templateId' => 'tmpl-1', 'version' => 1, 'content' => 'oud', 'name' => 'Brief', 'sourceFileId' => 11, 'contentHash' => 'aaa'];
		$targetEntity = $this->createMock(ObjectEntity::class);
		$targetEntity->method('jsonSerialize')->willReturn($target);
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('find')->willReturn($targetEntity);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 1]);
		$mockObjectService->method('saveObject')->willReturnCallback(
			static function (array $object=[]) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockResolver->method('getVersionRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$templates = $this->createMock(TemplateService::class);
		$templates->method('getTemplate')->willReturn(['id' => 'tmpl-1', 'content' => 'nieuw', 'name' => 'Brief', 'templateType' => 'office', 'sourceFileId' => 22, 'contentHash' => 'bbb']);
		$templates->expects($this->once())->method('updateTemplateWithoutVersion')
			->with('tmpl-1', ['content' => 'oud', 'name' => 'Brief', 'description' => '', 'format' => 'A4', 'orientation' => 'P', 'sourceFileId' => 11, 'contentHash' => 'aaa'])
			->willReturn(['id' => 'tmpl-1', 'sourceFileId' => 11]);

		$result = $this->versionService->restoreVersion(templateId: 'tmpl-1', versionId: 'ver-1', editor: 'admin', service: $templates);

		$this->assertSame(['id' => 'tmpl-1', 'sourceFileId' => 11], $result);
		$this->assertSame([22, 'bbb'], [$saved[0]['sourceFileId'], $saved[0]['contentHash']]);
	}//end testAnOfficeVersionKeepsAndRestoresItsSource()

	/**
	 * A Twig snapshot carries no source fields.
	 *
	 * @return void
	 */
	public function testATwigSnapshotHasNoSourceFields(): void {
		$saved = [];
		$mockObjectService = $this->createMock(ObjectService::class);
		$mockObjectService->method('buildSearchQuery')->willReturn([]);
		$mockObjectService->method('searchObjectsPaginated')->willReturn(['results' => [], 'total' => 0]);
		$mockObjectService->method('saveObject')->willReturnCallback(
			static function (array $object=[]) use (&$saved): array {
				$saved[] = $object;
				return $object;
			}
		);
		$this->setUpWithOpenRegister($mockObjectService);
		$this->mockResolver->method('getVersionRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		$this->versionService->createVersion(templateId: 't', templateState: ['content' => '{{ x }}', 'sourceFileId' => null], editor: 'admin');

		$this->assertArrayNotHasKey('sourceFileId', $saved[0]);
		$this->assertArrayNotHasKey('contentHash', $saved[0]);
	}//end testATwigSnapshotHasNoSourceFields()
	/**
	 * A service whose template and version chain are the given rows.
	 *
	 * @param mixed             $template The template find() answers.
	 * @param array<int, mixed> $chain    The version rows.
	 *
	 * @return TemplateVersionService The service.
	 */
	private function serviceOver(mixed $template, array $chain): TemplateVersionService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($template);
		$objects->method('buildSearchQuery')->willReturn([]);
		$objects->method('searchObjectsPaginated')->willReturn(['results' => $chain]);
		$this->setUpWithOpenRegister(mockObjectService: $objects);
		$this->mockResolver->method('getRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'template']);
		$this->mockResolver->method('getVersionRegisterAndSchema')->willReturn(['register' => 'reg', 'schema' => 'templateVersion']);

		return $this->versionService;

	}//end serviceOver()

	/**
	 * A version stored as a plain array is answered as it is.
	 *
	 * @return void
	 */
	public function testGetVersionReturnsAPlainArrayRow(): void {
		$service = $this->serviceOver(template: ['id' => 'ver-2', 'version' => 2], chain: []);

		$this->assertSame(['id' => 'ver-2', 'version' => 2], $service->getVersion(versionId: 'ver-2'));

	}//end testGetVersionReturnsAPlainArrayRow()

	/**
	 * Entity rows are read through jsonSerialize, both for the template and for the chain.
	 *
	 * @return void
	 */
	public function testTheVersionInForceReadsEntityRows(): void {
		$template = $this->createMock(ObjectEntity::class);
		$template->method('jsonSerialize')->willReturn(['@self' => ['created' => '2026-01-01T00:00:00+00:00']]);
		$snapshot = $this->createMock(ObjectEntity::class);
		$snapshot->method('jsonSerialize')->willReturn(['version' => 1, '@self' => ['created' => '2026-03-01T00:00:00+00:00']]);

		$service = $this->serviceOver(template: $template, chain: [$snapshot]);

		$this->assertSame(1, $service->versionInForceAt('tmpl-1', new \DateTimeImmutable('2026-02-01T00:00:00+00:00')));
		$this->assertSame(2, $service->versionInForceAt('tmpl-1', new \DateTimeImmutable('2026-04-01T00:00:00+00:00')));

	}//end testTheVersionInForceReadsEntityRows()

	/**
	 * Without a readable creation moment there is no version in force.
	 *
	 * @return void
	 */
	public function testNoVersionInForceWithoutReadableMoments(): void {
		$moment = new \DateTimeImmutable('2026-04-01T00:00:00+00:00');

		$this->assertNull($this->serviceOver(template: null, chain: [])->versionInForceAt('tmpl-1', $moment), 'missing template');
		$this->assertNull($this->serviceOver(template: ['@self' => ['created' => '']], chain: [])->versionInForceAt('tmpl-1', $moment), 'empty created');
		$this->assertNull($this->serviceOver(template: ['@self' => ['created' => 'not a date']], chain: [])->versionInForceAt('tmpl-1', $moment), 'unreadable created');
		$this->assertNull(
			$this->serviceOver(template: ['@self' => ['created' => '2026-01-01T00:00:00+00:00']], chain: [['version' => 1]])->versionInForceAt('tmpl-1', $moment),
			'a snapshot without a moment'
		);

	}//end testNoVersionInForceWithoutReadableMoments()
}//end class
