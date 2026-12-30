/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage tests — admin-settings / four eyes and signing.
 *
 * The Detection and anonymisation tab carries the four-eyes radio group; the
 * Signing tab carries the provider and default signature level selects. The
 * never-set default is asserted against a settings response without the key;
 * stored values are asserted by saving through the page and reading the
 * settings back from the API, then putting the stored values back.
 */

// @e2e openspec/specs/admin-settings/spec.md#a-fresh-install-requires-four-eyes-for-woo-cases
// @e2e openspec/specs/admin-settings/spec.md#the-administrator-switches-it-off
// @e2e openspec/specs/admin-settings/spec.md#configure-native-signing-provider
// @e2e openspec/specs/admin-settings/spec.md#configure-default-signature-level

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays, waitForNcContentReady } from './_helpers.ts'

const SETTINGS = '**/index.php/apps/filinq/api/settings?include=registers'
const SETTINGS_API = '/index.php/apps/filinq/api/settings'

/** Open an admin tab by its fragment and wait for one of its headings or labels. */
async function openTab(page: Page, tab: string, ready: RegExp): Promise<void> {
	await page.goto('/index.php/settings/admin/filinq#' + tab, {
		waitUntil: 'domcontentloaded',
	})
	await waitForNcContentReady(page)
	await dismissOverlays(page)
	await expect(page.getByText(ready).first()).toBeVisible({ timeout: 20_000 })
}

/** The four-eyes radio group. */
function fourEyes(page: Page) {
	const group = page
		.locator('.setting-item')
		.filter({ hasText: 'Four eyes when anonymising' })
	return {
		woo: group.getByRole('radio', { name: 'Only for Woo cases' }),
		always: group.getByRole('radio', { name: 'Always' }),
		off: group.getByRole('radio', { name: 'Off' }),
	}
}

/** The stored settings, as the API reads them. */
async function read(page: Page): Promise<Record<string, unknown>> {
	const res = await page.request.get(SETTINGS_API)
	expect(res.ok()).toBe(true)
	return res.json()
}

/** Write settings straight through the API (setup and restore). */
async function write(page: Page, data: Record<string, string>): Promise<void> {
	const token = await page.evaluate(
		() => document.head.getAttribute('data-requesttoken') ?? '',
	)
	const res = await page.request.post(SETTINGS_API, {
		headers: { requesttoken: token },
		data,
	})
	expect(res.ok(), 'writing ' + Object.keys(data).join(', ')).toBe(true)
}

/** Save through the page's Save All Settings button and wait for the POST. */
async function saveAll(page: Page): Promise<void> {
	const saved = page.waitForResponse(
		(r) =>
			r.url().endsWith('/apps/filinq/api/settings')
			&& r.request().method() === 'POST',
	)
	await page.getByRole('button', { name: 'Save All Settings' }).click()
	expect((await saved).ok()).toBe(true)
}

test.describe('admin-settings — four eyes', () => {
	test.setTimeout(120_000)

	test('an install that never set four eyes selects "Only for Woo cases"', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#a-fresh-install-requires-four-eyes-for-woo-cases
		await page.route(SETTINGS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			delete body.redaction_four_eyes
			await route.fulfill({ response, json: body })
		})
		await openTab(page, 'detection', /Four eyes when anonymising/)
		const r = fourEyes(page)
		await expect(r.woo).toBeChecked({ timeout: 30_000 })
		await expect(r.always).not.toBeChecked()
		await expect(r.off).not.toBeChecked()
	})

	test('picking "Off" and saving stores off', async ({ page }) => {
		// @e2e openspec/specs/admin-settings/spec.md#the-administrator-switches-it-off
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, { redaction_four_eyes: 'woo' })
			await openTab(page, 'detection', /Four eyes when anonymising/)
			const r = fourEyes(page)
			await expect(r.woo).toBeChecked({ timeout: 30_000 })
			// The radio's own label sits over the input; click through it.
			await r.off.click({ force: true })
			await expect(r.off).toBeChecked()
			await saveAll(page)
			expect((await read(page)).redaction_four_eyes).toBe('off')
		} finally {
			await write(page, {
				redaction_four_eyes: String(before.redaction_four_eyes || 'woo'),
			})
		}
	})
})

test.describe('admin-settings — signing', () => {
	test.setTimeout(120_000)

	test('choosing the native provider shows no extra fields and stores native', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#configure-native-signing-provider
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, { signing_provider: 'validsign' })
			await openTab(page, 'signing', /Signing Provider/)
			const provider = page.locator('#signing-provider')
			// The select shows its default until the stored settings arrive (slow on a cold server).
			await expect(provider).toHaveValue('validsign', { timeout: 30_000 })
			await provider.selectOption('native')
			await expect(provider).toHaveValue('native')
			// Native needs nothing more: no provider-specific field or warning.
			await expect(
				page.getByText('LibreSign certificate is qualified'),
			).toHaveCount(0)
			await expect(page.getByText(/LibreSign is chosen but/)).toHaveCount(0)
			await saveAll(page)
			expect((await read(page)).signing_provider).toBe('native')
		} finally {
			await write(page, {
				signing_provider: String(before.signing_provider || 'native'),
			})
		}
	})

	test('the chosen default signature level is stored', async ({ page }) => {
		// @e2e openspec/specs/admin-settings/spec.md#configure-default-signature-level
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, { signing_default_level: 'SES' })
			await openTab(page, 'signing', /Default Signature Level/)
			const level = page.locator('#signing-default-level')
			await expect(level).toHaveValue('SES', { timeout: 30_000 })
			await level.selectOption('AdES')
			await saveAll(page)
			expect((await read(page)).signing_default_level).toBe('AdES')

			// A reload reads the stored level back into the select.
			await openTab(page, 'signing', /Default Signature Level/)
			await expect(page.locator('#signing-default-level')).toHaveValue(
				'AdES',
				{ timeout: 30_000 },
			)
		} finally {
			await write(page, {
				signing_default_level: String(before.signing_default_level || 'SES'),
			})
		}
	})
})
