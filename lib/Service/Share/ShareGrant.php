<?php

/**
 * Share grant
 *
 * The terms one link share is made under: who shares, until when, with
 * which password and for whom. DocumentShareService and the link gateway
 * pass it instead of four loose values.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Share
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Share;

use DateTimeImmutable;

/**
 * The terms a link share is made under.
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 */
final class ShareGrant {

	/**
	 * @param string            $uid      The sharer.
	 * @param DateTimeImmutable $expires  The link's last day.
	 * @param string|null       $password The link password, or null for none.
	 * @param string            $note     Who the link is for.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly DateTimeImmutable $expires,
		public readonly ?string $password,
		public readonly string $note,
	) {

	}//end __construct()

}//end class
