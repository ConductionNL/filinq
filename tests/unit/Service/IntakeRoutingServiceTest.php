<?php

/**
 * Unit tests for IntakeRoutingService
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
 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeRoutingService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;

/**
 * Asserts that routing is the consumer's declaration applied, never a default
 * invented here, and that a type nobody declared routes nowhere on purpose.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class IntakeRoutingServiceTest extends TestCase {

	/**
	 * Declarations the fake OpenRegister was asked to store.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $written = [];

	/**
	 * Build the service over a fake register holding the given declarations.
	 *
	 * @param array<int, array<string, mixed>> $declarations The stored declarations.
	 *
	 * @return IntakeRoutingService The service under test.
	 */
	private function service(array $declarations): IntakeRoutingService {
		$objectService = $this->createMock(ObjectService::class);
		// 🔴 `searchObjectsBySlug`, not `searchObjects`: the service passes the
		// slugs `filinq` and `intakeRoutingRule`, which `searchObjects`
		// answers with zero rows and no error.
		$objectService->method('searchObjectsBySlug')->willReturnCallback(
			static function (string $registerSlug, string $schemaSlug, array $filters) use ($declarations): array {
				$matches = [];
				foreach ($declarations as $row) {
					if ((string)($row['declaringApp'] ?? '') !== (string)($filters['declaringApp'] ?? '')) {
						continue;
					}

					if ((string)($row['typeReference'] ?? '') !== (string)($filters['typeReference'] ?? '')) {
						continue;
					}

					$matches[] = $row;
				}

				return $matches;
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$arguments): array {
				$arguments = LegacyObjectArgs::positional(method: 'saveObject', args: $arguments);
				$this->written[] = ($arguments[0] ?? []);

				return ($arguments[0] ?? []);
			}
		);

		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);

		return new IntakeRoutingService($resolver, $this->createMock(LoggerInterface::class));

	}//end service()

	/**
	 * A bezwaar routes to the jurists and waits for acceptance.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function testADeclaredTypeRoutesToItsGroupAndWaitsForAcceptance(): void {
		$service = $this->service(
			declarations: [
				[
					'uuid' => 'routing-1',
					'declaringApp' => 'dossiq',
					'typeReference' => 'bezwaarschrift',
					'routeTo' => 'juristen',
					'requiresAcceptance' => true,
				],
			]
		);

		$document = $service->apply(document: [], declaringApp: 'dossiq', typeReference: 'bezwaarschrift');

		$this->assertSame('juristen', $document['routing']);
		$this->assertTrue($document['acceptance']['required']);

	}//end testADeclaredTypeRoutesToItsGroupAndWaitsForAcceptance()

	/**
	 * No declaration, no routing, and no acceptance step either.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function testARecordTypeNobodyDeclaredRoutesNowhere(): void {
		$service = $this->service(declarations: []);

		$document = $service->apply(document: [], declaringApp: 'dossiq', typeReference: 'melding');

		$this->assertSame('', $document['routing']);
		$this->assertFalse($document['acceptance']['required']);

	}//end testARecordTypeNobodyDeclaredRoutesNowhere()

	/**
	 * Declaring twice updates the declaration rather than adding a second one.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function testDeclaringAgainReplacesTheEarlierDeclaration(): void {
		$service = $this->service(
			declarations: [
				[
					'uuid' => 'routing-1',
					'declaringApp' => 'dossiq',
					'typeReference' => 'bezwaarschrift',
					'routeTo' => 'juristen',
					'requiresAcceptance' => true,
				],
			]
		);

		$service->declare(
			declaringApp: 'dossiq',
			typeReference: 'bezwaarschrift',
			routeTo: 'bezwaarcommissie',
			requiresAcceptance: false
		);

		$this->assertCount(1, $this->written);
		$this->assertSame('bezwaarcommissie', $this->written[0]['routeTo']);

	}//end testDeclaringAgainReplacesTheEarlierDeclaration()

	/**
	 * A declaration that does not name its app and type is refused.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	public function testADeclarationWithoutAnAppOrATypeIsRefused(): void {
		$service = $this->service(declarations: []);

		$this->expectException(RuntimeException::class);
		$service->declare(declaringApp: '', typeReference: 'bezwaarschrift', routeTo: 'juristen', requiresAcceptance: false);

	}//end testADeclarationWithoutAnAppOrATypeIsRefused()

	/**
	 * A service over an object service that fails every read and write.
	 *
	 * @param LoggerInterface $logger The logger the service writes to.
	 *
	 * @return IntakeRoutingService The service under test.
	 */
	private function failingService(LoggerInterface $logger): IntakeRoutingService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsBySlug')->willThrowException(new RuntimeException('register offline'));
		$objectService->method('saveObject')->willThrowException(new RuntimeException('write refused'));
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);

		return new IntakeRoutingService($resolver, $logger);

	}//end failingService()

	/**
	 * An empty app or type finds nothing without asking the register.
	 *
	 * @return void
	 */
	public function testFindWithoutAppOrTypeIsNull(): void {
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->expects($this->never())->method('resolve');
		$service = new IntakeRoutingService($resolver, $this->createMock(LoggerInterface::class));

		$this->assertNull($service->find(declaringApp: '', typeReference: 'x'));
		$this->assertNull($service->find(declaringApp: 'dossiq', typeReference: ''));

	}//end testFindWithoutAppOrTypeIsNull()

	/**
	 * A register that cannot be read is logged and reads as no declaration.
	 *
	 * @return void
	 */
	public function testAnUnreadableRegisterReadsAsNoDeclaration(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with(
				'[IntakeRoutingService] could not read the routing declarations',
				$this->callback(static fn (array $context): bool => $context['error'] === 'register offline')
			);

		$this->assertNull($this->failingService(logger: $logger)->find(declaringApp: 'dossiq', typeReference: 'melding'));

	}//end testAnUnreadableRegisterReadsAsNoDeclaration()

	/**
	 * A failed write is refused with the cause.
	 *
	 * @return void
	 */
	public function testAFailedDeclarationWriteIsRefused(): void {
		$service = $this->failingService(logger: $this->createMock(LoggerInterface::class));

		try {
			$service->declare(declaringApp: 'dossiq', typeReference: 'melding', routeTo: 'x', requiresAcceptance: false);
			$this->fail('A failed write was reported as stored.');
		} catch (RuntimeException $e) {
			$this->assertSame('Could not store the routing declaration: write refused', $e->getMessage());
			$this->assertSame('write refused', $e->getPrevious()?->getMessage());
		}

	}//end testAFailedDeclarationWriteIsRefused()
}//end class
