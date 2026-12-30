/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Dossier detail: renaming keeps the home folder in sync, removing a document
 * is confirmed and recoverable, the header actions reuse their existing flows,
 * the lifecycle control offers exactly the declared transitions, and a
 * dangling reference stays visible.
 *
 * Every test owns its fixture: the dossier is created here through the API,
 * then driven through the UI, so no assertion depends on demo data.
 *
 * Writes go through `page.request` with a token harvested from the same page,
 * for the reasons `./dossier-management.spec.ts` gives.
 *
 * @spec openspec/specs/dossier-management-ui/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from '../spec-coverage/_helpers.ts'
import { API, harvestToken, jsonHeaders } from './_fixtures.ts'

const DOSSIERS = `${API}/dossiers`
const DAV = '/remote.php/dav/files/admin'

/**
 * Create a dossier through the API and return its id.
 *
 * @param req The page's request context.
 * @param token A token harvested from the same page.
 * @param name The dossier name.
 * @return The created dossier's uuid.
 */
async function createDossier(
	req: APIRequestContext,
	token: string,
	name: string,
): Promise<string> {
	const response = await req.post(DOSSIERS, {
		data: { name },
		headers: jsonHeaders(token),
	})
	expect(response.status(), await response.text()).toBe(201)
	return (await response.json()).id
}

/**
 * Read a dossier's detail through the API.
 *
 * @param req The page's request context.
 * @param token The token.
 * @param id The dossier uuid.
 * @return The detail payload.
 */
async function readDossier(
	req: APIRequestContext,
	token: string,
	id: string,
): Promise<any> {
	const response = await req.get(`${DOSSIERS}/${id}`, {
		headers: jsonHeaders(token),
	})
	expect(response.status(), await response.text()).toBe(200)
	return response.json()
}

/**
 * The WebDAV status of a path in admin's files.
 *
 * @param req The page's request context.
 * @param token The token.
 * @param path The path under admin's files root.
 * @return The HTTP status of a depth-0 PROPFIND (207 exists, 404 not).
 */
async function davStatus(
	req: APIRequestContext,
	token: string,
	path: string,
): Promise<number> {
	const response = await req.fetch(`${DAV}/${encodePath(path)}`, {
		method: 'PROPFIND',
		headers: { requesttoken: token, Depth: '0' },
	})
	return response.status()
}

/**
 * Encode every segment of a slash-separated path.
 *
 * @param path The path.
 * @return The encoded path.
 */
function encodePath(path: string): string {
	return path.split('/').map(encodeURIComponent).join('/')
}

/**
 * Put a small text file at a path in admin's files.
 *
 * @param req The page's request context.
 * @param token The token.
 * @param path The path under admin's files root.
 * @return void
 */
async function putFile(
	req: APIRequestContext,
	token: string,
	path: string,
): Promise<void> {
	const response = await req.put(`${DAV}/${encodePath(path)}`, {
		data: `e2e fixture ${path}`,
		headers: {
			requesttoken: token,
			'Content-Type': 'application/octet-stream',
		},
	})
	expect([201, 204], `upload ${path}: HTTP ${response.status()}`).toContain(
		response.status(),
	)
}

/**
 * Wait until the inline viewer, when one opened, has booted.
 *
 * The viewer is the Files app in an iframe. While it boots it takes focus,
 * which blurs (and so commits) an inline rename started before it finished.
 *
 * @param page The page on the dossier detail.
 * @return void
 */
async function settleViewer(page: Page): Promise<void> {
	if ((await page.locator('.dossier-viewer-frame').count()) === 0) {
		return
	}
	await expect(
		page
			.frameLocator('.dossier-viewer-frame')
			.getByRole('button', { name: 'New' })
			.first(),
	).toBeVisible({ timeout: 60_000 })
}

/**
 * Rename the dossier through its title, the way an operator does.
 *
 * @param page The page on the dossier detail.
 * @param from The current name.
 * @param to The new name.
 * @return void
 */
async function renameInline(page: Page, from: string, to: string): Promise<void> {
	await settleViewer(page)
	await page.getByRole('heading', { name: from, exact: true }).click()
	const input = page.getByRole('textbox', { name: 'Dossier name' })
	await expect(input).toBeVisible()
	await input.fill(to)
	await input.press('Enter')
	await expect(page.getByRole('heading', { name: to, exact: true })).toBeVisible()
}

