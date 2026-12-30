/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * ocr-document-scanning REQ-OCR (admin settings): the Documents tab of
 * filinq's admin page shows whether Tesseract is installed and, when it is,
 * its version. The expected answer is read from filinq's own settings API
 * (the same `ocrStatus` the page renders), so the test holds on a server with
 * or without Tesseract; on a server with it, the version must be on screen.
 */

// @e2e openspec/specs/ocr-document-scanning/spec.md#installation-status-in-admin-settings

import { expect, test } from '@playwright/test'
import { dismissOverlays, waitForNcContentReady } from './spec-coverage/_helpers.ts'
import { harvestToken, jsonHeaders } from './workflows/_fixtures.ts'

/** Filinq's admin settings page, on its Documents tab. */
const SETTINGS_PAGE = '/index.php/settings/admin/filinq#documents'

test('the Tesseract installation status and version are shown in the admin settings', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const res = await page.request.get('/index.php/apps/filinq/api/settings', {
		headers: jsonHeaders(token),
	})
	expect(res.status()).toBe(200)
	const status = (await res.json()).ocrStatus as {
		tesseractAvailable: boolean
		tesseractVersion: string | null
	}

	await page.goto(SETTINGS_PAGE, { waitUntil: 'domcontentloaded' })
	await waitForNcContentReady(page)
	await dismissOverlays(page)
	await expect(
		page.getByRole('heading', { name: 'OCR Document Scanning' }),
	).toBeVisible({ timeout: 30_000 })

	if (status.tesseractAvailable) {
		expect(status.tesseractVersion, 'the server names the version').toBeTruthy()
		await expect(
			page.getByText(`Tesseract OCR is installed: ${status.tesseractVersion}`),
		).toBeVisible()
		await expect(page.getByText(/Tesseract OCR is not installed/)).toHaveCount(0)
	} else {
		await expect(page.getByText(/Tesseract OCR is not installed/)).toBeVisible()
		await expect(page.getByText(/Tesseract OCR is installed:/)).toHaveCount(0)
	}
})
