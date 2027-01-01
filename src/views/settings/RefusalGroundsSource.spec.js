/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin's grounds section, rendered: without dossiq it lists the snapshot
 * with its version and says to install dossiq to maintain it; with dossiq it
 * says the list is maintained there and links to it.
 *
 * @spec openspec/specs/refusal-grounds-source/spec.md#scenario-dossiq-absent
 */

import RefusalGroundsSource from './RefusalGroundsSource.vue'
import { fetchGroundsSource } from '../../services/groundsSource.js'
import { renderStubbed } from '../../../tests/jest/renderGolden.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		text.replace(/\{(\w+)\}/g, (match, key) =>
			key in vars ? String(vars[key]) : match,
		),
}))
jest.mock('@nextcloud/vue', () => ({ NcNoteCard: {} }))
jest.mock('../../services/groundsSource.js', () => ({
	dossiqGroundsUrl: () => '/apps/dossiq/grounds',
	fetchGroundsSource: jest.fn(),
}))

const flush = () => new Promise((resolve) => setTimeout(resolve, 0))

/**
 * Render the section after its read settles.
 *
 * @return {Promise<object>} The render.
 */
async function render() {
	const page = await renderStubbed(RefusalGroundsSource)
	await flush()
	return page
}

test('without dossiq the snapshot is listed with its version and the admin is told to install dossiq', async () => {
	fetchGroundsSource.mockResolvedValue({
		source: 'snapshot',
		version: '1.0.0',
		grounds: [{ code: '5.1.2.e', label: 'Persoonlijke levenssfeer' }],
	})

	const page = await render()

	expect(page.html()).toContain(
		'Read-only list, version 1.0.0. Install dossiq to maintain the Woo refusal grounds.',
	)
	expect(page.html()).toContain('5.1.2.e')
	expect(page.html()).toContain('Persoonlijke levenssfeer')
	expect(page.html()).not.toContain('/apps/dossiq/grounds')
	page.unmount()
})

test('with dossiq the list is said to be maintained there and links to it', async () => {
	fetchGroundsSource.mockResolvedValue({
		source: 'dossiq',
		version: '2.0.0',
		grounds: [{ code: '5.1.2.e', label: 'X' }],
	})

	const page = await render()

	expect(page.html()).toContain('maintained in dossiq')
	expect(page.html()).not.toContain('Install dossiq')
	expect(page.html()).toContain('/apps/dossiq/grounds')
	page.unmount()
})
