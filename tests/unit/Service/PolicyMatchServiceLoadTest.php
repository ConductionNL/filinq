<?php

/**
 * Loading the policy rules: a load that fails matches nothing and is logged,
 * a count instead of rows is no rules, and a row OpenRegister returns for
 * another organisation, or with an unreadable `@self`, is still refused.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/specs/multi-tenant-hardening/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ObjectResultExtractor;
use OCA\Filinq\Service\PolicyEntity;
use OCA\Filinq\Service\PolicyMatchRule;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\PolicyRuleNormaliser;
use OCA\Filinq\Service\PolicyRuleScope;
use OCA\Filinq\Service\Redaction\EngineTermRules;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\Support\LanguageMapText;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\Filinq\Service\TextNormaliser;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for PolicyMatchService's rule loading.
 */
#[CoversClass(PolicyMatchService::class)]
#[UsesClass(ObjectResultExtractor::class)]
#[UsesClass(PolicyEntity::class)]
#[UsesClass(PolicyMatchRule::class)]
#[UsesClass(PolicyRuleNormaliser::class)]
#[UsesClass(EngineTermRules::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(LanguageMapText::class)]
#[UsesClass(SystemContextSeam::class)]
#[UsesClass(TextNormaliser::class)]
class PolicyMatchServiceLoadTest extends TestCase {

	/**
	 * A matcher for org-a over a search callback.
	 *
	 * @param callable             $search The searchObjectsBySlug answer.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return PolicyMatchService
	 */
	private function matcher(callable $search, ?LoggerInterface $logger=null): PolicyMatchService {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objectService->method('searchObjectsBySlug')->willReturnCallback($search);
		$scope = $this->createMock(PolicyRuleScope::class);
		$scope->method('organisation')->willReturn('org-a');

		return new PolicyMatchService(
			logger: ($logger ?? new NullLogger()),
			config: $this->createMock(IAppConfig::class),
			objectService: $objectService,
			scope: $scope
		);

	}//end matcher()

	/**
	 * A rule row.
	 *
	 * @param mixed  $self  The `@self` value.
	 * @param string $name  The protected name.
	 * @param array  $extra Extra fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(mixed $self, string $name, array $extra=[]): array {
		return $extra + [
			'@self' => $self,
			'primaryName' => $name,
			'entityType' => 'PERSON',
			'matchRules' => [['type' => 'exact', 'value' => $name]],
			'active' => true,
		];

	}//end row()

	/**
	 * A load that throws is logged and matches nothing.
	 *
	 * @return void
	 */
	public function testAFailingLoadMatchesNothing(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'PolicyMatchService: failed to load rules — falling through to no-match',
			['error' => 'database gone']
		);
		$matcher = $this->matcher(static fn (): array => throw new RuntimeException('database gone'), $logger);

		self::assertNull($matcher->match(entityText: 'Pieter de Vries', entityType: 'PERSON'));

	}//end testAFailingLoadMatchesNothing()

	/**
	 * A search that answers a count instead of rows is no rules.
	 *
	 * @return void
	 */
	public function testACountIsNoRules(): void {
		$searched = [];
		$matcher  = $this->matcher(
			static function (string $register, string $schema) use (&$searched): int {
				$searched[] = $schema;
				return 4;
			}
		);

		self::assertNull($matcher->match(entityText: 'Pieter de Vries', entityType: 'PERSON'));
		self::assertContains('publicationProhibition', $searched);
		self::assertContains('publicationConsent', $searched);

	}//end testACountIsNoRules()

	/**
	 * Rows of another organisation, or with an `@self` that is not an object,
	 * are refused even when the search returns them.
	 *
	 * @return void
	 */
	public function testRowsOutsideTheOrganisationAreRefused(): void {
		$matcher = $this->matcher(
			static function (string $register, string $schema): array {
				if ($schema === 'publicationProhibition') {
					return [
						self::row(['id' => 'p-b', 'organisation' => 'org-b'], 'Jan Jansen'),
						self::row('broken', 'Karel Klaassen', ['id' => 'p-broken']),
						self::row(['id' => 'p-a', 'organisation' => 'org-a'], 'Pieter de Vries'),
					];
				}

				return [
					self::row(['id' => 'c-b', 'organisation' => 'org-b'], 'Anna Bakker', ['scope' => 'entity']),
					self::row(['id' => 'c-a', 'organisation' => 'org-a'], 'Els de Wit', ['scope' => 'entity']),
				];
			}
		);

		self::assertNull($matcher->match(entityText: 'Jan Jansen', entityType: 'PERSON'));
		self::assertNull($matcher->match(entityText: 'Karel Klaassen', entityType: 'PERSON'));
		self::assertNull($matcher->match(entityText: 'Anna Bakker', entityType: 'PERSON'));
		self::assertSame('p-a', $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Pieter de Vries')['ruleId'] ?? null);
		self::assertSame(
			PolicyMatchService::KIND_STANDING_CONSENT,
			$matcher->match(entityText: 'Els de Wit', entityType: 'PERSON')['kind'] ?? null
		);

	}//end testRowsOutsideTheOrganisationAreRefused()
}//end class
