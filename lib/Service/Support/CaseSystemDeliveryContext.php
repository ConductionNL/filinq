<?php

/**
 * Case system delivery context
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCP\IUserManager;

/**
 * Who generated a document, when, and in which mime type: the metadata a delivery sends.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 */
final class CaseSystemDeliveryContext {

	/**
	 * The mime type of each output format.
	 */
	private const MIME_TYPES = [
		'pdf' => 'application/pdf',
		'odf' => 'application/vnd.oasis.opendocument.text',
		'html' => 'text/html',
		'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
	];

	/**
	 * Constructor.
	 *
	 * @param IUserManager|null $users Names the generating user as the delivery's author.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?IUserManager $users=null,
	) {

	}//end __construct()

	/**
	 * Who generated the document, when, and in which mime type (design D6).
	 *
	 * @param array<string, mixed> $options The generation options (`userId`).
	 * @param string               $format  The output format.
	 *
	 * @return array<string, mixed> The context a delivery takes.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	public function forDelivery(array $options, string $format): array {
		$userId = (string) ($options['userId'] ?? '');

		return [
			'author' => $this->authorName(userId: $userId),
			'generatedBy' => $userId,
			'createdAt' => date('Y-m-d'),
			'mimeType' => (self::MIME_TYPES[$format] ?? 'application/octet-stream'),
		];

	}//end forDelivery()

	/**
	 * The display name of the generating user, or the user id when no user resolves.
	 *
	 * @param string $userId The generating user's id, empty when unknown.
	 *
	 * @return string The author a delivery names.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md
	 */
	private function authorName(string $userId): string {
		if ($userId === '' || $this->users === null) {
			return $userId;
		}

		$user = $this->users->get($userId);
		if ($user === null) {
			return $userId;
		}

		return $user->getDisplayName();

	}//end authorName()
}//end class
