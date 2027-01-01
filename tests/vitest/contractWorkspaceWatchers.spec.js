/*!
 * The contract workspace reloads when its id changes and hands each read
 * contract to the detail page.
 *
 * Both watchers live in one `watch` block: a second `watch` key in the
 * component options would silently replace the first, so the workspace
 * would keep showing the old contract after a renewal moves the route on.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @vitest-environment jsdom
 */

import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { loadSfcOptions } from './sfc/sfcOptions.js'

vi.mock('@nextcloud/dialogs', () => ({
	getFilePickerBuilder: () => ({}),
	showError: () => {},
	showSuccess: () => {},
}))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (a, one) => one,
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/axios', () => ({
	default: { get: async () => ({ data: {} }), post: async () => ({ data: {} }) },
}))
vi.mock('@nextcloud/vue', () => ({}))

const file = join(__dirname, '../..', 'src/views/contracts/ContractWorkspace.vue')

describe('ContractWorkspace watchers', () => {
	it('reloads the contract when the id moves to another contract', async () => {
		const options = await loadSfcOptions(file)
		const load = vi.fn()

		options.watch.id.call({ load })

		expect(load).toHaveBeenCalledTimes(1)
	})

	it('hands a read contract to the page, and nothing when there is none', async () => {
		const options = await loadSfcOptions(file)
		const setObject = vi.fn()
		const vm = { cnSectionContext: { setObject } }

		options.watch.contract.call(vm, { id: 'c1', title: 'Lease' })
		options.watch.contract.call(vm, null)

		expect(setObject).toHaveBeenCalledTimes(1)
		expect(setObject).toHaveBeenCalledWith({ id: 'c1', title: 'Lease' })
	})

	it('does not fail outside a detail page', async () => {
		const options = await loadSfcOptions(file)

		expect(() => options.watch.contract.call({ cnSectionContext: null }, { id: 'c1' })).not.toThrow()
	})
})
