/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin's grounds section names where the Woo refusal grounds come from:
 * without dossiq it lists the snapshot's grounds as read-only with the
 * snapshot version and says to install dossiq to maintain them.
 *
 * @spec openspec/specs/refusal-grounds-source/spec.md#scenario-dossiq-absent
 */

import axios from '@nextcloud/axios'
import RefusalGroundsSource from './RefusalGroundsSource.vue'
import { renderStubbed } from '../../../tests/jest/renderGolden.js'

jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: { get: jest.fn() },
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		text.replace(/{(\w+)}/g, (match, key) =>
			vars && key in vars ? vars[key] : match,
		),
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))
let rendered

afterEach(() => {
	rendered?.unmount()
	rendered = null
	axios.get.mockReset()
})

/**
 * Mount the section over the answer of the grounds endpoint.
 *
 * @param {object|Error} answer What the endpoint answers, or the failure.
 * @return {Promise<string>} The rendered text, whitespace collapsed.
 */
async function mountSection(answer) {
	if (answer instanceof Error) {
		axios.get.mockRejectedValue(answer)
	} else {
		axios.get.mockResolvedValue({ data: answer })
	}
	rendered = await renderStubbed(RefusalGroundsSource)
	await flush()
	await flush()
	return rendered.vm.$el.textContent.replace(/\s+/g, ' ').trim()
}

describe('RefusalGroundsSource', () => {
	it('lists the snapshot grounds as read-only and says to install dossiq', async () => {
		const shown = await mountSection({
			source: 'snapshot',
			version: '1.2.0',
			grounds: [
				{ code: '5.1.2.e', label: 'Persoonlijke levenssfeer' },
				{ code: '5.1', label: 'Uitzonderingen', citable: false },
			],
		})

		expect(shown).toContain(
			'Read-only list, version 1.2.0. Install dossiq to maintain the Woo refusal grounds.',
		)
		expect(shown).toContain('5.1.2.e Persoonlijke levenssfeer')
		expect(shown).not.toContain('Uitzonderingen')
		expect(shown).not.toContain('maintained in dossiq')
		expect(rendered.vm.$el.querySelector('a')).toBeNull()
	})

	it('points at dossiq instead when dossiq answered', async () => {
		const shown = await mountSection({
			source: 'dossiq',
			version: '2026-10-09',
			grounds: [{ code: '5.1.4', label: 'Economische belangen' }],
		})

		expect(shown).toContain('The Woo refusal grounds are maintained in dossiq.')
		expect(shown).not.toContain('Install dossiq')
		expect(rendered.vm.$el.querySelector('a')).not.toBeNull()
	})

	it('says the grounds cannot be read when the endpoint fails', async () => {
		const shown = await mountSection(new Error('down'))

		expect(shown).toContain('The Woo refusal grounds cannot be read.')
	})
})
