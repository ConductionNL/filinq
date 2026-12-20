/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The entity review table's search, type filter and sort
 * (anonymization-entity-review: filter by type, combined search and type
 * filter, sort by confidence), driven through the table's own logic.
 *
 * @spec openspec/specs/anonymization-entity-review/spec.md
 */

import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { createInstance, loadSfcOptions } from './sfc/sfcOptions.js'

vi.mock('@nextcloud/axios', () => ({
	default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() },
}))
vi.mock('../../src/store/store.js', () => ({ anonymizationStore: {} }))
vi.mock('../../src/services/bases.js', () => ({ fetchBaseOptions: async () => [] }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))

/**
 * Review rows of three types.
 *
 * @return {Array<object>} The rows.
 */
function rows() {
	return [
		{
			type: 'PERSON',
			value: 'Jan de Vries',
			highestConfidence: 0.95,
			fileCount: 2,
			included: true,
			relationIds: [1],
		},
		{
			type: 'PERSON',
			value: 'Marie Jansen',
			highestConfidence: 0.7,
			fileCount: 1,
			included: true,
			relationIds: [2],
		},
		{
			type: 'EMAIL',
			value: 'jan@example.nl',
			highestConfidence: 0.99,
			fileCount: 3,
			included: true,
			relationIds: [3],
		},
		{
			type: 'ORGANIZATION',
			value: 'Gemeente Utrecht',
			highestConfidence: 0.8,
			fileCount: 1,
			included: true,
			relationIds: [4],
		},
	]
}

/**
 * The table's logic over the rows.
 *
 * @return {Promise<object>} The instance.
 */
async function table() {
	const options = await loadSfcOptions(
		join(
			import.meta.dirname,
			'../../src/views/anonymization/EntityReviewTable.vue',
		),
	)
	return createInstance(options, { props: { entities: rows(), thresholds: null } })
}

describe('the entity review table filters and sorts', () => {
	it('shows only the entities of the chosen type', async () => {
		const vm = await table()

		vm.typeFilter = 'PERSON'

		expect(vm.filteredEntities.map((i) => i.e.value).sort()).toEqual([
			'Jan de Vries',
			'Marie Jansen',
		])
		expect(vm.filteredEntities.every((i) => i.e.type === 'PERSON')).toBe(true)
	})

	it('combines the search text and the type, matching the value case-insensitively', async () => {
		const vm = await table()

		vm.searchQuery = 'JAN'
		vm.typeFilter = 'PERSON'

		expect(vm.filteredEntities.map((i) => i.e.value).sort()).toEqual([
			'Jan de Vries',
			'Marie Jansen',
		])

		vm.searchQuery = 'jan '
		expect(vm.filteredEntities.map((i) => i.e.value)).toEqual(['Jan de Vries'])
	})

	it('sorts by confidence highest first, and the second click on the header reverses it', async () => {
		const vm = await table()

		expect(vm.filteredEntities.map((i) => i.e.highestConfidence)).toEqual([
			0.99, 0.95, 0.8, 0.7,
		])

		vm.sortBy('highestConfidence')
		expect(vm.filteredEntities.map((i) => i.e.highestConfidence)).toEqual([
			0.7, 0.8, 0.95, 0.99,
		])
	})
})
