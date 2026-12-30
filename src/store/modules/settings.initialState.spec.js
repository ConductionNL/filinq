/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The page carries the api/settings payload as initial state, so the store
 * starts without that request (ADR-124 speed budget).
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
 */

import { loadState } from '@nextcloud/initial-state'
import { createPinia, setActivePinia } from 'pinia'
import { useSettingsStore } from './settings.js'

jest.mock('@nextcloud/initial-state', () => ({ loadState: jest.fn() }))

describe('settings store: initial state', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		loadState.mockReset()
		global.fetch = jest.fn()
	})

	it('adopts the settings the page was rendered with, without a request', () => {
		loadState.mockReturnValue({
			enable_contract_term_extraction: false,
			openRegisters: true,
			isAdmin: true,
		})
		const store = useSettingsStore()

		expect(store.adoptInitialSettings()).toBe(true)

		expect(loadState).toHaveBeenCalledWith('filinq', 'settings', null)
		expect(store.isInitialized).toBe(true)
		expect(store.hasOpenRegisters).toBe(true)
		expect(store.getIsAdmin).toBe(true)
		expect(store.getConfig.enable_contract_term_extraction).toBe(false)
		expect(global.fetch).not.toHaveBeenCalled()
	})

	it('answers false when the page carried no settings, so the caller fetches', () => {
		loadState.mockReturnValue(null)
		const store = useSettingsStore()

		expect(store.adoptInitialSettings()).toBe(false)
		expect(store.isInitialized).toBe(false)
	})

	it('answers false when the initial state cannot be read', () => {
		loadState.mockImplementation(() => {
			throw new Error('Could not find initial state settings of filinq')
		})
		const store = useSettingsStore()

		expect(store.adoptInitialSettings()).toBe(false)
		expect(store.isInitialized).toBe(false)
	})
})
