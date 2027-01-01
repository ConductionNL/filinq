<?php

/**
 * Open Register Service Locator
 *
 * Resolves OpenRegister services and mappers by class name, guarded by the
 * app-enabled check. Extracted from AnonymizationService so that every
 * collaborator of the anonymisation pipeline can reach OpenRegister without
 * each of them depending on both IAppManager and the DI container.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use JsonSerializable;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Resolves OpenRegister services/mappers, or fails loudly when OR is absent.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */
class OpenRegisterServiceLocator {
	/**
	 * The interface OpenRegister binds for the redaction reads.
	 *
	 * @var string
	 */
	public const ENTITY_RELATION_READS = 'OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface';

	/**
	 * The mapper that holds the reads in an OpenRegister that binds no interface yet.
	 *
	 * @var string
	 */
	public const ENTITY_RELATION_MAPPER = 'OCA\OpenRegister\Db\EntityRelationMapper';

	/**
	 * Constructor for OpenRegisterServiceLocator
	 *
	 * @param IAppManager $appManager App manager used to check whether OpenRegister is installed.
	 * @param ContainerInterface $container Container the OpenRegister service is resolved from.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * Get an OpenRegister service or mapper by class name.
	 *
	 * @param string $className The fully qualified class name.
	 *
	 * @return mixed The service instance.
	 *
	 * @throws RuntimeException If OpenRegister is not available.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function get(string $className): mixed {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === true) {
			return $this->container->get($className);
		}

		throw new RuntimeException($className . ' is not available.');
	}//end get()

	/**
	 * Get the service holding OpenRegister's redaction reads of entity relations.
	 *
	 * The reads interface when OpenRegister binds it, else the EntityRelationMapper that
	 * holds the same reads, so the order of the two OpenRegister and Filinq releases does not matter.
	 *
	 * @return mixed The service holding the reads.
	 *
	 * @throws RuntimeException If OpenRegister is not available.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function entityRelationReads(): mixed {
		try {
			return $this->get(className: self::ENTITY_RELATION_READS);
		} catch (Throwable) {
			return $this->get(className: self::ENTITY_RELATION_MAPPER);
		}
	}//end entityRelationReads()

	/**
	 * Read OpenRegister's best-effort residual-entity list, when it exposes one.
	 *
	 * OpenRegister produces the anonymised file even when some entity text could
	 * not be removed (e.g. the ExApp NER over-captured a span across table cells,
	 * so the value is not contiguous in the document). Pulling the residual list
	 * lets the operator be warned and iterate. Defensive method_exists() guard
	 * for older OpenRegister versions without the best-effort API.
	 *
	 * @param mixed $fileService OpenRegister FileService (resolved reflectively).
	 *
	 * @return array<int, mixed> The residual entities, or an empty array.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function lastResidualEntities(mixed $fileService): array {
		if (method_exists($fileService, 'getLastResidualEntities') === true) {
			return $fileService->getLastResidualEntities();
		}

		return [];
	}//end lastResidualEntities()

	/**
	 * Read OpenRegister's per-entity placeholder map, when it exposes one.
	 *
	 * The EXACT placeholder OpenRegister emitted per global entity id (e.g.
	 * `"7" => "[PERSOON: 1]"`), so the grondslagen summary renders the same
	 * scope-local number + localized label the document carries instead of
	 * re-deriving `[<TYPE>: <entity_id>]`. Defensive method_exists() for older
	 * OpenRegister versions (the summary then falls back to its own scope-local
	 * map, or omits the entity).
	 *
	 * @param mixed $fileService OpenRegister FileService (resolved reflectively).
	 *
	 * @return array<string, string> The placeholder map, or an empty array.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function lastPlaceholderMap(mixed $fileService): array {
		if (method_exists($fileService, 'getLastPlaceholderMap') === true) {
			return $fileService->getLastPlaceholderMap();
		}

		return [];
	}//end lastPlaceholderMap()

	/**
	 * Read what OpenRegister's last redaction did to the tag structure.
	 *
	 * `StructurePreservation::jsonSerialize()`: requested, preserved,
	 * tagCountBefore, tagCountAfter, lossReasons. Null when OpenRegister is
	 * too old to report it, or reported nothing: the caller treats that as
	 * unknown, never as preserved.
	 *
	 * @param mixed $fileService OpenRegister FileService (resolved reflectively).
	 *
	 * @return array<string, mixed>|null The report, or null.
	 *
	 * @spec openspec/changes/archive/2026-09-29-accessible-redaction-output/tasks.md#task-2.2
	 */
	public function lastStructurePreservation(mixed $fileService): ?array {
		if (method_exists($fileService, 'getLastStructurePreservation') === false) {
			return null;
		}

		$report = $fileService->getLastStructurePreservation();
		if ($report instanceof JsonSerializable) {
			$report = $report->jsonSerialize();
		}

		if (is_array($report) === false) {
			return null;
		}

		return $report;
	}//end lastStructurePreservation()

	/**
	 * Read what OpenRegister's office sanitiser removed in the last anonymise run.
	 *
	 * FileService delegates it when it has `getLastSanitizationReport()`; an
	 * OpenRegister without that delegation still keeps the report on the
	 * shared DocumentProcessingHandler, so that is asked instead. Null when
	 * neither answers, or when the run sanitised nothing (text, PDF).
	 *
	 * @param mixed $fileService OpenRegister FileService (resolved reflectively).
	 *
	 * @return array<string, mixed>|null The report's counts, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-21-document-sanitization/tasks.md#3-3
	 */
	public function lastSanitizationReport(mixed $fileService): ?array {
		$source = $fileService;
		if (method_exists($fileService, 'getLastSanitizationReport') === false) {
			try {
				$source = $this->get(className: 'OCA\OpenRegister\Files\Service\File\DocumentProcessingHandler');
			} catch (\Throwable) {
				return null;
			}
		}

		if (is_object($source) === false || method_exists($source, 'getLastSanitizationReport') === false) {
			return null;
		}

		$report = $source->getLastSanitizationReport();
		if ($report instanceof JsonSerializable) {
			$report = $report->jsonSerialize();
		}

		if (is_array($report) === false || $report === []) {
			return null;
		}

		return $report;
	}//end lastSanitizationReport()
	/**
	 * Read OpenRegister's irreversibility verdict on the copy its last anonymise run wrote.
	 *
	 * `verification` (REQ-RRS-001): verdict, mayBePublished, outputMode,
	 * routesChecked and findings. Null when this OpenRegister has no verifier
	 * or verified nothing; the caller records that as unverifiable.
	 *
	 * @param mixed $fileService OpenRegister FileService (resolved reflectively).
	 *
	 * @return array<string, mixed>|null The verification, or null.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-2
	 */
	public function lastVerification(mixed $fileService): ?array {
		if (is_object($fileService) === false || method_exists($fileService, 'getLastVerification') === false) {
			return null;
		}

		$verification = $fileService->getLastVerification();
		if (is_array($verification) === false) {
			return null;
		}

		return $verification;
	}//end lastVerification()
}//end class
