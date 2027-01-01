/*!
 * The destruction lists index: it lists OpenRegister's own destruction lists
 * and shows each list's status, object count and created date.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/archiefwet-retention-engine/spec.md#scenario-index-and-detail-views-show-the-list-and-object-columns
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

const FRAGMENT = join(import.meta.dirname, '../../src/manifest.d/60-records.json')

/**
 * The page with an id from the records fragment.
 *
 * @param {string} id The page id.
 * @return {object} The page.
 */
function page(id) {
	const pages = JSON.parse(readFileSync(FRAGMENT, 'utf8')).pages
	const found = pages.find((candidate) => candidate.id === id)
	expect(found, `page ${id} is in the records fragment`).toBeDefined()
	return found
}

describe('the destruction lists index', () => {
	it("reads OpenRegister's destruction-list route and opens a list on click", () => {
		const { config } = page('DestructionLists')

		expect(config.entitySource).toBe('endpoint')
		expect(config.sourceConfig.url).toBe(
			'/apps/openregister/api/archival/destruction-lists',
		)
		expect(config.rowRoute).toBe('DestructionListDetail')
		expect(page('DestructionListDetail').config.sourceConfig.url).toBe(
			'/apps/openregister/api/archival/destruction-lists/{id}',
		)
	})

	it("shows each list's status, object count and created date, in that order", () => {
		const { columns } = page('DestructionLists').config

		expect(columns.map((column) => column.key)).toEqual([
			'status',
			'entryCount',
			'createdAt',
		])
		expect(columns.find((column) => column.key === 'createdAt').formatter).toBe(
			'date',
		)
	})

	it('words every status OpenRegister gives a list', () => {
		const { columns } = page('DestructionLists').config
		const { map } = columns.find(
			(column) => column.key === 'status',
		).formatterOptions

		expect(Object.keys(map).sort()).toEqual([
			'approved',
			'awaiting_second_approval',
			'completed',
			'executed',
			'executing',
			'in_review',
			'rejected',
		])
		expect(Object.values(map).every((label) => label !== '')).toBe(true)
	})
})
