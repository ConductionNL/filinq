/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What one signing pass from the signing folder did, per document, as the
 * dialog shows it: signed, accepted, or not signed with the server's reason
 * and, when the document asks for a stronger identity, the step-up hint.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */

import { stepUpHint } from './signerStepUp.js'

/**
 * One field of a row or result as text, '' when it is missing.
 *
 * @param {object|null} entry The row or result.
 * @param {string} key The field.
 * @return {string} The text.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
function text(entry, key) {
	return String(entry?.[key] ?? '')
}

/**
 * A value that should be a list, or an empty list.
 *
 * @param {Array|object|null|undefined} value The value.
 * @return {Array} The list.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
function list(value) {
	return Array.isArray(value) ? value : []
}

/**
 * What the pass did with one document: accepted, signed or refused.
 *
 * @param {object} entry One entry of the server's `results`.
 * @return {string} The kind.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */
function kindOf(entry) {
	if (entry.accepted) {
		return 'accepted'
	}
	return entry.signed ? 'signed' : 'refused'
}

/**
 * The outcome of one document in a pass.
 *
 * @param {object} result One entry of the server's `results`.
 * @return {{requestId: string, signerId: string, kind: string, document: string, reason: string, stepUp: object|null}} The outcome.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */
export function passOutcome(result) {
	const entry = result ?? {}
	const kind = kindOf(entry)
	const refused = kind === 'refused'
	return {
		requestId: text(entry, 'requestId'),
		signerId: text(entry, 'signerId'),
		kind,
		document: text(entry, 'documentName') || text(entry, 'requestId'),
		reason: refused ? text(entry, 'reason') : '',
		stepUp: refused ? stepUpHint(entry) : null,
	}
}

/**
 * Every outcome of a pass, in the order the server answered.
 *
 * @param {object|null} response The body of POST api/signing/folder/sign.
 * @return {Array<object>} The outcomes, empty when the pass failed.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */
export function passOutcomes(response) {
	const results = Array.isArray(response?.results) ? response.results : []
	return results.map(passOutcome)
}

/**
 * A folder row as the row-action dialogs read it, every field present.
 *
 * @param {object|null} row The row the action was picked on.
 * @return {{requestId: string, signerId: string, documentName: string, documentFileId: string, caseLabel: string, fields: Array}} The row.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
export function folderRow(row) {
	const keys = ['requestId', 'signerId', 'documentName', 'documentFileId', 'caseLabel']
	const entry = Object.fromEntries(keys.map((key) => [key, text(row, key)]))
	entry.fields = Array.isArray(row?.fields) ? row.fields : []
	return entry
}

/**
 * Why a pass holds a document back, or '' when it may sign it: a document
 * with fields is signed on its own through "Fill in and sign", and an
 * accept-only recipient accepts instead of signing (REQ-SAO-002).
 *
 * @param {object|undefined} entry The folder entry.
 * @return {string} `accept`, `fields` or ''.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
function holdBackReason(entry) {
	if (entry?.role === 'accept') {
		return 'accept'
	}
	return Array.isArray(entry?.fields) && entry.fields.length > 0 ? 'fields' : ''
}

/**
 * Split a selection into the documents a pass may sign and the ones it holds
 * back. The old folder page kept both kinds out of the selection; the pass
 * keeps them out of the signing call and says why.
 *
 * @param {Array<string>} selectedIds The selected signing requests.
 * @param {Array<object>} entries The folder entries as the server lists them now.
 * @return {{signable: Array<string>, heldBack: Array<object>}} The ids to sign and the outcomes of the rest.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
export function splitSelection(selectedIds, entries) {
	const byId = new Map(list(entries).map((entry) => [entry?.requestId, entry]))
	const result = { signable: [], heldBack: [] }
	for (const requestId of list(selectedIds)) {
		const entry = byId.get(requestId)
		const reason = holdBackReason(entry)
		if (reason === '') {
			result.signable.push(requestId)
			continue
		}
		result.heldBack.push({ requestId, signerId: '', kind: 'held', document: entry.documentName || requestId, reason, stepUp: null })
	}
	return result
}
