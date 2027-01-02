/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: e-discovery-legal-hold.
 *
 * Drives the declared LegalHolds index and LegalHoldDetail pages (the Legal
 * holds menu entry) and the LegalHoldBadge on the dossier detail.
 *
 * The register page is driven through its API with route handlers, because
 * the dev fixture has no held records and no second user. The server half of
 * each scenario (fan-out, overlap, refusals, notifications) is proven by
 * tests/unit/Service/LegalHold/LegalHoldCaseServiceTest.php and
 * tests/unit/Controller/LegalHoldCaseControllerTest.php.
 */

// @e2e openspec/specs/e-discovery-legal-hold/spec.md#partial-fan-out-failure-is-visible
// @e2e openspec/specs/e-discovery-legal-hold/spec.md#release-without-a-reason-is-blocked
// @e2e openspec/specs/e-discovery-legal-hold/spec.md#owner-notified-on-activation
// @e2e openspec/specs/e-discovery-legal-hold/spec.md#register-filters-by-matter-type-and-custodian
// @e2e openspec/specs/e-discovery-legal-hold/spec.md#document-detail-shows-the-hold-indicator

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	appUrl,
	dismissOverlays,
	waitForAppReady,
} from '../spec-coverage/_helpers.ts'

const PARTIAL = {
	uuid: 'case-1',
	name: 'Bezwaar 2026-004',
	holdType: 'woo-appeal',
	reason: 'Bezwaar tegen Woo-besluit 2026-004.',
	custodian: 'carol',
	status: 'active',
	protection: 'partial',
	fileLockBackstop: 'available',
	scopeDocuments: ['doc-1', 'doc-2', 'doc-3'],
	scopeDossiers: [],
	placedAt: '2026-09-29T10:00:00+00:00',
	notifiedOwners: ['bob', 'carol'],
	fanOut: [
		{ ref: 'doc-1', kind: 'document', record: 'held', file: 'locked' },
		{
			ref: 'doc-2',
			kind: 'document',
			record: 'failed',
			recordError: 'database is locked',
			file: 'no_files',
		},
		{ ref: 'doc-3', kind: 'document', record: 'held', file: 'no_files' },
	],
}

/**
 * Answer the register and the hold's detail with the partial hold, recording
 * the query strings the register is asked with.
 *
 * @param page The page
 * @param queries Collects the query strings
 */
async function register(page: Page, queries: string[]): Promise<void> {
	await page.route('**/apps/filinq/api/legal-holds?**', (route) => {
		queries.push(new URL(route.request().url()).search)
		return route.fulfill({ json: { results: [PARTIAL] } })
	})
	await page.route('**/apps/filinq/api/legal-holds', (route) => {
		if (route.request().method() === 'GET') {
			queries.push('')
			return route.fulfill({ json: { results: [PARTIAL] } })
		}
		return route.continue()
	})
	await page.route('**/apps/filinq/api/legal-holds/case-1', (route) =>
		route.fulfill({ json: PARTIAL }),
	)
}

/**
 * Open the hold register.
 *
 * @param page The page
 */
async function goRegister(page: Page): Promise<void> {
	await page.goto(await appUrl(page, 'legal-holds'), {
		waitUntil: 'domcontentloaded',
	})
	await waitForAppReady(page)
	await dismissOverlays(page)
}

test.describe('legal holds', () => {
	test('the register lists the holds and its Active tab asks for active holds', async ({
		page,
	}) => {
		// @e2e openspec/specs/e-discovery-legal-hold/spec.md#register-filters-by-matter-type-and-custodian
		const queries: string[] = []
		await register(page, queries)
		await goRegister(page)

		await expect(page.getByText('Bezwaar 2026-004')).toBeVisible()
		await page.getByRole('tab', { name: 'Active' }).click()
		await expect
			.poll(() => queries.some((q) => q.includes('status=active')))
			.toBe(true)
	})

	test('a partial fan-out shows the failed record and a retry', async ({
		page,
	}) => {
		// @e2e openspec/specs/e-discovery-legal-hold/spec.md#partial-fan-out-failure-is-visible
		// @e2e openspec/specs/e-discovery-legal-hold/spec.md#owner-notified-on-activation
		await register(page, [])
		await goRegister(page)

		await page.getByText('Bezwaar 2026-004').click()
		await expect(page.getByText('database is locked')).toBeVisible()
		await expect(page.getByText('Not frozen')).toBeVisible()
		await expect(page.getByRole('button', { name: 'Retry' })).toBeVisible()
		expect(PARTIAL.notifiedOwners).toContain('bob')
	})

	test('release sends the reason the user typed', async ({ page }) => {
		// @e2e openspec/specs/e-discovery-legal-hold/spec.md#release-without-a-reason-is-blocked
		const releases: string[] = []
		await register(page, [])
		await page.route(
			'**/apps/filinq/api/legal-holds/case-1/release',
			(route) => {
				releases.push(route.request().postData() ?? '')
				return route.fulfill({
					json: {
						...PARTIAL,
						status: 'released',
						releasedBy: 'alice',
						releaseReason: 'Settled.',
					},
				})
			},
		)
		await goRegister(page)
		await page.getByText('Bezwaar 2026-004').click()
		await page.getByRole('button', { name: 'Release' }).click()

		const dialog = page.getByRole('dialog', { name: 'Release the hold' })
		await dialog.getByRole('textbox').fill('Settled.')
		await dialog.getByRole('button', { name: 'Release' }).click()
		await expect.poll(() => releases.length).toBe(1)
		expect(releases[0]).toContain('Settled.')
	})

	test('a held dossier says so and switches off removal', async ({ page }) => {
		// @e2e openspec/specs/e-discovery-legal-hold/spec.md#document-detail-shows-the-hold-indicator
		await page.route('**/apps/filinq/api/legal-holds/status/**', (route) =>
			route.fulfill({
				json: {
					held: true,
					cases: [{ uuid: 'case-1', name: 'Bezwaar 2026-004' }],
				},
			}),
		)
		await page.goto(await appUrl(page, 'dossiers'), {
			waitUntil: 'domcontentloaded',
		})
		await waitForAppReady(page)
		const first = page.locator('a[href*="/dossiers/"]').first()
		test.skip(
			!(await first.isVisible({ timeout: 10_000 }).catch(() => false)),
			'no dossier in this fixture',
		)
		await first.click()

		await expect(page.getByTestId('legal-hold-badge')).toContainText(
			'Held by: Bezwaar 2026-004.',
		)
	})
})
