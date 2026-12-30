/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * generation-drafts (generate-draft-and-attended-edit REQ-GDA-001, -002,
 * -003, -005): a clerk on Letters & correspondence opens a letter for
 * editing instead of downloading it, changes it on /drafts/<id>, finishes it
 * (the PDF downloads and the correspondence log names the clerk and the
 * draft), finds it again on /drafts, and does not get the action for a
 * template with a plain-language version.
 *
 * WHAT IS DRIVEN THROUGH THE UI AND WHAT IS NOT
 * --------------------------------------------
 * Choosing the template and the recipient, Open for editing, editing, Save,
 * Finish and the drafts list are clicked. Seeding is not a clerk journey: the
 * template is created through filinq's templates API and the recipient is a
 * dossier object created through OpenRegister's objects API, whose name the
 * template merges as `{{ dossier.name }}`. The correspondence log is read
 * through OpenRegister's objects API, filtered on the draft id. "The next day"
 * is a fresh browser context with the admin session (log out, log in again):
 * the draft lives in the register, not in the browser.
 */

import type { APIRequestContext, Download, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { go } from './spec-coverage/_helpers.ts'
import {
	API,
	cleanupTemplates,
	createTemplate,
	harvestToken,
	jsonHeaders,
	TEST_PREFIX,
} from './workflows/_fixtures.ts'

/** OpenRegister's object API. */
const OBJECTS = '/index.php/apps/openregister/api/objects'

/** The sentence the clerk changes. */
const CLOSING = 'Met vriendelijke groet, het team Vergunningen.'

/** What the clerk writes instead. */
const CHANGED = 'Wij bellen u volgende week over de planning.'

/**
 * Create the recipient: a dossier whose name the template merges.
 *
 * @param req   The request context.
 * @param token The CSRF token.
 * @param name  The recipient's name.
 * @return The dossier's id.
 */
async function createRecipient(
	req: APIRequestContext,
	token: string,
	name: string,
): Promise<string> {
	const res = await req.post(`${OBJECTS}/filinq/dossier`, {
		headers: jsonHeaders(token),
		data: { name, bases: [] },
	})
	expect(res.status(), `create recipient (${await res.text()})`).toBeLessThan(300)
	const body = await res.json()
	const id = String(body.id ?? body.uuid ?? body['@self']?.id ?? '')
	expect(id, 'the recipient has an id').not.toBe('')
	return id
}

/**
 * The correspondence log entries, optionally of one draft.
 *
 * @param req     The request context.
 * @param token   The CSRF token.
 * @param draftId Only entries finished from this draft.
 * @return The entries.
 */
async function correspondence(
	req: APIRequestContext,
	token: string,
	draftId?: string,
): Promise<Array<Record<string, unknown>>> {
	const params: Record<string, string | number> = { _limit: 500 }
	if (draftId) {
		params.draftId = draftId
	}
	const res = await req.get(`${OBJECTS}/filinq/correspondence`, {
		headers: jsonHeaders(token),
		params,
	})
	expect(res.status(), 'read the correspondence log').toBe(200)
	const body = await res.json()
	return (body.results ?? []) as Array<Record<string, unknown>>
}

/**
 * Fill the single-recipient form on /correspondence.
 *
 * @param page        The page.
 * @param templateId  The template.
 * @param recipientId The dossier.
 * @return Resolves when the form is filled.
 */
async function fillLetter(
	page: Page,
	templateId: string,
	recipientId: string,
): Promise<void> {
	await go(page, 'correspondence')
	await page.getByLabel('Template UUID').fill(templateId)
	await page.getByRole('button', { name: /Add data reference/ }).click()
	await page.getByLabel('Register', { exact: true }).fill('filinq')
	await page.getByLabel('Schema', { exact: true }).fill('dossier')
	await page.getByLabel('UUID', { exact: true }).fill(recipientId)
}

/**
 * The text of a downloaded PDF, through pdftotext.
 *
 * @param download The download.
 * @return The text.
 */
async function pdfText(download: Download): Promise<string> {
	const dir = mkdtempSync(join(tmpdir(), 'filinq-draft-'))
	const file = join(dir, 'letter.pdf')
	await download.saveAs(file)
	writeFileSync(join(dir, '.keep'), '')
	return execFileSync('pdftotext', [file, '-'], { encoding: 'utf8' })
}

test.describe('generation-drafts: a letter opened for editing', () => {
	test.describe.configure({ mode: 'serial' })

	let token = ''
	let templateId = ''
	let templateName = ''
	let recipientId = ''
	let draftUrl = ''
	const recipient = `${TEST_PREFIX} Anneke Jansen`

	test.beforeAll(async ({ browser }) => {
		const context = await browser.newContext()
		const page = await context.newPage()
		token = await harvestToken(page)
		const template = await createTemplate(page.request, token, {
			content: `<p>Beste {{ dossier.name }},</p><p>Uw aanvraag is ontvangen.</p><p>${CLOSING}</p>`,
		})
		templateId = template.id
		templateName = template.name
		recipientId = await createRecipient(page.request, token, recipient)
		await context.close()
	})

	test.afterAll(async ({ browser }) => {
		const context = await browser.newContext()
		const page = await context.newPage()
		const fresh = await harvestToken(page)
		await cleanupTemplates(page.request, fresh)
		await page.request
			.delete(`${OBJECTS}/filinq/dossier/${recipientId}`, {
				headers: jsonHeaders(fresh),
			})
			.catch(() => null)
		await context.close()
	})

	// @e2e openspec/specs/generation-drafts/spec.md#a-clerk-opens-a-letter-for-editing
	test('a clerk opens a letter for editing', async ({ page }) => {
		const before = (await correspondence(page.request, token)).length
		const downloads: Download[] = []
		page.on('download', (d) => downloads.push(d))

		await fillLetter(page, templateId, recipientId)
		await page.getByTestId('correspondence-open-for-editing').click()

		await expect(page).toHaveURL(/\/drafts\/[^/]+$/)
		draftUrl = page.url()
		const editor = page.getByRole('textbox').filter({ hasText: 'Beste' })
		await expect(editor).toContainText(`Beste ${recipient},`)
		await expect(editor).toContainText(CLOSING)
		expect(downloads, 'opening for editing downloads nothing').toHaveLength(0)
		expect(
			(await correspondence(page.request, token)).length,
			'no new log entry',
		).toBe(before)
	})

	// @e2e openspec/specs/generation-drafts/spec.md#a-clerk-comes-back-to-a-letter-the-next-day
	test('a clerk comes back to a letter the next day', async ({ browser }) => {
		expect(draftUrl, 'the previous test opened a draft').not.toBe('')
		const draftId = draftUrl.split('/').pop() as string

		// The clerk saves a change and leaves.
		const yesterday = await browser.newContext()
		const first = await yesterday.newPage()
		await first.goto(draftUrl)
		const editor = first.getByRole('textbox').filter({ hasText: 'Beste' })
		await expect(editor).toContainText(CLOSING)
		await editor.evaluate(
			(el, [from, to]) => {
				el.innerHTML = el.innerHTML.replace(from, to)
				el.dispatchEvent(new Event('input', { bubbles: true }))
			},
			[CLOSING, CHANGED],
		)
		await first.getByTestId('draft-save').click()
		await expect(first.getByText('Draft saved.', { exact: true })).toBeVisible()
		await yesterday.close()

		// The next session finds it on /drafts and opens it with that text.
		const today = await browser.newContext()
		const page = await today.newPage()
		await go(page, 'drafts')
		const row = page.getByRole('row').filter({ hasText: templateName })
		await expect(row).toHaveCount(1)
		// The template's name and the last change (a date) are on the row.
		await expect(row).toContainText(templateName)
		await expect(row).toContainText(
			/\d{1,2}[-/ .]|\d{4}|ago|geleden|seconds?|minutes?/,
		)
		await row.getByTestId('cn-row-link').click()
		await expect(page).toHaveURL(new RegExp(`/drafts/${draftId}(\\?|$)`))
		const reopened = page.getByRole('textbox').filter({ hasText: 'Beste' })
		await expect(reopened).toContainText(CHANGED)
		await expect(reopened).not.toContainText(CLOSING)
		await today.close()
	})

	// @e2e openspec/specs/generation-drafts/spec.md#a-clerk-changes-a-sentence-and-finishes
	test('a clerk changes a sentence and finishes', async ({ page }) => {
		expect(draftUrl, 'the first test opened a draft').not.toBe('')
		const draftId = draftUrl.split('/').pop() as string
		await page.goto(draftUrl)
		const editor = page.getByRole('textbox').filter({ hasText: 'Beste' })
		await expect(editor).toContainText(CHANGED)

		const downloadPromise = page.waitForEvent('download')
		await page.getByTestId('draft-finish').click()
		const pdf = await downloadPromise

		await expect(page.getByTestId('draft-finished')).toBeVisible()
		const text = await pdfText(pdf)
		expect(text).toContain(CHANGED)
		expect(text).not.toContain(CLOSING)

		const entries = await correspondence(page.request, token, draftId)
		expect(entries, 'one correspondence entry for the draft').toHaveLength(1)
		expect(entries[0].draftId).toBe(draftId)
		expect(entries[0].editedBy).toBe(process.env.NC_ADMIN_USER || 'admin')
	})
})

test.describe('generation-drafts: a template with a plain version', () => {
	let token = ''
	let templateId = ''
	let plainId = ''
	let recipientId = ''

	test.beforeAll(async ({ browser }) => {
		const context = await browser.newContext()
		const page = await context.newPage()
		token = await harvestToken(page)
		plainId = (
			await createTemplate(page.request, token, {
				content: '<p>Eenvoudig: {{ dossier.name }}</p>',
			})
		).id
		templateId = (
			await createTemplate(page.request, token, {
				content: '<p>Formeel: {{ dossier.name }}</p>',
			})
		).id
		const res = await page.request.put(`${API}/templates/${templateId}`, {
			headers: jsonHeaders(token),
			data: { plainLanguage: { templateId: plainId } },
		})
		expect(res.status(), `declare the plain version (${await res.text()})`).toBe(
			200,
		)
		recipientId = await createRecipient(
			page.request,
			token,
			`${TEST_PREFIX} Piet de Vries`,
		)
		await context.close()
	})

	test.afterAll(async ({ browser }) => {
		const context = await browser.newContext()
		const page = await context.newPage()
		const fresh = await harvestToken(page)
		await cleanupTemplates(page.request, fresh)
		await page.request
			.delete(`${OBJECTS}/filinq/dossier/${recipientId}`, {
				headers: jsonHeaders(fresh),
			})
			.catch(() => null)
		await context.close()
	})

	// @e2e openspec/specs/generation-drafts/spec.md#the-action-is-absent-for-a-template-with-a-plain-version
	test('the action is absent for a template with a plain version', async ({
		page,
	}) => {
		await fillLetter(page, templateId, recipientId)
		const generate = page.getByRole('button', { name: 'Generate letter' })
		await expect(generate).toBeEnabled()
		await expect(
			page.getByTestId('correspondence-open-for-editing'),
		).toHaveCount(0)

		const downloadPromise = page.waitForEvent('download')
		await generate.click()
		const letter = await downloadPromise
		expect(await letter.path()).toBeTruthy()
	})
})