test.describe('dossier-management — rename keeps the home folder in sync', () => {
	test('an inline rename renames the bound folder', async ({ page }) => {
		// @e2e dossier-management-ui::inline-rename-renames-the-bound-folder
		const token = await harvestToken(page)
		const req = page.request
		const stamp = Date.now()
		const before = `Handhaving 2024 ${stamp}`
		const after = `Handhaving 2025 ${stamp}`
		const id = await createDossier(req, token, before)
		expect(await davStatus(req, token, `Filinq/${before}`)).toBe(207)

		await go(page, `dossiers/${id}`)
		await renameInline(page, before, after)

		// No warning: the folder could be renamed, so nothing is reported.
		await expect(page.getByText(/folder was not renamed/i)).toHaveCount(0)
		expect(
			await davStatus(req, token, `Filinq/${after}`),
			'the bound folder carries the new name',
		).toBe(207)
		expect(
			await davStatus(req, token, `Filinq/${before}`),
			'the old folder name is gone, not copied',
		).toBe(404)
		expect((await readDossier(req, token, id)).name).toBe(after)
	})

	test('a name a sibling folder already holds keeps the object rename and warns', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::folder-rename-collision-keeps-the-object-rename-and-warns
		const token = await harvestToken(page)
		const req = page.request
		const stamp = Date.now()
		const name = `Collision source ${stamp}`
		const taken = `Collision target ${stamp}`
		const id = await createDossier(req, token, name)

		// A sibling in Filinq/ already holds the target name, with a file in
		// it, so an overwrite would be visible. The dossier itself stays
		// empty: a document would open the Files viewer, whose boot takes
		// focus and commits the inline edit before it is typed.
		const mk = await req.fetch(`${DAV}/${encodePath(`Filinq/${taken}`)}`, {
			method: 'MKCOL',
			headers: { requesttoken: token },
		})
		expect(mk.status()).toBe(201)
		await putFile(req, token, `Filinq/${taken}/sibling.txt`)

		await go(page, `dossiers/${id}`)
		await renameInline(page, name, taken)

		await expect(
			page.getByText(
				`The folder was not renamed: "${taken}" already exists here.`,
			),
		).toBeVisible()
		// The object rename stands.
		expect((await readDossier(req, token, id)).name).toBe(taken)
		// The bound folder is left as it was, and the sibling is untouched.
		expect(await davStatus(req, token, `Filinq/${name}`)).toBe(207)
		expect(await davStatus(req, token, `Filinq/${taken}/sibling.txt`)).toBe(207)
	})
})

