/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage — the "Admin Warning When No Anonymiser Backend
 * Is Available" requirement of openspec/specs/anonymization/spec.md.
 *
 * WHY THESE SCENARIOS AND NOT THE OTHER 45
 * ----------------------------------------
 * `anonymization` is the app's largest spec (78 scenarios) and most of what is
 * uncovered in it is service-layer behaviour — `outputFormat` cascades,
 * conversion-backend fallbacks, the skip-marked-relation gate — none of which
 * a browser can observe. This requirement is the exception: it is defined
 * ENTIRELY in terms of what an admin sees on a page, so every assertion below
 * is the scenario's own wording rather than a proxy for it.
 *
 * PRECONDITION, AND WHY IT IS ASSERTED RATHER THAN ASSUMED
 * -------------------------------------------------------
 * Every scenario here is conditioned on `method = 'regex'` — i.e. NO anonymiser
 * backend installed. On a seeded CI instance that is the state (`GET
 * /api/settings` returns `anonymiserBackend.effectiveMethod = "regex"`,
 * `showWarning = true`), but it is a property of the ENVIRONMENT, not of the
 * app. If a backend were ever installed on the runner, the banner would
 * correctly disappear and these tests would go red for a reason that is not a
 * defect. So the precondition is read from the API and asserted first, in
 * `test.beforeAll`: a wrong environment fails ONCE, loudly, naming itself —
 * instead of six selector timeouts that read like a broken banner.
 *
 * Deliberately NOT a `test.skip()` on that precondition. A self-skip here would
 * be indistinguishable from a healthy run in the summary line, which is exactly
 * how six tests in this suite went green-by-skipping for months
 * (see the long comment in orphaned-surface-restoration.spec.ts).
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays, go, waitForNcContentReady } from './_helpers.ts'

const SETTINGS = '/index.php/settings/admin/filinq#detection'
const API_SETTINGS = '/index.php/apps/filinq/api/settings'

interface BackendState {
	effectiveMethod: string
	warning: string | null
	appApiInstalled: boolean
	warningDismissed: boolean
	showWarning: boolean
}

async function readBackendState(request: APIRequestContext): Promise<BackendState> {
	const res = await request.get(API_SETTINGS, {
		headers: { 'OCS-APIRequest': 'true' },
	})
	// Print the STATUS CODE, always. A 403 body parses as an empty object and
	// then reads as "the field is absent", which is a different finding.
	expect(res.status(), `GET ${API_SETTINGS} must answer 200`).toBe(200)
	const body = await res.json()
	return body.anonymiserBackend as BackendState
}

async function goSettings(page: Page): Promise<void> {
	await page.goto(SETTINGS, { waitUntil: 'domcontentloaded' })
	// Not `networkidle` — Nextcloud holds notification-polling and
	// user-status connections open, so it never fires (ADR-074 rule 4 /
	// gate-58). Wait for the region the assertions actually read.
	await waitForNcContentReady(page)
	await dismissOverlays(page)
}

/** The banner root. Scoped to its own class so nothing else can satisfy it. */
const banner = (page: Page) => page.locator('.anonymiser-backend-warning')

