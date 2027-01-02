/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The grondslag picker options (services/bases.js): read through filinq's one grounds
 * resolver, only citable grounds offered, and no options at all when the read fails.
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-grondslag-pickers-must-source-the-list-from-the-register
 */

import { beforeEach, describe, expect, it, vi } from 'vitest'

const axios = vi.hoisted(() => ({ get: vi.fn() }))
vi.mock('@nextcloud/axios', () => ({ default: axios }))

const { fetchBaseOptions, groundOption } =
	await import('../../src/services/bases.js')

describe('fetchBaseOptions', () => {
	beforeEach(() => {
		axios.get.mockReset()
	})

	it('reads the grounds from the resolver and offers code and label', async () => {
		axios.get.mockResolvedValue({
			data: {
				grounds: [
					{
						code: '5.1.2.e',
						label: 'Persoonlijke levenssfeer',
						citable: true,
					},
				],
			},
		})

		const options = await fetchBaseOptions()

		expect(axios.get).toHaveBeenCalledTimes(1)
		expect(axios.get.mock.calls[0][0]).toContain('/apps/filinq/api/grounds')
		expect(options).toEqual([
			{ label: '5.1.2.e — Persoonlijke levenssfeer', value: '5.1.2.e' },
		])
	})

	it('offers no ground that cannot be cited', async () => {
		axios.get.mockResolvedValue({
			data: {
				grounds: [
					{ code: '5.1', label: 'Artikel 5.1', citable: false },
					{ code: '5.2.1', label: '' },
				],
			},
		})

		expect(await fetchBaseOptions()).toEqual([
			{ label: '5.2.1', value: '5.2.1' },
		])
	})

	it('returns no options, not a fallback list, when the request fails', async () => {
		axios.get.mockRejectedValue(new Error('network'))

		expect(await fetchBaseOptions()).toEqual([])
	})

	it('returns no options when the answer carries no grounds list', async () => {
		axios.get.mockResolvedValue({ data: {} })

		expect(await fetchBaseOptions()).toEqual([])
	})
})

describe('groundOption', () => {
	it('refuses an entry without a code', () => {
		expect(groundOption({ label: 'x' })).toBeNull()
		expect(groundOption(null)).toBeNull()
	})
})
