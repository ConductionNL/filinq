/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage tests — document-register / My documents lists.
 *
 * The page lists the document RECORDS a person created (not files in a
 * folder) and, beside them, what waits for that person with the reason it
 * waits. The two list endpoints are answered with fixed rows here so the
 * test pins what the page makes of them: nine records, three kinds of
 * waiting work, each saying why, and both list/tile views reading the same
 * rows.
 */

// @e2e openspec/specs/document-register/spec.md#my-documents
// @e2e openspec/specs/document-register/spec.md#three-kinds-of-waiting-work
// @e2e openspec/specs/document-register/spec.md#both-views-stay-available

import { expect, test } from '@playwright/test'
import { dismissOverlays, go } from './_helpers.ts'

const nineRecords = Array.from({ length: 9 }, (_, i) => ({
	uuid: `rec-${i + 1}`,
	documentName: `Besluit ${i + 1}`,
	status: 'draft',
	domains: i === 0 ? ['zaak-a', 'zaak-b'] : [],
}))

const waitingWork = [
	{
		kind: 'signature',
		id: 'w1',
		name: 'Contract Alpha',
		reason: 'Waiting for your signature',
	},
	{
		kind: 'intake',
		id: 'w2',
		name: 'Inkomende brief',
		reason: 'Waiting for your acceptance',
	},
	{ kind: 'review', id: 'w3', name: 'Beleidsnota', reason: 'Due for review' },
]

test.describe('document-register — my documents lists', () => {
	test('records the person created are listed as records', async ({ page }) => {
		// @e2e openspec/specs/document-register/spec.md#my-documents
		await page.route('**/api/case-documents/mine*', (r) =>
			r.fulfill({ json: { results: nineRecords } }),
		)
		await go(page, 'my-documents')
		await dismissOverlays(page)

		const section = page.getByTestId('waiting-for-me')
		await expect(section.getByTestId('view-mine')).toHaveAttribute(
			'aria-pressed',
			'true',
		)
		const items = section.locator('.waiting-for-me__item')
		await expect(items).toHaveCount(9)
		await expect(items.first()).toContainText('Besluit 1')
		await expect(items.first()).toContainText('On 2 records')
		await expect(items.nth(8)).toContainText('Besluit 9')
	})

	test('Waiting for me lists all three kinds, each saying why it waits', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-register/spec.md#three-kinds-of-waiting-work
		await page.route('**/api/case-documents/mine*', (r) =>
			r.fulfill({ json: { results: [] } }),
		)
		await page.route('**/api/documents/waiting*', (r) =>
			r.fulfill({ json: { results: waitingWork } }),
		)
		await go(page, 'my-documents')
		await dismissOverlays(page)

		const section = page.getByTestId('waiting-for-me')
		await section.getByTestId('view-waiting').click()
		await expect(section.getByTestId('view-waiting')).toHaveAttribute(
			'aria-pressed',
			'true',
		)

		const items = section.locator('.waiting-for-me__item')
		await expect(items).toHaveCount(3)
		await expect(items.nth(0)).toContainText('Contract Alpha')
		await expect(items.nth(0)).toContainText('Waiting for your signature')
		await expect(items.nth(1)).toContainText('Inkomende brief')
		await expect(items.nth(1)).toContainText('Waiting for your acceptance')
		await expect(items.nth(2)).toContainText('Beleidsnota')
		await expect(items.nth(2)).toContainText('Due for review')
	})

	test('an empty Waiting for me list says nothing is waiting', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-register/spec.md#three-kinds-of-waiting-work
		await page.route('**/api/case-documents/mine*', (r) =>
			r.fulfill({ json: { results: nineRecords } }),
		)
		await page.route('**/api/documents/waiting*', (r) =>
			r.fulfill({ json: { results: [] } }),
		)
		await go(page, 'my-documents')
		await dismissOverlays(page)

		const section = page.getByTestId('waiting-for-me')
		await section.getByTestId('view-waiting').click()
		await expect(section.getByText('Nothing is waiting for you')).toBeVisible()
		await expect(section.locator('.waiting-for-me__item')).toHaveCount(0)
	})

	test('switching between the two lists keeps both available', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-register/spec.md#both-views-stay-available
		await page.route('**/api/case-documents/mine*', (r) =>
			r.fulfill({ json: { results: nineRecords } }),
		)
		await page.route('**/api/documents/waiting*', (r) =>
			r.fulfill({ json: { results: waitingWork } }),
		)
		await go(page, 'my-documents')
		await dismissOverlays(page)

		const section = page.getByTestId('waiting-for-me')
		const items = section.locator('.waiting-for-me__item')
		await expect(items).toHaveCount(9)

		await section.getByTestId('view-waiting').click()
		await expect(items).toHaveCount(3)

		// Back to the records: neither list replaced the other.
		await section.getByTestId('view-mine').click()
		await expect(items).toHaveCount(9)
		await expect(items.first()).toContainText('Besluit 1')
	})
})
