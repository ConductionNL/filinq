/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * admin-settings-tabs (hydra fleet change, board FqInstellingen): the admin
 * page is one shell with seven tabs, the open tab in the fragment, one tab
 * mounted at a time.
 *
 * Locale: the assertions accept the English and the Dutch strings.
 *
 * Not run in the change that wrote it: the live pass runs it.
 */

// @e2e openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#a-fragment-opens-its-tab
// @e2e openspec/changes/admin-settings-tabs/specs/admin-settings/spec.md#choosing-a-tab-writes-the-fragment

import { expect, test } from '@playwright/test'
import { dismissOverlays, waitForNcContentReady } from './spec-coverage/_helpers.ts'

/** Filinq's admin settings page. */
const SETTINGS_PAGE = '/index.php/settings/admin/filinq'

test.describe('admin settings tabs', () => {
	test('a fragment opens its tab and only that tab is mounted', async ({ page }) => {
		await page.goto(SETTINGS_PAGE + '#signing', { waitUntil: 'domcontentloaded' })
		await waitForNcContentReady(page)
		await dismissOverlays(page)

		await expect(page.getByRole('tab', { name: /^(Signing|Ondertekenen)$/ })).toHaveAttribute('aria-selected', 'true', { timeout: 30_000 })
		await expect(page.getByRole('heading', { name: /^(Digital Signing|Digitaal ondertekenen)$/i })).toBeVisible()
		await expect(page.getByRole('heading', { name: /^(Data Storage|Gegevensopslag)$/i })).toHaveCount(0)
	})

	test('choosing a tab writes the fragment and names it in the path', async ({ page }) => {
		await page.goto(SETTINGS_PAGE, { waitUntil: 'domcontentloaded' })
		await waitForNcContentReady(page)
		await dismissOverlays(page)

		await page.getByRole('tab', { name: /^(Mail|Post)$/ }).click()
		await expect(page).toHaveURL(/#mail$/)
		await expect(page.getByTestId('cn-admin-settings-breadcrumbs')).toContainText(/Mail|Post/)
	})
})