test.describe('dossier-management — documents', () => {
	test('removing a document is confirmed, trashes it, and a restore brings it back', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::removal-is-confirmed-and-recoverable
		const token = await harvestToken(page)
		const req = page.request
		const stamp = Date.now()
		const name = `Removal ${stamp}`
		const file = `verwijderen-${stamp}.txt`
		const id = await createDossier(req, token, name)
		await putFile(req, token, `Filinq/${name}/${file}`)

		await go(page, `dossiers/${id}`)
		const row = page
			.locator('.dossier-document-list li')
			.filter({ hasText: file })
		await expect(row).toBeVisible()

		await settleViewer(page)
		// One action, so NcActions renders it inline rather than in a menu.
		await row.getByRole('button', { name: 'Remove from dossier' }).click()

		// The confirmation names the consequence: this file lives only here,
		// so it goes to the trash, where it can still be restored.
		const dialog = page.getByRole('dialog', { name: 'Remove document' })
		await expect(dialog).toBeVisible()
		await expect(dialog).toContainText('It will be moved to the trash')
		await dialog.getByRole('button', { name: 'Delete' }).click()

		await expect(row).toHaveCount(0)
		expect(await davStatus(req, token, `Filinq/${name}/${file}`)).toBe(404)

		// Restore it from the trashbin.
		const trash = await req.fetch('/remote.php/dav/trashbin/admin/trash/', {
			method: 'PROPFIND',
			headers: { requesttoken: token, Depth: '1' },
		})
		expect(trash.status()).toBe(207)
		const body = await trash.text()
		const item = [...body.matchAll(/<d:href>([^<]+)<\/d:href>/g)]
			.map((m) => m[1])
			.find((href) => decodeURIComponent(href).includes(`${file}.d`))
		expect(item, 'the removed file is in the trashbin').toBeTruthy()
		const restored = await req.fetch(item as string, {
			method: 'MOVE',
			headers: {
				requesttoken: token,
				Destination: new URL(
					`/remote.php/dav/trashbin/admin/restore/${encodeURIComponent(file)}`,
					page.url(),
				).toString(),
			},
		})
		expect([201, 204]).toContain(restored.status())

		// Back in the dossier folder, and so back on the detail.
		expect(await davStatus(req, token, `Filinq/${name}/${file}`)).toBe(207)
		await go(page, `dossiers/${id}`)
		await expect(
			page.locator('.dossier-document-list li').filter({ hasText: file }),
		).toBeVisible()
	})

	test('"Add document" opens Folder Analysis, and a linked file is listed on return without a reload', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::added-document-appears-immediately
		const token = await harvestToken(page)
		const req = page.request
		const stamp = Date.now()
		const name = `Add here ${stamp}`
		const elsewhere = `Elsewhere ${stamp}`
		const file = `toegevoegd-${stamp}.txt`
		const id = await createDossier(req, token, name)
		const other = await createDossier(req, token, elsewhere)
		await putFile(req, token, `Filinq/${elsewhere}/${file}`)
		const fileId = (await readDossier(req, token, other)).documents[0]?.id
		expect(fileId).toBeTruthy()

		await go(page, `dossiers/${id}`)
		await expect(
			page.getByText('This dossier holds no documents yet.'),
		).toBeVisible()
		// A marker on window survives an in-app navigation and dies with a
		// page reload, which is what tells the two apart.
		await page.evaluate(() => {
			;(window as any).__noReload = true
		})

		await page.getByRole('button', { name: 'Add document' }).click()
		await expect(page).toHaveURL(/\/folder-anonymization/)
		await expect(
			page.getByRole('heading', { name: 'Folder Analysis' }).first(),
		).toBeVisible()

		const linked = await req.post(`${DOSSIERS}/${id}/documents`, {
			data: { fileId },
			headers: jsonHeaders(token),
		})
		expect(linked.status(), await linked.text()).toBe(200)

		await page.goBack()
		await expect(page).toHaveURL(new RegExp(`/dossiers/${id}$`))
		await expect(
			page.locator('.dossier-document-list li').filter({ hasText: file }),
		).toBeVisible()
		expect(await page.evaluate(() => (window as any).__noReload)).toBe(true)
	})

	test('a reference to a file that no longer exists stays visible as missing', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::a-reference-to-a-missing-or-unreadable-file-stays-visible
		const token = await harvestToken(page)
		const req = page.request
		const stamp = Date.now()
		const holder = `Holder ${stamp}`
		const name = `Dangling ${stamp}`
		const file = `weg-${stamp}.txt`
		const holderId = await createDossier(req, token, holder)
		const id = await createDossier(req, token, name)
		await putFile(req, token, `Filinq/${holder}/${file}`)
		const fileId = (await readDossier(req, token, holderId)).documents[0]?.id
		expect(fileId).toBeTruthy()
		const linked = await req.post(`${DOSSIERS}/${id}/documents`, {
			data: { fileId },
			headers: jsonHeaders(token),
		})
		expect(linked.status(), await linked.text()).toBe(200)

		const gone = await req.delete(
			`${DAV}/${encodePath(`Filinq/${holder}/${file}`)}`,
			{
				headers: { requesttoken: token },
			},
		)
		expect(gone.status()).toBe(204)

		await go(page, `dossiers/${id}`)
		const missing = page
			.locator('.dossier-document-list li.is-missing')
			.filter({ hasText: 'Missing document' })
		await expect(missing).toHaveCount(1)
		await expect(missing.getByText('Unavailable')).toBeVisible()
		// The rest of the detail still renders.
		await expect(
			page.getByRole('heading', { name: 'Legal bases' }),
		).toBeVisible()
	})
})

