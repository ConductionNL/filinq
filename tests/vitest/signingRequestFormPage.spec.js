/*!
 * The New Signing Request page is manifest config: a form page whose signer
 * chain is a `lines` field, whose submit handler drafts the request, and
 * whose identity level, field placement and send-to-many controls are
 * registered widget fields that read the live answers (filinq#3508).
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const createRequest = vi.fn()
vi.mock('../../src/store/modules/signing.js', () => ({
	useSigningStore: () => ({ createSigningRequest: createRequest }),
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({ translate: (_app, text) => text }))

const { createSigningRequest, toSigningRequest } = await import(
	'../../src/views/signing/createSigningRequest.js'
)
const { bulkSettings, envelopeSettings, removedRowIndex, signerLabels } =
	await import('../../src/views/signing/widgets/signingAnswers.js')

const page = effectiveManifest().pages.find((p) => p.id === 'SigningRequestForm')
const field = (key) => page.config.fields.find((f) => f.key === key)
const registry = readFileSync('src/registry.js', 'utf8')

const answers = {
	documentFileId: '42',
	documentName: 'Contract',
	signatureLevel: 'AdES',
	signingMode: 'parallel',
	requiredAssurance: 'substantial',
	signers: [
		{ displayName: 'Bea', email: 'bea@example.org', role: 'sign' },
		{ userId: 'carl', role: 'accept' },
	],
}

describe('SigningRequestForm page', () => {
	it('is a form page on /signing/new, not a custom page, and the view is gone', () => {
		expect(page.type).toBe('form')
		expect(page.route).toBe('/signing/new')
		expect(page.component).toBeUndefined()
		expect(page.config.submitHandler).toBe('createSigningRequest')
		expect(existsSync('src/views/signing/SigningRequestForm.vue')).toBe(false)
		expect(registry).not.toMatch(/SigningRequestForm\b/)
	})

	it('keeps every field of the old form', () => {
		expect(field('documentFileId').validation.required).toBe(true)
		expect(field('documentName').validation.required).toBe(true)
		expect(field('signatureLevel').enum.map((o) => o.value)).toEqual(['SES', 'AdES', 'QES'])
		expect(field('signingMode').enum.map((o) => o.value)).toEqual(['sequential', 'parallel'])
		const signers = field('signers')
		expect(signers.type).toBe('lines')
		expect(signers.minItems).toBe(1)
		expect(signers.fields.map((f) => f.key)).toEqual(['displayName', 'email', 'userId', 'role'])
		expect(signers.fields[3].enum.map((o) => o.value)).toEqual(['sign', 'accept'])
	})

	it('keeps the controls that read the answers as registered widget fields', () => {
		expect(field('requiredAssurance')).toMatchObject({ type: 'widget', component: 'SigningAssuranceField' })
		expect(field('fieldPlacements')).toMatchObject({ type: 'widget', component: 'SigningFieldPlacementField' })
		expect(field('fieldPlacements').visibleWhen).toEqual({ field: 'documentFileId', op: 'neq', value: '' })
		expect(field('sendActions')).toMatchObject({ type: 'widget', component: 'SigningSendActions', payload: false })
		for (const name of ['createSigningRequest', 'SigningAssuranceField', 'SigningFieldPlacementField', 'SigningSendActions']) {
			expect(registry).toContain(`${name}:`)
		}
	})

	it('is still reached from the signing requests list', () => {
		const list = readFileSync('src/manifest.d/70-signing.json', 'utf8')
		expect(list.match(/"route": "SigningRequestForm"/g).length).toBeGreaterThanOrEqual(1)
	})
})

describe('createSigningRequest', () => {
	beforeEach(() => createRequest.mockReset())

	it('sends the answers as the request the old form sent', () => {
		expect(toSigningRequest({ ...answers, fieldPlacements: [] })).toEqual({
			documentFileId: '42',
			documentName: 'Contract',
			signatureLevel: 'AdES',
			signingMode: 'parallel',
			requiredAssurance: 'substantial',
			signers: [
				{ order: 0, displayName: 'Bea', email: 'bea@example.org' },
				{ order: 1, userId: 'carl', role: 'accept' },
			],
		})
	})

	it('drafts the request and returns to the list', async () => {
		createRequest.mockResolvedValue({ id: 'r1' })
		const router = { push: vi.fn() }
		await createSigningRequest(answers, {}, router)
		expect(createRequest).toHaveBeenCalledTimes(1)
		expect(createRequest.mock.calls[0][0].signers).toHaveLength(2)
		expect(router.push).toHaveBeenCalledWith({ name: 'SigningRequests' })
	})

	it('refuses a chain that reaches nobody or where nobody signs, without a request', async () => {
		await expect(
			createSigningRequest({ ...answers, signers: [{ displayName: 'Bea', role: 'sign' }] }, {}, null),
		).rejects.toThrow('Every signer needs an e-mail address or a Nextcloud user')
		await expect(
			createSigningRequest({ ...answers, signers: [{ userId: 'carl', role: 'accept' }] }, {}, null),
		).rejects.toThrow('A signing request needs at least one signer')
		expect(createRequest).not.toHaveBeenCalled()
	})

	it('throws when the request fails, so the form keeps the answers', async () => {
		createRequest.mockResolvedValue(null)
		const router = { push: vi.fn() }
		await expect(createSigningRequest(answers, {}, router)).rejects.toThrow('Failed to create signing request')
		expect(router.push).not.toHaveBeenCalled()
	})
})

describe('what the widgets read from the answers', () => {
	it('names each signer row for the placement editor', () => {
		expect(signerLabels(answers.signers)).toEqual(['Bea', 'carl'])
		expect(signerLabels(undefined)).toEqual([])
	})

	it('finds the removed signer row', () => {
		const a = { email: 'a@x' }
		const b = { email: 'b@x' }
		const c = { email: 'c@x' }
		expect(removedRowIndex([a, b, c], [a, c])).toBe(1)
		expect(removedRowIndex([a, b, c], [a, b])).toBe(2)
		expect(removedRowIndex([a, b], [a, b, c])).toBe(-1)
		expect(removedRowIndex(undefined, [a])).toBe(-1)
	})

	it('hands the bulk send and the envelope the form as it stands', () => {
		expect(bulkSettings(answers)).toEqual({ documentFileId: '42', documentName: 'Contract', signatureLevel: 'AdES', signingMode: 'parallel' })
		const envelope = envelopeSettings(answers)
		expect(envelope.requiredAssurance).toBe('substantial')
		expect(envelope.signers[1]).toEqual({ order: 1, userId: 'carl', role: 'accept' })
	})
})
