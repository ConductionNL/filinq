/*!
 * "Generate legal-bases PDF" on the dossier page calls the existing
 * grondslagen-pdf endpoint for this dossier and reads the dossier again, so
 * the produced PDF shows among its documents; the button is free again after
 * a success and after a failure.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dossier-management-ui/spec.md#scenario-grondslagen-pdf-from-the-detail
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { loadSfcOptions } from './sfc/sfcOptions.js'

const post = vi.fn()

vi.mock('../../src/store/store.js', () => ({
	fileViewerStore: {},
	dossierStore: {},
}))
vi.mock('@nextcloud/dialogs', () => ({ showError: () => {} }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
vi.mock('@nextcloud/axios', () => ({
	default: { post: (...args) => post(...args) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const PAGE = join(
	import.meta.dirname,
	'../../src/views/dossier/DossierWorkspace.vue',
)
const ROUTES = join(import.meta.dirname, '../../appinfo/routes.php')

function page() {
	return {
		dossierId: 'd1',
		generatingPdf: false,
		dossierStore: { fetchDossier: vi.fn().mockResolvedValue(undefined) },
	}
}

describe('the legal-bases PDF from the dossier detail', () => {
	it('calls the existing endpoint and reads the dossier again', async () => {
		const { methods } = await loadSfcOptions(PAGE)
		const view = page()
		post.mockReset().mockResolvedValue({ data: { fileId: 77 } })

		await methods.generateGrondslagenPdf.call(view)

		expect(post).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/dossier/d1/grondslagen-pdf',
		)
		expect(view.dossierStore.fetchDossier).toHaveBeenCalledWith('d1')
		expect(view.generatingPdf).toBe(false)
	})

	it('frees the button when the endpoint refuses', async () => {
		const { methods } = await loadSfcOptions(PAGE)
		const view = page()
		post.mockReset().mockRejectedValue(new Error('403'))

		await expect(methods.generateGrondslagenPdf.call(view)).rejects.toThrow(
			'403',
		)
		expect(view.generatingPdf).toBe(false)
		expect(view.dossierStore.fetchDossier).not.toHaveBeenCalled()
	})

	it('the endpoint it calls is a registered route', () => {
		expect(readFileSync(ROUTES, 'utf8')).toContain(
			"'url' => 'api/anonymization/dossier/{dossierId}/grondslagen-pdf', 'verb' => 'POST'",
		)
	})
})
