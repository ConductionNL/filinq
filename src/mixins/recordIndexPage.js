/*!
 * Helpers shared by the admin index pages and dialogs that edit register
 * records: a row's object id and the message shown when a save fails.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The object id of a register row: its `@self` id, else `id`, else `uuid`.
 *
 * @param {object} row Register row.
 * @return {string|undefined} The id.
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
 */
export function recordId(row) {
	return row['@self']?.id || row.id || row.uuid
}

/**
 * The message shown when a save fails: the server's error, else the
 * exception message, else a generic text.
 *
 * @param {object} err The rejection.
 * @return {string} The message.
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-rbac-must-govern-writes-to-both-policy-surfaces
 */
export function saveErrorMessage(err) {
	return err.response?.data?.error || err.message || t('filinq', 'Save failed')
}
