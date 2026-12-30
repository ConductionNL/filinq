/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * eml-preview: an .eml opened from My Documents in filinq's file viewer is
 * shown as the PDF the server renders at /api/anonymization/eml-preview/<id>,
 * not as the "cannot be previewed" fallback. The mail is put in the user's
 * DocuDesk folder over WebDAV; opening it is the journey.
 */

// @e2e openspec/specs/eml-preview/spec.md#opening-an-eml-shows-the-rendered-preview

import { expect, test } from '@playwright/test'
import { go } from './spec-coverage/_helpers.ts'
import {
	createDavFile,
	createDavFolder,
	deleteDavPath,
	harvestToken,
	TEST_PREFIX,
} from './workflows/_fixtures.ts'

const FOLDER = 'DocuDesk'
const FILE = `${TEST_PREFIX}-bericht.eml`

const MAIL = [
	'From: Jan Jansen <jan@voorbeeld.nl>',
	'To: Gemeente <post@gemeente.example>',
	`Subject: ${TEST_PREFIX} bezwaar`,
	'Date: Sun, 20 Dec 2026 09:00:00 +0000',
	'MIME-Version: 1.0',
	'Content-Type: text/plain; charset=utf-8',
	'',
	'Geachte heer, mevrouw, hierbij maak ik bezwaar.',
	'',
].join('\r\n')

test.afterAll(async ({ request }) => {
	await deleteDavPath(request, '', `${FOLDER}/${FILE}`)
})

test('opening an .eml shows the server-rendered PDF preview', async ({ page }) => {
	const token = await harvestToken(page)
	expect([201, 405]).toContain(await createDavFolder(page.request, token, FOLDER))
	const seeded = await createDavFile(
		page.request,
		token,
		`${FOLDER}/${FILE}`,
		MAIL,
	)
	expect(seeded.status).toBeLessThan(300)

	await go(page, 'my-documents')
	const row = page
		.locator('tr')
		.filter({ hasText: FILE.replace(/\.eml$/, '') })
		.first()
	await expect(row).toBeVisible({ timeout: 30_000 })

	const preview = page.waitForResponse((r) =>
		r.url().includes('/api/anonymization/eml-preview/'),
	)
	await row.click()
	const answer = await preview
	expect(answer.status()).toBe(200)
	expect(answer.headers()['content-type']).toContain('application/pdf')

	const viewer = page.locator('.file-viewer-page')
	await expect(viewer).toBeVisible()
	await expect(viewer.locator('canvas').first()).toBeVisible({ timeout: 30_000 })
	await expect(page.getByText('This file type cannot be previewed.')).toHaveCount(
		0,
	)
})
