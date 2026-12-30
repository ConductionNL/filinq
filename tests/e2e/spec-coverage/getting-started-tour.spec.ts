/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the getting-started tour
 * (openspec/specs/getting-started-tour/spec.md).
 *
 * The suite's shared admin state is pre-marked as having seen the tour
 * (global-setup), so each test signs a brand-new user in through the login
 * form in a context that has no walkthrough marker, and drives the tour the
 * way that user would.
 */

// @e2e openspec/specs/getting-started-tour/spec.md#a-new-user-is-welcomed
// @e2e openspec/specs/getting-started-tour/spec.md#a-user-who-finished-the-tour-does-not-see-it-again
// @e2e openspec/specs/getting-started-tour/spec.md#creating-a-template-moves-the-tour-on
// @e2e openspec/specs/getting-started-tour/spec.md#the-tour-ends-at-the-documentation

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Locator,
	Page,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { APP } from './_helpers.ts'

const PASSWORD = 'Tour-Pass-98765!'
const TEMPLATE_EDITORS = 'filinq-template-editors'
const OCS = { 'OCS-APIRequest': 'true' }

/**
 * Create a user who has never opened filinq (a template editor, so the tour's
 * "save a template" step is open to them).
 *
 * @param admin The admin's request context.
 * @return The new user id.
 */
async function newUser(admin: APIRequestContext): Promise<string> {
	const id = `tour${Date.now() % 1_000_000}${randomUUID().slice(0, 8)}`
	// The group is not seeded: only the multi-tenant fixtures create it, and
	// they run after this spec (or in another shard). Without it the join
	// below answers 400 and every test here failed in ~100 ms. Creating it is
	// idempotent: an existing group answers 'group exists', which is fine.
	await admin.post('/ocs/v2.php/cloud/groups?format=json', {
		headers: OCS,
		form: { groupid: TEMPLATE_EDITORS },
	})
	const created = await admin.post('/ocs/v2.php/cloud/users?format=json', {
		headers: OCS,
		form: { userid: id, password: PASSWORD },
	})
	expect(created.status(), `could not create ${id}`).toBeLessThan(400)
	const joined = await admin.post(
		`/ocs/v2.php/cloud/users/${id}/groups?format=json`,
		{ headers: OCS, form: { groupid: TEMPLATE_EDITORS } },
	)
	expect(
		joined.status(),
		`could not add ${id} to ${TEMPLATE_EDITORS}`,
	).toBeLessThan(400)
	return id
}

/**
 * A browser context for the user: signed in through the form, with no
 * walkthrough marker (only the one-time support dialog is silenced, it is not
 * what these scenarios are about).
 *
 * @param browser The browser.
 * @param userId  The user.
 * @return The context.
 */
async function freshContext(
	browser: Browser,
	userId: string,
): Promise<BrowserContext> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	await context.addInitScript(() => {
		try {
			window.localStorage.setItem('cn-support-dialog-shown:filinq', '1')
		} catch {
			/* localStorage unavailable: the support dialog stays and the spec fails visibly */
		}
	})
	const page = await context.newPage()
	await page.goto('/index.php/login', {
		waitUntil: 'domcontentloaded',
		timeout: 45_000,
	})
	await page.locator('#user').fill(userId)
	await page.locator('#password').fill(PASSWORD)
	await Promise.all([
		page.waitForURL((url) => !url.pathname.includes('/login'), {
			timeout: 45_000,
		}),
		page.locator('button[type=submit]').first().click(),
	])
	await page.close()
	return context
}

/**
 * The tour dialog on a page.
 *
 * @param page The page.
 * @return The locator.
 */
function tourOf(page: Page): Locator {
	return page.locator('.cn-walkthrough[role="dialog"]')
}

/**
 * Open filinq as the user.
 *
 * @param context The user's context.
 * @return The page.
 */
async function openApp(context: BrowserContext): Promise<Page> {
	const page = await context.newPage()
	await page.goto(`${APP}/`, { waitUntil: 'domcontentloaded', timeout: 45_000 })
	return page
}

