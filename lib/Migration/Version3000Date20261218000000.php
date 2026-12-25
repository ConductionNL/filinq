<?php

/**
 * Filinq migration that renames the colliding schema slugs before the register import.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Migration
 * @package  OCA\Filinq\Migration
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

namespace OCA\Filinq\Migration;

use Closure;
use OCA\Filinq\Repair\RenameCollidingSchemaSlugs;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Renames filinq's `document` and `documentType` schemas before the register import.
 *
 * A migration, not a repair step: during an upgrade Nextcloud runs the app's
 * migrations, then loads the app (RegistrationBootstrap::boot() imports the
 * register there), and only then runs the app's repair steps, pre-migration
 * included. A repair step would come too late: the import would already have
 * created empty `managedDocument` / `managedDocumentType` schemas next to the
 * old ones, with every object left on the old ones.
 *
 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
 */
class Version3000Date20261218000000 extends SimpleMigrationStep {
	/**
	 * Constructor.
	 *
	 * @param RenameCollidingSchemaSlugs $rename The slug rename.
	 */
	public function __construct(
		private readonly RenameCollidingSchemaSlugs $rename,
	) {
	}//end __construct()

	/**
	 * Rename the slugs once the schema change (none here) is applied.
	 *
	 * @param IOutput                   $output        Migration output.
	 * @param Closure(): ISchemaWrapper $schemaClosure The schema closure.
	 * @param array<string, mixed>      $options       Migration options.
	 *
	 * @spec exclude No canonical spec covers the cross-app slug namespacing pass.
	 *
	 * @return void
	 */
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->rename->run(output: $output);
	}//end postSchemaChange()
}//end class
