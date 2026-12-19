/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The merge-to-PDF leaf rendered with one document ticked: it asks for a
 * second one and keeps the merge button disabled; with two ticked the hint
 * is gone and the button is live.
 *
 * @spec openspec/specs/document-merge/spec.md#scenario-one-document-is-not-a-bundle
 */

import CnFilinqMergeToPdfWidget from './CnFilinqMergeToPdfWidget.vue'
import { renderStubbed } from '../../tests/jest/renderGolden.js'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url) => 'url:' + url,
}))

/**
 * A fetch answer.
 *
 * @param {*} body The JSON body.
 * @return {object} The response.
 */
function answer(body) {
	return { ok: true, status: 200, json: () => Promise.resolve(body) }
}

/** Let every pending promise settle. */
async function settle() {
	for (let i = 0; i < 10; i++) {
		await new Promise((resolve) => setTimeout(resolve, 0))
	}
}

describe('merge leaf with one document ticked', () => {
	beforeAll(() => {
		const answers = [
			answer({
				results: [
					{ fileId: 11, name: 'a.pdf' },
					{ fileId: 12, name: 'b.docx' },
				],
			}),
			answer({ results: [] }),
		]
		global.fetch = () => Promise.resolve(answers.shift() ?? answer({}))
		document.head.setAttribute('data-requesttoken', 'token-1')
	})

	it('asks for a second document and keeps Merge disabled', async () => {
		const page = await renderStubbed(CnFilinqMergeToPdfWidget, {
			props: { register: 'cases', schema: 'case', objectId: 'obj-1' },
		})
		await settle()

		page.vm.toggle(11)
		await settle()
		expect(page.html()).toContain('Choose at least two documents')
		expect(page.html()).toMatch(/<button[^>]*type="submit"[^>]*disabled/)

		page.vm.toggle(12)
		await settle()
		expect(page.html()).not.toContain('Choose at least two documents')
		expect(page.html()).not.toMatch(/<button[^>]*type="submit"[^>]*disabled/)
		page.unmount()
	})
})
