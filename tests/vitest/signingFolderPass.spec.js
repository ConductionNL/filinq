/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Unit tests for src/services/signingFolderPass.js: what one signing pass from
 * the signing folder did, per document.
 *
 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const { folderRow, passOutcome, passOutcomes, splitSelection } = await import('../../src/services/signingFolderPass.js')

describe('passOutcome', () => {
	it('reads a signed document as signed, without a reason or step-up', () => {
		expect(passOutcome({ requestId: 'r1', documentName: 'Lease.pdf', signed: true, reason: 'ignored' })).toEqual({
			requestId: 'r1', signerId: '', kind: 'signed', document: 'Lease.pdf', reason: '', stepUp: null,
		})
	})

	it('reads an accepted document as accepted', () => {
		expect(passOutcome({ requestId: 'r2', accepted: true }).kind).toBe('accepted')
	})

	it('names the request when the document has no name', () => {
		expect(passOutcome({ requestId: 'r3', signed: true }).document).toBe('r3')
	})

	it('keeps the server reason of a document that was not signed', () => {
		const outcome = passOutcome({ requestId: 'r4', signed: false, reason: 'The deadline has passed' })
		expect(outcome.kind).toBe('refused')
		expect(outcome.reason).toBe('The deadline has passed')
		expect(outcome.stepUp).toBeNull()
	})

	it('carries the step-up hint of a document that asks for a stronger identity', () => {
		const hint = { required: true, requiredAssurance: 'high' }
		const outcome = passOutcome({ requestId: 'r5', signerId: 's5', signed: false, reason: 'Stronger identity needed', stepUp: hint })
		expect(outcome.stepUp).toEqual(hint)
		expect(outcome.signerId).toBe('s5')
	})

	it('reads a missing result as a refusal with empty fields', () => {
		expect(passOutcome(null)).toEqual({ requestId: '', signerId: '', kind: 'refused', document: '', reason: '', stepUp: null })
	})
})

describe('passOutcomes', () => {
	it('maps every result in the order the server answered', () => {
		const outcomes = passOutcomes({ results: [{ requestId: 'a', signed: true }, { requestId: 'b', signed: false, reason: 'No' }] })
		expect(outcomes.map((o) => [o.requestId, o.kind])).toEqual([['a', 'signed'], ['b', 'refused']])
	})

	it('answers an empty list for a failed pass', () => {
		expect(passOutcomes(null)).toEqual([])
		expect(passOutcomes({ results: 'broken' })).toEqual([])
	})
})

describe('folderRow', () => {
	it('keeps the fields the row-action dialogs read', () => {
		const fields = [{ placement: 1, label: 'Place' }]
		expect(folderRow({ requestId: 'r1', signerId: 's1', documentName: 'Lease.pdf', documentFileId: 42, caseLabel: 'Zaak 1', fields, role: 'sign' })).toEqual({
			requestId: 'r1', signerId: 's1', documentName: 'Lease.pdf', documentFileId: '42', caseLabel: 'Zaak 1', fields,
		})
	})

	it('fills a missing row with empty values', () => {
		expect(folderRow(null)).toEqual({ requestId: '', signerId: '', documentName: '', documentFileId: '', caseLabel: '', fields: [] })
		expect(folderRow({ fields: 'none' }).fields).toEqual([])
	})
})

describe('splitSelection', () => {
	const entries = [
		{ requestId: 'plain', documentName: 'Plain.pdf', fields: [] },
		{ requestId: 'form', documentName: 'Form.pdf', fields: [{ placement: 1 }] },
		{ requestId: 'accept', documentName: 'Notice.pdf', role: 'accept' },
	]

	it('signs the plain documents and holds back the ones with fields or an accept-only role', () => {
		const { signable, heldBack } = splitSelection(['plain', 'form', 'accept'], entries)
		expect(signable).toEqual(['plain'])
		expect(heldBack.map((o) => [o.requestId, o.kind, o.reason, o.document])).toEqual([
			['form', 'held', 'fields', 'Form.pdf'],
			['accept', 'held', 'accept', 'Notice.pdf'],
		])
	})

	it('leaves a selected id the folder no longer lists to the server', () => {
		expect(splitSelection(['gone'], entries)).toEqual({ signable: ['gone'], heldBack: [] })
	})

	it('answers nothing for an empty or broken selection', () => {
		expect(splitSelection(null, null)).toEqual({ signable: [], heldBack: [] })
	})
})
