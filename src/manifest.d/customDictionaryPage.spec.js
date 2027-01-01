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
