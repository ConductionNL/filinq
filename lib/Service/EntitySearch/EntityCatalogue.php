<?php

/**
 * OpenRegister's detected-entity catalogue, read with OpenRegister's own tenant rule.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\EntitySearch
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\EntitySearch;

use OCA\Filinq\Exception\EntitySearchRefusedException;
use OCA\Filinq\Kernel\EntitySearchQuery;
use OCP\App\IAppManager;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reads `openregister_entities` and `openregister_entity_relations`, the
 * catalogue OpenRegister's detection pipeline fills. Filinq keeps no copy.
 *
 * Tenant scoping mirrors OpenRegister's GdprEntitiesController (#1825): an
 * admin sees every entity; anybody else only entities of an organisation
 * they belong to, and nothing when they belong to none. When the
 * organisations cannot be resolved the lookup is refused, never widened.
 */
class EntityCatalogue {

	/**
	 * The catalogue table.
	 *
	 * @var string
	 */
	private const ENTITIES = 'openregister_entities';

	/**
	 * The occurrence table.
	 *
	 * @var string
	 */
	private const RELATIONS = 'openregister_entity_relations';

	/**
	 * OpenRegister's organisation service.
	 *
	 * @var string
	 */
	private const ORGANISATIONS = 'OCA\OpenRegister\Service\OrganisationService';

