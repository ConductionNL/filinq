/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * AnonymiserBackendWarning: the banner follows the backend state the server
 * reports. It shows for a regex-only backend, leaves when the state changes to
 * any other method, and shows again when the backend disappears.
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-admin-warning-when-no-anonymiser-backend-is-available
 */

import { createApp, h, nextTick, reactive } from 'vue'
import AnonymiserBackendWarning from './AnonymiserBackendWarning.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))

jest.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'token' }))
jest.mock('@nextcloud/dialogs', () => ({ showError: jest.fn() }))

global.t = (app, text) => text

/**
 * Mount the banner under a host whose props a test can change.
 *
 * @param {object} initial The starting props.
 * @return {{el: HTMLElement, props: object}}
 */
function mount(initial) {
	const props = reactive({ ...initial })
	const el = document.createElement('div')
	document.body.appendChild(el)
	const app = createApp({
		render() {
			return h(AnonymiserBackendWarning, { ...props })
		},
	})
	app.config.globalProperties.t = (appId, text) => text
	app.mount(el)
	return { el, props }
}

const card = (el) => el.querySelector('.anonymiser-backend-warning__card')

describe('AnonymiserBackendWarning', () => {
	it('shows the banner for a regex-only backend', () => {
		const { el } = mount({ showWarning: true, warning: 'regex', activeMethod: 'regex', effectiveMethod: 'regex' })

		expect(card(el)).not.toBeNull()
	})

	it('hides the banner when the backend becomes a non-regex method', async () => {
		const { el, props } = mount({ showWarning: true, warning: 'regex', activeMethod: 'regex', effectiveMethod: 'regex' })
		expect(card(el)).not.toBeNull()

		props.showWarning = false
		props.warning = null
		props.activeMethod = 'openanonymiser'
		props.effectiveMethod = 'openanonymiser'
		await nextTick()

		expect(card(el)).toBeNull()
	})

	it('shows the banner again when the backend later disappears', async () => {
		const { el, props } = mount({ showWarning: false, warning: null, activeMethod: 'presidio', effectiveMethod: 'presidio' })
		expect(card(el)).toBeNull()

		props.showWarning = true
		props.warning = 'regex'
		props.effectiveMethod = 'regex'
		await nextTick()

		expect(card(el)).not.toBeNull()
	})
})
