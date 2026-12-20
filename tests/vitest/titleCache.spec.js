/**
 * The title cache: a schema or register id stands in until its title is read,
 * every id is asked for once, and an unreadable title leaves the id.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
vi.mock('@nextcloud/axios', () => ({
	default: { get: () => Promise.reject(new Error('no network')) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => '/index.php' + url }))
vi.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
import { resetTitleCache, titleOf } from '../../src/services/titleCache.js'

const settle = () => new Promise((resolve) => setTimeout(resolve, 0))

describe('title cache', () => {
	afterEach(() => resetTitleCache())

	it('answers the id first, then the title, and asks once', async () => {
		const asked = []
		resetTitleCache(async (kind, ids) => {
			asked.push([kind, ...ids])
			return { 'abc-1': 'Dossier' }
		})

		expect(titleOf('registers', ' abc-1 ')).toBe('abc-1')
		expect(titleOf('registers', 'abc-1')).toBe('abc-1')
		await settle()

		expect(titleOf('registers', 'abc-1')).toBe('Dossier')
		expect(asked).toEqual([['registers', 'abc-1']])
	})

	it('keeps the id when the title is missing, blank or the read fails', async () => {
		let calls = 0
		resetTitleCache(async (_kind, ids) => {
			calls++
			if (ids[0] === '3') {
				throw new Error('403')
			}
			return ids[0] === '2' ? { 2: '  ' } : {}
		})

		titleOf('schemas', 1)
		titleOf('schemas', 2)
		titleOf('schemas', 3)
		await settle()

		expect(titleOf('schemas', 1)).toBe('1')
		expect(titleOf('schemas', 2)).toBe('2')
		expect(titleOf('schemas', 3)).toBe('3')
		expect(calls).toBe(3)
	})

	it('answers empty for no id and asks nothing for an unknown kind', () => {
		resetTitleCache(() => {
			throw new Error('not asked')
		})

		expect(titleOf('schemas', null)).toBe('')
		expect(titleOf('schemas', '')).toBe('')
		expect(titleOf('schemas', Number.NaN)).toBe('')
		expect(titleOf('objects', 7)).toBe('7')
	})

	it('survives a reader that throws at once', () => {
		resetTitleCache(() => {
			throw new Error('sync')
		})

		expect(titleOf('schemas', 9)).toBe('9')
	})
})
