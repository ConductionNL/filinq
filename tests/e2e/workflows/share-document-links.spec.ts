/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * share-document-links 3.1 to 3.3: a handler shares one document, then three
 * as a bundle, from My documents; each link opens for someone who is not
 * logged in; a labelled document cannot be shared without the confirmation;
 * and a link taken back on the Shared links page stops opening.
 *
 * WHAT IS DRIVEN THROUGH THE UI AND WHAT IS NOT
 * --------------------------------------------
 * The dialog, the row and bulk actions, the Shared links page and Take back
 * are what a handler uses, so they are clicked. Seeding the documents (WebDAV)
 * and putting a confidentiality tag on one (the system-tag DAV API) are not
 * Filinq journeys, so they go through those APIs. A link is read off the
 * dialog's Link field rather than the clipboard, which a headless browser does
 * not share with the test.
 *
 * The labelled-document test needs the files_confidential app, which is what
 * makes Filinq read a system tag as a label. Without it the preflight carries
 * no label and the test fails naming that, instead of passing on a dialog that
 * never had anything to warn about.
 */

import type { Browser, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from '../spec-coverage/_helpers.ts'
import {
	API,
	createDavFile,
	createDavFolder,
	deleteDavPath,
	harvestToken,
	jsonHeaders,
	TEST_PREFIX,
} from './_fixtures.ts'

/** The folder My documents lists. */
const DOCS_FOLDER = 'DocuDesk'

/** This run's documents, by stem (the list shows names without the extension). */
const STEMS = ['besluit', 'bijlage-a', 'bijlage-b', 'vertrouwelijk'].map(
	(name) => `${TEST_PREFIX}-share-${name}`,
)

/**
 * The My documents row of a seeded document.
 *
 * @param page The page.
 * @param stem The document's name without extension.
 * @return The row locator.
 */
function rowOf(page: Page, stem: string) {
	return page.locator('tr').filter({ hasText: stem }).first()
}

/**
 * Open a link in a context that has never logged in.
 *
 * @param browser The browser.
 * @param url     The public link.
 * @return The HTTP status of the page.
 */
async function openLoggedOut(browser: Browser, url: string): Promise<number> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const response = await (await context.newPage()).goto(url)
	const status = response?.status() ?? 0
	await context.close()
	return status
}

/**
 * Download what a public link holds, as someone who is not logged in and has
 * only the link and its password (public WebDAV, the share token is the user).
 *
 * @param browser The browser.
 * @param url     The public link.
 * @return The response of the download.
 */
async function downloadLoggedOut(browser: Browser, url: string) {
	const shareToken = /\/s\/([A-Za-z0-9]+)/.exec(url)?.[1] ?? ''
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const response = await context.request.get(
		`/public.php/dav/files/${shareToken}/`,
		{
			headers: {
				Authorization: `Basic ${Buffer.from(`${shareToken}:Pw-share-2026!Strong#e2e`).toString('base64')}`,
			},
		},
	)
	return { response, body: await response.body(), close: () => context.close() }
}

/**
 * Fill the dialog's required fields and share.
 *
 * @param page The page.
 * @return The link the dialog shows.
 */
async function shareFromDialog(page: Page): Promise<string> {
	const dialog = page.getByTestId('share-by-link')
	await expect(dialog).toBeVisible({ timeout: 15000 })
	await dialog
		.getByTestId('share-by-link-password')
		.locator('xpath=descendant-or-self::input')
		.fill('Pw-share-2026!Strong#e2e')
	await dialog
		.getByTestId('share-by-link-note')
		.locator('xpath=descendant-or-self::input | descendant-or-self::textarea')
		.first()
		.fill('For the applicant')
	// The submit button sits in the dialog footer (CnDialog #actions, #2688),
	// outside the share-by-link body, so it is found on the page.
	await page.getByTestId('share-by-link-submit').click()
	const link = dialog
		.getByTestId('share-by-link-url')
		.locator('xpath=descendant-or-self::input')
	await expect(link).toHaveValue(/\/s\/[A-Za-z0-9]+/, { timeout: 30000 })
	return await link.inputValue()
}

