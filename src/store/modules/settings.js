/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { loadState } from '@nextcloud/initial-state'
import { defineStore } from 'pinia'

/**
 * The settings, OpenRegister availability and admin status in a settings
 * response; a missing or null flag is false.
 *
 * @param {object} data The parsed response body.
 * @return {{config: object, openRegisters: boolean, isAdmin: boolean}}
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
 */
function settingsFromResponse(data) {
	return {
		config: data.config || data,
		openRegisters: data.openRegisters ?? false,
		isAdmin: data.isAdmin ?? false,
	}
}

/**
 * The settings request in flight, shared by every caller that only needs the
 * settings once (store start-up, the dashboard), so a page load asks once.
 *
 * @type {Promise<object|null>|null}
 */
let pendingFetch = null

export const useSettingsStore = defineStore('settings', {
	state: () => ({
		config: null,
		openRegisters: false,
		isAdmin: false,
		loading: false,
		error: null,
		initialized: false,
	}),
	getters: {
		isLoading: (state) => state.loading,
		getError: (state) => state.error,
		isInitialized: (state) => state.initialized,
		getConfig: (state) => state.config,
		hasOpenRegisters: (state) => state.openRegisters,
		getIsAdmin: (state) => state.isAdmin,
	},
	actions: {
		/**
		 * The settings, fetched once per page load: the loaded ones when
		 * there are, else the request already in flight, else a new one.
		 * The dashboard read the same api/settings a second time on every
		 * load (perf budget, 30 Nov 2026).
		 *
		 * @return {Promise<object|null>} The settings, or null when they could not be read.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		async ensureSettings() {
			if (this.initialized) {
				return this.config
			}
			return this.fetchSettings()
		},

		/**
		 * Fetch Filinq settings, OpenRegister availability and admin status.
		 *
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		async fetchSettings() {
			// A read already in flight answers this caller too (store start-up
			// and the dashboard ask at the same moment).
			if (pendingFetch === null) {
				pendingFetch = this.readSettings().finally(() => {
					pendingFetch = null
				})
			}
			return pendingFetch
		},

		/**
		 * One read of api/settings into the store.
		 *
		 * @return {Promise<object|null>} The settings, or null when they could not be read.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		async readSettings() {
			this.loading = true
			this.error = null

			try {
				const response = await fetch('/index.php/apps/filinq/api/settings', {
					method: 'GET',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: OC.requestToken,
						'OCS-APIREQUEST': 'true',
					},
				})

				if (!response.ok) {
					throw new Error(
						`Failed to fetch settings: ${response.statusText}`,
					)
				}

				const settings = settingsFromResponse(await response.json())
				this.config = settings.config
				this.openRegisters = settings.openRegisters
				this.isAdmin = settings.isAdmin
				this.initialized = true

				return this.config
			} catch (error) {
				this.error = error.message
				console.error('Error fetching Filinq settings:', error)
				return null
			} finally {
				this.loading = false
			}
		},

		/**
		 * Persist Filinq settings via the settings REST API.
		 *
		 * @param settingsData
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		async saveSettings(settingsData) {
			this.loading = true
			this.error = null

			try {
				const response = await fetch('/index.php/apps/filinq/api/settings', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						requesttoken: OC.requestToken,
						'OCS-APIREQUEST': 'true',
					},
					body: JSON.stringify(settingsData),
				})

				if (!response.ok) {
					throw new Error(
						`Failed to save settings: ${response.statusText}`,
					)
				}

				const data = await response.json()
				this.config = data.config || data

				return this.config
			} catch (error) {
				this.error = error.message
				console.error('Error saving Filinq settings:', error)
				return null
			} finally {
				this.loading = false
			}
		},

		/**
		 * Take the settings the page was rendered with (the `settings`
		 * initial state, the same payload as GET api/settings), so the app
		 * starts without that request (ADR-124 speed budget).
		 *
		 * @return {boolean} True when the page carried the settings; false means fetch them.
		 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
		 */
		adoptInitialSettings() {
			let data
			try {
				data = loadState('filinq', 'settings', null)
			} catch {
				data = null
			}
			if (data === null || typeof data !== 'object') {
				return false
			}

			const settings = settingsFromResponse(data)
			this.config = settings.config
			this.openRegisters = settings.openRegisters
			this.isAdmin = settings.isAdmin
			this.error = null
			this.initialized = true

			return true
		},
	},
})
