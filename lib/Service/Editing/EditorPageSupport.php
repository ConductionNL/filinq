<?php

/**
 * Editor Page Support
 *
 * The server side of the editor page's relay: which apps' pages host an
 * office editor (from the editor registry), and the stored document read
 * back as the agent reads it, so a delivery the editor cannot count can be
 * confirmed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Editing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use OCA\Filinq\Kernel\Contracts\EditorPageSupportInterface;

/**
 * Answers the editor page's two questions from the editing services.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
class EditorPageSupport implements EditorPageSupportInterface {

	/**
	 * Constructor.
	 *
	 * @param EditorDeliveryRegistry $editors   The declared editors; their lock owners are their app ids.
	 * @param DocumentAgentService   $documents Reads a document as the signed-in user, as the agent does.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly EditorDeliveryRegistry $editors,
		private readonly DocumentAgentService $documents,
	) {
	}//end __construct()

	/**
	 * The app ids whose pages host an office editor that can take an agent edit.
	 *
	 * @return list<string> The lock owners of the declared editors, lowercase.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function hostApps(): array {
		return $this->editors->owners();

	}//end hostApps()

	/**
	 * The anchored text of a Word or OpenDocument text file, as the signed-in user may read it.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<string, mixed> The document's name, format, version and anchored blocks.
	 *
	 * @throws \RuntimeException When the file cannot be read or is not an editable format.
	 *
	 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
	 */
	public function readDocument(int $fileId): array {
		return $this->documents->readDocument(fileId: $fileId);

	}//end readDocument()
}//end class
