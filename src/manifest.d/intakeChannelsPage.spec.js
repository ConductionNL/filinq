/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * The intake channels page is manifest config over the scan profile endpoint,
 * not a routed custom page.
 */

const fragment = require('./20-intake.json')
const registry = require('../registry.js').default

const page = fragment.pages.find((entry) => entry.id === 'IntakeChannels')

describe('IntakeChannels page', () => {
	it('is an index page over the scan profile endpoint, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/filinq/api/scan/profiles')
	})

	it('adds a profile in the registered dialog', () => {
		expect(page.config.createModal).toBe('ScanProfileModal')
		expect(registry.ScanProfileModal.kind).toBe('modal')
		expect(registry.IntakeChannels).toBeUndefined()
	})

	it('lists what each profile was declared with', () => {
		expect(page.config.columns.map((column) => column.key)).toEqual([
			'label',
			'watchedFolder',
			'resolution',
			'colourMode',
			'separatorMode',
		])
	})
})
