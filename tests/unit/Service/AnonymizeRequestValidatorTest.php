<?php

/**
 * Anonymise request body validation tests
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

use OCA\Filinq\Service\AnonymizeRequestRules;
use OCA\Filinq\Service\AnonymizeRequestValidator;
use OCA\Filinq\Service\UnredactedEntitiesValidator;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * AnonymizeRequestValidator::validateBody() turns an anonymise request body into a
 * request, or into the 400 that names the first thing wrong with it.
 */
#[CoversClass(AnonymizeRequestValidator::class)]
#[UsesClass(AnonymizeRequestRules::class)]
#[UsesClass(UnredactedEntitiesValidator::class)]
class AnonymizeRequestValidatorTest extends TestCase {

	/**
	 * The validator over an IL10N that fills in its parameters.
	 *
	 * @return AnonymizeRequestValidator
	 */
	private function validator(): AnonymizeRequestValidator {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new AnonymizeRequestValidator(l10n: $l10n);
	}

	/**
	 * A body with entities and nothing else.
	 *
	 * @param array<string, mixed> $extra Keys to add to the body.
	 *
	 * @return array<string, mixed>
	 */
	private function body(array $extra = []): array {
		return ['entities' => [['text' => 'Anneke Jansen', 'type' => 'PERSON']]] + $extra;
	}

	/**
	 * Assert a refusal is a 400 with exactly this message and no request.
	 *
	 * @param array<string, mixed> $result  The validator's answer.
	 * @param string               $message The expected error message.
	 *
	 * @return void
	 */
	private function assertRefused(array $result, string $message): void {
		$this->assertNull(actual: $result['request']);
		$this->assertSame(expected: ['status' => 400, 'body' => ['error' => $message]], actual: $result['error']);
	}

	/**
	 * A minimal body is a request with every flag off and every list empty.
	 *
	 * @return void
	 */
	public function testAMinimalBodyHasEveryDefault(): void {
		$result = $this->validator()->validateBody(params: $this->body());

		$this->assertNull(actual: $result['error']);
		$this->assertSame(
			expected: [
				'entities'           => [['text' => 'Anneke Jansen', 'type' => 'PERSON']],
				'hasStrayBases'      => false,
				'appendBasisSummary' => false,
				'reversible'         => false,
				'unredactedEntities' => [],
				'overrides'          => [],
			],
			actual: $result['request']
		);
	}

	/**
	 * The flags and lists the body names come back as given, and an entity carrying
	 * `bases` marks the request as having stray bases.
	 *
	 * @return void
	 */
	public function testGivenFlagsListsAndStrayBasesAreCarried(): void {
		$entities   = [['text' => 'Piet', 'type' => 'PERSON', 'bases' => ['5.1.2e']]];
		$unredacted = [
			['entityId' => 3, 'entityText' => 'Gemeente Utrecht', 'entityType' => 'ORGANIZATION', 'publicationBases' => ['public-office']],
		];
		$overrides  = [['ruleId' => 'bsn-in-text', 'entityId' => 4, 'reason' => 'Already public']];

		$result = $this->validator()->validateBody(
			params: [
				'entities'              => $entities,
				'appendBasisSummary'    => true,
				'reversible'            => true,
				'unredactedEntities'    => $unredacted,
				'acknowledgedOverrides' => $overrides,
			]
		);

		$this->assertNull(actual: $result['error']);
		$this->assertTrue(condition: $result['request']['hasStrayBases']);
		$this->assertTrue(condition: $result['request']['appendBasisSummary']);
		$this->assertTrue(condition: $result['request']['reversible']);
		$this->assertSame(expected: $unredacted, actual: $result['request']['unredactedEntities']);
		$this->assertSame(expected: $overrides, actual: $result['request']['overrides']);
	}

	/**
	 * An override without a reason is accepted: the reason is optional.
	 *
	 * @return void
	 */
	public function testAnOverrideWithoutReasonIsAccepted(): void {
		$overrides = [['ruleId' => 'bsn-in-text', 'entityId' => 4]];

		$result = $this->validator()->validateBody(params: $this->body(extra: ['acknowledgedOverrides' => $overrides]));

		$this->assertNull(actual: $result['error']);
		$this->assertSame(expected: $overrides, actual: $result['request']['overrides']);
	}

	/**
	 * Bodies that are refused, each with the message that names why.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusedBodies(): array {
		$entities = ['entities' => [['text' => 'Anneke Jansen', 'type' => 'PERSON']]];
		$override = static fn (array $entries): array => $entities + ['acknowledgedOverrides' => $entries];
		$noEntity = 'acknowledgedOverrides[%d].entityId is required and must be an integer';
		$noRule   = 'acknowledgedOverrides[0].ruleId is required and must be a string';

		return [
			'no entities key'            => [[], 'No entities provided for anonymization'],
			'empty entities'             => [['entities' => []], 'No entities provided for anonymization'],
			'entities not a list'        => [['entities' => 'Anneke'], 'No entities provided for anonymization'],
			'summary flag a string'      => [$entities + ['appendBasisSummary' => 'true'], 'appendBasisSummary must be a boolean'],
			'reversible a number'        => [$entities + ['reversible' => 1], 'reversible must be true or false'],
			'unredacted not a list'      => [$entities + ['unredactedEntities' => 'all'], 'unredactedEntities must be an array'],
			'unredacted entry not a map' => [
				$entities + ['unredactedEntities' => ['x']],
				'Each unredactedEntities entry must be an object (index 0)',
			],
			'overrides not a list'       => [$entities + ['acknowledgedOverrides' => 'none'], 'acknowledgedOverrides must be an array'],
			'override not a map'         => [$override(['x']), 'Each acknowledgedOverrides entry must be an object (index 0)'],
			'override without rule'      => [$override([['entityId' => 4]]), $noRule],
			'override with blank rule'   => [$override([['ruleId' => '', 'entityId' => 4]]), $noRule],
			'override entity a string'   => [$override([['ruleId' => 'r', 'entityId' => '4']]), sprintf($noEntity, 0)],
			'override reason a number'   => [
				$override([['ruleId' => 'r', 'entityId' => 4, 'reason' => 7]]),
				'acknowledgedOverrides[0].reason must be a string',
			],
			'second override is bad'     => [$override([['ruleId' => 'r', 'entityId' => 4], ['ruleId' => 'r']]), sprintf($noEntity, 1)],
		];
	}

	/**
	 * Each refused body answers a 400 with its own message and no request.
	 *
	 * @param array<string, mixed> $params  The body.
	 * @param string               $message The expected message.
	 *
	 * @return void
	 */
	#[DataProvider('refusedBodies')]
	public function testARefusedBodyNamesWhy(array $params, string $message): void {
		$this->assertRefused(result: $this->validator()->validateBody(params: $params), message: $message);
	}

	/**
	 * The flags are checked before the lists: a body wrong in both names the flag.
	 *
	 * @return void
	 */
	public function testFlagsAreCheckedBeforeLists(): void {
		$result = $this->validator()->validateBody(
			params: $this->body(extra: ['reversible' => 'yes', 'unredactedEntities' => 'all'])
		);

		$this->assertRefused(result: $result, message: 'reversible must be true or false');
	}
}
