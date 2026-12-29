<?php

/**
 * Whether a stored rendition can be used again.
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
 * @spec openspec/specs/anonymization-review-workbench/spec.md#requirement-review-runs-on-one-pdf-rendition-with-a-text-layer-and-the-link-records-it-req-ddarw-012
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCP\Files\File;

/**
 * Decides whether a stored rendition is still current for its source.
 */
final class StoredRenditionCheck {

	/**
	 * The stored rendition's file when it is not older than its source and still has the stored hash.
	 *
	 * @param mixed                $file   What the stored file id resolves to.
	 * @param array<string, mixed> $stored The source (source) and the stored rendition (previous).
	 *
	 * @return File|null The file, or null when the rendition has to be made again.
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
}//end class
