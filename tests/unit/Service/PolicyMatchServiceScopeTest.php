<?php

/**
 * Unit tests for which organisation's rules PolicyMatchService applies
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use Psr\Log\NullLogger;

/**
 * The rules loaded through the seam are kept to the user's organisation.
 *
 *
 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/specs/multi-tenant-hardening/spec.md#requirement-shared-nothing-isolation-across-all-filinq-object-families-req-ddmth-003
 */
#[CoversClass(PolicyMatchService::class)]
#[UsesClass(SystemContextSeam::class)]
#[UsesClass(ObjectResultExtractor::class)]
#[UsesClass(TextNormaliser::class)]
#[UsesClass(PolicyRuleNormaliser::class)]
#[UsesClass(PolicyMatchRule::class)]
#[UsesClass(PolicyEntity::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(LanguageMapText::class)]
#[UsesClass(EngineTermRules::class)]
class PolicyMatchServiceScopeTest extends TestCase {

	/**
	 * The schemas the object service was asked for, in order.
	 *
	 * @var array<int, string>
	 */
	private array $schemasSearched = [];

	/**
	 * What OpenRegister answers inside the seam: the `@self.organisation`
	 * metadata filter is applied in the query (a rule without an organisation
	 * never equals one), and the rows carry only their id in `@self`.
	 *
	 * @param array<int, array<string, mixed>> $rows    The stored rules.
	 * @param array<string, mixed>             $filters The search filters.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function asOpenRegisterAnswers(array $rows, array $filters): array {
		$organisation = ($filters['@self']['organisation'] ?? null);
		$answers      = [];
		foreach ($rows as $row) {
			if ($organisation !== null && ($row['@self']['organisation'] ?? null) !== $organisation) {
				continue;
			}

			$row['@self'] = ['id' => $row['@self']['id']];
			$answers[]    = $row;
		}

		return $answers;
	}//end asOpenRegisterAnswers()

	/**
	 * A prohibition on "Pieter de Vries" in org-a and one on "Jan Jansen" in org-b,
	 * and a standing consent for "Pieter de Vries" in org-b.
	 *
	 * @param string|null $organisation What the scope answers; false-y scope object when null is wanted.
	 * @param bool        $withScope    Whether a scope is given at all.
	 *
	 * @return PolicyMatchService
	 */
	private function matcher(?string $organisation, bool $withScope = true): PolicyMatchService {
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('runAsSystem')->willReturnCallback(static fn (callable $operation): mixed => $operation());
		$objectService->method('searchObjectsBySlug')->willReturnCallback(
			function (string $registerSlug, string $schemaSlug, ?array $filters = null): array {
				$this->schemasSearched[] = $schemaSlug;
				$rows = [
					[
						'@self' => ['id' => 'c-b', 'organisation' => 'org-b'],
						'scope' => 'entity',
						'active' => true,
						'primaryName' => 'Pieter de Vries',
						'entityType' => 'PERSON',
						'matchRules' => [['type' => 'exact', 'value' => 'Pieter de Vries']],
					],
				];
				if ($schemaSlug === 'publicationProhibition') {
					$rows = [
						self::prohibition(id: 'p-a', name: 'Pieter de Vries', organisation: 'org-a'),
						self::prohibition(id: 'p-b', name: 'Jan Jansen', organisation: 'org-b'),
						self::prohibition(id: 'p-none', name: 'Karel Klaassen', organisation: null),
					];
				}

				return self::asOpenRegisterAnswers(rows: $rows, filters: ($filters ?? []));
			}
		);

		$scope = null;
		if ($withScope === true) {
			$scope = $this->createMock(originalClassName: PolicyRuleScope::class);
			$scope->method('organisation')->willReturn($organisation);
		}

		return new PolicyMatchService(
			logger: new NullLogger(),
			config: $this->createMock(originalClassName: IAppConfig::class),
			objectService: $objectService,
			scope: $scope
		);
	}//end matcher()

	/**
	 * A prohibition row.
	 *
	 * @param string      $id           The id.
	 * @param string      $name         The protected name.
	 * @param string|null $organisation The organisation, or none.
	 *
	 * @return array<string, mixed>
	 */
	private static function prohibition(string $id, string $name, ?string $organisation): array {
		$self = ['id' => $id];
		if ($organisation !== null) {
			$self['organisation'] = $organisation;
		}

		return [
			'@self' => $self,
			'primaryName' => $name,
			'entityType' => 'PERSON',
			'matchRules' => [['type' => 'exact', 'value' => $name]],
			'active' => true,
		];
	}//end prohibition()

	/**
	 * A user of org-a gets org-a's prohibition and not org-b's rules.
	 *
	 * @return void
	 */
	public function testAUserGetsOnlyTheirOrganisationsRules(): void {
		$matcher = $this->matcher(organisation: 'org-a');

		self::assertSame(
			expected: ['ruleId' => 'p-a', 'ruleName' => 'Pieter de Vries'],
			actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Pieter de Vries')
		);
		self::assertNull(actual: $matcher->match(entityText: 'Jan Jansen', entityType: 'PERSON'));
		self::assertNull(
			actual: $matcher->match(entityText: 'Karel Klaassen', entityType: 'PERSON'),
			message: 'A rule without an organisation belongs to none.'
		);
	}//end testAUserGetsOnlyTheirOrganisationsRules()

	/**
	 * A user of org-b gets org-b's prohibition and standing consent, not org-a's prohibition.
	 *
	 * @return void
	 */
	public function testAnotherOrganisationsUserGetsTheirOwnRules(): void {
		$matcher = $this->matcher(organisation: 'org-b');

		self::assertSame(expected: 'p-b', actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Jan Jansen')['ruleId'] ?? null);
		self::assertSame(
			expected: PolicyMatchService::KIND_STANDING_CONSENT,
			actual: $matcher->match(entityText: 'Pieter de Vries', entityType: 'PERSON')['kind'] ?? null
		);
	}//end testAnotherOrganisationsUserGetsTheirOwnRules()

	/**
	 * A user whose organisation cannot be resolved gets every organisation's
	 * prohibitions and no standing consent: the deny-list fails closed.
	 *
	 * @return void
	 */
	public function testAUserWithoutAnOrganisationGetsEveryProhibitionAndNoConsent(): void {
		$matcher = $this->matcher(organisation: '');

		self::assertSame(expected: 'p-b', actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Jan Jansen')['ruleId'] ?? null);
		self::assertSame(
			expected: 'p-none',
			actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Karel Klaassen')['ruleId'] ?? null
		);
		self::assertSame(
			expected: PolicyMatchService::KIND_PROHIBITION,
			actual: $matcher->match(entityText: 'Pieter de Vries', entityType: 'PERSON')['kind'] ?? null
		);
		self::assertSame(
			expected: ['publicationProhibition', 'termRule'],
			actual: $this->schemasSearched,
			message: 'Standing consents are not loaded for a user without an organisation.'
		);
	}//end testAUserWithoutAnOrganisationGetsEveryProhibitionAndNoConsent()

	/**
	 * Without a user session (a background job) every organisation's rules apply.
	 *
	 * @return void
	 */
	public function testABackgroundRunAppliesEveryOrganisationsRules(): void {
		$matcher = $this->matcher(organisation: null);

		self::assertSame(expected: 'p-b', actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Jan Jansen')['ruleId'] ?? null);
		self::assertSame(
			expected: 'p-none',
			actual: $matcher->matchProhibitionHint(entityType: 'PERSON', entityValue: 'Karel Klaassen')['ruleId'] ?? null
		);
	}//end testABackgroundRunAppliesEveryOrganisationsRules()
}//end class
