/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The MDTO panel's supplement rows: which fields are listed, what each one
 * shows, and which are flagged as an unconfirmed proposal.
 *
 * @spec openspec/changes/archive/2026-11-25-tmlo-mdto-metadata/tasks.md#3-frontend
 */

import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { createInstance, loadSfcOptions } from './sfc/sfcOptions.js'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
vi.mock('@nextcloud/axios', () => ({ default: {} }))

const options = await loadSfcOptions(
	join(process.cwd(), 'src/components/MdtoPanel.vue'),
)

/**
 * The panel's supplement rows for a status.
 *
 * @param {object|null} status The MDTO status the panel loaded.
 * @return {Array<object>} The rows.
 */
function rows(status) {
	const panel = createInstance(options, { props: {} })
	panel.status = status
	return panel.supplementRows
}

describe('MdtoPanel supplementRows', () => {
	it('lists the five fields in order, with what the supplement holds', () => {
		const result = rows({
			supplement: {
				aggregatieniveau: 'dossier',
				omschrijving: 'Bouwdossier',
				taal: 'nl',
				dekkingInTijdBegin: '2020-01-01',
				dekkingInTijdEind: '2021-12-31',
				archiefvormerOverride: 'Gemeente X',
			},
		})

		expect(result).toEqual([
			{
				key: 'aggregatieniveau',
				label: 'Aggregation level',
				value: 'dossier',
				unconfirmed: false,
			},
			{
				key: 'omschrijving',
				label: 'Description',
				value: 'Bouwdossier',
				unconfirmed: false,
			},
			{ key: 'taal', label: 'Language', value: 'nl', unconfirmed: false },
			{
				key: 'dekkingInTijd',
				label: 'Coverage in time',
				value: '2020-01-01 – 2021-12-31',
				unconfirmed: false,
			},
			{
				key: 'archiefvormer',
				label: 'Archive creator',
				value: 'Gemeente X',
				unconfirmed: false,
			},
		])
	})

	it('flags the aggregation level and the coverage when they are unconfirmed proposals', () => {
		const result = rows({
			supplement: { proposals: ['aggregatieniveau', 'dekkingInTijdBegin'] },
		})

		expect(
			result.filter((row) => row.unconfirmed).map((row) => row.key),
		).toEqual(['aggregatieniveau', 'dekkingInTijd'])
	})

	it('shows one end of the coverage alone and names the configured organisation as archive creator', () => {
		const result = rows({ supplement: { dekkingInTijdEind: '2021-12-31' } })

		expect(result.find((row) => row.key === 'dekkingInTijd').value).toBe(
			'2021-12-31',
		)
		expect(result.find((row) => row.key === 'archiefvormer').value).toBe(
			'The organisation configured in OpenRegister',
		)
	})

	it('still lists the rows when the panel has no status yet', () => {
		const result = rows(null)

		expect(result).toHaveLength(5)
		expect(result.every((row) => row.unconfirmed === false)).toBe(true)
	})
})
