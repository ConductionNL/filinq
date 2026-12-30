/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DEEP, data-dependent workflow tests — Anonymization / Folder Analysis.
 *
 * Goal: prove the anonymization feature works end-to-end with REAL data —
 * point the Folder Analysis view at a real Nextcloud folder containing a
 * document with PII, run the analysis, and assert detected entities /
 * anonymized output / a result row surfaces. (Per project memory,
 * anonymization runs OpenRegister's NER pipeline; the Folder Analysis view
 * drives it.)
 *
 * Reality on this build (see the run report's BUG LIST):
 *   - The NER/anonymisation backend sidecar is NOT available here
 *     ("AnonymisationBackendService not available; defaulting to regex
 *     state" in the log), AND the anonymization read/extract/batch
 *     endpoints return a generic HTTP 500 (an uncaught \Throwable escapes
 *     `AnonymizationController::extract` / `files` / folder-batch — the
 *     catch only handles `Exception`, so a `\Error` renders NC's HTML 500
 *     page). So the analysis cannot COMPLETE headlessly here.
 *
 * What this suite DOES assert green (real, data-dependent UI behaviour):
 *   1. The Folder Analysis view renders its real input form.
 *   2. Driving the form against a REAL seeded folder actually FIRES the
 *      analysis request and the view transitions out of the idle state —
 *      it shows a processing/progress state OR a surfaced error with a
 *      "Try Again" affordance, and never blanks. This proves the UI wires
 *      the input → store → backend round-trip end-to-end.
 *   3. The Anonymization (upload) view renders its real dropzone surface.
 *
 * The success OUTCOME (entities detected / anonymized result) is driven in
 * a `test.fixme` so it starts passing once the backend is provisioned and
 * the uncaught-\Error 500 is fixed.
 *
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-folder-batch-initiation-from-existing-nextcloud-folder
 */

import { expect, test } from '@playwright/test'
import {
	APP,
	appUrl,
	dismissOverlays,
	waitForAppReady,
} from '../spec-coverage/_helpers.ts'
import {
	API,
	createDavFile,
	createDavFolder,
	harvestToken,
	jsonHeaders,
	TEST_FAMILY,
	TEST_PREFIX,
} from './_fixtures.ts'

test.describe.configure({ mode: 'serial' })

const FOLDER = `${TEST_PREFIX}-anon`

test.afterAll(async ({ request }) => {
	// Purge every TEST_FAMILY-prefixed path in the admin user's Files root
	// (covers this run's folder + any orphan left by a crashed prior run).
	const pf = await request
		.fetch('/remote.php/dav/files/admin/', {
			method: 'PROPFIND',
			headers: { Depth: '1' },
		})
		.catch(() => null)
	const xml = pf ? await pf.text().catch(() => '') : ''
	const names = [
		...new Set(xml.match(new RegExp(`${TEST_FAMILY}[^<\\/"]*`, 'g')) ?? []),
	]
	for (const name of names) {
		await request
			.fetch(`/remote.php/dav/files/admin/${name}`, { method: 'DELETE' })
			.catch(() => {})
	}
})

/**
 * Navigate to a manifest route root-first (a cold deep-link load resets to
 * the Dashboard, so we always pass through /apps/filinq first).
 *
 * @param page  The Playwright page.
 * @param route The in-app route segment (e.g. "folder-anonymization").
 * @return Resolves once the route has loaded and overlays are dismissed.
 */
async function goRoute(page, route: string): Promise<void> {
	// `index.php`-prefixed — see the APP constant in ../spec-coverage/_helpers.ts.
	// `domcontentloaded` + an explicit app-mounted wait, not `networkidle`:
	// Nextcloud keeps long-lived connections open (notifications polling,
	// user-status heartbeat) so networkidle never fires. Both calls here used
	// to be `waitForLoadState('networkidle').catch(() => {})`, i.e. two full
	// timeouts burned per navigation, each swallowed into a pass, after which
	// the specs asserted against a possibly-unmounted app. `waitForAppReady`
	// waits for the Filinq mount point and its painted content region
	// instead, and throws if they never arrive. ADR-074 rule 4 / gate-58.
	await page.goto(APP, { waitUntil: 'domcontentloaded' })
	await waitForAppReady(page)
	await dismissOverlays(page)
	// `appUrl`, not `${APP}/${route}`. The SPA router's base is
	// `generateUrl('/apps/filinq')`, which includes the `index.php` segment
	// only when `OC.config.modRewriteWorking` is false — true on CI's `php -S`,
	// FALSE on any Apache with mod_rewrite. On a rewriting server the hardcoded
	// form addressed a path the router does not recognise, so it fell back to
	// the app root: this file's first test failed with
	// `getByRole('heading', { name: /Folder Analysis/ })` not found while
	// sitting on the dashboard, and took the four tests after it with it
	// ("3 did not run"). See `resolveAppBase` in ../spec-coverage/_helpers.
	await page.goto(await appUrl(page, route), { waitUntil: 'domcontentloaded' })
	await waitForAppReady(page)
	await dismissOverlays(page)
	await page.waitForTimeout(1200)
}

test('Folder Analysis view renders its real folder-path input form', async ({
	page,
}) => {
	await goRoute(page, 'folder-anonymization')
	await expect(
		page.getByRole('heading', { name: /Folder Analysis/ }),
	).toBeVisible()
	await expect(page.locator('input.folder-path-input')).toHaveCount(1)
	await expect(page.getByRole('button', { name: /Analyze Folder/ })).toBeVisible()
})

test('Running Folder Analysis on a real seeded folder fires the analysis and leaves the idle state (progress or surfaced error, never blank)', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const req = page.request

	// Seed a REAL folder with a REAL document containing PII.
	expect(await createDavFolder(req, token, FOLDER)).toBeLessThan(300)
	const file = await createDavFile(
		req,
		token,
		`${FOLDER}/contract.txt`,
		'Beste Jan Jansen, uw BSN is 123456782 en uw e-mailadres is jan.jansen@example.com.',
	)
	expect(file.status, 'seeded PII file').toBeLessThan(300)

	await goRoute(page, 'folder-anonymization')
	const input = page.locator('input.folder-path-input').first()
	await expect(input).toBeVisible()
	await input.fill(FOLDER)

	// Fire the analysis. We wait for the POST to the folder-batch endpoint so
	// the assertion is bound to a REAL backend round-trip, not a timer.
	const [resp] = await Promise.all([
		page
			.waitForResponse(
				(r) => r.url().includes('/api/anonymization/batch/folder'),
				{ timeout: 15_000 },
			)
			.catch(() => null),
		page.getByRole('button', { name: /Analyze Folder|Starting/ }).click(),
	])
	expect(
		resp,
		'clicking Analyze must POST to the folder-batch endpoint',
	).not.toBeNull()

	await page.waitForTimeout(2500)

	// The view must transition out of idle — either into a processing/progress
	// state (analysing files / progress bar) OR a surfaced error with a retry
	// affordance. Anything but a silent blank proves the wiring works.
	const content = page.locator('#content, .app-content').first()
	const progress = content.getByText(/Analyzing files|files processed|Starting/i)
	const error = content.getByText(/Request failed|failed|error|Try Again/i)
	const reviewState = content.getByText(/entit|review|result|anonymi/i)
	await expect(
		progress.or(error).or(reviewState).first(),
		'after firing analysis the view must show progress, a result/review, or a surfaced error — never a blank idle screen',
	).toBeVisible()
})

test('Anonymization (upload) view renders its real dropzone surface', async ({
	page,
}) => {
	await goRoute(page, 'anonymization')
	const content = page.locator('#content, .app-content').first()
	await expect(
		content.getByText(/Drag and drop|Select files|anonymize/i).first(),
	).toBeVisible()
})

// FIXED (was a 500): the anonymization endpoints (files GET, extract POST,
// folder-batch POST) used to 500 with NC's generic HTML error page. Two root
// causes, both now fixed:
//   1. PdfConversionService takes an `array $backends` constructor arg that
//      NC's DI cannot autowire, so AnonymizationService (→ the controllers)
//      failed to construct and the request 500'd with "Could not resolve
//      backends!" BEFORE the controller body ran. Now registered explicitly
//      in Application::register().
//   2. The controllers' try/catch only caught `Exception`, so any `\Error`
//      (or other \Throwable) escaped as an HTML 500. Now they catch
//      `\Throwable` and return a clean JSON error instead.
// This test asserts the graceful-degradation contract: with the NER sidecar
// ABSENT in dev ("AnonymisationBackendService not available; defaulting to
// regex state"), extract must still return a clean 200 JSON with a
// well-formed entities array — never an HTML 500.
test('Anonymization extract degrades gracefully (clean JSON 200, never an HTML 500) when the NER sidecar is absent', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const req = page.request

	// Use a dedicated top-level file (not the shared FOLDER) so this test does
	// not collide with the serial folder-analysis test's seed/cleanup.
	const file = await createDavFile(
		req,
		token,
		`${TEST_PREFIX}-extract.txt`,
		'Beste Jan Jansen, uw BSN is 123456782 en uw e-mailadres is jan.jansen@example.com.',
	)
	expect(file.fileId).not.toEqual('')

	// Single-file extract = the core NER detection operation. With no sidecar
	// it falls back to the regex state and returns an (possibly empty) entity
	// set — but it must be a clean JSON 200, not a fatal.
	const extract = await req.post(`${API}/anonymization/extract/${file.fileId}`, {
		headers: jsonHeaders(token),
		data: {},
	})
	expect(
		extract.status(),
		`extract entities (body: ${await extract.text().catch(() => '')})`,
	).toBe(200)
	expect(
		extract.headers()['content-type'] ?? '',
		'extract must return JSON, not an HTML 500 page',
	).toContain('application/json')
	const body = await extract.json()
	const entities = body.entities ?? body.results ?? []
	expect(
		Array.isArray(entities),
		'extract response must carry a well-formed entities array',
	).toBe(true)
})

