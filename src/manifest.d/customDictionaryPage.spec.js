/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The custom dictionaries list is manifest config over the endpoint source,
 * not a routed custom page.
 */

const fragment = require('./30-anonymization.json')

const page = fragment.pages.find((entry) => entry.id === 'CustomDictionary')

describe('CustomDictionary page', () => {
	it('is an index page over the endpoint source, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/filinq/api/custom-dictionaries',
		)
	})

	it('deletes, creates and edits through the organisation-gated controller', () => {
		expect(page.config.sourceConfig.deleteEndpoint).toBe(
			'/apps/filinq/api/custom-dictionaries/{id}',
		)
		expect(page.config.saveEndpoint.create).toBe(
			'/apps/filinq/api/custom-dictionaries',
		)
		expect(page.config.saveEndpoint.update).toBe(
			'/apps/filinq/api/custom-dictionaries/{id}',
		)
	})

	it('opens the detail page on a row click', () => {
		expect(page.config.rowRoute).toBe('CustomDictionaryDetail')
		expect(
			fragment.pages.some((entry) => entry.id === 'CustomDictionaryDetail'),
		).toBe(true)
	})
})

describe('CustomDictionaryDetail page', () => {
	const detail = fragment.pages.find(
		(entry) => entry.id === 'CustomDictionaryDetail',
	)
	const registry = require('fs').readFileSync(
		require('path').join(__dirname, '../registry.js'),
		'utf8',
	)

	it('is a detail page over the organisation-gated endpoint, not a custom page', () => {
		expect(detail.type).toBe('detail')
		expect(detail.component).toBeUndefined()
		expect(detail.route).toBe('/custom-dictionaries/:id')
		expect(detail.config.entitySource).toBe('endpoint')
		expect(detail.config.sourceConfig.url).toBe(
			'/apps/filinq/api/custom-dictionaries/{id}',
		)
		expect(detail.config.indexRoute).toBe('CustomDictionary')
		// The header names the dictionary by its label, as the old view's heading did.
		expect(detail.config.titleField).toBe('label')
	})

	it('mounts the term management as a registered section with the route id', () => {
		expect(detail.config.bodyWidgets).toEqual([
			expect.objectContaining({
				component: 'CustomDictionaryTerms',
				props: { objectId: '@objectId' },
			}),
		])
		expect(registry).toMatch(
			/CustomDictionaryTerms: \{ kind: 'section', component: CustomDictionaryTerms \}/,
		)
		expect(registry).not.toMatch(/CustomDictionaryDetail/)
	})
})
