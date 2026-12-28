<?php

/**
 * Document finality rules: incomplete declarations, failed reads and writes, row shapes.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Filinq\Service\DocumentFinalityRuleService;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\FinalDocumentService;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Locks the failure paths and the row shapes the rule service reads.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(DocumentFinalityRuleService::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class DocumentFinalityRuleServiceEdgeTest extends TestCase {

	/**
	 * The object service double.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The service over fresh doubles.
	 *
	 * @return DocumentFinalityRuleService The service under test.
	 */
	private function service(): DocumentFinalityRuleService {
		$this->objects = $this->createMock(originalClassName: ObjectService::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$resolver      = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);

		return new DocumentFinalityRuleService(
			objectResolver: $resolver,
			finalDocuments: $this->createMock(originalClassName: FinalDocumentService::class),
			logger: $this->logger
		);
	}//end service()

	/**
	 * A declaration without an app or a type is refused before any read.
	 *
	 * @return void
	 */
	public function testADeclarationWithoutAppOrTypeIsRefused(): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('searchObjectsBySlug');

		foreach ([['', 'besluit'], ['dossiq', '  ']] as [$app, $type]) {
			try {
				$service->declareRule(declaringApp: $app, typeReference: $type, finalStates: ['klaar']);
				$this->fail('An incomplete declaration must be refused.');
			} catch (RuntimeException $e) {
				$this->assertStringContainsString('names the app that made it', $e->getMessage());
			}
		}
	}//end testADeclarationWithoutAppOrTypeIsRefused()

	/**
	 * A failed write is rethrown with the cause chained.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsRethrown(): void {
		$service = $this->service();
		$cause   = new RuntimeException(message: 'refused');
		$this->objects->method('searchObjectsBySlug')->willReturn([]);
		$this->objects->method('saveObject')->willThrowException($cause);

		try {
			$service->declareRule(declaringApp: 'dossiq', typeReference: 'zaak', finalStates: ['klaar']);
			$this->fail('A failed write must throw.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'Could not store the finality declaration: refused', actual: $e->getMessage());
			$this->assertSame(expected: $cause, actual: $e->getPrevious());
		}
	}//end testAFailedWriteIsRethrown()

	/**
	 * A failed read is logged and answers no declaration.
	 *
	 * @return void
	 */
	public function testAFailedReadIsLoggedAndNull(): void {
		$service = $this->service();
		$this->objects->method('searchObjectsBySlug')->willThrowException(new RuntimeException(message: 'down'));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('could not read the finality declarations'),
			$this->callback(
				static fn (array $context): bool => $context['declaringApp'] === 'dossiq'
					&& $context['typeReference'] === 'zaak'
					&& $context['error'] === 'down'
			)
		);

		$this->assertNull($service->find(declaringApp: 'dossiq', typeReference: 'zaak'));
	}//end testAFailedReadIsLoggedAndNull()

	/**
	 * A count instead of a list answers no declaration.
	 *
	 * @return void
	 */
	public function testANonListAnswerIsNull(): void {
		$service = $this->service();
		$this->objects->method('searchObjectsBySlug')->willReturn(2);

		$this->assertNull($service->find(declaringApp: 'dossiq', typeReference: 'zaak'));
	}//end testANonListAnswerIsNull()

	/**
	 * Entity rows, wrapped rows and non-rows are read; the matching role wins.
	 *
	 * @return void
	 */
	public function testRowShapesAreFlattened(): void {
		$service = $this->service();
		$entity  = new class implements JsonSerializable {
			/**
			 * The serialised row, wrapping its data under `object`.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'rule-9', 'object' => ['documentRole' => 'besluit', 'finalStates' => ['klaar']]];
			}
		};
		$this->objects->method('searchObjectsBySlug')->willReturn(['geen rij', ['documentRole' => 'brief', 'uuid' => 'x'], $entity]);

		$this->assertSame(
			expected: ['documentRole' => 'besluit', 'finalStates' => ['klaar'], 'uuid' => 'rule-9'],
			actual: $service->find(declaringApp: 'dossiq', typeReference: 'zaak', documentRole: 'besluit')
		);
	}//end testRowShapesAreFlattened()
}//end class
