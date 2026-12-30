/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * dashboard (navigation): the Consent Management menu item stays the active
 * one on a consent's detail page, as it is on the consent list. The consent
 * record is created through filinq's standing-consent API (a publicationConsent
 * row); navigating to it is the journey.
 */

// @e2e openspec/specs/dashboard/spec.md#consent-detail-navigation-state

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from './spec-coverage/_helpers.ts'
import {
	API,
	createStandingConsent,
	harvestToken,
	jsonHeaders,
	TEST_PREFIX,
} from './workflows/_fixtures.ts'

/**
 * The app-navigation entries that are marked as the current one.
 *
 * @param page The page.
 * @return The labels of the active entries.
 */
async function activeEntries(page: Page): Promise<string[]> {
	const nav = page.locator('#app-navigation-vue, .app-navigation').first()
	await expect(nav).toBeVisible({ timeout: 30_000 })
	return nav
		.locator(
			'li.active, a.active, [aria-current="page"], .app-navigation-entry--active, .active',
		)
		.evaluateAll((els) =>
			Array.from(
				new Set(
					els
						.map((el) => (el.textContent || '').trim())
						.filter((text) => text !== ''),
				),
			),
		)
}

test.describe('Consent Management stays active on a consent detail', () => {
	let token = ''
	let consentId = ''

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		token = await harvestToken(page)
		consentId = await createStandingConsent(
			page.request,
			token,
			`${TEST_PREFIX} Mevrouw Visser`,
		)
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		const fresh = await harvestToken(page)
		await page.request
			.delete(`${API}/policy/standing-consents/${consentId}`, {
				headers: jsonHeaders(fresh),
			})
			.catch(() => null)
		await page.close()
	})

	test('the Consent Management item is active on the list and on the detail', async ({
		page,
	}) => {
		// Control: elsewhere in the app the item is not active, so the check
		// below reads the active state rather than any highlighted entry.
		await go(page, 'templates')
		await expect
			.poll(() => activeEntries(page), { timeout: 30_000 })
			.not.toHaveLength(0)
		expect(await activeEntries(page)).not.toContainEqual(
			expect.stringContaining('Consent Management'),
		)

		await go(page, 'consent')
		await expect
			.poll(() => activeEntries(page), { timeout: 30_000 })
			.toContainEqual(expect.stringContaining('Consent Management'))

		await go(page, `consent/${consentId}`)
		await expect(page).toHaveURL(new RegExp(`/consent/${consentId}`))
		await expect
			.poll(() => activeEntries(page), { timeout: 30_000 })
			.toContainEqual(expect.stringContaining('Consent Management'))
		const active = await activeEntries(page)
		expect(
			active.filter((label) => /Dashboard|Anonymi[sz]ation/.test(label)),
			'no other item is active',
		).toEqual([])
	})
})
