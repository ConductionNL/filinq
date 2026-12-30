/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the grondslag picker of the "Publish always" rule
 * form. The options come from the grounds resolver (`GET /api/grounds`), show
 * the ground's code and name, store the code, and offer only citable grounds.
 *
 * Falsifiable by dropping the `citable === false` guard in
 * `src/services/bases.js#groundOption` (the article heading 5.1 appears), or by
 * changing `optionLabel` so the name is not shown.
 */

// @e2e openspec/specs/anonymization/spec.md#pickers-show-names-and-store-slugs

import { expect, test } from '@playwright/test'
import { go } from './_helpers.ts'

test.describe('anonymization: grondslag pickers read the resolver', () => {
	test('the picker shows each citable ground with its name and stores its code', async ({
		page,
	}) => {
		let chosen: unknown = null
		await page.route('**/apps/filinq/api/grounds', (route) =>
			route.fulfill({
				json: {
					source: 'test',
					grounds: [
						{
							id: 'g1',
							code: '5.1',
							label: 'Uitzonderingen',
							citable: false,
						},
						{
							id: 'g2',
							code: '5.1.2.e',
							label: 'Persoonlijke levenssfeer',
							citable: true,
						},
						{
							id: 'g3',
							code: '5.1.2.i',
							label: 'Goed functioneren bestuursorgaan',
							citable: true,
						},
					],
				},
			}),
		)
		await page.route('**/api/policy/standing-consents', async (route) => {
			if (route.request().method() === 'POST') {
				chosen = route.request().postDataJSON()
				await route.fulfill({
					status: 201,
					json: { id: 'x', ...(chosen as object) },
				})
				return
			}
			await route.continue()
		})

		await go(page, 'policy/standing-consents')
		await page
			.getByRole('button', { name: /^(Add|New|Create)/i })
			.first()
			.click()

		const picker = page.locator('[data-testid="policy-rule-bases"]')
		await expect(picker).toBeVisible()
		await picker.click()

		const options = page.getByRole('option')
		await expect(
			options.filter({ hasText: '5.1.2.e — Persoonlijke levenssfeer' }),
		).toBeVisible()
		await expect(
			options.filter({
				hasText: '5.1.2.i — Goed functioneren bestuursorgaan',
			}),
		).toBeVisible()
		// The article heading is not a ground a redaction can cite.
		await expect(options.filter({ hasText: 'Uitzonderingen' })).toHaveCount(0)

		await options.filter({ hasText: '5.1.2.e' }).click()
		await expect(picker).toContainText('5.1.2.e')
	})
})
