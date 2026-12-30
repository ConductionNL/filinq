/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Folder anonymisation writes its output to `<folder>/anonymised/`
 * (batch-anonymization: the subfolder requirements).
 *
 * The whole flow is driven in the browser: the Folder Analysis view analyses
 * a real folder, every file is marked as checked, Anonymize runs, and the
 * success note says the copies are in a subfolder. The THEN of each scenario
 * is then read back from the user's files over WebDAV: which files exist in
 * the subfolder, under which names, and that the originals are untouched.
 *
 * Detection uses OpenRegister's regex detector (an e-mail address in every
 * file), switched on for this file and restored afterwards; no NER sidecar is
 * needed. The four-eyes rule (REQ-SET-12, default 'woo') is set to 'off' for
 * the same span: one admin checks and anonymises here, and the subject is
 * where the output lands, not who may write it.
 *
 * @spec openspec/specs/batch-anonymization/spec.md
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	APP,
	appUrl,
	dismissOverlays,
	waitForAppReady,
} from '../spec-coverage/_helpers.ts'
import {
	createDavFile,
	createDavFolder,
	harvestToken,
	TEST_FAMILY,
} from './_fixtures.ts'

test.describe.configure({ mode: 'serial', timeout: 240_000 })

const FOLDER = `${TEST_FAMILY}${Date.now()}-subfolder`
const DAV = '/remote.php/dav/files/admin'
const OR_FILE_SETTINGS = '/index.php/apps/openregister/api/settings/files'
const FILINQ_SETTINGS = '/index.php/apps/filinq/api/settings'

// Source files: a fresh name and one with `_anonymized` in the middle. Each
// carries an e-mail address so the regex detector finds something to redact.
// (A legacy `<base>_anonymized.<ext>` file is not offered here: the folder
// scan leaves such files out as earlier outputs, FolderFileEnumerator.)
const SOURCES: Record<string, string> = {
	'contract.txt':
		'Beste heer, mail ons op jan.jansen@example.com over het contract.',
	'nota_anonymized_v2.txt': 'Nota, vragen aan klaas.klaassen@example.com graag.',
}

let previousSettings: Record<string, unknown> | null = null
let previousFourEyes: string | null = null

/**
 * List the names directly inside a folder of the admin's files.
 *
 * @param request Playwright APIRequestContext (the page's, signed in).
 * @param token   The page's request token.
 * @param folder  Folder path relative to the admin's files root.
 * @return {Promise<string[]>} Entry names (folders end in '/').
 */
async function listFolder(
	request: APIRequestContext,
	token: string,
	folder: string,
): Promise<string[]> {
	const res = await request.fetch(`${DAV}/${folder}/`, {
		method: 'PROPFIND',
		headers: { Depth: '1', requesttoken: token },
	})
	if (res.status() === 404) {
		return []
	}
	expect(res.status(), `PROPFIND ${folder}`).toBe(207)
	const xml = await res.text()
	const prefix = `${DAV}/${folder}/`
	return [...xml.matchAll(/<d:href>([^<]+)<\/d:href>/g)]
		.map((m) => decodeURIComponent(m[1]))
		.filter((href) => href.startsWith(prefix) && href !== prefix)
		.map((href) => href.slice(prefix.length))
}

/**
 * Read a file's bytes from the admin's files.
 *
 * @param request Playwright APIRequestContext (the page's, signed in).
 * @param token   The page's request token.
 * @param path    Path relative to the admin's files root.
 * @return {Promise<Buffer>} The body.
 */
async function readFile(
	request: APIRequestContext,
	token: string,
	path: string,
): Promise<Buffer> {
	const res = await request.get(`${DAV}/${path}`, {
		headers: { requesttoken: token },
	})
	expect(res.status(), `GET ${path}`).toBe(200)
	return res.body()
}

/**
 * Analyse the folder, mark every file checked and anonymise it, in the UI.
 *
 * @param page The Playwright page.
 * @return {Promise<void>}
 */
async function anonymiseFolderInUi(page: Page): Promise<void> {
	await page.goto(APP, { waitUntil: 'domcontentloaded' })
	await waitForAppReady(page)
	await dismissOverlays(page)
	await page.goto(await appUrl(page, 'folder-anonymization'), {
		waitUntil: 'domcontentloaded',
	})
	await waitForAppReady(page)
	await dismissOverlays(page)

	await page.locator('input.folder-path-input').fill(FOLDER)
	await page.getByRole('button', { name: /Analyze Folder/ }).click()

	const review = page.locator('.review-section')
	await expect(review).toBeVisible({ timeout: 120_000 })

	// Mark each analysed file as checked.
	const items = page.locator('.folder-review__item')
	await expect(items).toHaveCount(Object.keys(SOURCES).length, { timeout: 30_000 })
	for (let i = 0; i < Object.keys(SOURCES).length; i++) {
		const item = items.nth(i)
		await item.getByRole('button', { name: /Mark as checked/ }).click()
		await expect(item.locator('.folder-review__state--done')).toBeVisible({
			timeout: 30_000,
		})
	}

	await page.getByRole('button', { name: /^Anonymize \d+ entit/ }).click()
	await expect(page.locator('.completed-section')).toBeVisible({
		timeout: 180_000,
	})
	await expect(page.locator('.completed-section')).toContainText(
		/separate subfolder next to the originals/,
	)
}

