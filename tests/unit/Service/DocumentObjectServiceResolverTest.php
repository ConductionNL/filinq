<?php

/**
 * Unit tests for DocumentObjectServiceResolver
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The resolver hands out OpenRegister's ObjectService, also typed as its contract.
 *
 * @spec openspec/specs/openregister-bridge/spec.md
 */
class DocumentObjectServiceResolverTest extends TestCase {

	/**
	 * A resolver over a container that holds the given service.
	 *
	 * @param array<int, string> $installed The installed apps.
	 * @param object             $service   What the container answers.
	 *
	 * @return DocumentObjectServiceResolver
	 */
	private function resolver(array $installed, object $service): DocumentObjectServiceResolver {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installed);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return new DocumentObjectServiceResolver(container: $container, appManager: $apps);

	}//end resolver()

	/**
	 * The contract is the container's ObjectService.
	 *
	 * @return void
	 */
	public function testTheContractIsTheObjectService(): void {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);

		$this->assertSame(expected: $service, actual: $this->resolver(installed: ['openregister'], service: $service)->contract());

	}//end testTheContractIsTheObjectService()

	/**
	 * Without OpenRegister there is no contract either.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterThereIsNoContract(): void {
		$this->expectException(exception: RuntimeException::class);

		$this->resolver(installed: ['files'], service: $this->createMock(originalClassName: ObjectServiceInterface::class))->contract();

	}//end testWithoutOpenRegisterThereIsNoContract()

	/**
	 * Across organisations runs the operation through the container's seam, with its reason, on the contract.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-5.1
	 */
	public function testAcrossOrganisationsRunsThroughTheSeam(): void {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$seam = new class($this->createMock(originalClassName: LoggerInterface::class)) extends SystemContextSeam {
			/**
			 * What the seam was run with.
			 *
			 * @var array<int, array{0: mixed, 1: string}>
			 */
			public array $runs = [];

			/**
			 * Record the call and run the operation.
			 *
			 * @param mixed    $objectService The object service.
			 * @param string   $reason        Why.
			 * @param callable $operation     The operation.
			 *
			 * @return mixed
			 */
			public function run(mixed $objectService, string $reason, callable $operation): mixed {
				$this->runs[] = [$objectService, $reason];
				return $operation();
			}
		};
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($seam, $service): object {
				if ($id === SystemContextSeam::class) {
					return $seam;
				}

				return $service;
			}
		);
		$resolver = new DocumentObjectServiceResolver(container: $container, appManager: $apps);

		$answer = $resolver->acrossOrganisations(reason: 'a portal read', operation: static fn (): string => 'read');

		$this->assertSame(expected: 'read', actual: $answer);
		$this->assertSame(expected: [[$service, 'a portal read']], actual: $seam->runs);

	}//end testAcrossOrganisationsRunsThroughTheSeam()

	/**
	 * Without a seam to ask (no container, or none that builds one) the operation runs as it is.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/tasks.md#task-5.1
	 */
	public function testWithoutASeamTheOperationRunsAsItIs(): void {
		$apps = $this->createMock(originalClassName: IAppManager::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new class('none') extends \RuntimeException implements ContainerExceptionInterface {
		});
		$resolver = new DocumentObjectServiceResolver(container: $container, appManager: $apps);

		$this->assertSame(expected: 'read', actual: $resolver->acrossOrganisations(reason: 'a portal read', operation: static fn (): string => 'read'));
		$double = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$this->assertSame(expected: 'read', actual: $double->acrossOrganisations(reason: 'a portal read', operation: static fn (): string => 'read'));

	}//end testWithoutASeamTheOperationRunsAsItIs()
}//end class