	/**
	 * OpenRegister's relation mapper.
	 *
	 * @var string
	 */
	private const RELATION_MAPPER = 'OCA\OpenRegister\Db\EntityRelationMapper';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db         The database OpenRegister's tables live in.
	 * @param ContainerInterface $container  Resolves OpenRegister's services.
	 * @param IAppManager        $appManager Whether OpenRegister is installed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
	) {

	}//end __construct()

	/**
	 * The organisations the caller may see: null for everything (an admin),
	 * an empty list for nothing.
	 *
	 * @param bool $isAdmin Whether the caller is an admin.
	 *
	 * @return array<int, string>|null The organisation uuids.
	 *
	 * @throws EntitySearchRefusedException When OpenRegister is absent or the organisations cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
	 */
	public function scope(bool $isAdmin): ?array {
		$this->assertAvailable();
		if ($isAdmin === true) {
			return null;
		}

		return $this->uuidsOf(organisations: $this->readOrganisations());

	}//end scope()

	/**
	 * The uuids of the organisations that carry one.
	 *
	 * @param array<int|string, mixed> $organisations The organisations as OpenRegister hands them over.
	 *
	 * @return array<int, string> The non-empty uuids.
	 */
	private function uuidsOf(array $organisations): array {
		$uuids = [];
		foreach ($organisations as $organisation) {
			if (is_object($organisation) === false || is_callable([$organisation, 'getUuid']) === false) {
				continue;
			}

			$uuid = (string) $organisation->getUuid();
			if ($uuid !== '') {
				$uuids[] = $uuid;
			}
		}

		return $uuids;
	}//end uuidsOf()

	/**
	 * The organisations of the caller, as OpenRegister hands them over.
	 *
	 * @return array<int|string, mixed> The organisations.
	 *
	 * @throws EntitySearchRefusedException When the organisations cannot be read.
	 */
	private function readOrganisations(): array {
		try {
			return (array) $this->container->get(self::ORGANISATIONS)->getUserOrganisations();
		} catch (Throwable $e) {
			throw new EntitySearchRefusedException(
				reason: EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE,
				message: 'The caller\'s organisations could not be read: ' . $e->getMessage()
			);
		}
	}//end readOrganisations()

	/**
	 * Entities whose value contains the query, newest first.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param EntitySearchQuery       $query The value text, type and category filters, and page.
	 *
	 * @return array{results: array<int, array<string, mixed>>, total: int} The page and the full count.
	 *
	 * @throws EntitySearchRefusedException When the catalogue cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
	 */
	public function search(?array $scope, EntitySearchQuery $query): array {
		if ($scope === []) {
			return ['results' => [], 'total' => 0];
		}

		try {
			$total = $this->countMatches(scope: $scope, query: $query);
			$entities = $this->pageOfMatches(scope: $scope, query: $query);
		} catch (Throwable $e) {
			throw new EntitySearchRefusedException(
				reason: EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE,
				message: 'The entity catalogue could not be searched: ' . $e->getMessage()
			);
		}

		return ['results' => $this->withOccurrences(entities: $entities), 'total' => $total];

	}//end search()

	/**
	 * Count the entities in scope that match the filters.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param EntitySearchQuery       $query The filters.
	 *
	 * @return int The number of matches.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
	 */
	private function countMatches(?array $scope, EntitySearchQuery $query): int {
		$count = $this->db->getQueryBuilder();
		$count->select($count->func()->count('*', 'total'))->from(self::ENTITIES, 'e');
		$this->scopeTo(qb: $count, scope: $scope);
		$this->filter(qb: $count, query: $query);
		$result = $count->executeQuery();
		$total = (int) $result->fetchOne();
		$result->closeCursor();

		return $total;

	}//end countMatches()

	/**
	 * Read one page of matching entities, newest detection first.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param EntitySearchQuery       $query The filters and page.
	 *
	 * @return array<int, array<string, mixed>> The entity rows.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
	 */
	private function pageOfMatches(?array $scope, EntitySearchQuery $query): array {
		$rows = $this->db->getQueryBuilder();
		$rows->select('e.id', 'e.uuid', 'e.type', 'e.value', 'e.category')->from(self::ENTITIES, 'e');
		$this->scopeTo(qb: $rows, scope: $scope);
		$this->filter(qb: $rows, query: $query);
		$rows->orderBy('e.detected_at', 'DESC')->setMaxResults($query->limit)->setFirstResult($query->offset);
		$result = $rows->executeQuery();
		$entities = $result->fetchAll();
		$result->closeCursor();

		return $entities;

	}//end pageOfMatches()

	/**
	 * The public fields of each entity row, with how often it occurs.
	 *
	 * @param array<int, array<string, mixed>> $entities The entity rows.
	 *
	 * @return array<int, array<string, mixed>> The results.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.1
	 */
	private function withOccurrences(array $entities): array {
		$counts = $this->relationCounts(entityIds: array_map(static fn (array $row): int => (int) $row['id'], $entities));
		$results = [];
		foreach ($entities as $row) {
			$results[] = $this->entityFields(row: $row) + ['occurrences' => ($counts[(int) $row['id']] ?? 0)];
		}

		return $results;

	}//end withOccurrences()

	/**
	 * One entity and its occurrences, or null when the caller may not see it.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param string                  $uuid  The entity uuid.
	 *
	 * @return array{entity: array<string, mixed>, relations: array<int, array<string, mixed>>}|null The entity.
	 *
	 * @throws EntitySearchRefusedException When the catalogue cannot be read.
	 *
	 * @spec openspec/changes/archive/2026-09-29-entity-search/tasks.md#task-2.2
	 */
	public function find(?array $scope, string $uuid): ?array {
		if ($scope === [] || $uuid === '') {
			return null;
		}

		return $this->readEntity(scope: $scope, uuid: $uuid);

	}//end find()

	/**
	 * Read one entity in scope and its relations.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param string $uuid The entity uuid.
	 *
	 * @return array{entity: array<string, mixed>, relations: array<int, array<string, mixed>>}|null The entity.
	 *
	 * @throws EntitySearchRefusedException When the catalogue cannot be read.
	 */
	private function readEntity(?array $scope, string $uuid): ?array {
		try {
			$row = $this->scopedRow(scope: $scope, uuid: $uuid);
			if ($row === null) {
				return null;
			}

			$relations = $this->relationsOf(entityId: (int) $row['id']);
		} catch (Throwable $e) {
			throw $this->unreadable(failure: $e);
		}

		return ['entity' => $this->entityFields(row: $row), 'relations' => $relations];

	}//end readEntity()

	/**
	 * The refusal for an entity that could not be read.
	 *
	 * @param Throwable $failure What went wrong.
	 *
	 * @return EntitySearchRefusedException The refusal, naming the failure.
	 */
	private function unreadable(Throwable $failure): EntitySearchRefusedException {
		return new EntitySearchRefusedException(
			reason: EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE,
			message: 'The entity could not be read: ' . $failure->getMessage()
		);

	}//end unreadable()

	/**
	 * The stored row of one entity, or null when it is absent or outside the scope.
	 *
	 * @param array<int, string>|null $scope The organisations, null for all.
	 * @param string $uuid The entity uuid.
	 *
	 * @return array<string, mixed>|null The row, read before any of its relations.
	 */
	private function scopedRow(?array $scope, string $uuid): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('e.id', 'e.uuid', 'e.type', 'e.value', 'e.category', 'e.organisation')->from(self::ENTITIES, 'e')
			->where($qb->expr()->eq('e.uuid', $qb->createNamedParameter($uuid)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if (is_array($row) === false || $this->inScope(scope: $scope, organisation: (string) ($row['organisation'] ?? '')) === false) {
			return null;
		}

		return $row;

	}//end scopedRow()

	/**
	 * The relations of one entity, as plain values.
	 *
	 * @param int $entityId The entity id.
	 *
	 * @return array<int, array<string, mixed>> Each relation's file, object, email, confidence, state and method.
	 */
	private function relationsOf(int $entityId): array {
		$relations = [];
		foreach ($this->container->get(self::RELATION_MAPPER)->findByEntityId($entityId) as $relation) {
			$relations[] = [
				'fileId' => (int) $relation->getFileId(),
				'objectId' => (int) $relation->getObjectId(),
				'emailId' => (int) $relation->getEmailId(),
				'confidence' => (float) $relation->getConfidence(),
				'anonymized' => (bool) $relation->getAnonymized(),
				'detectionMethod' => (string) $relation->getDetectionMethod(),
			];
		}

		return $relations;

	}//end relationsOf()

	/**
	 * The public fields of an entity row.
	 *
	 * @param array<string, mixed> $row The stored row.
	 *
	 * @return array{uuid: string, type: string, value: string, category: string} The fields.
	 */
	private function entityFields(array $row): array {
		return [
			'uuid' => (string) $row['uuid'],
			'type' => (string) $row['type'],
			'value' => (string) $row['value'],
			'category' => (string) ($row['category'] ?? ''),
		];

	}//end entityFields()

	/**
	 * Refuse when OpenRegister is not installed.
	 *
	 * @return void
	 *
	 * @throws EntitySearchRefusedException When it is not.
	 */
	private function assertAvailable(): void {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			throw new EntitySearchRefusedException(
				reason: EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE,
				message: 'OpenRegister is not installed, so there is no entity catalogue.'
			);
		}

	}//end assertAvailable()

	/**
	 * Whether an entity's organisation is in the caller's scope.
	 *
	 * @param array<int, string>|null $scope        The organisations, null for all.
	 * @param string                  $organisation The entity's organisation.
	 *
	 * @return bool True when visible.
	 */
	private function inScope(?array $scope, string $organisation): bool {
		if ($scope === null) {
			return true;
		}

		return ($organisation !== '' && in_array($organisation, $scope, true) === true);

	}//end inScope()

	/**
	 * Limit a query to the given organisations.
	 *
	 * @param IQueryBuilder           $qb    The query.
	 * @param array<int, string>|null $scope The organisations, null for all.
	 *
	 * @return void
	 */
	private function scopeTo(IQueryBuilder $qb, ?array $scope): void {
		if ($scope !== null) {
			$qb->andWhere($qb->expr()->in('e.organisation', $qb->createNamedParameter($scope, IQueryBuilder::PARAM_STR_ARRAY)));
		}

	}//end scopeTo()

	/**
	 * Add the value, type and category filters a query asks for.
	 *
	 * @param IQueryBuilder     $qb    The query.
	 * @param EntitySearchQuery $query The filters; an empty one adds nothing.
	 *
	 * @return void
	 */
	private function filter(IQueryBuilder $qb, EntitySearchQuery $query): void {
		if ($query->text !== '') {
			$qb->andWhere($qb->expr()->iLike('e.value', $qb->createNamedParameter('%' . $this->db->escapeLikeParameter($query->text) . '%')));
		}

		if ($query->type !== '') {
			$qb->andWhere($qb->expr()->eq('e.type', $qb->createNamedParameter($query->type)));
		}

		if ($query->category !== '') {
			$qb->andWhere($qb->expr()->eq('e.category', $qb->createNamedParameter($query->category)));
		}

	}//end filter()

	/**
	 * Occurrences per entity, in one query.
	 *
	 * @param array<int, int> $entityIds The entity ids.
	 *
	 * @return array<int, int> Entity id => occurrences.
	 *
	 * @throws EntitySearchRefusedException When the relations cannot be counted.
	 */
	private function relationCounts(array $entityIds): array {
		if ($entityIds === []) {
			return [];
		}

		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('r.entity_id')->selectAlias($qb->func()->count('*'), 'occurrences')->from(self::RELATIONS, 'r')
				->where($qb->expr()->in('r.entity_id', $qb->createNamedParameter($entityIds, IQueryBuilder::PARAM_INT_ARRAY)))
				->groupBy('r.entity_id');
			$result = $qb->executeQuery();
			$counts = [];
			while (($row = $result->fetch()) !== false) {
				$counts[(int) $row['entity_id']] = (int) $row['occurrences'];
			}

			$result->closeCursor();
		} catch (Throwable $e) {
			throw new EntitySearchRefusedException(
				reason: EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE,
				message: 'The occurrences could not be counted: ' . $e->getMessage()
			);
		}//end try

		return $counts;

	}//end relationCounts()
}//end class
