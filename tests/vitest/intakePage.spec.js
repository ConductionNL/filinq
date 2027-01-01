/*!
 * The Intake page is manifest config over the endpoint source: every function
 * the hand-written page offered is still reachable from it, through filinq's
 * own routes, which keep their rights checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */

import { isRowActionVisible } from '@conduction/nextcloud-vue/src/utils/rowActionItem.js'
import { describe, expect, it } from 'vitest'
import registry from '../../src/registry.js'
import { effectiveManifest } from './support/effectiveManifest.js'

const URL = '/apps/filinq/api/intake/documents'

function page () {
	return effectiveManifest().pages.find((entry) => entry.id === 'Intake')
}

function action (id) {
	return page().config.actions.find((entry) => entry.id === id)
}

describe('Intake page', () => {
	it('is an index page, no longer a routed custom page', () => {
		expect(page().type).toBe('index')
		expect(page().component).toBeUndefined()
		expect(registry.IntakeIndex).toBeUndefined()
	})

	it('lists the documents from filinq\'s own endpoint and offers no create', () => {
		expect(page().config.entitySource).toBe('endpoint')
		expect(page().config.sourceConfig).toEqual({ url: URL, rowsPath: 'results' })
		expect(page().config.actionToggles).toEqual({ showAdd: false })
	})

	it('shows waiting, taken off a record and overdue as tabs of the one route', () => {
		expect(page().config.quickFilterStyle).toBe('tabs')
		expect(page().config.quickFilters.map((tab) => [tab.label, tab.filter])).toEqual([
			['Waiting', {}],
			['Taken off a record', { mode: 'detached' }],
			['Overdue', { mode: 'overdue' }],
		])
	})

	it('opens every dialog from a registered modal', () => {
		const targets = [
			...page().config.actions,
			...page().config.headerActions,
		].filter((entry) => entry.type === 'open-modal').map((entry) => entry.target)
		expect(targets.sort()).toEqual([
			'IntakeAssignRowDialog',
			'IntakeDeadlineRowDialog',
			'IntakeFieldFillRowDialog',
			'IntakeNotesRowDialog',
			'IntakeRoutingDialog',
			'IntakeUnlockRowDialog',
			'SeparatorSheetsDialog',
		])
		for (const target of targets) {
			expect(registry[target].kind).toBe('modal')
		}
	})

	it('rejects through the reject route and asks for the reason', () => {
		for (const id of ['reject', 'reject-duplicate']) {
			expect(action(id)).toMatchObject({
				type: 'api-call',
				url: URL + '/{uuid}/reject',
				confirm: true,
				reason: expect.objectContaining({ required: true }),
			})
		}
	})

	it('offers each row action only where the hand-written page did', () => {
		const plain = { uuid: 'a', fileName: 'brief.docx' }
		expect(isRowActionVisible(action('reject-duplicate'), plain)).toBe(false)
		expect(isRowActionVisible(action('reject-duplicate'), { ...plain, duplicateOf: 'b' })).toBe(true)
		expect(isRowActionVisible(action('notes'), plain)).toBe(false)
		expect(isRowActionVisible(action('notes'), { ...plain, file: 7 })).toBe(true)
		expect(isRowActionVisible(action('remove-password'), plain)).toBe(false)
		expect(isRowActionVisible(action('remove-password'), { file: 7, fileName: 'scan.PDF' })).toBe(true)
		expect(isRowActionVisible(action('remove-password'), { file: 7, fileName: 'scan.pdf', lockedOriginal: 12 })).toBe(false)
		expect(isRowActionVisible(action('open-stamped-copy'), plain)).toBe(false)
		expect(isRowActionVisible(action('open-stamped-copy'), { ...plain, stampedRendition: 9 })).toBe(true)
		expect(isRowActionVisible(action('fill-fields'), { file: 7 })).toBe(false)
		expect(isRowActionVisible(action('fill-fields'), { file: 7, assignedTo: { id: 'c-1' } })).toBe(true)
	})
})
