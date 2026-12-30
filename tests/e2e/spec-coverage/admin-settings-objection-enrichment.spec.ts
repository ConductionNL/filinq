/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage tests — admin-settings / objection period and
 * metadata enrichment toggles.
 *
 * The objection period is a number field on the Detection tab, the three
 * enrichment switches sit on the Documents tab. Stored values are asserted by
 * saving through the page and reading the settings back from the API, then
 * putting the stored values back.
 */

// @e2e openspec/specs/admin-settings/spec.md#adjust-objection-period-to-42-days
// @e2e openspec/specs/admin-settings/spec.md#objection-period-below-minimum
// @e2e openspec/specs/admin-settings/spec.md#disable-keyword-extraction
// @e2e openspec/specs/admin-settings/spec.md#all-enrichment-features-enabled-by-default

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

/** One of the enrichment switches on the Documents tab. */
function enrichment(page: Page, name: string) {
	return page.getByRole('switch', { name })
}

test.describe('admin-settings — WOO objection period', () => {
	test.setTimeout(120_000)

	test('changing the objection period to 42 days and saving stores 42', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#adjust-objection-period-to-42-days
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, { publication_objection_period_days: '28' })
			await openTab(page, 'detection', /Objection Period \(days\)/)
			const field = page.locator('#objection-period')
			await expect(field).toHaveValue('28', { timeout: 30_000 })
			await field.fill('42')
			await expect(field).toHaveValue('42')
			await saveAll(page)
			expect(
				String((await read(page)).publication_objection_period_days),
			).toBe('42')
		} finally {
			await write(page, {
				publication_objection_period_days: String(
					before.publication_objection_period_days ?? '28',
				),
			})
		}
	})

	test('14 days is accepted and the field points at the 4-week WOO minimum', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#objection-period-below-minimum
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, { publication_objection_period_days: '28' })
			await openTab(page, 'detection', /Objection Period \(days\)/)
			const field = page.locator('#objection-period')
			await expect(field).toHaveValue('28', { timeout: 30_000 })
			// The warning is the text beside the field: it names the WOO minimum.
			await expect(
				page.getByText(/Wet Open Overheid: minimum 4 weeks/),
			).toBeVisible()
			await field.fill('14')
			await expect(field).toHaveValue('14')
			// The 1-365 range is the input's, so 14 is a valid value, not an error.
			await expect(field).toHaveAttribute('min', '1')
			await expect(field).toHaveAttribute('max', '365')
			expect(
				await field.evaluate((el: HTMLInputElement) => el.validity.valid),
			).toBe(true)
			await saveAll(page)
			expect(
				String((await read(page)).publication_objection_period_days),
			).toBe('14')
		} finally {
			await write(page, {
				publication_objection_period_days: String(
					before.publication_objection_period_days ?? '28',
				),
			})
		}
	})
})

test.describe('admin-settings — metadata enrichment toggles', () => {
	test.setTimeout(120_000)

	test('a settings response without the toggles shows all three switches on', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#all-enrichment-features-enabled-by-default
		await page.route(SETTINGS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			delete body.enable_language_detection
			delete body.enable_keyword_extraction
			delete body.enable_topic_classification
			await route.fulfill({ response, json: body })
		})
		await openTab(page, 'documents', /Metadata Enrichment/)
		await expect(enrichment(page, 'Language Detection')).toBeChecked({
			timeout: 30_000,
		})
		await expect(enrichment(page, 'Keyword Extraction')).toBeChecked()
		await expect(enrichment(page, 'Topic Classification')).toBeChecked()
	})

	test('switching keyword extraction off and saving stores 0 and leaves the other two on', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#disable-keyword-extraction
		await page.goto('/index.php/settings/admin/filinq', {
			waitUntil: 'domcontentloaded',
		})
		const before = await read(page)
		try {
			await write(page, {
				enable_language_detection: '1',
				enable_keyword_extraction: '1',
				enable_topic_classification: '1',
			})
			await openTab(page, 'documents', /Metadata Enrichment/)
			const keywords = enrichment(page, 'Keyword Extraction')
			await expect(keywords).toBeChecked({ timeout: 30_000 })
			await keywords.click({ force: true })
			await expect(keywords).not.toBeChecked()
			await saveAll(page)
			const after = await read(page)
			expect(String(after.enable_keyword_extraction)).toMatch(/^(0|false)$/)
			expect(String(after.enable_language_detection)).toMatch(/^(1|true)$/)
			expect(String(after.enable_topic_classification)).toMatch(/^(1|true)$/)
		} finally {
			await write(page, {
				enable_language_detection: boolStr(before.enable_language_detection),
				enable_keyword_extraction: boolStr(before.enable_keyword_extraction),
				enable_topic_classification: boolStr(
					before.enable_topic_classification,
				),
			})
		}
	})
})

/** A stored toggle back as the "1" / "0" the settings API takes (unset means on). */
function boolStr(v: unknown): string {
	return v === false || v === '0' || v === 0 || v === 'false' ? '0' : '1'
}
