/*
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * print-preview REQ-PRINT-03: the PrintPreview page (/print-preview/<id>)
 * shows the template's rendered HTML in a sandboxed iframe, its Print button
 * calls print() on the iframe's window, and Download PDF/A downloads the PDF
 * that /api/print/pdf-a answers. The template is created through filinq's
 * templates API. The iframe's print() is replaced by a recorder before the
 * click, because a headless browser has no print dialog to observe.
 */

// @e2e openspec/specs/print-preview/spec.md#render-preview-and-trigger-print
// @e2e openspec/specs/print-preview/spec.md#download-pdf-a-from-component

import { expect, test } from '@playwright/test'
import { readFileSync } from 'node:fs'
import { go } from './spec-coverage/_helpers.ts'
import {
	cleanupTemplates,
	createTemplate,
	harvestToken,
} from './workflows/_fixtures.ts'

test.describe('The PrintPreview page', () => {
	let templateId = ''

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		const token = await harvestToken(page)
		templateId = (
			await createTemplate(page.request, token, {
				content: '<h1>Afdrukvoorbeeld</h1><p>Besluit op uw aanvraag.</p>',
			})
		).id
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await cleanupTemplates(page.request, await harvestToken(page))
		await page.close()
	})

	test('the preview renders in a sandboxed iframe and Print prints the iframe', async ({
		page,
	}) => {
		const previewCall = page.waitForResponse(
			(r) =>
				r.url().includes('/api/print/preview')
				&& r.request().method() === 'POST',
		)
		await go(page, `print-preview/${templateId}`)
		expect((await previewCall).status()).toBe(200)

		const iframe = page.locator('iframe.print-preview__iframe')
		await expect(iframe).toHaveAttribute('sandbox', 'allow-same-origin')
		const frame = page.frameLocator('iframe.print-preview__iframe')
		await expect(frame.locator('h1')).toHaveText('Afdrukvoorbeeld')
		await expect(frame.locator('body')).toContainText('Besluit op uw aanvraag.')

		await iframe.evaluate((el: HTMLIFrameElement) => {
			const win = el.contentWindow as Window & { printed?: number }
			win.printed = 0
			win.print = () => {
				win.printed = (win.printed ?? 0) + 1
			}
		})
		await page.getByRole('button', { name: 'Print', exact: true }).click()
		await expect
			.poll(() =>
				iframe.evaluate(
					(el: HTMLIFrameElement) =>
						(el.contentWindow as Window & { printed?: number }).printed,
				),
			)
			.toBe(1)
	})

	test('Download PDF/A calls /api/print/pdf-a and downloads the PDF', async ({
		page,
	}) => {
		await go(page, `print-preview/${templateId}`)
		await expect(
			page.frameLocator('iframe.print-preview__iframe').locator('h1'),
		).toHaveText('Afdrukvoorbeeld')

		const pdfCall = page.waitForResponse(
			(r) =>
				r.url().includes('/api/print/pdf-a')
				&& r.request().method() === 'POST',
		)
		const download = page.waitForEvent('download')
		await page.getByRole('button', { name: /Download PDF\/A/ }).click()
		expect((await pdfCall).status()).toBe(200)
		const file = await download
		expect(file.suggestedFilename()).toMatch(/\.pdf$/)
		const bytes = readFileSync((await file.path()) as string)
		expect(bytes.subarray(0, 5).toString('latin1')).toBe('%PDF-')
	})
})
