<?php

/**
 * File sanitisation does not reach the publication-consent or policy machinery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/entity-publication-policies/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConsentServiceInterface;
use OCA\Filinq\Kernel\Contracts\PolicyCrudServiceInterface;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\PolicyCrudService;
use OCA\Filinq\Service\PolicyMatchService;
use OCA\Filinq\Service\Sanitization\DocumentSanitizationService;
use OCA\Filinq\Service\Sanitization\FinalArtifactSanitizer;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;

/**
 * The sanitisation services, and every Filinq service they are built from, take no
 * consent or policy service, so a sanitisation run cannot create a publicationConsent
 * record, look a rule up in the policy cache, or consult a prohibition or standing consent.
 */
#[CoversNothing]
class GenericAnonymisationPolicyBoundaryTest extends TestCase {

	/**
	 * Services that belong to the publication-consent workflow.
	 *
	 * @var list<class-string>
	 */
	private const POLICY_SERVICES = [
		ConsentService::class,
		ConsentServiceInterface::class,
		ConsentCrudServiceInterface::class,
		PolicyMatchService::class,
		PolicyCrudService::class,
		PolicyCrudServiceInterface::class,
	];

	/**
	 * No consent or policy service is in the sanitisation services' dependency graph.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-generic-anonymisation-is-unaffected
	 *
	 * @return void
	 */
	public function testSanitisationNeverDependsOnTheConsentOrPolicyServices(): void {
		foreach ([DocumentSanitizationService::class, FinalArtifactSanitizer::class] as $entry) {
			$graph = $this->dependencyGraph(class: $entry);
			$this->assertContains(needle: $entry, haystack: $graph);
			foreach (self::POLICY_SERVICES as $forbidden) {
				$this->assertNotContains(needle: $forbidden, haystack: $graph, message: $entry . ' must not reach ' . $forbidden . '.');
			}
		}

	}//end testSanitisationNeverDependsOnTheConsentOrPolicyServices()

	/**
	 * No sanitisation source file names the consent call or the policy record types.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md#scenario-generic-anonymisation-is-unaffected
	 *
	 * @return void
	 */
	public function testSanitisationSourcesNameNoConsentOrPolicyRecord(): void {
		$files = (array) glob(pattern: dirname(__DIR__, 3) . '/lib/Service/Sanitization/*.php');
		$this->assertNotEmpty(actual: $files);
		foreach ($files as $file) {
			$source = (string) file_get_contents(filename: (string) $file);
			foreach (['createConsentRequest', 'publicationConsent', 'publicationProhibition', 'PolicyMatch', 'standingConsent'] as $needle) {
				$this->assertStringNotContainsString(needle: $needle, haystack: $source, message: basename(path: (string) $file) . ' names ' . $needle . '.');
			}
		}

	}//end testSanitisationSourcesNameNoConsentOrPolicyRecord()

	/**
	 * The Filinq classes reachable through constructor parameters, the class itself included.
	 *
	 * @param class-string $class The entry class.
	 *
	 * @return list<string> Class names.
	 */
	private function dependencyGraph(string $class): array {
		$seen = [];
		$queue = [$class];
		while ($queue !== []) {
			$current = array_shift(array: $queue);
			if (isset($seen[$current]) === true) {
				continue;
			}

			$seen[$current] = true;
			$constructor = (new ReflectionClass(objectOrClass: $current))->getConstructor();
			if ($constructor === null) {
				continue;
			}

			foreach ($constructor->getParameters() as $parameter) {
				$type = $parameter->getType();
				if ($type instanceof ReflectionNamedType && str_starts_with(haystack: $type->getName(), needle: 'OCA\\Filinq\\') === true) {
					$queue[] = $type->getName();
				}
			}
		}

		return array_keys(array: $seen);

	}//end dependencyGraph()
}//end class
