/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the one anonymisation upload widget
 * (openspec/specs/anonymization/spec.md, requirements "Every upload MUST go
 * through the one upload dialog" and "After an upload the user MUST land on
 * My documents with the first file open").
 *
 * The widget (`src/views/anonymization/AnonymizationWidget.vue`) is mounted
 * on two surfaces: Filinq's own dashboard (inside the app, with the router)
 * and the Nextcloud Dashboard tile `docudesk-anonymization` (no router). Each
 * test drives the real widget on the surface its scenario names and asserts
 * what the user sees, plus the upload requests the browser actually sent.
 */

// @e2e openspec/specs/anonymization/spec.md#an-unsupported-file-is-skipped-with-a-message
// @e2e openspec/specs/anonymization/spec.md#one-file-asks-before-it-uploads
// @e2e openspec/specs/anonymization/spec.md#several-files-ask-for-a-dossier-name
// @e2e openspec/specs/anonymization/spec.md#inside-the-app-the-first-file-opens-on-my-documents
// @e2e openspec/specs/anonymization/spec.md#on-the-nextcloud-dashboard-the-browser-goes-to-my-documents
// @e2e openspec/specs/anonymization/spec.md#outside-the-app-the-widget-links-to-filinq

import type { Page, Request } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { harvestToken } from '../workflows/_fixtures.ts'
import { dismissOverlays, go, waitForNcContentReady } from './_helpers.ts'

/** The Nextcloud Dashboard widget id (`lib/Dashboard/AnonymizationWidget::getId()`). */
const NC_WIDGET_ID = 'docudesk-anonymization'

/** Path suffix of the widget's upload endpoint. */
const UPLOAD_PATH = '/apps/filinq/api/anonymization/upload'

/** Unique per run, so reruns never collide with an earlier upload or dossier. */
const RUN = `e2eupw-${Date.now()}`

/** Short body with a name and a place, enough for a text document. */
const TEXT =
	'Geachte heer Jansen, uw brief van 3 maart over de Dorpsstraat 12 in Zuiddrecht is ontvangen.\n'

/**
 * Minimal one-page PDF, valid enough for Nextcloud and the viewer.
 *
 * @return The PDF bytes.
 */
function tinyPdf(): Buffer {
	return Buffer.from(
		'%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n'
			+ '2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n'
			+ '3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 200 200]>>endobj\n'
			+ 'trailer<</Root 1 0 R>>\n%%EOF\n',
	)
}

/**
 * The widget's file input (opened by its "+ Select files" button).
 *
 * @param page The page.
 * @return The input.
 */
function fileInput(page: Page) {
	return page
		.locator('.anonymization-widget .drop-zone input[type="file"]')
		.first()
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

/**
 * The dialog's confirm button.
 *
 * @param page The page.
 * @return The button.
 */
function confirmButton(page: Page) {
	return uploadDialog(page).getByRole('button', {
		name: /Continue to anonymization|Doorgaan naar anonimisering/,
	})
}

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
 * Put the anonymisation tile on the admin's Nextcloud Dashboard, the way the
 * Dashboard's own "Customize" panel does, and open the Dashboard.
 *
 * @param page The page.
 */
async function openNcDashboardWithWidget(page: Page): Promise<void> {
	const token = await harvestToken(page)
	const res = await page.request.post('/ocs/v2.php/apps/dashboard/api/v3/layout', {
		headers: {
			requesttoken: token,
			'OCS-APIRequest': 'true',
			'Content-Type': 'application/json',
			Accept: 'application/json',
		},
		data: { layout: [NC_WIDGET_ID] },
	})
	expect(res.status(), `set dashboard layout (body: ${await res.text()})`).toBe(
		200,
	)

	await page.goto('/index.php/apps/dashboard/', { waitUntil: 'domcontentloaded' })
	await waitForNcContentReady(page)
	await dismissOverlays(page)
	await expect(page.locator('.anonymization-widget')).toBeVisible({
		timeout: 30_000,
	})
}

/**
 * The CSRF header for WebDAV calls made with the browser session's cookies.
 *
 * @param page A page that has loaded a Nextcloud page.
 * @return The headers.
 */
async function davHeaders(page: Page): Promise<Record<string, string>> {
	const token = await page.evaluate(
		() =>
			(window as any).OC?.requestToken
			|| document.head.dataset.requesttoken
			|| '',
	)
	return { requesttoken: token }
}

/**
 * Remove uploads under the admin's /DocuDesk/ folder, together with the PDF
 * rendition the upload stores next to a text file; a missing path is fine.
 *
 * @param page  A page that has loaded a Nextcloud page.
 * @param paths Paths under /DocuDesk/.
 */
async function removeDocuDesk(page: Page, ...paths: string[]): Promise<void> {
	const headers = await davHeaders(page).catch(() => ({}))
	const all = paths.flatMap((p) =>
		/\.txt$/.test(p) ? [p, p.replace(/\.txt$/, '.pdf')] : [p],
	)
	for (const path of all) {
		await page.request
			.delete(
				`/remote.php/dav/files/admin/DocuDesk/${path.split('/').map(encodeURIComponent).join('/')}`,
				{ headers },
			)
			.catch(() => {})
	}
}

/**
 * The names of the files directly inside a /DocuDesk/ sub-folder.
 *
 * @param page   A page that has loaded a Nextcloud page.
 * @param folder The folder name.
 * @return The file names.
 */
async function listDocuDeskFolder(page: Page, folder: string): Promise<string[]> {
	const res = await page.request.fetch(
		`/remote.php/dav/files/admin/DocuDesk/${folder ? `${encodeURIComponent(folder)}/` : ''}`,
		{
			method: 'PROPFIND',
			headers: { ...(await davHeaders(page)), Depth: '1' },
		},
	)
	expect(res.status(), `PROPFIND /DocuDesk/${folder}`).toBe(207)
	const body = await res.text()
	return [...body.matchAll(/<d:href>([^<]+)<\/d:href>/g)]
		.map((m) => decodeURIComponent(m[1]))
		.filter((href) => !href.endsWith('/'))
		.map((href) => href.split('/').pop() as string)
}

test.describe('anonymization: the upload widget on the Filinq dashboard', () => {
	test.beforeEach(async ({ page }) => {
		await go(page, '')
		await expect(page.locator('.anonymization-widget .drop-zone')).toBeVisible()
	})

	test('an xlsx dropped together with a PDF is skipped with a message and the PDF goes to the dialog', async ({
		page,
	}) => {
		const uploads = recordUploads(page)

		await dropFiles(page, [
			{
				name: 'begroting.xlsx',
				type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				body: 'x',
			},
			{ name: 'brief.pdf', type: 'application/pdf', body: '%PDF-1.4' },
		])

		const skipped = page
			.locator('span')
			.filter({ hasText: /Skipped:|Overgeslagen:/ })
		await expect(skipped).toBeVisible()
		await expect(skipped).toContainText('begroting.xlsx')
		await expect(skipped).not.toContainText('brief.pdf')

		await expect(uploadDialog(page)).toBeVisible()
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'brief.pdf',
		)
		expect(
			uploads,
			'nothing is uploaded before the dialog is confirmed',
		).toHaveLength(0)
	})

	test('one PDF opens the single-file dialog and uploads nothing until confirmed', async ({
		page,
	}) => {
		const uploads = recordUploads(page)

		await fileInput(page).setInputFiles({
			name: `${RUN}-besluit.pdf`,
			mimeType: 'application/pdf',
			buffer: tinyPdf(),
		})

		const dialog = uploadDialog(page)
		await expect(dialog).toBeVisible()
		// The single-file form: the read-only name, no dossier field.
		await expect(dialog.locator('.single-file__name')).toHaveText(
			`${RUN}-besluit.pdf`,
		)
		await expect(
			dialog.getByRole('textbox', { name: /Dossier name|Dossiernaam/ }),
		).toHaveCount(0)
		await expect(
			dialog.getByRole('switch', {
				name: /Establish legal grounds|grondslagen/i,
			}),
		).toBeChecked()

		// Give a premature upload every chance to happen, then cancel.
		await page.waitForTimeout(1500)
		expect(uploads, 'opening the dialog uploads nothing').toHaveLength(0)
		await dialog.getByRole('button', { name: /^(Cancel|Annuleren)$/ }).click()
		await expect(dialog).toHaveCount(0)
		await page.waitForTimeout(500)
		expect(uploads, 'cancel uploads nothing').toHaveLength(0)
	})

	test('confirming one file opens it in the file viewer on My documents', async ({
		page,
	}) => {
		const name = `${RUN}-brief.txt`
		const uploads = recordUploads(page)
		try {
			await fileInput(page).setInputFiles({
				name,
				mimeType: 'text/plain',
				buffer: Buffer.from(TEXT),
			})
			await expect(uploadDialog(page)).toBeVisible()

			const uploaded = page.waitForResponse(
				(r) => new URL(r.url()).pathname.endsWith(UPLOAD_PATH),
				{ timeout: 60_000 },
			)
			await confirmButton(page).click()
			expect((await uploaded).ok(), 'the upload succeeded').toBe(true)

			await expect(uploadDialog(page)).toHaveCount(0, { timeout: 120_000 })
			await expect(page).toHaveURL(/\/apps\/filinq\/my-documents/)
			const viewer = page.locator('.file-viewer-page')
			await expect(viewer).toBeVisible()
			await expect(viewer).toContainText(name)
			expect(uploads).toHaveLength(1)
		} finally {
			await removeDocuDesk(page, name)
		}
	})

	test('three files confirmed with a dossier name land in that dossier, which is bound', async ({
		page,
	}) => {
		const dossier = `Bezwaar 12 ${RUN}`
		const names = ['bezwaar.txt', 'bijlage-1.txt', 'bijlage-2.txt'].map(
			(n) => `${RUN}-${n}`,
		)
		const uploads = recordUploads(page)
		let dossierUuid = ''
		try {
			await dropFiles(
				page,
				names.map((name) => ({ name, type: 'text/plain', body: TEXT })),
			)

			const dialog = uploadDialog(page)
			await expect(dialog).toBeVisible()
			const title = dialog.getByRole('textbox', {
				name: /Dossier name|Dossiernaam/,
			})
			await expect(title).toBeVisible()
			await title.fill(dossier)

			const bound = page.waitForResponse(
				(r) =>
					r.request().method() === 'POST'
					&& /\/apps\/openregister\/api\/(v1\/)?objects\/filinq\/dossier$/.test(
						new URL(r.url()).pathname,
					),
				{ timeout: 120_000 },
			)
			await confirmButton(page).click()

			// The dossier is bound: an OpenRegister dossier object with that name
			// and the folder's node id.
			const binding = await bound
			expect(
				binding.ok(),
				`dossier binding (body: ${await binding.text()})`,
			).toBe(true)
			const sent = binding.request().postDataJSON()
			expect(sent.name).toBe(dossier)
			expect(String(sent['@self']?.folder ?? '')).toMatch(/^\d+$/)
			const created = await binding.json()
			dossierUuid =
				created?.id || created?.['@self']?.id || created?.uuid || ''
			expect(dossierUuid, 'the dossier object has an id').not.toBe('')

			await expect(dialog).toHaveCount(0, { timeout: 120_000 })
			expect(uploads).toHaveLength(3)

			// The three files sit in /DocuDesk/<dossier>/ (each with its PDF rendition).
			expect(await listDocuDeskFolder(page, dossier)).toEqual(
				expect.arrayContaining(names),
			)
			expect(
				await listDocuDeskFolder(page, ''),
				'nothing is left loose in /DocuDesk/',
			).not.toEqual(expect.arrayContaining([names[0]]))
		} finally {
			await removeDocuDesk(page, dossier, ...names)
			if (dossierUuid) {
				await page.request
					.delete(
						`/index.php/apps/openregister/api/objects/filinq/dossier/${dossierUuid}`,
						{ headers: await davHeaders(page) },
					)
					.catch(() => {})
			}
		}
	})

	test('inside the app the widget shows no Open Filinq link', async ({ page }) => {
		await expect(page.locator('.anonymization-widget')).toBeVisible()
		await expect(
			page
				.locator('.anonymization-widget')
				.getByRole('link', { name: /Open Filinq|Filinq openen/ }),
		).toHaveCount(0)
	})
})

test.describe('anonymization: the upload widget on the Nextcloud Dashboard', () => {
	test.describe.configure({ mode: 'serial' })

	test('the tile links to Filinq', async ({ page }) => {
		await openNcDashboardWithWidget(page)
		const link = page
			.locator('.anonymization-widget')
			.getByRole('link', { name: /Open Filinq|Filinq openen/ })
		await expect(link).toBeVisible()
		await expect(link).toHaveAttribute('href', /\/apps\/filinq\/?$/)
		await link.click()
		await expect(page).toHaveURL(/\/apps\/filinq\/?$/)
		await expect(page.locator('#filinq-app')).toBeAttached()
	})

	test('confirming one file sends the browser to Filinq My documents', async ({
		page,
	}) => {
		const name = `${RUN}-dashboard.txt`
		try {
			await openNcDashboardWithWidget(page)
			await fileInput(page).setInputFiles({
				name,
				mimeType: 'text/plain',
				buffer: Buffer.from(TEXT),
			})
			await expect(uploadDialog(page)).toBeVisible()
			await expect(
				uploadDialog(page).locator('.single-file__name'),
			).toHaveText(name)

			await confirmButton(page).click()
			await page.waitForURL(/\/apps\/filinq\/my-documents/, {
				timeout: 120_000,
			})
			await expect(page.locator('#filinq-app')).toBeAttached()
		} finally {
			await removeDocuDesk(page, name)
		}
	})
})
