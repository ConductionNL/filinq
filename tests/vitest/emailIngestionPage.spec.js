/*!
 * The Email ingestion page is manifest config over the endpoint source:
 * every function the hand-written page offered is still reachable from it,
 * through the same routes that check the admin setting.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-email-ingestion-page-is-manifest-config
 */

import { isRowActionVisible } from '@conduction/nextcloud-vue/src/utils/rowActionItem.js'
import { describe, expect, it } from 'vitest'
import registry from '../../src/registry.js'
import { effectiveManifest } from './support/effectiveManifest.js'

function page () {
	return effectiveManifest().pages.find((entry) => entry.id === 'EmailIngestion')
}

function action (id) {
	return page().config.actions.find((entry) => entry.id === id)
}

describe('EmailIngestion page', () => {
	it('is an index page, no longer a routed custom page', () => {
		expect(page().type).toBe('index')
		expect(page().component).toBeUndefined()
		expect(registry.EmailIngestion).toBeUndefined()
	})

	it('lists the emails from filinq\'s own endpoint and offers no create', () => {
		expect(page().config.entitySource).toBe('endpoint')
		expect(page().config.sourceConfig).toMatchObject({
			url: '/apps/filinq/api/email-ingestion',
			rowsPath: 'results',
		})
		expect(page().config.actionToggles).toEqual({ showAdd: false })
	})

	it('shows filed, not filed and received emails as tabs, each asking for its status', () => {
		expect(page().config.quickFilterStyle).toBe('tabs')
		expect(page().config.quickFilters.map((tab) => [tab.label, tab.filter])).toEqual([
			['Filed', { status: 'filed' }],
			['Not filed', { status: 'failed' }],
			['Received', { status: 'received' }],
		])
		expect(page().config.quickFilters[0].default).toBe(true)
	})

	it('says why a file could not be filed, in words', () => {
		const reason = page().config.columns.find((column) => column.key === 'failureReason')
		expect(reason.formatter).toBe('valueMap')
		expect(Object.keys(reason.formatterOptions.map)).toEqual([
			'unsupported-format',
			'unparseable',
			'dossier-folder-unavailable',
			'filing-failed',
		])
	})

	it('converts a filed email again through the convert route', () => {
		expect(action('convert-again')).toMatchObject({
			type: 'api-call',
			url: '/apps/filinq/api/email-ingestion/{uuid}/convert',
		})
	})

	it('offers Convert again only on a filed email without its PDF copy', () => {
		const convert = action('convert-again')
		expect(isRowActionVisible(convert, { status: 'filed', conversion: 'not-converted' })).toBe(true)
		expect(isRowActionVisible(convert, { status: 'filed', conversion: 'converted' })).toBe(false)
		expect(isRowActionVisible(convert, { status: 'failed', conversion: '' })).toBe(false)
	})

	it('names the conversion state from a field the list always fills for a filed email', () => {
		const pdf = page().config.columns.find((column) => column.label === 'PDF copy')
		expect(pdf.key).toBe('conversion')
		expect(pdf.formatterOptions.map).toEqual({ 'not-converted': 'Not converted', converted: 'Converted' })
	})

	it('scans the inboxes through the scan route', () => {
		expect(page().config.headerActions).toEqual([
			expect.objectContaining({
				id: 'scan-now',
				type: 'api-call',
				url: '/apps/filinq/api/email-ingestion/scan',
			}),
		])
	})
})
