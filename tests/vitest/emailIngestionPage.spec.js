/*!
 * The Email ingestion page is manifest config over the endpoint source: the
 * list, the re-scan and the conversion retry are still reachable from it,
 * through the same admin-only routes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */

import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

function page() {
	return effectiveManifest().pages.find((entry) => entry.id === 'EmailIngestion')
}

describe('EmailIngestion page', () => {
	it('is an index page over the email ingestion endpoint', () => {
		expect(page().type).toBe('index')
		expect(page().component).toBeUndefined()
		expect(page().config.entitySource).toBe('endpoint')
		expect(page().config.sourceConfig).toEqual({
			url: '/apps/filinq/api/email-ingestion',
			rowsPath: 'results',
		})
	})

	it('scans the inboxes from a header action', () => {
		const [scan] = page().config.headerActions
		expect(scan).toMatchObject({
			type: 'api-call',
			method: 'POST',
			url: '/apps/filinq/api/email-ingestion/scan',
		})
	})

	it('offers Convert again only on a filed email without its PDF copy', () => {
		const convert = page().config.actions.find(
			(action) => action.id === 'convert-again',
		)
		expect(convert).toMatchObject({
			type: 'api-call',
			url: '/apps/filinq/api/email-ingestion/{uuid}/convert',
			visibleWhen: { field: 'state', value: 'not-converted' },
		})
	})

	it('filters by the state the endpoint gives every row', () => {
		const [select] = page().config.filterSelects
		expect(select.field).toBe('state')
		expect(select.options.map((option) => option.value)).toEqual([
			'filed',
			'not-converted',
			'failed',
		])
	})
})
