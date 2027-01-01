/*!
 * The inbox says whether a failed reading reaches anybody.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-10-09-intake-failure-reaches-someone/tasks.md#task-3.3
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it, vi } from 'vitest'
import { reachWarning } from '../../src/services/intakeReading.js'
import { fetchWaitingInbox } from '../../src/services/intakeService.js'

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: () =>
			Promise.resolve({
				data: {
					results: [{ uuid: 'a', readingState: 'failed' }],
					total: 1,
					notificationReach: {
						staffed: false,
						failureCount: 1,
						group: 'filinq-woo-officers',
						notificationReaches: 0,
					},
				},
			}),
	},
}))

describe('reachWarning', () => {
	it('names the group and the failures when nobody is told', () => {
		const text = reachWarning({
			staffed: false,
			failureCount: 2,
			group: 'filinq-woo-officers',
		})
		expect(text).toContain('filinq-woo-officers')
		expect(text).toContain('2')
		expect(text).toMatch(/nobody .* will be told/)
		expect(text).toContain('Add at least one person to that group')
	})

	it('warns before anything has failed when the group is empty', () => {
		const text = reachWarning({
			staffed: false,
			failureCount: 0,
			group: 'filinq-woo-officers',
		})
		expect(text).toContain('filinq-woo-officers')
		expect(text).toMatch(/no one will be told/)
		expect(text).toContain('Add at least one person to that group')
	})

	it('says nothing when the group has people in it, or when there is no answer', () => {
		expect(reachWarning({ staffed: true, failureCount: 3, group: 'g' })).toBe('')
		expect(reachWarning(null)).toBe('')
		expect(reachWarning(undefined)).toBe('')
	})
})

describe('fetchWaitingInbox', () => {
	it('returns the rows and the reach from one answer', async () => {
		const inbox = await fetchWaitingInbox()
		expect(inbox.results.map((row) => row.uuid)).toEqual(['a'])
		expect(inbox.notificationReach.staffed).toBe(false)
	})
})

describe('the inbox view', () => {
	it('shows a warning while nobody is told about unreadable documents', () => {
		const page = JSON.parse(readFileSync('src/manifest.d/20-intake.json', 'utf8')).pages.find((candidate) => candidate.id === 'Intake')
		expect(page.config.notices).toEqual([
			expect.objectContaining({
				variant: 'warning',
				visibleWhen: {
					endpoint: '/apps/filinq/api/intake/documents',
					field: 'notificationReach.staffed',
					op: 'eq',
					value: false,
				},
			}),
		])
	})
})
