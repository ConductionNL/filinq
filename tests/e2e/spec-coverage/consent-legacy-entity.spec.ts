/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: consent-management, a legacy consent record
 * that has only free text and no linked contact.
 *
 * The record is answered by a route handler, so the page shows what the
 * server would return for such a record.
 */

// @e2e openspec/specs/consent-management/spec.md#legacy-free-text-entity-remains-valid-as-fallback

import { expect, test } from '@playwright/test'
import { go } from './_helpers.ts'

test.describe('consent-management legacy entity', () => {
	test('entityText is the display label and the contact fields stay the channel', async ({
		page,
	}) => {
		// @e2e openspec/specs/consent-management/spec.md#legacy-free-text-entity-remains-valid-as-fallback
		await page.route('**/apps/filinq/api/consents/consent-legacy', (route) =>
			route.fulfill({
				json: {
					id: 'consent-legacy',
					uuid: 'consent-legacy',
					entityText: 'Jan de Vries',
					entityType: 'PERSON',
					contactEmail: 'jan@example.org',
					contactAddress: 'Dorpsstraat 1, Utrecht',
					consentStatus: 'pending',
				},
			}),
		)

		await go(page, 'consent/consent-legacy')

		await expect(
			page.getByRole('heading', { name: 'Jan de Vries' }).first(),
		).toBeVisible()
		const table = page.locator('.detail-table').first()
		await expect(table.getByRole('row', { name: /Entity Text/ })).toContainText(
			'Jan de Vries',
		)
		await expect(
			table.getByRole('row', { name: /Contact Email/ }),
		).toContainText('jan@example.org')
		await expect(
			table.getByRole('row', { name: /Contact Address/ }),
		).toContainText('Dorpsstraat 1, Utrecht')
	})
})
