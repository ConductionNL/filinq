/**
 * The editor relay, on the pages that host an office editor
 * (edit-through-the-open-editor). Loaded by EditorRelayScriptListener.
 *
 * No Vue and no shared chunks: this script lands on pages Filinq does not own.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
import { installEditorRelay } from './services/editorRelay.js'

installEditorRelay(window)