test.describe('getting-started-tour', () => {
	test.setTimeout(150_000)

	test('a new user is welcomed on the Dashboard', async ({ browser, request }) => {
		const context = await freshContext(browser, await newUser(request))
		const page = await openApp(context)
		const tour = tourOf(page)

		await expect(tour).toBeVisible({ timeout: 45_000 })
		await expect(
			tour.getByRole('heading', { name: 'Welcome to Filinq' }),
		).toBeVisible()
		await expect(tour).toContainText('1 / 7')
		await expect(
			page.getByRole('heading', { name: 'Dashboard' }).first(),
		).toBeVisible()
		await context.close()
	})

	test('a user who closed the tour does not see it again, on any browser', async ({
		browser,
		request,
	}) => {
		const userId = await newUser(request)
		const first = await freshContext(browser, userId)
		const firstPage = await openApp(first)
		await expect(tourOf(firstPage)).toBeVisible({ timeout: 45_000 })
		// The marker is stored per user on the server, so the reload below must
		// not rely on this browser's local storage: wait for the PUT that
		// stores it (not `networkidle`, which never settles on Nextcloud,
		// ADR-074 rule 4 / gate-58).
		const markerSaved = firstPage.waitForResponse(
			(response) =>
				response.request().method() === 'PUT'
				&& /\/api\/preferences\/walkthrough_completed_version(\?|$)/.test(
					response.url(),
				),
		)
		await tourOf(firstPage).getByRole('button', { name: 'Close tour' }).click()
		await expect(tourOf(firstPage)).toBeHidden()
		expect((await markerSaved).ok()).toBe(true)
		await first.close()

		// A second browser for the same user: empty local storage.
		const second = await freshContext(browser, userId)
		const secondPage = await openApp(second)
		await expect(
			secondPage.getByRole('heading', { name: 'Dashboard' }).first(),
		).toBeVisible({ timeout: 45_000 })
		await secondPage.waitForTimeout(4_000)
		await expect(tourOf(secondPage)).toHaveCount(0)
		await second.close()
	})

	test('saving a new template moves the tour on to Signing requests', async ({
		browser,
		request,
	}) => {
		const context = await freshContext(browser, await newUser(request))
		const page = await openApp(context)
		const tour = tourOf(page)

		await expect(tour).toBeVisible({ timeout: 45_000 })
		await tour.getByRole('button', { name: 'Next' }).click()
		await expect(tour).toContainText('Click Templates in the menu')
		await page
			.getByRole('link', { name: 'Templates', exact: true })
			.first()
			.click()
		await expect(tour).toContainText('Click New and save a template')

		await page
			.getByRole('button', { name: /new template/i })
			.first()
			.click()
		const form = page.getByRole('dialog', { name: 'Create Document Template' })
		await form.getByRole('textbox', { name: 'Name *' }).fill('Tour template')
		await form
			.getByRole('textbox', { name: 'Template content *' })
			.fill('<p>Hello</p>')
		await form.getByRole('textbox', { name: 'Namespace *' }).fill('filinq')
		await form.getByRole('button', { name: /^Create$/ }).click()

		// The step advances on the object being created, not on a click.
		await expect(tour).toContainText('Click Signing Requests in the menu', {
			timeout: 30_000,
		})
		await expect(tour).toContainText('4 / 7')
		await context.close()
	})

	test('the tour offers Flows as optional and ends at the documentation', async ({
		browser,
		request,
	}) => {
		const context = await freshContext(browser, await newUser(request))
		const page = await openApp(context)
		const tour = tourOf(page)

		await expect(tour).toBeVisible({ timeout: 45_000 })
		await tour.getByRole('button', { name: 'Next' }).click()
		await page
			.getByRole('link', { name: 'Templates', exact: true })
			.first()
			.click()
		// Both record steps can be passed without creating anything.
		await expect(tour).toContainText('Click New and save a template')
		await tour.getByRole('button', { name: 'Next' }).click()
		await expect(tour).toContainText('Click Signing Requests in the menu')
		await page
			.getByRole('link', { name: /^Signing requests$/i })
			.first()
			.click()
		await expect(tour).toContainText('Click New and save a signing request')
		await tour.getByRole('button', { name: 'Next' }).click()

		await expect(tour).toContainText('Where the automation lives')
		await expect(tour).toContainText('Nothing to build now.')
		await tour.getByRole('button', { name: 'Next' }).click()

		await expect(tour).toContainText('Your first template is ready')
		await expect(tour).toContainText('Open the documentation to keep going')
		await context.close()
	})
})
