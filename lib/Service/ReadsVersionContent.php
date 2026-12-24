<?php

/**
 * ReadsVersionContent — the bytes of one stored file version.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

/**
 * Reads one stored version through the files_versions version manager,
 * whether the manager hands back a string or a stream.
 *
 * A trait rather than a collaborator class: both users sit on the phpmd
 * coupling ceiling, and a trait adds no dependency to either.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude version-read helper — carries no product behaviour of its own
 */
trait ReadsVersionContent {
	/**
	 * The bytes of one stored version.
	 *
	 * @param mixed $versionManager The files_versions IVersionManager.
	 * @param mixed $version        The stored version.
	 *
	 * @return string The content.
	 */
	private function contentOf(mixed $versionManager, mixed $version): string {
		$content = $versionManager->read($version);
		if (is_resource($content) === true) {
			$content = (string)stream_get_contents($content);
		}

		return (string)$content;
	}//end contentOf()
}//end trait
