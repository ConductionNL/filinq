<?php

/**
 * Unit tests for ProhibitionPolicyService's degraded paths.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-06-14-anonymisation-bases-passthrough/tasks.md#task-7
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use Exception;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\ProhibitionGateService;
use OCA\Filinq\Service\ProhibitionPolicyService;
use OCA\Filinq\Service\RelationSkipDecisionService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failing matcher, an empty value, an unknown match kind and a failing
 * relation write each leave the entity as it was.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(ProhibitionPolicyService::class)]
class ProhibitionPolicyServiceTest extends TestCase {

	/**
	 * Logger mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface $logger;

	/**
	 * Build the service over a container handing out the given matcher.
	 *
	 * @param object $matcher The matcher.
	 *
	 * @return ProhibitionPolicyService The service.
	 */
	private function service(object $matcher): ProhibitionPolicyService {
		$this->logger = $this->createMock(LoggerInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($matcher);

		return new ProhibitionPolicyService(
			logger: $this->logger,
			container: $container,
			locator: $this->createMock(OpenRegisterServiceLocator::class),
			gate: $this->createMock(ProhibitionGateService::class),
			skipDecisions: $this->createMock(RelationSkipDecisionService::class)
		);
	}//end service()

	/**
	 * A matcher answering a fixed result, or throwing.
	 *
	 * @param array<string, mixed>|null $answer The match.
	 * @param bool                      $throws Whether matching throws.
	 *
	 * @return object The matcher.
	 */
	private function matcher(?array $answer, bool $throws = false): object {
		return new class ($answer, $throws) {
			/**
			 * Values asked.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, mixed>|null $answer The match.
			 * @param bool                      $throws Whether matching throws.
			 */
			public function __construct(private ?array $answer, private bool $throws) {
			}

			/**
			 * The threshold.
			 *
			 * @return float The threshold.
			 */
			public function highConfidenceThreshold(): float {
				return 0.85;
			}

			/**
			 * Match one entity.
			 *
			 * @param string $entityText The text.
			 * @param string $entityType The type.
			 *
			 * @return array<string, mixed>|null The match.
			 */
			public function match(string $entityText, string $entityType): ?array {
				$this->asked[] = $entityText;
				if ($this->throws === true) {
					throw new Exception('matcher broke');
				}

				return $this->answer;
			}

			/**
			 * Prohibition hint.
			 *
			 * @param string $entityType  The type.
			 * @param string $entityValue The value.
			 *
			 * @return array<string, mixed>|null The hint.
			 */
			public function matchProhibitionHint(string $entityType, string $entityValue): ?array {
				if ($entityValue === 'boom') {
					throw new RuntimeException('hint broke');
				}

				return $this->answer;
			}
		};
	}//end matcher()

	/**
	 * A throwing hint is skipped; the other entries still yield violations.
	 *
	 * @return void
	 */
	public function testUnredactedCheckSkipsAThrowingHint(): void {
		$service = $this->service($this->matcher(['ruleId' => 'r1', 'ruleName' => 'Getuige']));
		$this->logger->expects($this->once())->method('debug')
			->with($this->stringContains('threw during unredacted check'), ['exception' => 'hint broke']);

		$this->assertSame(
			[['entityId' => 'e2', 'entityText' => 'Jan', 'ruleId' => 'r1', 'ruleName' => 'Getuige']],
			$service->checkUnredactedProhibitions(
				[
					['entityId' => 'e1', 'entityText' => 'boom', 'entityType' => 'PERSON'],
					['entityId' => 'e2', 'entityText' => 'Jan', 'entityType' => 'PERSON'],
				]
			)
		);
	}//end testUnredactedCheckSkipsAThrowingHint()

	/**
	 * An empty value is never matched; a throwing matcher leaves the entity untouched and warns.
	 *
	 * @return void
	 */
	public function testEmptyValueAndThrowingMatcherLeaveTheEntity(): void {
		$matcher = $this->matcher(null, true);
		$service = $this->service($matcher);
		$this->logger->expects($this->once())->method('warning')
			->with('Policy match failed for entity', ['exception' => 'matcher broke']);

		$result = $service->applyPolicyDecisions(
			entities: [['value' => '', 'included' => true], ['value' => 'Jan', 'included' => true]],
			entityRelationMapper: null
		);

		$this->assertSame(['Jan'], $matcher->asked);
		foreach ($result as $entity) {
			$this->assertNull($entity['prohibitionMatch']);
			$this->assertNull($entity['standingConsentMatch']);
			$this->assertTrue($entity['included']);
		}
	}//end testEmptyValueAndThrowingMatcherLeaveTheEntity()

	/**
	 * A match of an unknown kind changes nothing.
	 *
	 * @return void
	 */
	public function testUnknownMatchKindChangesNothing(): void {
		$result = $this->service($this->matcher(['kind' => 'other', 'uuid' => 'x', 'primaryName' => 'X']))
			->applyPolicyDecisions(entities: [['value' => 'Jan', 'included' => true]], entityRelationMapper: null);

		$this->assertSame([['value' => 'Jan', 'included' => true, 'prohibitionMatch' => null, 'standingConsentMatch' => null]], $result);
	}//end testUnknownMatchKindChangesNothing()

	/**
	 * A standing consent is not re-skipped when already skipped or without a relation,
	 * and a failing relation write is logged and leaves the entity unskipped.
	 *
	 * @return void
	 */
	public function testStandingConsentAutoSkipGuardsAndFailure(): void {
		$consent = ['kind' => PolicyMatchService::KIND_STANDING_CONSENT, 'uuid' => 'c1', 'primaryName' => 'Gemeente', 'bases' => []];
		$mapper = $this->getMockBuilder(\stdClass::class)->addMethods(['find', 'updateDecisionMetadata'])->getMock();
		$mapper->expects($this->once())->method('find')->with(9)->willThrowException(new Exception('no relation'));
		$mapper->expects($this->never())->method('updateDecisionMetadata');
		$service = $this->service($this->matcher($consent));
		$this->logger->expects($this->once())->method('warning')
			->with('Failed to auto-skip standing-consent entity', ['relationId' => 9, 'exception' => 'no relation']);

		$result = $service->applyPolicyDecisions(
			entities: [
				['value' => 'A', 'skipAnonymization' => true, 'relationId' => 7],
				['value' => 'B'],
				['value' => 'C', 'relationId' => 9],
			],
			entityRelationMapper: $mapper
		);

		$this->assertTrue($result[0]['skipAnonymization']);
		$this->assertArrayNotHasKey('skipAnonymization', $result[1]);
		$this->assertArrayNotHasKey('skipAnonymization', $result[2]);
		$this->assertSame(['ruleId' => 'c1', 'ruleName' => 'Gemeente'], $result[2]['standingConsentMatch']);
		$this->assertFalse($result[2]['included']);
	}//end testStandingConsentAutoSkipGuardsAndFailure()

	/**
	 * A standing consent keeps a reviewer's include: a relation a person set to
	 * redact is not re-skipped and stays included; a rule-preset redact is skipped.
	 *
	 * @return void
	 */
	public function testStandingConsentKeepsTheReviewersInclude(): void {
		$consent = ['kind' => PolicyMatchService::KIND_STANDING_CONSENT, 'uuid' => 'c1', 'primaryName' => 'Gemeente', 'bases' => []];
		// Nextcloud entities answer their getters through __call, so the
		// doubles do too: a method_exists() guard would never see them.
		$byReviewer = new class extends \OCP\AppFramework\Db\Entity {
			protected $redactionDecision = 'redact';
			protected $decidedBy = 'admin';
		};
		$byRule = new class extends \OCP\AppFramework\Db\Entity {
			protected $redactionDecision = 'redact';
			protected $decidedBy = null;
		};
		$mapper = $this->getMockBuilder(\stdClass::class)->addMethods(['find', 'updateDecisionMetadata'])->getMock();
		$mapper->method('find')->willReturnCallback(fn (int $id) => $id === 1 ? $byReviewer : $byRule);
		$mapper->expects($this->once())->method('updateDecisionMetadata')->with($byRule, ['skipAnonymization' => true]);
		$service = $this->service($this->matcher($consent));

		$result = $service->applyPolicyDecisions(
			entities: [['value' => 'A', 'relationId' => 1], ['value' => 'B', 'relationId' => 2]],
			entityRelationMapper: $mapper
		);

		$this->assertTrue($result[0]['included']);
		$this->assertArrayNotHasKey('skipAnonymization', $result[0]);
		$this->assertFalse($result[1]['included']);
		$this->assertTrue($result[1]['skipAnonymization']);
	}//end testStandingConsentKeepsTheReviewersInclude()
}//end class
