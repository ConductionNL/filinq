/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * document-signing, "View signing request status": the detail page of a
 * request shows the request status, signature level, mode, provider and one
 * row per signer with that signer's own state; a second request with another
 * mode shows its own values (so the page is not a static template).
 */

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from './spec-coverage/_helpers.ts'
import {
	createDavFile,
	createDavFolder,
	deleteDavPath,
	harvestToken,
	TEST_PREFIX,
} from './workflows/_fixtures.ts'

const FOLDER = `${TEST_PREFIX}-status-detail`
const DOC = `${TEST_PREFIX}-status-doc`

/**
 * Create a one-signer request on the form and return its id.
 *
 * @param page   The page.
 * @param fileId The document's file id.
 * @param mode   The signing mode option value.
 * @param signer The signer's display name.
 * @return The request id.
 */
async function create(
	page: Page,
	fileId: string,
	mode: string,
	signer: string,
): Promise<string> {
	await go(page, 'signing/new')
	await page.locator('#signing-request-document-file-id').fill(fileId)
	await page.locator('#signing-request-document-name').fill(`${DOC}-${mode}.txt`)
	await page
		.locator('.form-group')
		.filter({ hasText: 'Signing Mode' })
		.locator('select')
		.selectOption(mode)
	await page.locator('#signer-0-name').fill(signer)
	await page.locator('#signer-0-user').fill('admin')
	const created = page.waitForResponse(
		(res) =>
			res.url().endsWith('/api/signing/requests')
			&& res.request().method() === 'POST',
	)
	await page.getByRole('button', { name: 'Create Signing Request' }).click()
	const response = await created
	expect(response.status(), await response.text()).toBe(201)
	return String((await response.json()).id)
}

test.describe('View signing request status', () => {
	test.setTimeout(120_000)
	let token = ''
	let fileId = ''

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await page.goto('/index.php/apps/filinq/')
		token = await harvestToken(page)
		expect(await createDavFolder(page.request, token, FOLDER)).toBeLessThan(300)
		const seeded = await createDavFile(
			page.request,
			token,
			`${FOLDER}/${DOC}.txt`,
			'Status detail document.',
		)
		expect(seeded.status).toBeLessThan(300)
		fileId = seeded.fileId
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await page.goto('/index.php/apps/filinq/')
		await deleteDavPath(page.request, await harvestToken(page), FOLDER)
		await page.close()
	})

	// @e2e openspec/specs/document-signing/spec.md#view-signing-request-status
	test('the detail page shows status, level, mode, provider and the signer row of each request', async ({
		page,
	}) => {
		const parallelId = await create(page, fileId, 'parallel', 'Parallel Signer')
		await go(page, `signing/${parallelId}`)
		await expect(page.getByRole('heading', { name: `${DOC}.txt` })).toBeVisible({
			timeout: 30000,
		})
		const grid = page.locator('.detail-grid')
		await expect(grid).toContainText('Status: PENDING')
		await expect(grid).toContainText('Mode: parallel')
		await expect(grid).toContainText('Level: SES')
		await expect(grid).toContainText('Provider: native')
		const row = page
			.locator('tbody tr')
			.filter({ hasText: 'Parallel Signer' })
			.first()
		await expect(row).toContainText('Waiting')

		const sequentialId = await create(
			page,
			fileId,
			'sequential',
			'Sequential Signer',
		)
		await go(page, `signing/${sequentialId}`)
		await expect(page.getByRole('heading', { name: `${DOC}.txt` })).toBeVisible({
			timeout: 30000,
		})
		await expect(page.locator('.detail-grid')).toContainText('Mode: sequential')
		await expect(page.locator('.detail-grid')).not.toContainText(
			'Mode: parallel',
		)
	})
})
