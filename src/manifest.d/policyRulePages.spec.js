/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * The publish never and publish always lists are manifest config over the
 * endpoint source, not routed custom pages.
 */

const fragment = require('./10-consent.json')

const PAGES = {
	Prohibitions: {
		url: '/apps/filinq/api/policy/prohibitions',
		modal: 'ProhibitionModal',
	},
	StandingConsents: {
		url: '/apps/filinq/api/policy/standing-consents',
		modal: 'StandingConsentModal',
	},
}

describe.each(Object.entries(PAGES))('%s page', (id, expected) => {
	const page = fragment.pages.find((entry) => entry.id === id)

	it('is an index page over the endpoint source, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(expected.url)
	})

	it('deletes through the policy controller', () => {
		expect(page.config.sourceConfig.deleteEndpoint).toBe(expected.url + '/{id}')
	})

	it('creates with Add and edits from the row in the registry dialog', () => {
		expect(page.config.createModal).toBe(expected.modal)
		expect(page.config.actions).toEqual([
			expect.objectContaining({
				id: 'edit',
				type: 'open-modal',
				target: expected.modal,
			}),
		])
	})

	it('shows the match rules and the status of every row', () => {
		const keys = page.config.columns.map((column) => column.key)
		expect(keys).toEqual(
			expect.arrayContaining(['entityType', 'matchRules', 'active']),
		)
		const rules = page.config.columns.find((c) => c.key === 'matchRules')
		expect(rules.formatter).toBe('matchRules')
	})
})
