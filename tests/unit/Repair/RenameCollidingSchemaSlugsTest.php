<?php

/**
 * Tests for the `document` / `documentType` schema slug rename.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Repair
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Repair;

use OCA\Filinq\Migration\Version3000Date20261218000000;
use OCA\Filinq\Repair\RenameCollidingSchemaSlugs;
use OCP\DB\Exception as DbException;
use OCP\DB\IResult;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
 */
#[CoversClass(RenameCollidingSchemaSlugs::class)]
#[CoversClass(Version3000Date20261218000000::class)]
final class RenameCollidingSchemaSlugsTest extends TestCase {

	/**
	 * A fake schema table: rows of [id, slug, application].
	 *
	 * The connection answers the step's SELECT by filtering these rows on the
	 * bound slug and application, and applies its UPDATE to them, so a test
	 * asserts on the table afterwards rather than on call order.
	 *
	 * @param array<int, array{0:int, 1:string, 2:string}> $rows    The table, updated in place.
	 * @param array<int, string>                           $queries Captured SELECT parameter lists.
	 *
	 * @return IDBConnection&\PHPUnit\Framework\MockObject\MockObject
	 */
	private function db(array &$rows, array &$queries = []) {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params) use (&$rows, &$queries): IResult {
				$queries[] = $params;
				[$slug, $application] = $params;
				$ids = [];
				foreach ($rows as [$id, $rowSlug, $rowApp]) {
					if ($rowSlug === $slug && $rowApp === $application) {
						$ids[] = $id;
					}
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($ids);
				return $result;
			}
		);
		$db->method('executeStatement')->willReturnCallback(
			function (string $sql, array $params) use (&$rows): int {
				[$slug, $id] = $params;
				foreach ($rows as $i => $row) {
					if ($row[0] === $id) {
						$rows[$i][1] = $slug;
					}
				}

				return 1;
			}
		);

		return $db;
	}//end db()

	/**
	 * Only the old slug exists: the schema row is renamed in place, same id.
	 *
	 * @return void
	 */
	public function testRenamesWhenOnlyTheOldSlugExists(): void {
		$rows = [[7, 'document', 'filinq'], [8, 'documentType', 'filinq']];
		$step = new RenameCollidingSchemaSlugs($this->db($rows), $this->createMock(LoggerInterface::class));

		$step->run($this->createMock(IOutput::class));

		self::assertSame([[7, 'managedDocument', 'filinq'], [8, 'managedDocumentType', 'filinq']], $rows);

	}//end testRenamesWhenOnlyTheOldSlugExists()

	/**
	 * Only the new slug exists (fresh install, or already renamed): nothing changes.
	 *
	 * @return void
	 */
	public function testNoOpWhenOnlyTheNewSlugExists(): void {
		$rows = [[7, 'managedDocument', 'filinq'], [8, 'managedDocumentType', 'filinq']];
		$before = $rows;

		$db = $this->db($rows);
		$db->expects(self::never())->method('executeStatement');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('warning');

		(new RenameCollidingSchemaSlugs($db, $logger))->run($this->createMock(IOutput::class));

		self::assertSame($before, $rows);

	}//end testNoOpWhenOnlyTheNewSlugExists()

	/**
	 * Both slugs exist: each may hold objects, so the step logs and changes nothing.
	 *
	 * @return void
	 */
	public function testRefusesWhenBothSlugsExist(): void {
		$rows = [[7, 'document', 'filinq'], [9, 'managedDocument', 'filinq']];
		$before = $rows;

		$db = $this->db($rows);
		$db->expects(self::never())->method('executeStatement');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with(self::stringContains('refusing to rename'));

		$output = $this->createMock(IOutput::class);
		$output->expects(self::once())->method('warning')->with(self::stringContains('both exist'));

		(new RenameCollidingSchemaSlugs($db, $logger))->run($output);

		self::assertSame($before, $rows);

	}//end testRefusesWhenBothSlugsExist()

	/**
	 * A duplicated old slug is ambiguous too: refused, nothing changes.
	 *
	 * @return void
	 */
	public function testRefusesADuplicatedOldSlug(): void {
		$rows = [[7, 'document', 'filinq'], [8, 'document', 'filinq']];
		$before = $rows;

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');

		(new RenameCollidingSchemaSlugs($this->db($rows), $logger))->run($this->createMock(IOutput::class));

		self::assertSame($before, $rows);

	}//end testRefusesADuplicatedOldSlug()

	/**
	 * Dossiq's and opencatalogi's `document` schemas are never read or renamed.
	 *
	 * @return void
	 */
	public function testIgnoresRowsOfOtherApplications(): void {
		$rows = [[3, 'document', 'dossiq'], [4, 'document', 'opencatalogi'], [5, 'documentType', 'dossiq']];
		$before = $rows;
		$queries = [];

		$db = $this->db($rows, $queries);
		$db->expects(self::never())->method('executeStatement');

		(new RenameCollidingSchemaSlugs($db, $this->createMock(LoggerInterface::class)))->run($this->createMock(IOutput::class));

		self::assertSame($before, $rows);
		self::assertNotEmpty($queries);
		foreach ($queries as $params) {
			self::assertSame('filinq', $params[1]);
		}

	}//end testIgnoresRowsOfOtherApplications()

	/**
	 * An unreadable schema table is skipped, never thrown.
	 *
	 * @return void
	 */
	public function testAnUnreadableTableIsSkipped(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willThrowException(new DbException('no such table'));
		$db->expects(self::never())->method('executeStatement');

		(new RenameCollidingSchemaSlugs($db, $this->createMock(LoggerInterface::class)))->run($this->createMock(IOutput::class));

		self::assertTrue(true);

	}//end testAnUnreadableTableIsSkipped()

	/**
	 * A failing UPDATE is logged and the step carries on with the next slug.
	 *
	 * @return void
	 */
	public function testAFailedRenameIsLoggedNotThrown(): void {
		$rows = [[7, 'document', 'filinq']];
		$db = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturnCallback(
			function (string $sql, array $params): IResult {
				$ids = [];
				if ($params[0] === 'document') {
					$ids = [7];
				}

				$result = $this->createMock(IResult::class);
				$result->method('fetchAll')->willReturn($ids);
				return $result;
			}
		);
		$db->method('executeStatement')->willThrowException(new DbException('locked'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(self::stringContains('rename failed'));

		(new RenameCollidingSchemaSlugs($db, $logger))->run($this->createMock(IOutput::class));

		self::assertSame([[7, 'document', 'filinq']], $rows);

	}//end testAFailedRenameIsLoggedNotThrown()

	/**
	 * The step names itself for the repair output.
	 *
	 * @return void
	 */
	public function testHasAName(): void {
		$step = new RenameCollidingSchemaSlugs($this->createMock(IDBConnection::class), $this->createMock(LoggerInterface::class));

		self::assertStringContainsString('filinq schema slugs', $step->getName());

	}//end testHasAName()

	/**
	 * The migration runs the rename from postSchemaChange().
	 *
	 * @return void
	 */
	public function testTheMigrationRunsTheRename(): void {
		$rows = [[7, 'document', 'filinq']];
		$step = new RenameCollidingSchemaSlugs($this->db($rows), $this->createMock(LoggerInterface::class));

		$migration = new Version3000Date20261218000000($step);
		$migration->postSchemaChange(
			$this->createMock(IOutput::class),
			fn (): ISchemaWrapper => $this->createMock(ISchemaWrapper::class),
			[]
		);

		self::assertSame([[7, 'managedDocument', 'filinq']], $rows);

	}//end testTheMigrationRunsTheRename()
}//end class
