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
 * The outcome of one document in a pass.
 *
 * @param {object} result One entry of the server's `results`.
 * @return {{requestId: string, signerId: string, kind: string, document: string, reason: string, stepUp: object|null}} The outcome.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */
export function passOutcome(result) {
	const entry = result ?? {}
	const document = entry.documentName || entry.requestId || ''
	let kind = 'refused'
	if (entry.accepted) {
		kind = 'accepted'
	} else if (entry.signed) {
		kind = 'signed'
	}
	return {
		requestId: entry.requestId ?? '',
		signerId: entry.signerId ?? '',
		kind,
		document,
		reason: kind === 'refused' ? (entry.reason ?? '') : '',
		stepUp: kind === 'refused' ? stepUpHint(entry) : null,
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
	const entry = row ?? {}
	return {
		requestId: String(entry.requestId ?? ''),
		signerId: String(entry.signerId ?? ''),
		documentName: String(entry.documentName ?? ''),
		documentFileId: String(entry.documentFileId ?? ''),
		caseLabel: String(entry.caseLabel ?? ''),
		fields: Array.isArray(entry.fields) ? entry.fields : [],
	}
}

/**
 * Split a selection into the documents a pass may sign and the ones it holds
 * back: a document with fields for this signer is signed on its own through
 * "Fill in and sign", and an accept-only recipient accepts instead of signing
 * (REQ-SAO-002). The old folder page kept both out of the selection; the pass
 * keeps them out of the signing call and says why.
 *
 * @param {Array<string>} selectedIds The selected signing requests.
 * @param {Array<object>} entries The folder entries as the server lists them now.
 * @return {{signable: Array<string>, heldBack: Array<object>}} The ids to sign and the outcomes of the rest.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
export function splitSelection(selectedIds, entries) {
	const byId = new Map((Array.isArray(entries) ? entries : []).map((entry) => [entry?.requestId, entry]))
	const signable = []
	const heldBack = []
	for (const requestId of Array.isArray(selectedIds) ? selectedIds : []) {
		const entry = byId.get(requestId)
		const document = entry?.documentName || requestId
		if (entry?.role === 'accept') {
			heldBack.push({ requestId, signerId: '', kind: 'held', document, reason: 'accept', stepUp: null })
		} else if (Array.isArray(entry?.fields) && entry.fields.length > 0) {
			heldBack.push({ requestId, signerId: '', kind: 'held', document, reason: 'fields', stepUp: null })
		} else {
			signable.push(requestId)
		}
	}
	return { signable, heldBack }
}