test.describe('dossier-management — header actions and lifecycle', () => {
	test('each header action reuses its existing flow', async ({ page }) => {
		// @e2e dossier-management-ui::each-action-reuses-its-existing-flow
		const token = await harvestToken(page)
		const name = `Actions ${Date.now()}`
		const id = await createDossier(page.request, token, name)

		await go(page, `dossiers/${id}`)
		await expect(page.getByRole('heading', { name, exact: true })).toBeVisible()

		// Generate legal-bases PDF calls the existing grondslagen endpoint.
		const pdfCall = page.waitForRequest(
			(r) =>
				r.method() === 'POST'
				&& r
					.url()
					.includes(`/api/anonymization/dossier/${id}/grondslagen-pdf`),
		)
		await page.getByRole('button', { name: 'Generate legal-bases PDF' }).click()
		await pdfCall

		// Publish is not offered without the pipeline (presence-gated).
		await expect(
			page.getByRole('button', { name: 'Publish', exact: true }),
		).toHaveCount(0)

		// Batch anonymise starts the existing folder-batch flow.
		await page.getByRole('button', { name: 'Anonymise this dossier' }).click()
		await expect(page).toHaveURL(/\/folder-anonymization/)
	})

	test('the offered transitions are exactly the declared ones', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::the-offered-transitions-are-the-declared-ones
		const token = await harvestToken(page)
		const name = `Declared ${Date.now()}`
		const id = await createDossier(page.request, token, name)
		await go(page, `dossiers/${id}`)
		await expect(page.getByRole('heading', { name, exact: true })).toBeVisible()

		const actions = page.locator('.dossier-actions')
		const labels = [
			'Reopen',
			'Start review',
			'Complete review',
			'Publish',
			'Close',
		]
		const offered = async (expected: string[]): Promise<void> => {
			for (const label of labels) {
				await expect(
					actions.getByRole('button', { name: label, exact: true }),
					`${label} ${expected.includes(label) ? 'offered' : 'not offered'}`,
				).toHaveCount(expected.includes(label) ? 1 : 0)
			}
		}

		// open → in-review
		await offered(['Start review'])
		await actions
			.getByRole('button', { name: 'Start review', exact: true })
			.click()
		// in-review → processed, in-review → open
		await offered(['Complete review', 'Reopen'])
		await actions.getByRole('button', { name: 'Reopen', exact: true }).click()
		await offered(['Start review'])
		await actions
			.getByRole('button', { name: 'Start review', exact: true })
			.click()
		await actions
			.getByRole('button', { name: 'Complete review', exact: true })
			.click()
		// processed → closed (processed → published is declared, and hidden
		// here only because the publication pipeline is absent).
		await offered(['Close'])
		await actions.getByRole('button', { name: 'Close', exact: true }).click()
		// closed is terminal.
		await offered([])
		expect((await readDossier(page.request, token, id)).status).toBe('closed')
	})

	test('without the pipeline a processed dossier offers no publish and says why', async ({
		page,
	}) => {
		// @e2e dossier-management-ui::publish-action-is-presence-gated
		const token = await harvestToken(page)
		const req = page.request
		const name = `Gated ${Date.now()}`
		const id = await createDossier(req, token, name)
		for (const status of ['in-review', 'processed']) {
			const moved = await req.put(`${DOSSIERS}/${id}/status`, {
				data: { status },
				headers: jsonHeaders(token),
			})
			expect(moved.status(), await moved.text()).toBe(200)
		}
		const detail = await readDossier(req, token, id)
		// The server declares publish as a legal next step; the UI must still
		// not offer it on an instance that cannot publish.
		expect(detail.availableTransitions).toContain('published')
		expect(detail.capabilities.publicationPipeline).toBeFalsy()

		await go(page, `dossiers/${id}`)
		const actions = page.locator('.dossier-actions')
		await expect(
			actions.getByRole('button', { name: 'Close', exact: true }),
		).toBeVisible()
		await expect(
			actions.getByRole('button', { name: 'Publish', exact: true }),
		).toHaveCount(0)
		await expect(
			page.getByText(
				'Publishing is not available on this instance. The Woo publication pipeline is not installed.',
			),
		).toBeVisible()
	})
})
