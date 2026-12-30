<?php

/**
 * Checks on a review rendition's file: is the stored one still usable, would converting overwrite a file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCP\Files\File;

/**
 * Decides whether a stored rendition can be reused and whether a conversion would replace another file.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */
class RenditionFileChecks {
	/**
	 * The stored rendition's file when it is not older than its source and still has the stored hash.
	 *
	 * @param mixed                $file   What the stored file id resolves to.
	 * @param array<string, mixed> $stored The source (source) and the stored rendition (previous).
	 *
	 * @return File|null The file, or null when the rendition has to be made again.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
	 */
	public function reusable(mixed $file, array $stored): File|null {
		if (($file instanceof File) === false
			|| $file->getMTime() < $stored['source']->getMTime()
			|| hash_equals((string) ($stored['previous']['sha256'] ?? ''), hash('sha256', (string) $file->getContent())) === false
		) {
			return null;
		}

		return $file;

	}//end reusable()

	/**
	 * Whether converting would replace a PDF next to the source that is not the stored rendition.
	 *
	 * @param File                      $source   The source.
	 * @param array<string, mixed>|null $previous The stored rendition.
	 *
	 * @return bool True when the conversion must not run.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
	 */
	public function wouldOverwrite(File $source, ?array $previous): bool {
		$mime = (string) $source->getMimeType();
		if ($mime === 'application/pdf' || str_starts_with($mime, 'image/') === true) {
			return false;
		}

		$name = pathinfo($source->getName(), PATHINFO_FILENAME) . '.pdf';
		$parent = $source->getParent();
		if ($parent->nodeExists($name) === false) {
			return false;
		}

		return (int) $parent->get($name)->getId() !== (int) ($previous['fileId'] ?? 0);

	}//end wouldOverwrite()
}//end class
