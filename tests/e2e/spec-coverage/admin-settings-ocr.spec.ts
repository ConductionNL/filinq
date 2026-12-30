/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage tests — admin-settings / OCR section.
 *
 * The Documents tab of the admin page carries the OCR Document Scanning
 * section: the enable switch, the four language checkboxes and the DPI input.
 * Defaults are asserted against a settings response with no OCR keys (a
 * never-configured instance); the stored values are asserted by saving
 * through the page and reading the settings back from the API, then putting
 * the stored values back.
 */

// @e2e openspec/specs/admin-settings/spec.md#ocr-toggle-displayed-in-admin-settings
// @e2e openspec/specs/admin-settings/spec.md#ocr-enabled-by-default
// @e2e openspec/specs/admin-settings/spec.md#ocr-disabled-via-toggle
// @e2e openspec/specs/admin-settings/spec.md#language-selection-in-admin-settings
// @e2e openspec/specs/admin-settings/spec.md#language-configuration-stored
// @e2e openspec/specs/admin-settings/spec.md#default-language-selection
// @e2e openspec/specs/admin-settings/spec.md#dpi-input-in-admin-settings
// @e2e openspec/specs/admin-settings/spec.md#dpi-value-range
// @e2e openspec/specs/admin-settings/spec.md#dpi-stored-in-config
// @e2e openspec/specs/admin-settings/spec.md#tesseract-installed
// @e2e openspec/specs/admin-settings/spec.md#tesseract-not-installed

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays, waitForNcContentReady } from './_helpers.ts'

const SETTINGS = '**/index.php/apps/filinq/api/settings?include=registers'
const SETTINGS_API = '/index.php/apps/filinq/api/settings'

/** Open the Documents tab and wait for the OCR section. */
async function openOcr(page: Page): Promise<void> {
	await page.goto('/index.php/settings/admin/filinq#documents', {
		waitUntil: 'domcontentloaded',
	})
	await waitForNcContentReady(page)
	await dismissOverlays(page)
	await expect(
		page.getByRole('heading', { name: 'OCR Document Scanning' }),
	).toBeVisible({ timeout: 20_000 })
}

/** The OCR section's controls. */
function controls(page: Page) {
	return {
		enable: page.getByRole('switch', { name: 'Enable OCR', exact: true }),
		nld: page.getByRole('checkbox', { name: 'Dutch (nld)' }),
		eng: page.getByRole('checkbox', { name: 'English (eng)' }),
		deu: page.getByRole('checkbox', { name: 'German (deu)' }),
		fra: page.getByRole('checkbox', { name: 'French (fra)' }),
		dpi: page.locator('#ocr-dpi'),
	}
}

test.describe('admin-settings — OCR section', () => {
	test.setTimeout(120_000)

	test('a never-configured instance shows OCR on, Dutch + English and 300 DPI', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#ocr-toggle-displayed-in-admin-settings
		// @e2e openspec/specs/admin-settings/spec.md#ocr-enabled-by-default
		// @e2e openspec/specs/admin-settings/spec.md#language-selection-in-admin-settings
		// @e2e openspec/specs/admin-settings/spec.md#default-language-selection
		// @e2e openspec/specs/admin-settings/spec.md#dpi-input-in-admin-settings
		await page.route(SETTINGS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			for (const key of ['ocr_enabled', 'ocr_languages', 'ocr_dpi']) {
				delete body[key]
			}
			await route.fulfill({ response, json: body })
		})
		await openOcr(page)
		const c = controls(page)

		await expect(c.enable).toBeChecked()
		await expect(c.nld).toBeChecked()
		await expect(c.eng).toBeChecked()
		await expect(c.deu).not.toBeChecked()
		await expect(c.fra).not.toBeChecked()
		await expect(c.dpi).toHaveValue('300')
	})

	test('the DPI input only accepts 72 to 600', async ({ page }) => {
		// @e2e openspec/specs/admin-settings/spec.md#dpi-value-range
		await openOcr(page)
		const dpi = controls(page).dpi
		const valid = () => dpi.evaluate((el: HTMLInputElement) => el.validity.valid)

		await dpi.fill('72')
		expect(await valid()).toBe(true)
		await dpi.fill('600')
		expect(await valid()).toBe(true)
		await dpi.fill('71')
		expect(await valid()).toBe(false)
		await dpi.fill('601')
		expect(await valid()).toBe(false)
	})

	test('OCR off, Dutch + English and 400 DPI are stored when saved', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#ocr-disabled-via-toggle
		// @e2e openspec/specs/admin-settings/spec.md#language-configuration-stored
		// @e2e openspec/specs/admin-settings/spec.md#dpi-stored-in-config
		const read = async () => {
			const res = await page.request.get(SETTINGS_API)
			expect(res.ok()).toBe(true)
			return res.json()
		}
		const before = await read()
		try {
			await openOcr(page)
			const c = controls(page)

			// Dutch + English only, OCR off, 400 DPI.
			await c.deu.uncheck()
			await c.fra.uncheck()
			await c.nld.check()
			await c.eng.check()
			// The switch's own label sits over the input; click through it.
			if (await c.enable.isChecked()) {
				await c.enable.click({ force: true })
			}
			await expect(c.enable).not.toBeChecked()
			await c.dpi.fill('400')

			const saved = page.waitForResponse(
				(r) =>
					r.url().endsWith('/apps/filinq/api/settings')
					&& r.request().method() === 'POST',
			)
			await page.getByRole('button', { name: 'Save All Settings' }).click()
			expect((await saved).ok()).toBe(true)

			const after = await read()
			expect(String(after.ocr_languages)).toBe('nld+eng')
			expect(String(after.ocr_dpi)).toBe('400')
			expect([false, 0, '0']).toContain(after.ocr_enabled)
		} finally {
			// Put the stored OCR values back so the instance is as found.
			const token = await page.evaluate(
				() => document.head.getAttribute('data-requesttoken') ?? '',
			)
			const restored = await page.request.post(SETTINGS_API, {
				headers: { requesttoken: token },
				data: {
					ocr_enabled:
						before.ocr_enabled === false || before.ocr_enabled === '0'
							? '0'
							: '1',
					ocr_languages: before.ocr_languages || 'nld+eng',
					ocr_dpi: String(before.ocr_dpi ?? 300),
				},
			})
			expect(restored.ok(), 'restoring the OCR settings').toBe(true)
		}
	})
	test('an installed Tesseract shows a success note with its version', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#tesseract-installed
		await page.route(SETTINGS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			body.ocrStatus = {
				tesseractAvailable: true,
				tesseractVersion: 'tesseract 5.3.0',
			}
			await route.fulfill({ response, json: body })
		})
		await openOcr(page)
		await expect(
			page.getByText('Tesseract OCR is installed: tesseract 5.3.0'),
		).toBeVisible()
		await expect(page.getByText(/Tesseract OCR is not installed/)).toHaveCount(0)
	})

	test('a missing Tesseract shows a warning that it must be installed', async ({
		page,
	}) => {
		// @e2e openspec/specs/admin-settings/spec.md#tesseract-not-installed
		await page.route(SETTINGS, async (route) => {
			const response = await route.fetch()
			const body = await response.json()
			body.ocrStatus = { tesseractAvailable: false, tesseractVersion: null }
			await route.fulfill({ response, json: body })
		})
		await openOcr(page)
		await expect(
			page.getByText(/Tesseract OCR is not installed\. Install tesseract-ocr/),
		).toBeVisible()
		await expect(page.getByText(/Tesseract OCR is installed/)).toHaveCount(0)
	})
})
