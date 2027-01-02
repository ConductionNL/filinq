/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the widgets of the declared New Signing Request form read from the
 * form's live answers.
 */

import { toSigners } from '../signerRows.js'

/**
 * The name each signer row goes by, for the placement editor.
 *
 * @param {Array<object>} rows The signer rows.
 * @return {Array<string>}
 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
 */
export function signerLabels(rows) {
	return (Array.isArray(rows) ? rows : []).map(
		(row) => row?.displayName || row?.email || row?.userId || '',
	)
}

/**
 * Which row was removed between two versions of the signer rows, or -1
 * when none was (the list did not shrink by one).
 *
 * @param {Array<object>} previous The rows before.
 * @param {Array<object>} next The rows after.
 * @return {number} The removed index, or -1.
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
export function removedRowIndex(previous, next) {
	if (!Array.isArray(previous) || !Array.isArray(next)) {
		return -1
	}
	if (next.length !== previous.length - 1) {
		return -1
	}
	const index = next.findIndex(
		(row, i) => JSON.stringify(row) !== JSON.stringify(previous[i]),
	)
	return index === -1 ? next.length : index
}

/**
 * The document settings a bulk send applies to every row.
 *
 * @param {object} answers The form's live answers.
 * @return {object}
 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-bulk-send-validates-first-then-creates-isolated-ordinary-requests-req-ddbsf-002
 */
export function bulkSettings(answers) {
	return {
		documentFileId: answers.documentFileId ?? '',
		documentName: answers.documentName ?? '',
		signatureLevel: answers.signatureLevel ?? 'SES',
		signingMode: answers.signingMode ?? 'sequential',
	}
}

/**
 * What every document of an envelope shares, and the form's document as its first.
 *
 * @param {object} answers The form's live answers.
 * @return {object}
 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-envelopes-group-documents-into-one-ceremony-with-per-document-records-req-ddbsf-004
 */
export function envelopeSettings(answers) {
	return {
		...bulkSettings(answers),
		requiredAssurance: answers.requiredAssurance ?? 'low',
		signers: toSigners(Array.isArray(answers.signers) ? answers.signers : []),
	}
}
