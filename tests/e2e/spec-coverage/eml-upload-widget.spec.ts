/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the anonymisation upload widget and .eml files
 * (openspec/specs/eml-preview/spec.md, the two upload-widget scenarios) and
 * the admin settings page's fallback tab
 * (openspec/specs/admin-settings/spec.md, an unknown fragment).
 *
 * Each test drives the real widget / page and asserts what the user sees.
 */

// @e2e openspec/specs/eml-preview/spec.md#an-eml-file-is-accepted-by-the-upload-widget
// @e2e openspec/specs/eml-preview/spec.md#unsupported-formats-are-still-rejected
// @e2e openspec/specs/admin-settings/spec.md#an-unknown-fragment-opens-general

import type { Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays, go, waitForNcContentReady } from './_helpers.ts'

/** Path suffix of the widget's upload endpoint. */
const UPLOAD_PATH = '/apps/filinq/api/anonymization/upload'

/** A tiny RFC 822 message. */
const EML =
	'From: a@example.org\r\nTo: b@example.org\r\nSubject: Test\r\n\r\nGeachte heer Jansen.\r\n'

/**
 * Record every request to the widget's upload endpoint.
 *
 * @param page The page.
 * @return The live list of recorded requests.
 */
function recordUploads(page: Page): Request[] {
	const uploads: Request[] = []
	page.on('request', (req) => {
		if (
			req.method() === 'POST'
			&& new URL(req.url()).pathname.endsWith(UPLOAD_PATH)
		) {
			uploads.push(req)
		}
	})
	return uploads
}

/**
 * Drop files on the widget's drop zone the way a browser drag does.
 *
 * @param page  The page.
 * @param files Name, MIME type and text of each file.
 */
async function dropFiles(
	page: Page,
	files: Array<{ name: string; type: string; body: string }>,
): Promise<void> {
	await page
		.locator('.anonymization-widget .drop-zone')
		.first()
		.evaluate((zone, list) => {
			const transfer = new DataTransfer()
			for (const f of list) {
				transfer.items.add(new File([f.body], f.name, { type: f.type }))
			}
			zone.dispatchEvent(
				new DragEvent('drop', {
					dataTransfer: transfer,
					bubbles: true,
					cancelable: true,
				}),
			)
		}, files)
}

/**
 * The upload dialog.
 *
 * @param page The page.
 * @return The dialog.
 */
function uploadDialog(page: Page) {
	return page
		.getByRole('dialog')
		.filter({ hasText: /Continue to anonymization|Doorgaan naar anonimisering/ })
}

test.describe('eml-preview: the upload widget', () => {
	test.beforeEach(async ({ page }) => {
		await go(page, '')
		await expect(page.locator('.anonymization-widget .drop-zone')).toBeVisible()
	})

	test('an .eml file is accepted: no skip message, it waits in the upload dialog', async ({
		page,
	}) => {
		const uploads = recordUploads(page)

		await dropFiles(page, [
			{ name: 'brief.eml', type: 'message/rfc822', body: EML },
		])

		await expect(uploadDialog(page)).toBeVisible()
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'brief.eml',
		)
		await expect(
			page.locator('span').filter({ hasText: /Skipped:|Overgeslagen:/ }),
		).toHaveCount(0)
		expect(
			uploads,
			'nothing is uploaded before the dialog is confirmed',
		).toHaveLength(0)
	})

	test('an .eml file without a MIME type is still accepted by its extension', async ({
		page,
	}) => {
		await dropFiles(page, [{ name: 'zonder-mime.eml', type: '', body: EML }])

		await expect(uploadDialog(page)).toBeVisible()
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'zonder-mime.eml',
		)
	})

	test('a format that is neither a document nor an .eml is still rejected', async ({
		page,
	}) => {
		const uploads = recordUploads(page)

		await dropFiles(page, [
			{ name: 'brief.msg', type: 'application/vnd.ms-outlook', body: 'x' },
		])

		const skipped = page
			.locator('span')
			.filter({ hasText: /Skipped:|Overgeslagen:/ })
		await expect(skipped).toBeVisible()
		await expect(skipped).toContainText('brief.msg')
		await expect(uploadDialog(page)).toHaveCount(0)
		expect(uploads).toHaveLength(0)
	})
})

test.describe('admin-settings: an unknown fragment', () => {
	test('opens General', async ({ page }) => {
		await page.goto('/index.php/settings/admin/filinq#nonsense', {
			waitUntil: 'domcontentloaded',
		})
		await waitForNcContentReady(page)
		await dismissOverlays(page)

		await expect(
			page.getByRole('tab', { name: /^(General|Algemeen)$/ }),
		).toHaveAttribute('aria-selected', 'true', { timeout: 30_000 })
	})
})