test.beforeAll(async ({ request }) => {
	const current = await request.get(OR_FILE_SETTINGS, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(current.ok(), 'OpenRegister file settings are readable').toBe(true)
	previousSettings = await current.json()
	const patch = await request.patch(OR_FILE_SETTINGS, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { entityRecognitionEnabled: true, entityRecognitionMethod: 'regex' },
	})
	expect(patch.ok(), 'regex entity detection can be switched on').toBe(true)

	const filinq = await request.get(FILINQ_SETTINGS, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	expect(filinq.ok(), 'Filinq settings are readable').toBe(true)
	const body = await filinq.json()
	previousFourEyes = (body.config ?? body).redaction_four_eyes ?? 'woo'
	const off = await request.post(FILINQ_SETTINGS, {
		headers: { 'OCS-APIRequest': 'true' },
		data: { redaction_four_eyes: 'off' },
	})
	expect(off.ok(), 'the four-eyes rule can be set to off').toBe(true)
})

test.afterAll(async ({ request }) => {
	if (previousSettings !== null) {
		await request
			.patch(OR_FILE_SETTINGS, {
				headers: { 'OCS-APIRequest': 'true' },
				data: {
					entityRecognitionEnabled:
						previousSettings.entityRecognitionEnabled ?? false,
					entityRecognitionMethod:
						previousSettings.entityRecognitionMethod ?? 'auto',
				},
			})
			.catch(() => {})
	}
	if (previousFourEyes !== null) {
		await request
			.post(FILINQ_SETTINGS, {
				headers: { 'OCS-APIRequest': 'true' },
				data: { redaction_four_eyes: previousFourEyes },
			})
			.catch(() => {})
	}
	await request.fetch(`${DAV}/${FOLDER}`, { method: 'DELETE' }).catch(() => {})
})

// @e2e batch-anonymization::single-source-file-lands-in-the-subfolder
// @e2e batch-anonymization::multiple-files-all-land-in-the-subfolder
// @e2e batch-anonymization::subfolder-is-created-if-it-doesnt-exist
// @e2e batch-anonymization::fresh-source-filename-copies-cleanly
// @e2e batch-anonymization::anonymized-in-the-middle-of-a-filename-is-preserved
// @e2e batch-anonymization::default-is-anonymised
test('anonymising a folder in the UI writes PDF copies into <folder>/anonymised/ with clean names and leaves the originals alone', async ({
	page,
}) => {
	const token = await harvestToken(page)
	expect(await createDavFolder(page.request, token, FOLDER)).toBe(201)
	for (const [name, body] of Object.entries(SOURCES)) {
		const created = await createDavFile(
			page.request,
			token,
			`${FOLDER}/${name}`,
			body,
		)
		expect(created.status, `upload ${name}`).toBeLessThan(300)
	}
	// GIVEN the folder has no subfolder yet.
	expect(await listFolder(page.request, token, `${FOLDER}/anonymised`)).toEqual([])

	await anonymiseFolderInUi(page)

	// THEN the default subfolder exists and holds one PDF per source, named
	// by the source's base name (an inner `_anonymized` is kept).
	const inSubfolder = (
		await listFolder(page.request, token, `${FOLDER}/anonymised`)
	).sort()
	expect(inSubfolder).toEqual(['contract.pdf', 'nota_anonymized_v2.pdf'])
	for (const name of inSubfolder) {
		const bytes = await readFile(
			page.request,
			token,
			`${FOLDER}/anonymised/${name}`,
		)
		expect(bytes.subarray(0, 5).toString(), `${name} is a PDF`).toBe('%PDF-')
	}

	// AND no `_anonymized`-suffixed output is left behind in the folder root.
	const root = await listFolder(page.request, token, FOLDER)
	expect(
		root.filter(
			(n) =>
				/_anonymized\.[a-z]+$/.test(n) && !Object.keys(SOURCES).includes(n),
		),
	).toEqual([])

	// AND the originals are unchanged.
	for (const [name, body] of Object.entries(SOURCES)) {
		expect(
			(await readFile(page.request, token, `${FOLDER}/${name}`)).toString(),
			`${name} unchanged`,
		).toBe(body)
	}
})

// @e2e batch-anonymization::re-run-overwrites-prior-output
// @e2e batch-anonymization::stale-files-in-the-subfolder-are-not-auto-removed
test('a second run reuses the subfolder: it overwrites its own outputs and leaves an unrelated file alone', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const stalePath = `${FOLDER}/anonymised/old-file.pdf`
	const staleBody = '%PDF-1.4 stale output from an earlier run'
	expect(
		(await createDavFile(page.request, token, stalePath, staleBody)).status,
	).toBeLessThan(300)

	// Mark the previous output so an overwrite is visible.
	const priorPath = `${FOLDER}/anonymised/contract.pdf`
	expect(
		(await createDavFile(page.request, token, priorPath, '%PDF-1.4 prior run'))
			.status,
	).toBeLessThan(300)

	await anonymiseFolderInUi(page)

	// THEN contract.pdf is this run's output, not the marker.
	const current = await readFile(page.request, token, priorPath)
	expect(current.toString()).not.toBe('%PDF-1.4 prior run')
	expect(current.subarray(0, 5).toString()).toBe('%PDF-')
	// AND the stale file is still there, unchanged.
	expect((await readFile(page.request, token, stalePath)).toString()).toBe(
		staleBody,
	)
	await expect(
		page.locator(
			'.completed-section [role="alert"], .completed-section .notecard--error',
		),
	).toHaveCount(0)
})
