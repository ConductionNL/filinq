/*
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: upload drop-zones expose a keyboard-operable
 * trigger (openspec/specs/upload-dropzone-keyboard-access/spec.md).
 *
 * The anonymisation widget on the Filinq dashboard is driven with the
 * keyboard only: Tab until the upload trigger has focus, then Enter or Space
 * must open the native file picker (Playwright reports it as a `filechooser`).
 */

// @e2e openspec/specs/upload-dropzone-keyboard-access/spec.md#keyboard-only-user-opens-the-file-picker

import { expect, test } from '@playwright/test'
import { go } from './_helpers.ts'

const TRIGGER = '.anonymization-widget .drop-zone button.fake-button'

test.describe('upload-dropzone-keyboard-access: the widget upload trigger', () => {
	test.beforeEach(async ({ page }) => {
		await go(page, '')
		await expect(page.locator('.anonymization-widget .drop-zone')).toBeVisible()
	})

	/**
	 * Tab through the page until the upload trigger has focus.
	 *
	 * @param page The page.
	 */
	async function tabToTrigger(page: import('@playwright/test').Page): Promise<void> {
		// Start from the top of the document so the count of Tab presses is bounded.
		await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
		for (let i = 0; i < 80; i++) {
			await page.keyboard.press('Tab')
			const onTrigger = await page.evaluate((sel) => document.activeElement === document.querySelector(sel), TRIGGER)
			if (onTrigger) return
		}
		throw new Error('Tab never reached the upload trigger')
	}

	test('Tab reaches a real button that is not the hidden input, and Enter opens the file picker', async ({ page }) => {
		await tabToTrigger(page)

		const focused = await page.evaluate(() => {
			const el = document.activeElement as HTMLElement
			return { tag: el.tagName, type: el.getAttribute('type'), hidden: getComputedStyle(el).display === 'none' }
		})
		expect(focused).toEqual({ tag: 'BUTTON', type: 'button', hidden: false })

		const chooser = page.waitForEvent('filechooser', { timeout: 10_000 })
		await page.keyboard.press('Enter')
		expect((await chooser).isMultiple()).toBe(true)
	})

	test('Space on the focused trigger opens the file picker too', async ({ page }) => {
		await tabToTrigger(page)

		const chooser = page.waitForEvent('filechooser', { timeout: 10_000 })
		await page.keyboard.press('Space')
		await chooser
	})
})
