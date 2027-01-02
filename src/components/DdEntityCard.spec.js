/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DdEntityCard: a refused decision shows on the person's own row, and the row
 * keeps its include checkbox checked.
 *
 * @spec openspec/specs/folder-analysis-anonymization/spec.md#requirement-folder-decisions-pass-the-publication-prohibition-check
 */

import { createApp, h } from 'vue'
import DdEntityCard from './DdEntityCard.vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/vue', () => ({
	__esModule: true,
	NcSelect: { name: 'NcSelect', render: () => null },
}))

/**
 * Mount one review card.
 *
 * @param {object} item The entity row.
 * @return {HTMLElement}
 */
function mountCard(item) {
	const el = document.createElement('div')
	document.body.appendChild(el)
	const app = createApp({
		render() {
			return h(DdEntityCard, { item, mode: 'review' })
		},
	})
	app.config.globalProperties.t = (appId, text) => text
	app.mount(el)
	return el
}

describe('DdEntityCard refusal', () => {
	const row = {
		type: 'PERSON',
		value: 'Jan de Wit',
		confidence: 0.5,
		included: true,
		relationIds: [11],
		_decisionBases: [],
		_decisionSkip: true,
	}

	it('shows the refusal on the row and keeps the person included', () => {
		const el = mountCard({
			...row,
			_patchError:
				'Entity is on the publication prohibition list; skipping is not allowed.',
		})

		const error = el.querySelector('.dd-entity-card__error')
		expect(error.textContent.trim()).toBe(
			'Entity is on the publication prohibition list; skipping is not allowed.',
		)
		expect(el.querySelector('input[type="checkbox"]').checked).toBe(true)
	})

	it('shows no refusal line when the decision went through', () => {
		const el = mountCard({ ...row, _patchError: null })

		expect(el.querySelector('.dd-entity-card__error')).toBeNull()
	})
})
