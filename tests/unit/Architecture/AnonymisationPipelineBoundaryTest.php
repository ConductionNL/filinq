<?php

/**
 * The NER anonymisation pipeline stays in place beside the publication-consent boundary.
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
 * @spec openspec/specs/publication-consent/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Architecture;

use OCA\Filinq\Service\AnonymiserBackendStateClient;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\BatchAnonymizeService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * AnonymizationService, BatchAnonymizeService and AnonymiserBackendStateClient keep their
 * entry points and their routes, and none of them is re-pointed at OpenRegister's GDPR service.
 */
#[CoversNothing]
class AnonymisationPipelineBoundaryTest extends TestCase {

	/**
	 * The pipeline's classes and the methods the controllers call into.
	 *
	 * @var array<class-string, list<string>>
	 */
	private const PIPELINE = [
		AnonymizationService::class => ['extractAndDetectEntities', 'anonymizeDocument', 'anonymizeDocumentWithBasisSummary'],
		BatchAnonymizeService::class => ['anonymizeBatch', 'anonymizeBatchWithBasisSummary'],
		AnonymiserBackendStateClient::class => ['getState', 'assertEngineVerifies'],
	];

	/**
	 * Every pipeline class is a concrete class whose entry points are public, and none of
	 * them reaches OpenRegister's GDPR data-subject service.
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-ner-anonymisation-pipeline-is-unaffected
	 *
	 * @return void
	 */
	public function testThePipelineClassesKeepTheirEntryPoints(): void {
		foreach (self::PIPELINE as $class => $methods) {
			$reflection = new ReflectionClass(objectOrClass: $class);
			$this->assertTrue(condition: $reflection->isInstantiable(), message: $class . ' must stay a concrete service.');
			foreach ($methods as $method) {
				$this->assertTrue(condition: $reflection->hasMethod(name: $method), message: $class . '::' . $method . ' must remain.');
				$this->assertTrue(condition: $reflection->getMethod(name: $method)->isPublic(), message: $class . '::' . $method . ' must stay public.');
			}

			$source = (string) file_get_contents(filename: (string) $reflection->getFileName());
			$this->assertStringNotContainsString(needle: 'DataSubjectRequestService', haystack: $source, message: $class . ' must not be re-pointed at OR GDPR.');
			$this->assertStringNotContainsString(needle: 'OpenRegister\\Service\\Gdpr', haystack: $source, message: $class . ' must not use the OR Gdpr namespace.');
		}

	}//end testThePipelineClassesKeepTheirEntryPoints()

	/**
	 * The single-file extract and anonymise routes are still served by the anonymisation controller.
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-ner-anonymisation-pipeline-is-unaffected
	 *
	 * @return void
	 */
	public function testTheAnonymisationRoutesRemain(): void {
		$routes = require dirname(__DIR__, 3) . '/appinfo/routes.php';
		$names = array_column(array: $routes['routes'], column_key: 'name');

		foreach (['anonymization#extract', 'anonymization#anonymize', 'batchAnonymization#batchAnonymize'] as $name) {
			$this->assertContains(needle: $name, haystack: $names, message: $name . ' must remain routed.');
		}

	}//end testTheAnonymisationRoutesRemain()
}//end class
