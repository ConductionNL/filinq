/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The signing folder is a manifest index over GET api/signing/folder
 * (declarative-pages-g1-3): every function the old SigningFolder view offered
 * is reachable from the declared page.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const page = () => effectiveManifest().pages.find((p) => p.id === 'SigningFolder')
const registry = () => readFileSync(new URL('../../src/registry.js', import.meta.url), 'utf8')

describe('the signing folder page', () => {
	it('is an index over the folder endpoint, keyed and grouped by case', () => {
		const folder = page()
		expect(folder.type).toBe('index')
		expect(folder.route).toBe('/signing-folder')
		expect(folder.component).toBeUndefined()
		expect(folder.config.entitySource).toBe('endpoint')
		expect(folder.config.sourceConfig).toMatchObject({ url: '/apps/filinq/api/signing/folder', rowsPath: 'entries', totalPath: 'total', pages: true })
		expect(folder.config.rowKey).toBe('requestId')
		expect(folder.config.rowGroups.field).toBe('caseLabel')
		expect(folder.config.actionToggles).toMatchObject({ showAdd: false, showMassCopy: false, showMassDelete: false, showMassExport: false, showMassImport: false })
	})

	it('shows the columns the old table showed', () => {
		expect(page().config.columns.map((c) => c.key)).toEqual(['documentName', 'caseLabel', 'requestedBy', 'requestedAt', 'deadline', 'signatureLevel'])
	})

	it('offers Read, Accept for an accept-only recipient, and Fill in and sign for a document with fields', () => {
		const actions = Object.fromEntries(page().config.actions.map((a) => [a.id, a]))
		expect(actions.read).toMatchObject({ type: 'open-modal', target: 'SigningFolderReadModal' })
		expect(actions.accept).toMatchObject({
			type: 'api-call', method: 'POST', url: '/apps/filinq/api/signing/requests/{objectId}/accept',
			payload: { signerId: '@object.signerId' }, visibleWhen: { field: 'role', value: 'accept' },
		})
		expect(actions['fill-in-and-sign']).toMatchObject({ type: 'open-modal', target: 'SigningFolderFillInDialog', visibleWhen: { field: 'fields', op: 'notEmpty' } })
	})

	it('signs a selection through the pass dialog and opens the delegations from the header', () => {
		const config = page().config
		expect(config.bulkActions).toEqual([expect.objectContaining({ id: 'sign-selected', type: 'open-modal', target: 'SigningFolderPassDialog' })])
		expect(config.headerActions).toEqual([expect.objectContaining({ id: 'delegations', type: 'open-modal', target: 'SigningDelegationsDialog' })])
		expect(config.afterList).toBeUndefined()
	})

	it('registers every piece the page names, and the old view is gone', () => {
		const source = registry()
		for (const key of ['SigningFolderPassDialog', 'SigningFolderReadModal', 'SigningFolderFillInDialog', 'SigningDelegationsDialog']) {
			expect(source).toMatch(new RegExp(`\\b${key}: \\{ kind: 'modal'`))
		}
		expect(source).not.toMatch(/views\/signing\/SigningFolder\.vue/)
		expect(existsSync(new URL('../../src/views/signing/SigningFolder.vue', import.meta.url))).toBe(false)
	})
})
