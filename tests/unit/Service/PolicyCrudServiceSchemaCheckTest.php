<?php

/**
 * Unit tests for PolicyCrudService's schema check on a single-record lookup,
 * which resolves OpenRegister's SchemaMapper through the injected container.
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

use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\PolicyCrudService;
use OCA\Filinq\Service\SettingsService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A record found under another schema must not be answered as a prohibition.
 */
class PolicyCrudServiceSchemaCheckTest extends TestCase {

	/**
	 * A found record that reports the given schema id.
	 *
	 * @param string $schemaId The schema id the record reports.
	 *
	 * @return object
	 */
	private function record(string $schemaId): object {
		return new class($schemaId) {
			/**
			 * @param string $schemaId The schema id.
			 */
			public function __construct(private readonly string $schemaId) {
			}

			/**
			 * @return string
			 */
			public function getSchema(): string {
				return $this->schemaId;
			}

			/**
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'abc', 'title' => 'Rule'];
			}
		};

	}//end record()

	/**
	 * A container whose SchemaMapper resolves the looked-up slug to schema id 7.
	 *
	 * @return ContainerInterface
	 */
	private function container(): ContainerInterface {
		$mapper = new class {
			/**
			 * @param string $id The schema slug.
			 *
			 * @return object
			 */
			public function find(string $id): object {
				return new class {
					/** @return int */
					public function getId(): int {
						return 7;
					}

					/** @return string */
					public function getUuid(): string {
						return 'schema-uuid';
					}

					/** @return string */
					public function getSlug(): string {
						return 'publicationProhibition';
					}
				};
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')
			->with('OCA\OpenRegister\Db\SchemaMapper')
			->willReturn($mapper);

		return $container;

	}//end container()

	/**
	 * Build the service with an ObjectService that finds the given record.
	 *
	 * @param object                  $found     The record ObjectService::find returns.
	 * @param ContainerInterface|null $container The container, or none.
	 *
	 * @return PolicyCrudService
	 */
	private function buildService(object $found, ?ContainerInterface $container): PolicyCrudService {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturn($found);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getObjectService')->willReturn($objects);

		return new PolicyCrudService(
			settingsService: $settings,
			consentService: $this->createMock(ConsentService::class),
			groupManager: $this->createMock(IGroupManager::class),
			userSession: $this->createMock(IUserSession::class),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);

	}//end buildService()

	/**
	 * A record of another schema (id 9) is not a prohibition: not found.
	 *
	 * @return void
	 */
	public function testRecordOfAnotherSchemaIsNotFound(): void {
		$service = $this->buildService(found: $this->record(schemaId: '9'), container: $this->container());

		$this->assertNull($service->getProhibition('abc'));

	}//end testRecordOfAnotherSchemaIsNotFound()

	/**
	 * A record whose schema id matches the resolved prohibition schema is answered.
	 *
	 * @return void
	 */
	public function testRecordOfTheProhibitionSchemaIsAnswered(): void {
		$service = $this->buildService(found: $this->record(schemaId: '7'), container: $this->container());

		$row = $service->getProhibition('abc');

		$this->assertIsArray($row);
		$this->assertSame('abc', $row['id']);

	}//end testRecordOfTheProhibitionSchemaIsAnswered()

	/**
	 * Without a container the check cannot resolve the schema and stays lenient.
	 *
	 * @return void
	 */
	public function testWithoutAContainerTheRecordIsAnswered(): void {
		$service = $this->buildService(found: $this->record(schemaId: '9'), container: null);

		$this->assertIsArray($service->getProhibition('abc'));

	}//end testWithoutAContainerTheRecordIsAnswered()

	/**
	 * A record that names the looked-up schema by its slug is answered without a lookup.
	 *
	 * @return void
	 */
	public function testARecordNamingTheSchemaSlugIsAnsweredWithoutALookup(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$service = $this->buildService(found: $this->record(schemaId: 'publicationProhibition'), container: $container);

		$this->assertIsArray($service->getProhibition('abc'));

	}//end testARecordNamingTheSchemaSlugIsAnsweredWithoutALookup()

	/**
	 * When the schema cannot be resolved the check stays lenient.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaLeavesTheRecordAnswered(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no SchemaMapper'));
		$service = $this->buildService(found: $this->record(schemaId: '9'), container: $container);

		$this->assertIsArray($service->getProhibition('abc'));

	}//end testAnUnresolvableSchemaLeavesTheRecordAnswered()

}//end class