test.describe('anonymization — admin warning when no anonymiser backend is available', () => {
	test.beforeAll(async ({ request }) => {
		const state = await readBackendState(request)
		expect(
			state.warning,
			'PRECONDITION: these scenarios are all conditioned on regex-only mode. '
				+ `This instance reports effectiveMethod="${state.effectiveMethod}", warning="${state.warning}", so an anonymiser backend IS `
				+ 'configured and the banner is CORRECTLY hidden. Nothing below is a defect — '
				+ 'remove the backend, or run this suite on a clean instance.',
		).toBe('regex')
	})

	test('the banner renders on the admin settings page with all four required elements', async ({
		page,
		request,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#admin-opens-filinq-admin-settings-with-no-backend-configured
		const state = await readBackendState(request)
		expect(
			state.warningDismissed,
			'admin must not have dismissed the warning yet',
		).toBe(false)

		await goSettings(page)
		await expect(banner(page)).toBeVisible()

		// The scenario names four things the banner MUST contain. Each is a
		// separate assertion so a partial regression names which half broke.
		await expect(
			banner(page).locator(
				'a[href="/settings/apps/discover/openanonymiser_light"]',
			),
			'deep link to the App Store entry for openanonymiser_light',
		).toHaveCount(1)
		await expect(
			banner(page).locator('a[href="/settings/apps/discover/openanonymiser"]'),
			'deep link to the App Store entry for openanonymiser',
		).toHaveCount(1)
		await expect(
			banner(page).locator('a[href="/settings/admin/openregister"]'),
			'link to OpenRegister settings for a custom endpoint',
		).toHaveCount(1)
		await expect(
			banner(page).getByRole('button', { name: 'Dismiss' }),
			'"Dismiss" action',
		).toBeVisible()
	})

	test('the banner renders at the top of the Filinq dashboard', async ({
		page,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#admin-opens-filinq-dashboard-with-no-backend-configured
		await go(page, '')
		await expect(banner(page)).toBeVisible()

		// "at the top of the dashboard" is the load-bearing half of this
		// scenario — a banner rendered below the fold satisfies "is shown" and
		// still fails the requirement. Assert the ordering against the
		// dashboard body rather than a pixel coordinate: the banner's box must
		// start above the dashboard page component's box.
		const bannerBox = await banner(page).boundingBox()
		const dashboardBox = await page
			.locator('.cn-dashboard-page, [class*="dashboard-page"]')
			.first()
			.boundingBox()
		expect(bannerBox, 'banner must have a rendered box').not.toBeNull()
		expect(
			dashboardBox,
			'dashboard body must have a rendered box',
		).not.toBeNull()
		expect(
			bannerBox!.y,
			'the banner must render ABOVE the dashboard body, not below it',
		).toBeLessThan(dashboardBox!.y)
	})

	test('the banner states that AppAPI must be installed first, without hiding the ExApp CTAs', async ({
		page,
		request,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#appapi-is-not-installed
		const state = await readBackendState(request)
		expect(
			state.appApiInstalled,
			'PRECONDITION: this scenario needs app_api absent. It is installed on this instance.',
		).toBe(false)

		await goSettings(page)
		await expect(banner(page)).toBeVisible()
		await expect(
			banner(page).locator('.anonymiser-backend-warning__appapi-line'),
			'the AppAPI notice line',
		).toBeVisible()
		await expect(
			banner(page).locator('.anonymiser-backend-warning__appapi-line'),
		).toContainText('AppAPI is not installed')
		// "AND the deep-link CTAs to the ExApp entries remain visible" — the
		// half of this scenario a naive implementation breaks by replacing the
		// body with the AppAPI notice.
		await expect(
			banner(page).locator(
				'a[href="/settings/apps/discover/openanonymiser_light"]',
			),
		).toBeVisible()
		await expect(
			banner(page).locator('a[href="/settings/apps/discover/openanonymiser"]'),
		).toBeVisible()
	})

	test('the OpenAnonymiser Light CTA navigates to the App Store discover page and installs nothing', async ({
		page,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#click-on-install-openanonymiser-light
		await goSettings(page)
		const cta = banner(page).locator(
			'a[href="/settings/apps/discover/openanonymiser_light"]',
		)
		await expect(cta).toBeVisible()

		// "no install action is triggered automatically" — record every request
		// the click produces and assert none of them is an app-install call.
		// A plain assertion on the destination URL cannot see a side effect.
		const installCalls: string[] = []
		page.on('request', (r) => {
			const u = r.url()
			if (
				/\/settings\/apps\/enable|\/apps\/[^/]+\/enable|app_api\/apps\/install/.test(
					u,
				)
			) {
				installCalls.push(`${r.method()} ${u}`)
			}
		})

		await cta.click()
		await page.waitForURL(/\/settings\/apps\/discover\/openanonymiser_light/, {
			timeout: 30_000,
		})
		await waitForNcContentReady(page)

		expect(
			installCalls,
			`the CTA must not trigger an install; observed: ${installCalls.join(' | ')}`,
		).toEqual([])
	})
})

/*
 * The banner's per-admin lifecycle and its audience. Dismissing writes the
 * admin's own preference, so these run in order and put it back afterwards:
 * the describe above asserts "not dismissed" as its precondition.
 */
test.describe('anonymization — dismissing, restoring and the audience of the backend warning', () => {
	test.describe.configure({ mode: 'serial' })

	const RESET = '/index.php/apps/filinq/api/admin/anonymiser-warning/reset'
	const USERS_API = '/ocs/v1.php/cloud/users'
	const colleague = {
		userId: `e2e-anon-warning-${Date.now()}`,
		password: 'Pw-anon-warning-2026!Strong#e2e',
	}

	test.beforeAll(async ({ request }) => {
		const state = await readBackendState(request)
		expect(
			state.warning,
			'PRECONDITION: regex-only mode (see the describe above)',
		).toBe('regex')
		await request.post(RESET, { headers: { 'OCS-APIRequest': 'true' } })
	})

	test.afterAll(async ({ request }) => {
		await request.post(RESET, { headers: { 'OCS-APIRequest': 'true' } })
		await request.delete(`${USERS_API}/${colleague.userId}`, {
			headers: { 'OCS-APIRequest': 'true' },
		})
	})

	test('the admin dismisses the banner and it stays away on the next page loads', async ({
		page,
		request,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#admin-dismisses-the-warning-banner
		await goSettings(page)
		await expect(banner(page)).toBeVisible()

		const dismissed = page.waitForResponse((r) =>
			r.url().includes('/anonymiser-warning/dismiss'),
		)
		await banner(page).getByRole('button', { name: 'Dismiss' }).click()
		expect((await dismissed).status()).toBe(200)
		await expect(
			banner(page).locator('.anonymiser-backend-warning__card'),
		).toHaveCount(0)

		// Persisted per admin: the server now reports it dismissed.
		const state = await readBackendState(request)
		expect(state.warningDismissed).toBe(true)
		expect(state.showWarning).toBe(false)

		// Not shown again: neither on the settings page nor on the dashboard.
		await page.reload({ waitUntil: 'domcontentloaded' })
		await waitForNcContentReady(page)
		await expect(
			page
				.getByText(
					/Show anonymiser backend warning|Anonimiseerder-backendwaarschuwing tonen/,
				)
				.first(),
		).toBeVisible({ timeout: 30_000 })
		await expect(
			banner(page).getByRole('button', { name: 'Dismiss' }),
		).toHaveCount(0)

		await go(page, '')
		await expect(
			page.locator('.cn-dashboard-page, [class*="dashboard-page"]').first(),
		).toBeVisible()
		await expect(
			banner(page).getByRole('button', { name: 'Dismiss' }),
		).toHaveCount(0)
	})

	test('the admin switches the warning back on and it returns on the next page load', async ({
		page,
		request,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#admin-re-enables-the-warning
		expect(
			(await readBackendState(request)).warningDismissed,
			'dismissed by the test before',
		).toBe(true)

		await goSettings(page)
		const row = page.locator('.setting-item').filter({
			hasText:
				/Show anonymiser backend warning|Anonimiseerder-backendwaarschuwing tonen/,
		})
		await expect(row).toBeVisible({ timeout: 30_000 })

		const reset = page.waitForResponse((r) =>
			r.url().includes('/anonymiser-warning/reset'),
		)
		await row.getByRole('switch').click({ force: true })
		expect((await reset).status()).toBe(200)

		// The dismissal record is cleared.
		expect((await readBackendState(request)).warningDismissed).toBe(false)

		await page.reload({ waitUntil: 'domcontentloaded' })
		await waitForNcContentReady(page)
		await expect(
			banner(page).getByRole('button', { name: 'Dismiss' }),
		).toBeVisible({ timeout: 30_000 })
	})

	test('a user outside the admin group sees the dashboard without the banner', async ({
		browser,
		request,
		page,
	}) => {
		// @e2e openspec/specs/anonymization/spec.md#non-admin-user-opens-filinq-dashboard-with-no-backend-configured
		const made = await request.post(USERS_API, {
			headers: { 'OCS-APIRequest': 'true' },
			form: { userid: colleague.userId, password: colleague.password },
		})
		expect(made.status(), 'create the colleague').toBe(200)

		// Contrast: the admin, on the same instance in the same state, does see it.
		await go(page, '')
		await expect(
			banner(page).getByRole('button', { name: 'Dismiss' }),
		).toBeVisible()

		const context = await browser.newContext({
			storageState: { cookies: [], origins: [] },
		})
		try {
			const login = await context.newPage()
			await login.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
			await login.locator('#user').fill(colleague.userId)
			await login.locator('#password').fill(colleague.password)
			await login.locator('button[type="submit"]').click()
			await login.waitForURL(/\/apps\//, { timeout: 60_000 })

			await go(login, '')
			await expect(
				login
					.locator('.cn-dashboard-page, [class*="dashboard-page"]')
					.first(),
			).toBeVisible()
			await expect(banner(login)).toHaveCount(0)
			await expect(
				login.getByText(/Entity detection runs on regex/),
			).toHaveCount(0)
		} finally {
			await context.close()
		}
	})
})
