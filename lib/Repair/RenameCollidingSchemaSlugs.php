<?php

/**
 * Filinq RenameCollidingSchemaSlugs repair step.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Moves filinq's `document` and `documentType` schemas onto `managedDocument` and
 * `managedDocumentType` IN PLACE, before the register import.
 *
 * OpenRegister's ImportHandler matches an existing schema by (application, slug). A slug
 * rename in the shipped register therefore creates a second schema and leaves every
 * object on the old one. The shard table is keyed on register and schema id, not on the
 * slug, so renaming the schema row keeps the objects attached.
 *
 * The run that matters is the migration Version3000Date20261218000000: on an
 * upgrade Nextcloud loads the app (and so imports the register) before it runs
 * any repair step. Registered as a post-migration repair step as well, where it
 * is a no-op once the migration has run and warns when both slugs exist.
 *
 * @category Repair
 * @package  OCA\Filinq\Repair
 *
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://filinq.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Repair;

use OCP\DB\Exception as DbException;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Renames filinq's colliding schema slugs in place, ahead of the register import.
 *
 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
 */
class RenameCollidingSchemaSlugs implements IRepairStep {
	/**
	 * Old slug => new slug.
	 *
	 * @var array<string, string>
	 */
	private const RENAMES = [
		'document'     => 'managedDocument',
		'documentType' => 'managedDocumentType',
	];

	/**
	 * The owning application, as stored on the schema row.
	 *
	 * @var string
	 */
	private const APPLICATION = 'filinq';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
	 *
	 * @return string
	 */
	public function getName(): string {
		return 'Namespace the filinq schema slugs that collided with dossiq and opencatalogi';
	}//end getName()

	/**
	 * Rename each slug, unless that would be ambiguous.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
	 *
	 * @return void
	 */
	public function run(IOutput $output): void {
		foreach (array_keys(self::RENAMES) as $from) {
			$this->renameOne(output: $output, from: $from);
		}
	}//end run()

	/**
	 * Rename one colliding slug, or say why it was left alone.
	 *
	 * @param IOutput $output The repair-step output
	 * @param string  $from   The old slug, a key of RENAMES
	 *
	 * @return void
	 */
	private function renameOne(IOutput $output, string $from): void {
		$to  = self::RENAMES[$from];
		$old = $this->schemaIds(slug: $from);
		$new = $this->schemaIds(slug: $to);
		if ($this->nothingToRename(old: $old, new: $new) === true) {
			$output->info('RenameCollidingSchemaSlugs: no filinq `' . $from . '` schema to rename.');
			return;
		}

		if ($new !== [] || count($old) > 1) {
			$this->refuse(output: $output, slugs: ['from' => $from, 'to' => $to, 'old' => $old, 'new' => $new]);
			return;
		}

		$this->renameAndReport(output: $output, slugs: ['from' => $from, 'to' => $to, 'id' => $old[0]]);

	}//end renameOne()

	/**
	 * Whether there is no old schema to rename, or a lookup failed.
	 *
	 * @param array<int, mixed>|null $old The ids of the old slug, null when the lookup failed
	 * @param array<int, mixed>|null $new The ids of the new slug, null when the lookup failed
	 *
	 * @return bool True when nothing is to be renamed.
	 */
	private function nothingToRename(?array $old, ?array $new): bool {
		return $old === null || $new === null || $old === [];

	}//end nothingToRename()

	/**
	 * Log and report that a rename is left to a person.
	 *
	 * Both slugs present (an install that already ran the import) or a
	 * duplicated old slug: each side may hold objects, so merging them is not
	 * a call this step makes on its own.
	 *
	 * @param IOutput              $output The repair-step output
	 * @param array<string, mixed> $slugs  from, to, old ids and new ids
	 *
	 * @return void
	 */
	private function refuse(IOutput $output, array $slugs): void {
		$this->logger->warning('RenameCollidingSchemaSlugs: refusing to rename.', $slugs);
		$output->warning('RenameCollidingSchemaSlugs: `' . $slugs['from'] . '` and `' . $slugs['to'] . '` both exist; resolve by hand.');

	}//end refuse()

	/**
	 * Rename the schema row and report the outcome.
	 *
	 * @param IOutput              $output The repair-step output
	 * @param array<string, mixed> $slugs  from, to and the schema row id
	 *
	 * @return void
	 */
	private function renameAndReport(IOutput $output, array $slugs): void {
		$error = $this->renameSchema(id: $slugs['id'], slug: $slugs['to']);
		if ($error !== null) {
			$this->logger->error(
				'RenameCollidingSchemaSlugs: rename failed; the import will create a second schema.',
				['from' => $slugs['from'], 'id' => $slugs['id'], 'exception' => $error]
			);
			$output->warning('RenameCollidingSchemaSlugs: renaming `' . $slugs['from'] . '` failed; see the log.');
			return;
		}

		$output->info('RenameCollidingSchemaSlugs: schema ' . $slugs['id'] . ' renamed `' . $slugs['from'] . '` -> `' . $slugs['to'] . '`; its objects stay attached.');

	}//end renameAndReport()

	/**
	 * Give one schema row a new slug; its objects stay attached by id.
	 *
	 * @param mixed  $id   The schema id.
	 * @param string $slug The new slug.
	 *
	 * @return string|null The database error, or null when the rename went through.
	 */
	private function renameSchema(mixed $id, string $slug): ?string {
		try {
			$this->db->executeStatement(
				'UPDATE `*PREFIX*openregister_schemas` SET slug = ? WHERE id = ?',
				[$slug, $id]
			);
		} catch (DbException $e) {
			return $e->getMessage();
		}

		return null;

	}//end renameSchema()

	/**
	 * Ids of filinq's schemas carrying the given slug.
	 *
	 * Scoped to filinq's rows, so dossiq's and opencatalogi's `document` are never touched.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, mixed>|null The ids, or null when the table cannot be read.
	 */
	private function schemaIds(string $slug): ?array {
		try {
			$rows = $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*openregister_schemas` WHERE slug = ? AND application = ?',
				[$slug, self::APPLICATION]
			)->fetchAll(\PDO::FETCH_COLUMN);

			return array_values((array) $rows);
		} catch (DbException $e) {
			$this->logger->warning(
				'RenameCollidingSchemaSlugs: could not read the schema table; skipping.',
				['slug' => $slug, 'exception' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaIds()
}//end class