// ENV-DEPENDENT (still fixme): live, on-the-fly NER detection of fresh PII in
// a just-seeded document requires the NER backend sidecar, which is ABSENT in
// this dev environment. The controllers no longer 500 (see the green test
// above), but the regex fallback does not detect arbitrary BSN/name/email on
// the fly, so the entities-detected outcome cannot be asserted headlessly
// here. This flips green once the sidecar is provisioned.
test('Folder Analysis detects entities (BSN / name / email) in the seeded document', async ({
	page,
}) => {
	test.fixme(
		true,
		'environment-dependent: live NER detection of fresh PII needs the NER backend sidecar, which is absent in this dev environment. The controllers no longer 500 (see the green test above), but the regex fallback cannot detect arbitrary BSN/name/email on the fly, so the entities-detected outcome is not assertable headlessly. Flips green once the sidecar is provisioned.',
	)
	const token = await harvestToken(page)
	const req = page.request

	await createDavFolder(req, token, FOLDER)
	const file = await createDavFile(
		req,
		token,
		`${FOLDER}/contract.txt`,
		'Beste Jan Jansen, uw BSN is 123456782 en uw e-mailadres is jan.jansen@example.com.',
	)
	expect(file.fileId).not.toEqual('')

	// Single-file extract = the core NER detection operation.
	const extract = await req.post(`${API}/anonymization/extract/${file.fileId}`, {
		headers: jsonHeaders(token),
		data: {},
	})
	expect(
		extract.status(),
		`extract entities (body: ${await extract.text().catch(() => '')})`,
	).toBe(200)
	const body = await extract.json()
	const entities = body.entities ?? body.results ?? []
	expect(
		Array.isArray(entities) && entities.length > 0,
		'at least one PII entity must be detected',
	).toBe(true)

	// And the detected entities surface in the Folder Analysis review UI.
	await goRoute(page, 'folder-anonymization')
	await page.locator('input.folder-path-input').first().fill(FOLDER)
	await page.getByRole('button', { name: /Analyze Folder/ }).click()
	await page.waitForTimeout(4000)
	await expect(
		page
			.locator('#content, .app-content')
			.first()
			.getByText(/Jan Jansen|BSN|entit/i)
			.first(),
	).toBeVisible()
})
