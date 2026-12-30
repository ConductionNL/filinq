/*!
 * The editor relay, on the pages that host an office editor
 * (edit-through-the-open-editor). Loaded by EditorRelayScriptListener.
 *
 * No Vue and no shared chunks: this script lands on pages Filinq does not own.
 * Its file name holds "l10n" so Nextcloud adds no filinq catalogue with it;
 * the relay loads the catalogue only when it has an outcome to report.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */

import { onDemandCatalogue } from './l10nOnDemand.js'
import { installEditorRelay } from './services/editorRelay.js'

installEditorRelay(window, {
	translations: onDemandCatalogue('filinq', document.currentScript),
})
