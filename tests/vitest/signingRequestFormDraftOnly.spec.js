/*!
 * The restored signing request form composes a draft and nothing more: its
 * submit creates one ordinary signing request through the store, with the
 * form and its signers, and calls no action that sends for signature, binds a
 * provider or asserts a signer's identity. The form says so to the user.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/orphaned-surface-restoration/spec.md#trust-actions-defer-to-the-security-wave
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcOptions } from './sfc/sfcOptions.js'

const store = {
	createSigningRequest: vi.fn(async () => ({ id: 'req-1' })),
}
const trustActions = []
const storeProxy = new Proxy(store, {
	get(target, key) {
		if (key in target) {
			return target[key]
		}
		if (typeof key === 'string') {
			trustActions.push(key)
		}
		return vi.fn()
	},
})

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many) => one + '|' + many,
}))
vi.mock('@nextcloud/axios', () => ({
	default: { get: async () => ({ data: {} }), post: async () => ({ data: {} }) },
}))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (url) => url,
	generateOcsUrl: (url) => url,
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('../../src/store/modules/signing.js', () => ({
	useSigningStore: () => storeProxy,
}))

const FORM = join(import.meta.dirname, '../../src/views/signing/SigningRequestForm.vue')

describe('SigningRequestForm composes a draft only', () => {
	beforeEach(() => {
		store.createSigningRequest.mockClear()
		trustActions.length = 0
	})

	it('submits one ordinary signing request and calls no trust action', async () => {
		const options = await loadSfcOptions(FORM)
		const push = vi.fn()
		const vm = {
			...options.data.call({}),
			$router: { push },
		}
		vm.form.documentFileId = '42'
		vm.form.documentName = 'contract.pdf'
		vm.signerRows = [{ ...vm.signerRows[0], email: 'a@example.org', displayName: 'A' }]

		await options.methods.submit.call(vm)

		expect(store.createSigningRequest).toHaveBeenCalledTimes(1)
		const [payload] = store.createSigningRequest.mock.calls[0]
		expect(payload.documentFileId).toBe('42')
		expect(payload.documentName).toBe('contract.pdf')
		expect(Array.isArray(payload.signers)).toBe(true)
		expect(payload).not.toHaveProperty('provider')
		expect(trustActions).toEqual([])
		expect(push).toHaveBeenCalledWith({ name: 'SigningRequests' })
	})

	it('tells the user that sending, provider binding and identity assertion are not available', () => {
		const source = readFileSync(FORM, 'utf8')

		expect(source).toContain(
			'Sending for signature, provider binding and signer-identity assertion are not available yet.',
		)
	})
})
