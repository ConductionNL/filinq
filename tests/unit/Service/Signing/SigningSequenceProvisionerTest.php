<?php

/**
 * Unit tests for SigningSequenceProvisioner.
 *
 * A two-signer sequence is provisioned through a recording stand-in for OR's
 * task sequence service; the template it hands over must declare
 * `approvingOutcomes: ["approved"]`, so `done` on position 1 does not advance.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-10-migrate-signing-to-or-tasks/tasks.md#5-1
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use InvalidArgumentException;
use OCA\Filinq\Service\Signing\SigningSequenceProvisioner;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Tests for SigningSequenceProvisioner.
 */
class SigningSequenceProvisionerTest extends TestCase {

	/**
	 * A recording stand-in for OR's TaskSequenceServiceInterface (chain, anchorOf, provision).
	 *
	 * @return object The stand-in.
	 */
	private function sequenceService(): object {
		return new class {
			public array $template = [];
			public array $anchor = [];

			public function chain(array $template, ?array $tierPositions=null): object {
				$this->template = $template;
				return (object) ['template' => $template];
			}

			public function anchorOf(string $objectUuid, ?string $requesterId, ?int $registerId=null): object {
				$this->anchor = [$objectUuid, $requesterId, $registerId];
				return (object) ['objectUuid' => $objectUuid];
			}

			public function provision(object $chain, object $anchor): object {
				return (object) ['uuid' => 'seq-1', 'chain' => $chain, 'anchor' => $anchor];
			}
		};
	}

	/**
	 * A container that serves the stand-in under OR's interface name.
	 *
	 * @param object $service The stand-in.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(object $service): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($service): object {
				self::assertSame('OCA\OpenRegister\Service\Task\TaskSequenceServiceInterface', $id);
				return $service;
			}
		);

		return $container;
	}

	/**
	 * Provisioning a two-signer sequence hands OR a template that declares only `approved` as approving.
	 *
	 * @return void
	 */
	public function testTwoSignerSequenceTemplateCarriesApprovingOutcomes(): void {
		$service     = $this->sequenceService();
		$provisioner = new SigningSequenceProvisioner($this->container($service));

		$sequence = $provisioner->provision('req-uuid', ['signers-a', 'signers-b'], 'alice', 7);

		self::assertSame('seq-1', $sequence->uuid);
		self::assertSame(['approved'], $service->template['approvingOutcomes']);
		self::assertNotContains('done', $service->template['approvingOutcomes']);
		self::assertSame(
			[['order' => 1, 'role' => 'signers-a'], ['order' => 2, 'role' => 'signers-b']],
			$service->template['positions']
		);
		self::assertSame('signing', $service->template['name']);
		self::assertSame(['req-uuid', 'alice', 7], $service->anchor);
	}

	/**
	 * The template id is uuid-shaped (fits OR's 36-char column) and stable.
	 *
	 * @return void
	 */
	public function testTemplateIdIsStableAndUuidShaped(): void {
		$provisioner = new SigningSequenceProvisioner($this->createMock(ContainerInterface::class));

		$first  = $provisioner->template(['a'])['templateId'];
		$second = $provisioner->template(['b', 'c'])['templateId'];

		self::assertSame($first, $second);
		self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $first);
	}

	/**
	 * No signer, a blank signer or a blank request is refused before OR is asked.
	 *
	 * @return void
	 */
	public function testRefusesEmptyInput(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects(self::never())->method('get');
		$provisioner = new SigningSequenceProvisioner($container);

		foreach ([['req', []], ['req', ['a', ' ']], [' ', ['a']]] as [$request, $roles]) {
			try {
				$provisioner->provision($request, $roles);
				self::fail('Expected a refusal.');
			} catch (InvalidArgumentException) {
				self::addToAssertionCount(1);
			}
		}
	}

	/**
	 * Without OpenRegister the provisioner says so instead of failing obscurely.
	 *
	 * @return void
	 */
	public function testOpenRegisterAbsent(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('not found'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister task sequences are not available.');
		(new SigningSequenceProvisioner($container))->provision('req', ['a']);
	}
}//end class