test.describe('Documents shared by link', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(120_000)

	let token = ''
	const fileIds: Record<string, string> = {}
	const links: string[] = []

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		await page.goto('/index.php/apps/filinq/')
		token = await harvestToken(page)
		expect([201, 405]).toContain(
			await createDavFolder(page.request, token, DOCS_FOLDER),
		)
		for (const stem of STEMS) {
			const seeded = await createDavFile(
				page.request,
				token,
				`${DOCS_FOLDER}/${stem}.txt`,
				`Contents of ${stem}.`,
			)
			expect(seeded.status, `seeding ${stem}`).toBeLessThan(300)
			fileIds[stem] = seeded.fileId
		}
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		await page.goto('/index.php/apps/filinq/')
		const cleanupToken = await harvestToken(page)
		for (const stem of STEMS) {
			await deleteDavPath(
				page.request,
				cleanupToken,
				`${DOCS_FOLDER}/${stem}.txt`,
			)
		}
		await page.close()
	})

	// @e2e openspec/changes/archive/2026-11-25-share-document-links/tasks.md#3.1
	// @e2e openspec/specs/document-share-links/spec.md#a-clerk-sends-one-decision-to-an-advisor
	test('one document is shared from its row, and the link opens logged out', async ({
		page,
		browser,
	}) => {
		await go(page, 'my-documents')
		const row = rowOf(page, STEMS[0])
		await expect(row).toBeVisible({ timeout: 30000 })
		await row.locator('.my-documents-row-actions button').first().click()
		await page.getByRole('menuitem', { name: 'Share by link' }).click()

		const link = await shareFromDialog(page)
		links.push(link)

		expect(await openLoggedOut(browser, link), 'the public link opens').toBe(200)
		const shared = await downloadLoggedOut(browser, link)
		expect(shared.response.status(), 'the public share answers').toBeLessThan(
			300,
		)
		expect(
			shared.body.toString(),
			'a logged-out browser gets the document itself',
		).toContain(`Contents of ${STEMS[0]}.`)
		await shared.close()
	})

	// @e2e openspec/specs/document-share-links/spec.md#four-documents-for-the-bezwaarcommissie
	test('four documents are shared as one bundle, and that link opens logged out', async ({
		page,
		browser,
	}) => {
		await go(page, 'my-documents')
		// The menu trigger is labelled "Options" for assistive tech in both
		// states; "Filter" is only its visible title before bulk selection.
		await page
			.locator('.my-documents-options')
			.getByRole('button', { name: 'Options' })
			.click()
		await page.getByRole('menuitem', { name: 'Bulk selection' }).click()
		for (const stem of STEMS) {
			// NcCheckboxRadioSwitch draws its label over the native input, so
			// the user's click lands on the label: click that, then read the box.
			const box = rowOf(page, stem).getByRole('checkbox')
			await rowOf(page, stem)
				.locator('.checkbox-radio-switch__content')
				.first()
				.click()
			await expect(box).toBeChecked()
		}

		await page
			.locator('.my-documents-options')
			.getByRole('button', { name: 'Options' })
			.click()
		await page.getByTestId('documents-share-selected').click()

		const dialog = page.getByTestId('share-by-link')
		await expect(
			dialog.getByTestId('share-by-link-bundle'),
			'the preflight lists what goes in',
		).toBeVisible({ timeout: 30000 })
		await dialog
			.getByTestId('share-by-link-name')
			.locator('xpath=descendant-or-self::input')
			.fill(`${TEST_PREFIX} bundle`)
		const link = await shareFromDialog(page)
		links.push(link)

		expect(await openLoggedOut(browser, link), 'the bundle link opens').toBe(200)
		const zip = await downloadLoggedOut(browser, link)
		expect(zip.response.status(), 'the public share answers').toBeLessThan(300)
		expect(
			zip.response.headers()['content-type'] ?? '',
			'the link serves one archive',
		).toContain('zip')
		const mine = await page.request.fetch('/remote.php/dav/files/admin/', {
			method: 'PROPFIND',
			headers: { Depth: 'infinity', requesttoken: token },
		})
		expect(
			await mine.text(),
			'the archive is named as the clerk asked',
		).toContain(encodeURIComponent(`${TEST_PREFIX} bundle.zip`))
		// File names sit uncompressed in a zip's local headers and central directory.
		const bytes = zip.body.toString('latin1')
		await zip.close()
		expect(bytes, 'the archive holds the manifest').toContain('manifest.json')
		for (const stem of STEMS) {
			expect(bytes, `the archive holds ${stem}`).toContain(stem)
		}
	})

	// @e2e openspec/changes/archive/2026-11-25-share-document-links/tasks.md#3.2
	// @e2e document-share-links::a-confidential-file-needs-a-confirmation
	test('a labelled document cannot be shared without the confirmation', async ({
		page,
	}) => {
		const stem = STEMS[3]
		const tag = await page.request.post('/remote.php/dav/systemtags', {
			headers: { 'Content-Type': 'application/json', requesttoken: token },
			data: { name: 'Confidential', userVisible: true, userAssignable: true },
		})
		expect(
			[201, 409],
			`creating the Confidential tag answered ${tag.status()}`,
		).toContain(tag.status())
		const tags = await page.request.fetch('/remote.php/dav/systemtags', {
			method: 'PROPFIND',
			headers: {
				Depth: '1',
				'Content-Type': 'application/xml',
				requesttoken: token,
			},
			data: '<?xml version="1.0"?><d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns"><d:prop><oc:id/><oc:display-name/></d:prop></d:propfind>',
		})
		const tagId =
			/<oc:id>(\d+)<\/oc:id>\s*<oc:display-name>Confidential<\/oc:display-name>/.exec(
				await tags.text(),
			)?.[1] ?? ''
		expect(tagId, 'the Confidential system tag has an id').not.toBe('')
		const assigned = await page.request.put(
			`/remote.php/dav/systemtags-relations/files/${fileIds[stem]}/${tagId}`,
			{
				headers: { requesttoken: token },
			},
		)
		expect([201, 409]).toContain(assigned.status())

		const preflight = await page.request.post(`${API}/shares/preflight`, {
			headers: jsonHeaders(token),
			data: { fileId: Number(fileIds[stem]) },
		})
		expect(
			(await preflight.json()).labels,
			'the document carries a label: this needs the files_confidential app on the instance',
		).toEqual([{ fileId: Number(fileIds[stem]), label: 'Confidential' }])

		await go(page, 'my-documents')
		const row = rowOf(page, stem)
		await expect(row).toBeVisible({ timeout: 30000 })
		await row.locator('.my-documents-row-actions button').first().click()
		await page.getByRole('menuitem', { name: 'Share by link' }).click()

		const dialog = page.getByTestId('share-by-link')
		await expect(dialog.getByTestId('share-by-link-label')).toContainText(
			'Confidential',
		)
		await dialog
			.getByTestId('share-by-link-password')
			.locator('xpath=descendant-or-self::input')
			.fill('Pw-share-2026!Strong#e2e')
		await expect(
			page.getByTestId('share-by-link-submit'),
			'no share before the confirmation',
		).toBeDisabled()

		await dialog
			.getByTestId('share-by-link-confirm')
			.locator('xpath=descendant-or-self::input')
			.check()
		await expect(page.getByTestId('share-by-link-submit')).toBeEnabled()
	})

	// @e2e openspec/specs/document-share-links/spec.md#a-clerk-takes-a-link-back
	test('a link taken back on Shared links stops opening', async ({
		page,
		browser,
	}) => {
		expect(links.length, 'the first test shared a document').toBeGreaterThan(0)
		await go(page, 'my-documents')
		await page
			.locator('.my-documents-options')
			.getByRole('button', { name: 'Options' })
			.click()
		await page.getByTestId('documents-shared-links').click()
		await expect(page).toHaveURL(/\/my-documents\/shared-links$/)

		// The bundle of the second test lists this document too: take back
		// the row of the single-document link (kind "Document"), the one
		// links[0] points at.
		const row = page
			.locator('tr')
			.filter({ hasText: STEMS[0] })
			.filter({
				has: page.getByRole('cell', { name: 'Document', exact: true }),
			})
			.first()
		await expect(row).toBeVisible({ timeout: 30000 })
		await row.getByRole('button', { name: /actions/i }).click()
		await page.getByRole('menuitem', { name: 'Take back' }).click()
		const takenBack = page.waitForResponse(
			(res) =>
				/\/api\/shares\/[^/]+$/.test(res.url())
				&& res.request().method() === 'DELETE',
		)
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Take back' })
			.click()
		const response = await takenBack
		expect(response.status(), await response.text()).toBe(200)
		expect((await response.json()).status, 'the record is revoked').toBe(
			'revoked',
		)

		expect(
			await openLoggedOut(browser, links[0]),
			'a link taken back is gone',
		).toBe(404)

		await expect(row, 'the row reads who took the link back').toContainText(
			'Taken back',
		)
		await expect(row.getByRole('cell', { name: 'admin', exact: true }).last()).toBeVisible()
		await row.getByRole('button', { name: /actions/i }).click()
		await expect(
			page.getByRole('menuitem', { name: 'Take back' }),
			'a taken-back row offers no second take-back',
		).toHaveCount(0)
	})

	// @e2e document-share-links::an-archivist-reads-what-left
	test('the Shared links page names what left and never shows a link', async ({
		page,
	}) => {
		await go(page, 'my-documents/shared-links')
		const row = page
			.locator('tr')
			.filter({ hasText: STEMS[0] })
			.filter({
				has: page.getByRole('cell', { name: 'Document', exact: true }),
			})
			.first()
		await expect(row).toBeVisible({ timeout: 30000 })
		await expect(
			row.getByRole('cell', { name: 'admin', exact: true }),
			'the sharer is named',
		).toBeVisible()
		await expect(row, 'how it ended is named').toContainText('Taken back')
		await expect(row, 'the expiry is shown').toContainText(
			String(new Date().getFullYear()),
		)
		const html = await page.locator('table').first().innerHTML()
		expect(html, 'no link or token is shown').not.toMatch(/\/s\/[A-Za-z0-9]{6,}/)
	})

	// @e2e document-share-links::the-enforced-maximum-wins
	test("Nextcloud's enforced expiry maximum shortens a longer pick and says so", async ({
		page,
	}) => {
		const ocs = (value: string, key: string) =>
			page.request.post(
				`/ocs/v2.php/apps/provisioning_api/api/v1/config/apps/core/${key}`,
				{
					headers: {
						'OCS-APIRequest': 'true',
						requesttoken: token,
						Accept: 'application/json',
					},
					form: { value },
				},
			)
		for (const [key, value] of [
			['shareapi_default_expire_date', 'yes'],
			['shareapi_enforce_expire_date', 'yes'],
			['shareapi_expire_after_n_days', '7'],
		]) {
			expect((await ocs(value, key)).status(), `setting ${key}`).toBeLessThan(
				300,
			)
		}
		try {
			await go(page, 'my-documents')
			const row = rowOf(page, STEMS[1])
			await expect(row).toBeVisible({ timeout: 30000 })
			await row.locator('.my-documents-row-actions button').first().click()
			await page.getByRole('menuitem', { name: 'Share by link' }).click()
			const dialog = page.getByTestId('share-by-link')
			await expect(dialog.getByTestId('share-by-link-expiry')).toBeVisible({
				timeout: 15000,
			})
			await expect(
				dialog,
				'the dialog names the enforced maximum',
			).toContainText('at most 7 days')
			const far = new Date(Date.now() + 30 * 86400_000)
				.toISOString()
				.slice(0, 10)
			await dialog
				.getByTestId('share-by-link-expiry')
				.locator('xpath=descendant-or-self::input')
				.fill(far)
			await shareFromDialog(page)
			await expect(
				dialog,
				'the dialog says the expiry was shortened',
			).toContainText(
				'Nextcloud allows links for at most 7 days, so the expiry was set to',
			)
			await expect(dialog).not.toContainText(far)
		} finally {
			await ocs('no', 'shareapi_enforce_expire_date')
		}
	})
})
