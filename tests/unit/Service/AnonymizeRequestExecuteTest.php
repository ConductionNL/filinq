<?php

/**
 * What one executeAnonymize call hands to the anonymisation service and answers.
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

use OCA\Filinq\Exception\DetectionUnavailableException;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\Filinq\Kernel\AnonymizeCall;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeOptions;
use OCA\Filinq\Service\AnonymizeRequestRules;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Throwable;

/**
 * Every branch of executeAnonymize, call by call.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class AnonymizeRequestExecuteTest extends TestCase {
	use ReadsAnonymizeOptions;


	/**
	 * What the anonymisation service and the logger were asked, in order.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * The validated request body most cases start from.
	 *
	 * @var array<string, mixed>
	 */
	private const REQUEST = [
		'entities' => [
			['type' => 'PERSON', 'value' => 'Jan', 'confidence' => 0.9],
			['type' => 'EMAIL', 'value' => 'jan@example.org', 'confidence' => 0.95],
			['entityType' => 'PERSON', 'value' => 'Piet', 'confidence' => 0.4],
		],
		'unredactedEntities' => [['value' => 'Gemeente']],
		'overrides' => [['ruleId' => 'r-1', 'entityId' => 'e-1']],
		'appendBasisSummary' => false,
		'hasStrayBases' => false,
	];

	/**
	 * A request service over a recording anonymisation service.
	 *
	 * @param array<int, mixed> $violations What absoluteProhibitionViolations answers.
	 * @param Throwable|null    $throws     What the anonymise call throws, if anything.
	 *
	 * @return AnonymizeRequestService The service.
	 */
	private function service(array $violations = [], ?Throwable $throws = null): AnonymizeRequestService {
		$anonymization = $this->createMock(AnonymizationService::class);
		$anonymization->method('absoluteProhibitionViolations')->willReturnCallback(
			function (int $fileId) use ($violations): array {
				$this->calls[] = ['violations', $fileId];
				return $violations;
			}
		);
		foreach (['anonymizeDocument', 'anonymizeDocumentWithBasisSummary'] as $method) {
			$anonymization->method($method)->willReturnCallback(
				function (int $fileId, array $entities, ?AnonymizeOptions $options = null) use ($method, $throws): array {
					$this->calls[] = [$method, self::anonymizeFields($fileId, $entities, $options)];
					if ($throws !== null) {
						throw $throws;
					}

					return ['anonymizedFileId' => 99];
				}
			);
		}

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []): string => vsprintf($text, $params));

		$calls = &$this->calls;
		$logger = new class($calls) extends AbstractLogger {
			/**
			 * Constructor.
			 *
			 * @param array<int, array<int, mixed>> $calls Where to record.
			 */
			public function __construct(private array &$calls) {
			}

			/**
			 * Record one log line.
			 *
			 * @param mixed                $level   The level.
			 * @param string|\Stringable   $message The message.
			 * @param array<string, mixed> $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->calls[] = ['log ' . $level, (string) $message, $context];
			}
		};

		return new AnonymizeRequestService(
			logger: $logger,
			anonymizationService: $anonymization,
			l10n: $l10n,
			rootFolder: $this->createMock(IRootFolder::class),
			userSession: $this->createMock(IUserSession::class)
		);

	}//end service()

	/**
	 * The filtered entities and every request field reach the plain entry
	 * point by name, and its result is the 200 body.
	 *
	 * @return void
	 */
	public function testARunGetsTheFilteredEntitiesAndEveryField(): void {
		$response = $this->service()->executeAnonymize(call: new AnonymizeCall(fileId: 42, params: ['excludeTypes' => ['EMAIL'], 'minConfidence' => '0.5', 'scope' => 'dossier', 'dossierKey' => 'z-7'], request: self::REQUEST + ['reversible' => true], outputFormat: 'preserve'), userId: 'noor');

		$this->assertSame(['status' => 200, 'body' => ['anonymizedFileId' => 99]], $response);
		$this->assertSame(
			[
				['violations', 42],
				[
					'anonymizeDocument',
					[
						'fileId' => 42,
						'entities' => [['type' => 'PERSON', 'value' => 'Jan', 'confidence' => 0.9]],
						'outputFormat' => 'preserve',
						'unredactedEntities' => [['value' => 'Gemeente']],
						'overrides' => [['ruleId' => 'r-1', 'entityId' => 'e-1']],
						'userId' => 'noor',
						'scope' => 'dossier',
						'dossierKey' => 'z-7',
						'reversible' => true,
					],
				],
			],
			$this->calls
		);

	}//end testARunGetsTheFilteredEntitiesAndEveryField()

	/**
	 * The basis summary entry point gets the same fields; stray bases are named
	 * in the answer.
	 *
	 * @return void
	 */
	public function testTheBasisSummaryRunAndStrayBases(): void {
		$response = $this->service()->executeAnonymize(call: new AnonymizeCall(fileId: 7, params: [], request: array_merge(self::REQUEST, ['appendBasisSummary' => true, 'hasStrayBases' => true]), outputFormat: 'pdf-only'), userId: 'anna');

		$this->assertSame(['status' => 200, 'body' => ['anonymizedFileId' => 99, 'ignoredFields' => ['bases']]], $response);
		$this->assertSame('anonymizeDocumentWithBasisSummary', $this->calls[1][0]);
		$this->assertSame(
			[
				'fileId' => 7,
				'entities' => self::REQUEST['entities'],
				'outputFormat' => 'pdf-only',
				'unredactedEntities' => [['value' => 'Gemeente']],
				'overrides' => [['ruleId' => 'r-1', 'entityId' => 'e-1']],
				'userId' => 'anna',
				'scope' => 'document',
				'dossierKey' => null,
				'reversible' => false,
			],
			$this->calls[1][1]
		);

	}//end testTheBasisSummaryRunAndStrayBases()

	/**
	 * A run whose entities carry no bases field names nothing as ignored and
	 * hands the engine the same entities, so it neither rewrites bases nor
	 * skips any entity: bases set through OpenRegister's own PATCH stay as set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-bases-attached-entities-are-redacted-under-their-bases-when-those-were-set-via-ors-patch-first
	 */
	public function testARunWithoutABasesFieldLeavesBasesAloneAndRedactsEveryEntity(): void {
		$this->assertFalse((new AnonymizeRequestRules())->hasStrayBases(entities: self::REQUEST['entities']));

		$response = $this->service()->executeAnonymize(call: new AnonymizeCall(fileId: 5, params: [], request: self::REQUEST, outputFormat: 'pdf-only'), userId: 'noor');

		$this->assertSame(['status' => 200, 'body' => ['anonymizedFileId' => 99]], $response);
		$this->assertSame('anonymizeDocument', $this->calls[1][0]);
		$this->assertSame(self::REQUEST['entities'], $this->calls[1][1]['entities']);
		$this->assertArrayNotHasKey('bases', $this->calls[1][1]);
		$this->assertArrayNotHasKey('skipAnonymization', $this->calls[1][1]['entities'][0]);

	}//end testARunWithoutABasesFieldLeavesBasesAloneAndRedactsEveryEntity()

	/**
	 * An absolute prohibition left un-redacted refuses the run before it starts.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymization/spec.md#scenario-direct-or-bypass-is-caught-at-anonymise
	 */
	public function testAnAbsoluteProhibitionRefusesBeforeTheRun(): void {
		$response = $this->service(violations: [['entity' => 'Jan']])->executeAnonymize(call: new AnonymizeCall(fileId: 42, params: [], request: self::REQUEST, outputFormat: 'preserve'), userId: 'noor');

		$this->assertSame(
			[
				'status' => 422,
				'body' => [
					'error' => 'Anonymisation blocked: prohibition-listed entities would be left un-redacted.',
					'missingProhibitionMatches' => [['entity' => 'Jan']],
				],
			],
			$response
		);
		$this->assertSame([['violations', 42]], $this->calls);

	}//end testAnAbsoluteProhibitionRefusesBeforeTheRun()

	/**
	 * The prohibition gate's refusal and its fail-closed answer, logged with the file.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-a-high-confidence-prohibition-is-missing
	 *
	 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#scenario-override-for-high-confidence-match-is-rejected-with-422
	 */
	public function testTheProhibitionGateAnswers(): void {
		$blocked = $this->service(throws: new ProhibitionGateException(missingMatches: [['m' => 1]], rejectedOverrides: [['o' => 2]]))
			->executeAnonymize(call: new AnonymizeCall(fileId: 5, params: [], request: self::REQUEST, outputFormat: 'preserve'), userId: 'u');
		$this->assertSame(422, $blocked['status']);
		$this->assertSame([['m' => 1]], $blocked['body']['missingProhibitionMatches']);
		$this->assertSame([['o' => 2]], $blocked['body']['rejectedOverrides']);

		$this->calls = [];
		$closed = $this->service(throws: new ProhibitionGateException(backendUnavailable: 'or down'))
			->executeAnonymize(call: new AnonymizeCall(fileId: 6, params: [], request: self::REQUEST, outputFormat: 'preserve'), userId: 'u');
		$this->assertSame(503, $closed['status']);
		$this->assertSame('or down', $closed['body']['backendUnavailable']);
		$this->assertSame(['log warning', 'ProhibitionGate failed closed: or down', ['fileId' => 6]], $this->calls[2]);

	}//end testTheProhibitionGateAnswers()

	/**
	 * A run without a live detector answers 503 and logs the file and reason.
	 *
	 * @return void
	 */
	public function testNoLiveDetectorAnswers503(): void {
		$refusal = new DetectionUnavailableException(reason: DetectionUnavailableException::REASON_UNAVAILABLE, message: 'presidio gone', backend: 'presidio');
		$response = $this->service(throws: $refusal)
			->executeAnonymize(call: new AnonymizeCall(fileId: 8, params: [], request: self::REQUEST, outputFormat: 'preserve'), userId: 'u');

		$this->assertSame(503, $response['status']);
		$this->assertSame('presidio', $response['body']['detectionBackend']);
		$this->assertSame(['log warning', 'presidio gone', ['fileId' => 8, 'reason' => DetectionUnavailableException::REASON_UNAVAILABLE]], $this->calls[2]);

	}//end testNoLiveDetectorAnswers503()

	/**
	 * An OpenRegister that does not verify answers 503, names the release and writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function testAnEngineWithoutVerificationAnswers503(): void {
		$refusal = new EngineVerificationMissingException(release: '2.2.0');
		$response = $this->service(throws: $refusal)
			->executeAnonymize(call: new AnonymizeCall(fileId: 8, params: [], request: self::REQUEST, outputFormat: 'preserve'), userId: 'u');

		$this->assertSame(expected: 503, actual: $response['status']);
		$this->assertSame(expected: '2.2.0', actual: $response['body']['engineRelease']);
		$this->assertStringContainsString(needle: 'No file was written', haystack: $response['body']['error']);
		$this->assertSame(expected: ['log warning', $refusal->getMessage(), ['fileId' => 8, 'release' => '2.2.0']], actual: $this->calls[2]);

	}//end testAnEngineWithoutVerificationAnswers503()
}//end class
