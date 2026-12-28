<?php

/**
 * Unit tests for EntityCatalogue::search() when the occurrence count fails.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\EntitySearch
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\EntitySearch;

use OCA\Filinq\Exception\EntitySearchRefusedException;
use OCA\Filinq\Kernel\EntitySearchQuery;
use OCA\Filinq\Service\EntitySearch\EntityCatalogue;
use OCP\App\IAppManager;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * A relation count that fails refuses the search as catalogue-unavailable.
 */
#[CoversClass(EntityCatalogue::class)]
#[UsesClass(EntitySearchRefusedException::class)]
#[UsesClass(EntitySearchQuery::class)]
class EntityCatalogueCountsTest extends TestCase {

	/**
	 * The entities are read, then counting their occurrences fails.
	 *
	 * @return void
	 */
	public function testAFailedOccurrenceCountRefusesTheSearch(): void {
		$total = $this->createMock(IResult::class);
		$total->method('fetchOne')->willReturn(1);
		$rows = $this->createMock(IResult::class);
		$rows->method('fetchAll')->willReturn([['id' => 41, 'uuid' => 'e-41', 'type' => 'PERSON', 'value' => 'Jan', 'category' => 'personal']]);
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->expects($this->exactly(3))->method('executeQuery')->willReturnOnConsecutiveCalls(
			$total,
			$rows,
			$this->throwException(new RuntimeException('relations table locked'))
		);
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$catalogue = new EntityCatalogue(db: $db, container: $this->createMock(ContainerInterface::class), appManager: $this->createMock(IAppManager::class));

		try {
			$catalogue->search(scope: null, query: new EntitySearchQuery());
			$this->fail('The search answered without occurrence counts.');
		} catch (EntitySearchRefusedException $e) {
			$this->assertSame(EntitySearchRefusedException::REASON_CATALOGUE_UNAVAILABLE, $e->getReason());
			$this->assertSame('The occurrences could not be counted: relations table locked', $e->getMessage());
		}
	}
}
