<?php

/**
 * Entity relation reads tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\DossierFolderResolver;
use OCA\Filinq\Service\DossierObjectRepository;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\SkipRelationConsentClassifier;
use OCA\Filinq\Service\SkipRelationConsentGate;
use OCP\App\IAppManager;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use stdClass;

/**
 * The redaction reads resolve through the interface first and the mapper second.
 */
#[CoversClass(OpenRegisterServiceLocator::class)]
#[CoversClass(DossierObjectRepository::class)]
#[CoversClass(SkipRelationConsentGate::class)]
#[UsesClass(SkipRelationConsentClassifier::class)]
#[UsesClass(DossierFolderResolver::class)]
class EntityRelationReadsTest extends TestCase {

	/**
	 * A locator that answers the given objects by class name and refuses the rest.
	 *
	 * @param array<string, object> $bound The services by class name.
	 *
	 * @return OpenRegisterServiceLocator The double.
	 */
	private function locator(array $bound, bool $installed=true): OpenRegisterServiceLocator {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(($installed === true) ? ['openregister'] : []);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $className) use ($bound): object {
				if (isset($bound[$className]) === false) {
					throw new RuntimeException($className . ' is not bound.');
				}

				return $bound[$className];
			}
		);

		return new OpenRegisterServiceLocator($apps, $container);
	}//end locator()

	/**
	 * The bound interface wins over the mapper.
	 *
	 * @return void
	 */
	public function testTheBoundInterfaceIsResolvedFirst(): void {
		$reads = new stdClass();
		$locator = $this->locator([OpenRegisterServiceLocator::ENTITY_RELATION_READS => $reads, OpenRegisterServiceLocator::ENTITY_RELATION_MAPPER => new stdClass()]);

		$this->assertSame($reads, $locator->entityRelationReads());
	}//end testTheBoundInterfaceIsResolvedFirst()

	/**
	 * An OpenRegister that binds no interface still answers through the mapper.
	 *
	 * @return void
	 */
	public function testWithoutTheInterfaceTheMapperIsResolved(): void {
		$mapper = new stdClass();
		$locator = $this->locator([OpenRegisterServiceLocator::ENTITY_RELATION_MAPPER => $mapper]);

		$this->assertSame($mapper, $locator->entityRelationReads());
	}//end testWithoutTheInterfaceTheMapperIsResolved()

	/**
	 * Without OpenRegister both names fail and the failure reaches the caller.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheFailureReachesTheCaller(): void {
		$this->expectException(RuntimeException::class);

		$this->locator(bound: [])->entityRelationReads();
	}//end testWithoutOpenRegisterTheFailureReachesTheCaller()

	/**
	 * A skipped-values read on the reads service is used, trimmed, without the mapper rows.
	 *
	 * @return void
	 */
	public function testTheGateReadsTheSkippedValuesFromTheReads(): void {
		$reads = new class() {
			/**
			 * The skipped values of the file.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array<int, string>
			 */
			public function findSkippedEntityValuesForFile(int $fileId): array {
				return [' Anneke Jansen ', ''];
			}
		};
		$mapper = new class() {
			/**
			 * Must not be read when the reads service answers.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array
			 */
			public function findEntitiesForFile(int $fileId): array {
				throw new RuntimeException('the mapper rows were read');
			}
		};
		$locator = $this->locator([OpenRegisterServiceLocator::ENTITY_RELATION_READS => $reads, OpenRegisterServiceLocator::ENTITY_RELATION_MAPPER => $mapper]);
		$crud = $this->createMock(ConsentCrudService::class);
		$crud->method('getConsentConfig')->willReturn(['register' => 'r', 'schema' => 's']);
		$service = $this->createMock(ConsentService::class);
		$service->method('getConsentsByDocument')->willReturn(
			[['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2027-01-06T12:00:00+00:00']]
		);
		$gate = new SkipRelationConsentGate(locator: $locator, consentConfig: $crud, consents: $service, logger: $this->createMock(LoggerInterface::class));

		$blocking = $gate->blockingConsents(fileId: 7, now: new DateTimeImmutable('2026-12-27T12:00:00+00:00'));

		$this->assertSame(['c-1'], array_column($blocking, 'consentId'));
	}//end testTheGateReadsTheSkippedValuesFromTheReads()

	/**
	 * The dossier repository resolves the interface when it is bound and the mapper when it is not.
	 *
	 * @return void
	 */
	public function testTheRepositoryResolvesTheInterfaceThenTheMapper(): void {
		$reads = new stdClass();
		$mapper = new stdClass();
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$bound = $this->createMock(ContainerInterface::class);
		$bound->method('get')->willReturnMap([[OpenRegisterServiceLocator::ENTITY_RELATION_READS, $reads], [OpenRegisterServiceLocator::ENTITY_RELATION_MAPPER, $mapper]]);
		$unbound = $this->createMock(ContainerInterface::class);
		$unbound->method('get')->willReturnCallback(
			static function (string $id) use ($mapper): object {
				if ($id === OpenRegisterServiceLocator::ENTITY_RELATION_MAPPER) {
					return $mapper;
				}

				throw new RuntimeException('not bound: ' . $id);
			}
		);

		$this->assertSame($reads, $this->repository(apps: $apps, container: $bound)->entityRelationReads());
		$this->assertSame($mapper, $this->repository(apps: $apps, container: $unbound)->entityRelationReads());
	}//end testTheRepositoryResolvesTheInterfaceThenTheMapper()

	/**
	 * Without OpenRegister the repository asks the container for nothing.
	 *
	 * @return void
	 */
	public function testTheRepositoryAnswersNullWithoutOpenRegister(): void {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['files']);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull($this->repository(apps: $apps, container: $container)->entityRelationReads());
	}//end testTheRepositoryAnswersNullWithoutOpenRegister()

	/**
	 * The repository over the given doubles.
	 *
	 * @param IAppManager        $apps      The app manager.
	 * @param ContainerInterface $container The container.
	 *
	 * @return DossierObjectRepository The repository.
	 */
	private function repository(IAppManager $apps, ContainerInterface $container): DossierObjectRepository {
		return new DossierObjectRepository(
			$apps,
			$container,
			new DossierFolderResolver($this->createMock(IRootFolder::class), $this->createMock(IUserSession::class)),
			$this->createMock(LoggerInterface::class)
		);
	}//end repository()
}//end class
