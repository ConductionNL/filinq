/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: upload-dropzone-keyboard-access. The anonymisation
 * widget's drop zone must be operable without a pointer: Tab reaches a real
 * button, and Enter or Space opens the native file picker.
 */

// @e2e openspec/specs/upload-dropzone-keyboard-access/spec.md#keyboard-only-user-opens-the-file-picker

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from './_helpers.ts'

/**
 * Tab from the top of the page until the drop zone's trigger has focus.
 *
 * @param page The page.
 */
async function tabToTrigger(page: Page): Promise<void> {
	const trigger = page
		.locator('.anonymization-widget .drop-zone button.fake-button')
		.first()
	await expect(trigger).toBeVisible()
	const focused = () =>
		trigger.evaluate((el) => el === document.activeElement).catch(() => false)
	// The page keeps loading (recent documents) and may re-render the widget, which drops
	// focus; accept the focus only once it has survived a short settle.
	for (let attempt = 0; attempt < 5; attempt++) {
		await page.locator('body').click({ position: { x: 1, y: 1 } })
		for (let i = 0; i < 80 && !(await focused()); i++) {
			await page.keyboard.press('Tab')
		}
		await page.waitForTimeout(1500)
		if (await focused()) {
			return
		}
	}
	throw new Error('Tab never reached a stable upload trigger')
}

/**
 * Press a key on the focused trigger and return the file chooser it opened. A
 * late re-render of the widget can swallow one press, so focus is re-acquired
 * and the press repeated (at most three times).
 *
 * @param page The page.
 * @param key  The key to press.
 * @return Whether the chooser accepts several files.
 */
async function pressOpensPicker(page: Page, key: string): Promise<boolean> {
	for (let attempt = 0; attempt < 3; attempt++) {
		await tabToTrigger(page)
		const chooser = page.waitForEvent('filechooser', { timeout: 5_000 })
		await page.keyboard.press(key)
		try {
			return (await chooser).isMultiple()
		} catch {
			// press swallowed: try again
		}
	}
	throw new Error(`${key} never opened the file picker`)
}

test.describe('upload-dropzone-keyboard-access: the anonymisation widget', () => {
	test.beforeEach(async ({ page }) => {
		await go(page, '')
		await expect(page.locator('.anonymization-widget .drop-zone')).toBeVisible()
	})

	test('Tab reaches a real button, and Enter opens the file picker', async ({
		page,
	}) => {
		await tabToTrigger(page)
		expect(await page.evaluate(() => document.activeElement?.tagName)).toBe(
			'BUTTON',
		)
		await expect(
			page.locator('.drop-zone input[type="file"]').first(),
		).toBeHidden()
		expect(await pressOpensPicker(page, 'Enter')).toBe(true)
	})

	test('Space opens the file picker too', async ({ page }) => {
		expect(await pressOpensPicker(page, 'Space')).toBe(true)
	})
})
