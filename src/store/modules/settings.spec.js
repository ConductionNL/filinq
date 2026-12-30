/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
 */

import { createPinia, setActivePinia } from 'pinia'
import { useSettingsStore } from './settings.js'

/**
 * A fetch answering the settings payload once the test releases it.
 *
 * @return {{fetch: Function, release: Function}} The mock and its release.
 */
function deferredSettingsFetch() {
	let release
	const answered = new Promise((resolve) => {
		release = () =>
			resolve({
				ok: true,
				json: async () => ({
					isAdmin: true,
					openRegisters: true,
					anonymiserBackend: { activeMethod: 'regex' },
				}),
			})
	})
	return { fetch: jest.fn(() => answered), release }
}

beforeEach(() => {
	setActivePinia(createPinia())
	global.OC = { requestToken: 'test-token' }
})

test('callers that need the settings once share one request', async () => {
	const { fetch, release } = deferredSettingsFetch()
	global.fetch = fetch
	const store = useSettingsStore()

	const first = store.ensureSettings()
	const second = store.ensureSettings()
	release()

	expect(await first).toEqual(await second)
	expect(fetch).toHaveBeenCalledTimes(1)
	expect((await second).anonymiserBackend.activeMethod).toBe('regex')
})

test('once loaded, the settings are answered without a request', async () => {
	const { fetch, release } = deferredSettingsFetch()
	global.fetch = fetch
	release()
	const store = useSettingsStore()

	await store.ensureSettings()
	const again = await store.ensureSettings()

	expect(fetch).toHaveBeenCalledTimes(1)
	expect(again.isAdmin).toBe(true)
})

test('a failed read is tried again by the next caller', async () => {
	global.fetch = jest
		.fn()
		.mockResolvedValueOnce({ ok: false, statusText: 'Bad Gateway' })
		.mockResolvedValueOnce({ ok: true, json: async () => ({ isAdmin: false }) })
	jest.spyOn(console, 'error').mockImplementation(() => {})
	const store = useSettingsStore()

	expect(await store.ensureSettings()).toBeNull()
	expect((await store.ensureSettings()).isAdmin).toBe(false)
	expect(global.fetch).toHaveBeenCalledTimes(2)
})
