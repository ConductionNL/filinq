/*!
 * The Dashboard is a manifest `type: "dashboard"` page: the consent KPIs are
 * shared stat widgets, the pending list a shared object-table widget, and the
 * one custom cell is DashboardAnonymizationWidget, which keeps the admin-only
 * anonymiser backend warning above the quick upload.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages/specs/declarative-pages/spec.md#requirement-the-dashboard-is-a-manifest-dashboard-page
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcOptions } from './sfc/sfcOptions.js'
import { effectiveManifest } from './support/effectiveManifest.js'

const ensureSettings = vi.fn()
vi.mock('../../src/pinia.js', () => ({ default: {} }))
vi.mock('../../src/store/modules/settings.js', () => ({
	useSettingsStore: () => ({ ensureSettings }),
}))

const ROOT = join(import.meta.dirname, '../..')
const registrySource = readFileSync(join(ROOT, 'src/registry.js'), 'utf8')
const page = effectiveManifest().pages.find((entry) => entry.id === 'Dashboard')
const widget = (id) => page.config.widgets.find((entry) => entry.id === id)

describe('the Dashboard page', () => {
	it('is a dashboard page on /, not a custom page', () => {
		expect(page.route).toBe('/')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
		expect(registrySource).not.toMatch(/DashboardIndex/)
	})

	it.each([
		['total-consents', undefined],
		['pending', 'pending'],
		['approved', 'consent_given'],
		['objected', 'objection_received'],
	])(
		'the %s tile counts consents with status %s and opens the consent overview',
		(id, status) => {
			const tile = widget(id)
			expect(tile.type).toBe('stat')
			expect(tile.content.route).toEqual({ name: 'Consent' })
			expect(tile.content.source).toMatchObject({
				register: 'filinq',
				schema: 'publicationConsent',
				metric: 'count',
			})
			expect(tile.content.source.filter?.consentStatus).toBe(status)
		},
	)

	it('lists at most ten pending consents, each opening its detail page', () => {
		const table = widget('pending-consents')
		expect(table.type).toBe('object-table')
		expect(table.content).toMatchObject({
			schema: 'publicationConsent',
			filter: { consentStatus: 'pending' },
			limit: 10,
			rowRoute: 'ConsentDetail',
			emptyText: 'No pending consents',
		})
	})

	it('mounts the quick anonymisation cell from the registry', () => {
		expect(widget('anonymization').type).toBe('custom')
		expect(page.slots).toEqual({
			'widget-anonymization': 'DashboardAnonymizationWidget',
		})
		expect(registrySource).toMatch(
			/DashboardAnonymizationWidget:\s*\{\s*kind:\s*'page',\s*component:\s*DashboardAnonymizationWidget,?\s*\}/,
		)
		const ids = page.config.layout.map((item) => item.widgetId).sort()
		expect(ids).toEqual(page.config.widgets.map((entry) => entry.id).sort())
	})
})

describe('DashboardAnonymizationWidget', () => {
	let options

	beforeEach(async () => {
		ensureSettings.mockReset()
		options = await loadSfcOptions(
			join(ROOT, 'src/views/dashboard/DashboardAnonymizationWidget.vue'),
		)
	})

	/**
	 * A component instance stand-in after its settings read.
	 *
	 * @param {object|null} settings What the settings store answers.
	 * @return {Promise<object>} The instance.
	 */
	async function loaded(settings) {
		ensureSettings.mockResolvedValue(settings)
		const vm = { ...options.data.call({}), ...options.methods }
		await options.methods.fetchAnonymiserBackendState.call(vm)
		return vm
	}

	it('shows the warning only to an admin', async () => {
		const admin = await loaded({
			isAdmin: true,
			anonymiserBackend: { showWarning: true, warning: 'No backend' },
		})
		expect(admin.isAdmin).toBe(true)
		expect(admin.anonymiserBackend.showWarning).toBe(true)

		const member = await loaded({ isAdmin: false })
		expect(member.isAdmin).toBe(false)
	})

	it('keeps working when the settings cannot be read', async () => {
		ensureSettings.mockRejectedValue(new Error('offline'))
		const vm = { ...options.data.call({}) }
		await options.methods.fetchAnonymiserBackendState.call(vm)
		expect(vm.isAdmin).toBe(false)
	})

	it('hides the warning once it is dismissed', async () => {
		const vm = await loaded({
			isAdmin: true,
			anonymiserBackend: { showWarning: true },
		})
		options.methods.onAnonymiserWarningDismissed.call(vm)
		expect(vm.anonymiserBackend.showWarning).toBe(false)
		expect(vm.anonymiserBackend.warningDismissed).toBe(true)
	})

	it('renders the warning above the upload widget, gated on isAdmin', () => {
		const source = readFileSync(
			join(ROOT, 'src/views/dashboard/DashboardAnonymizationWidget.vue'),
			'utf8',
		)
		expect(source.indexOf('<AnonymiserBackendWarning')).toBeLessThan(
			source.indexOf('<AnonymizationWidget'),
		)
		expect(source).toMatch(/<AnonymiserBackendWarning\s+v-if="isAdmin"/)
	})
})
