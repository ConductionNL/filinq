<?php

/**
 * The runner's anonymise call is OpenRegister's, and so is the review gate in it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\AnonymisationRunRecords;
use OCA\Filinq\Service\DocumentAnonymizeRunner;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Redaction\RedactionReviewMarkRepository;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Tests for DocumentAnonymizeRunner's call into OpenRegister.
 */
class DocumentAnonymizeRunnerEngineTest extends TestCase {

	/**
	 * The entities a run replaces.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const ENTITIES = [['type' => 'PERSON', 'value' => 'Jan de Wit']];

	/**
	 * A runner whose only collaborators are the run records and, when given, the bridge.
	 *
	 * @param WorkbenchEngineBridge|null $engine The bridge.
	 *
	 * @return DocumentAnonymizeRunner
	 */
	private function runner(?WorkbenchEngineBridge $engine): DocumentAnonymizeRunner {
		$runner = (new ReflectionClass(DocumentAnonymizeRunner::class))->newInstanceWithoutConstructor();
		$records = $this->createMock(type: AnonymisationRunRecords::class);
		$records->method('preserveStructure')->willReturn(null);
		(new ReflectionProperty(DocumentAnonymizeRunner::class, 'runRecords'))->setValue($runner, $records);
		(new ReflectionProperty(DocumentAnonymizeRunner::class, 'engine'))->setValue($runner, $engine);

		return $runner;
	}//end runner()

	/**
	 * The bridge over doubles.
	 *
	 * @return WorkbenchEngineBridge
	 */
	private function bridge(): WorkbenchEngineBridge {
		return new WorkbenchEngineBridge(
			locator: $this->createMock(type: OpenRegisterServiceLocator::class),
			records: $this->createMock(type: RedactionReviewMarkRepository::class),
			users: $this->createMock(type: IUserManager::class)
		);
	}//end bridge()

	/**
	 * Call the runner's anonymise step.
	 *
	 * @param DocumentAnonymizeRunner $runner      The runner.
	 * @param object                  $fileService OpenRegister's FileService double.
	 * @param bool                    $fourEyes    Whether the run needs four eyes.
	 *
	 * @return mixed
	 */
	private function anonymize(DocumentAnonymizeRunner $runner, object $fileService, bool $fourEyes): mixed {
		return (new ReflectionMethod(DocumentAnonymizeRunner::class, 'anonymizeThroughTheEngine'))->invoke(
			$runner,
			$fileService,
			'node',
			self::ENTITIES,
			['scope' => 'document', 'dossierKey' => null, 'fileId' => 42, 'fourEyes' => $fourEyes]
		);
	}//end anonymize()

	/**
	 * A FileService double that records what it was asked, or throws.
	 *
	 * @param \Throwable|null $throws What to throw.
	 *
	 * @return object
	 */
	private function fileService(?\Throwable $throws = null): object {
		return new class ($throws) {
			/**
			 * What the anonymise call received as its second argument.
			 *
			 * @var mixed
			 */
			public mixed $asked = null;

			/**
			 * Constructor.
			 *
			 * @param \Throwable|null $throws What to throw.
			 */
			public function __construct(private ?\Throwable $throws) {
			}

			/**
			 * OpenRegister's anonymise.
			 *
			 * @param mixed $node          The node.
			 * @param mixed $anonymization The request or entities.
			 *
			 * @return string
			 */
			public function anonymizeDocument(mixed $node, mixed $anonymization): string {
				$this->asked = $anonymization;
				if ($this->throws !== null) {
					throw $this->throws;
				}

				return 'copy';
			}
		};
	}//end fileService()

	/**
	 * The engine's 409 comes back as filinq's refusal, with the engine's message.
	 *
	 * @return void
	 */
	public function testTheEngineRefusalComesBackAsFilinqs(): void {
		$fileService = $this->fileService(
			throws: new ReviewRequiredException(
				reason: ReviewRequiredException::UNDECIDED_ENTITIES,
				undecided: 2,
				message: '2 of its detections have no decision yet.'
			)
		);

		try {
			$this->anonymize(runner: $this->runner(engine: $this->bridge()), fileService: $fileService, fourEyes: false);
			$this->fail(message: 'the refusal was swallowed');
		} catch (RedactionNotReviewedException $e) {
			$this->assertSame(expected: 'undecided-entities', actual: $e->getReason());
			$this->assertSame(expected: '2 of its detections have no decision yet.', actual: $e->getMessage());
			$this->assertSame(expected: '42', actual: $e->getDocument());
		}
	}//end testTheEngineRefusalComesBackAsFilinqs()

	/**
	 * Another error passes through unchanged.
	 *
	 * @return void
	 */
	public function testAnotherErrorIsNotARefusal(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'disk full');

		$failing = $this->fileService(throws: new RuntimeException('disk full'));
		$this->anonymize(runner: $this->runner(engine: $this->bridge()), fileService: $failing, fourEyes: false);
	}//end testAnotherErrorIsNotARefusal()

	/**
	 * A four-eyes run asks the engine for four eyes; another run sends the entities as before.
	 *
	 * @return void
	 */
	public function testAFourEyesRunAsksTheEngine(): void {
		$fourEyes = $this->fileService();
		$copy = $this->anonymize(runner: $this->runner(engine: $this->bridge()), fileService: $fourEyes, fourEyes: true);
		$this->assertSame(expected: 'copy', actual: $copy);
		$this->assertInstanceOf(expected: DocumentAnonymization::class, actual: $fourEyes->asked);
		$this->assertTrue(condition: $fourEyes->asked->fourEyes);

		$plain = $this->fileService();
		$this->anonymize(runner: $this->runner(engine: $this->bridge()), fileService: $plain, fourEyes: false);
		$this->assertInstanceOf(expected: DocumentAnonymization::class, actual: $plain->asked);
		$this->assertSame(expected: self::ENTITIES, actual: $plain->asked->entities);
		$this->assertNull(actual: $plain->asked->fourEyes);
	}//end testAFourEyesRunAsksTheEngine()

	/**
	 * Without the bridge a four-eyes run writes nothing.
	 *
	 * @return void
	 */
	public function testWithoutTheBridgeAFourEyesRunIsRefused(): void {
		$fileService = $this->fileService();

		try {
			$this->anonymize(runner: $this->runner(engine: null), fileService: $fileService, fourEyes: true);
			$this->fail(message: 'a four-eyes run went through without the engine');
		} catch (RedactionNotReviewedException $e) {
			$this->assertSame(expected: 'four-eyes-unsupported', actual: $e->getReason());
			$this->assertNull(actual: $fileService->asked);
		}
	}//end testWithoutTheBridgeAFourEyesRunIsRefused()

	/**
	 * Without the bridge an ordinary run sends the entities to OpenRegister unchanged, as a DocumentAnonymization
	 * that carries the run's scope.
	 *
	 * @return void
	 */
	public function testWithoutTheBridgeTheEntitiesGoAsTheyAre(): void {
		$fileService = $this->fileService();

		$copy = $this->anonymize(runner: $this->runner(engine: null), fileService: $fileService, fourEyes: false);

		$this->assertSame(expected: 'copy', actual: $copy);
		$this->assertInstanceOf(expected: DocumentAnonymization::class, actual: $fileService->asked);
		$this->assertSame(expected: self::ENTITIES, actual: $fileService->asked->entities);
		$this->assertSame(expected: 'document', actual: $fileService->asked->scope);
		$this->assertNull(actual: $fileService->asked->fourEyes);
	}//end testWithoutTheBridgeTheEntitiesGoAsTheyAre()
}//end class
