<?php

/**
 * A file node that answers getMountPoint().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Support;

use OCP\Files\Node;

interface NodeWithMountPoint extends Node {
	/**
	 * The mount the node lives on.
	 *
	 * @return mixed
	 */
	public function getMountPoint();

}//end interface
