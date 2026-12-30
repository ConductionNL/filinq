/*!
 * The store barrel with the real legacy stores on the app's Pinia: the lib
 * store takes its own id, the legacy exports are still there, the settings
 * store is the module's own, and no two stores share an id.
 *
 * The lib is replaced by a stand-in that builds a Pinia store under the id it
 * is asked for, because the real lib pulls in .vue components that the node
 * environment cannot parse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/filinq-store-migration/spec.md
 */

import { defineStore } from 'pinia'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() },
}))
vi.mock('@conduction/nextcloud-vue', () => ({
	createObjectStore: (id) =>
		defineStore(id, {
			state: () => ({ objectTypes: [] }),
			actions: {
				configure() {},
				registerObjectType(slug) {
					this.objectTypes.push(slug)
				},
			},
		}),
}))

import pinia from '../../src/pinia.js'
import { useSettingsStore as settingsFromModule } from '../../src/store/modules/settings.js'
import * as barrel from '../../src/store/store.js'

describe('the store barrel with the real legacy stores', () => {
	it('builds the lib store under the filinq-objects id', () => {
		expect(barrel.useObjectStore(pinia).$id).toBe('filinq-objects')
	})

	it('still exports every legacy store, each a store of its own', () => {
		const legacy = [
			'navigationStore',
			'consentStore',
			'anonymizationStore',
			'folderAnonymizationStore',
			'myDocumentsStore',
			'fileViewerStore',
			'prohibitionStore',
			'standingConsentStore',
			'customDictionaryStore',
			'dossierStore',
		]

		for (const name of legacy) {
			expect(barrel[name], name).toBeDefined()
			expect(typeof barrel[name].$id, name).toBe('string')
		}
		expect(new Set(legacy.map((name) => barrel[name])).size).toBe(legacy.length)
	})

	it('exports the settings store the module defines, and it resolves to the same store', () => {
		expect(barrel.useSettingsStore).toBe(settingsFromModule)
		expect(barrel.useSettingsStore(pinia)).toBe(settingsFromModule(pinia))
		expect(barrel.useSettingsStore(pinia).$id).toBe('settings')
	})

	it('gives every store on the Pinia its own id, the lib store among them', () => {
		barrel.useObjectStore(pinia)
		barrel.useSettingsStore(pinia)

		const ids = [...pinia._s.keys()]

		expect(ids).toContain('filinq-objects')
		expect(ids).toContain('settings')
		expect(ids).toContain('ui')
		expect(new Set(ids).size).toBe(ids.length)
		expect(ids.filter((id) => id === 'filinq-objects')).toHaveLength(1)
	})
})
