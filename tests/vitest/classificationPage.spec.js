/*!
 * The Classification suggestions page is manifest config over the endpoint
 * source: every function the hand-written page offered is still reachable
 * from it, through the same routes that check the reader's rights.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-classification-suggestions-page-is-manifest-config
 */

import { describe, expect, it } from 'vitest'
import registry from '../../src/registry.js'
import { effectiveManifest } from './support/effectiveManifest.js'

function page () {
  return effectiveManifest().pages.find((entry) => entry.id === 'ClassificationPending')
}

describe('ClassificationPending page', () => {
	it('is an index page, no longer a routed custom page', () => {
		expect(page().type).toBe('index')
		expect(page().component).toBeUndefined()
		expect(registry.ClassificationPending).toBeUndefined()
	})

	it('lists the pending suggestions from filinq\'s own endpoint', () => {
		expect(page().config.entitySource).toBe('endpoint')
		expect(page().config.sourceConfig).toEqual({
			url: '/apps/filinq/api/classification/pending',
			rowsPath: 'results',
		})
	})

	it('confirms and rejects a suggestion through the decision routes', () => {
		const actions = Object.fromEntries(
			page().config.actions.map((action) => [action.id, action]),
		)
		expect(actions.confirm).toMatchObject({
			type: 'api-call',
			url: '/apps/filinq/api/classification/{fileId}/confirm',
		})
		expect(actions.reject).toMatchObject({
			type: 'api-call',
			url: '/apps/filinq/api/classification/{fileId}/reject',
		})
	})

	it('opens the correction dialog, which is a registered modal', () => {
		const correct = page().config.actions.find((action) => action.id === 'correct')
		expect(correct).toMatchObject({
			type: 'open-modal',
			target: 'ClassificationCorrectDialog',
		})
		expect(registry.ClassificationCorrectDialog.kind).toBe('modal')
	})

	it('confirms a selection with one confirm call per row', () => {
		expect(page().config.bulkActions).toEqual([
			expect.objectContaining({
				type: 'api-call',
				url: '/apps/filinq/api/classification/{fileId}/confirm',
				confirm: true,
			}),
		])
	})
})
