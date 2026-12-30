/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * consent-management, "A consent status change is a recorded event".
 *
 * Every test drives the consent detail page (Consent Status select, the
 * Evidence field, Save Changes) as a real user and then reads the record back
 * through the API, so a page that only looks right cannot pass: the server
 * copy must hold (or must NOT hold) the change.
 *
 * Users: an officer in `filinq-woo-officers` and a requester who is in no
 * consent group and owns the record they opened. Both are made through the
 * provisioning API and removed again in afterAll. Consent records cannot be
 * deleted (no DELETE route), so they carry POLICY_PREFIX like every other
 * consent fixture.
 */

import type {
	APIRequestContext,
	Browser,
	BrowserContext,
	Page,
} from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	API,
	getConsent,
	harvestToken,
	jsonHeaders,
	POLICY_PREFIX,
	seedPolicyMatchedConsent,
} from '../workflows/_fixtures.ts'
import { go, waitForAppReady } from './_helpers.ts'

const OCS = { 'OCS-APIRequest': 'true' }
const USERS_API = '/ocs/v1.php/cloud/users'
const GROUPS_API = '/ocs/v1.php/cloud/groups'
const OFFICER_GROUP = 'filinq-woo-officers'

const stamp = Date.now()
const officer = {
	id: `consent-officer-${stamp}`,
	password: `Pw-${stamp}-Officer!e2e`,
}
const requester = {
	id: `consent-requester-${stamp}`,
	password: `Pw-${stamp}-Requester!e2e`,
}

let token = ''
let admin: APIRequestContext

/**
 * A browser context signed in as the given user through the login form.
 *
 * @param browser The browser.
 * @param user The user id and password.
 * @return The signed-in context.
 */
async function signedIn(
	browser: Browser,
	user: { id: string; password: string },
): Promise<BrowserContext> {
	const context = await browser.newContext({
		storageState: { cookies: [], origins: [] },
	})
	const login = await context.newPage()
	await login.goto('/index.php/login', { waitUntil: 'domcontentloaded' })
	await login.locator('#user').fill(user.id)
	await login.locator('#password').fill(user.password)
	await login.locator('button[type="submit"]').click()
	await login.waitForURL(/\/apps\//, { timeout: 60_000 })
	await login.close()
	return context
}

/**
 * Pick a value in the consent detail page's Consent Status select.
 *
 * @param page The page on consent/<id>.
 * @param label The option label.
 */
async function chooseConsentStatus(page: Page, label: string): Promise<void> {
	const select = page.locator('.select', { hasText: 'Consent Status' }).first()
	await expect(select, 'the Consent Status select must render').toBeVisible()
	await select.click()
	await page.getByRole('option', { name: label, exact: true }).click()
}

/**
 * The last recorded status event of a consent record.
 *
 * @param record The consent record.
 * @return The last event, or undefined.
 */
function lastEvent(
	record: Record<string, unknown>,
): Record<string, unknown> | undefined {
	const events = Array.isArray(record.statusEvents)
		? (record.statusEvents as Record<string, unknown>[])
		: []
	return events[events.length - 1]
}

test.describe('consent-management: a status change is a recorded event', () => {
	test.describe.configure({ mode: 'serial' })
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser }) => {
		const ctx = await browser.newContext()
		const page = await ctx.newPage()
		token = await harvestToken(page)
		admin = ctx.request

		await admin.post(GROUPS_API, {
			headers: OCS,
			form: { groupid: OFFICER_GROUP },
		})
		for (const user of [officer, requester]) {
			const made = await admin.post(USERS_API, {
				headers: OCS,
				form: { userid: user.id, password: user.password },
			})
			expect(made.ok(), `create ${user.id} -> ${made.status()}`).toBeTruthy()
		}
		const joined = await admin.post(`${USERS_API}/${officer.id}/groups`, {
			headers: OCS,
			form: { groupid: OFFICER_GROUP },
		})
		expect(
			joined.ok(),
			`add officer to ${OFFICER_GROUP} -> ${joined.status()}`,
		).toBeTruthy()
	})

	test.afterAll(async () => {
		for (const user of [officer, requester]) {
			await admin
				.delete(`${USERS_API}/${user.id}`, { headers: OCS })
				.catch(() => {})
		}
	})

	test('an officer records a consent with evidence', async ({ browser }) => {
		// @e2e consent-management::an-officer-records-a-consent-with-evidence
		const f = await seedPolicyMatchedConsent(
			admin,
			token,
			'none',
			`evidence-${stamp}`,
		)
		expect(f.consentStatusCode).toBe(201)
		expect(f.consent.consentStatus).toBe('pending')

		const ctx = await signedIn(browser, officer)
		try {
			const page = await ctx.newPage()
			await go(page, `consent/${f.consentId}`)
			await chooseConsentStatus(page, 'Consent Given')
			const evidence = page.getByLabel('How did the answer reach you?')
			await expect(evidence, 'consent_given asks for evidence').toBeVisible()
			await evidence.fill('Signed form received by post on 20 October')
			await page.getByRole('button', { name: 'Save Changes' }).click()

			// THEN the record is consent_given, read back from the server.
			await expect
				.poll(
					async () =>
						(await getConsent(admin, token, f.consentId)).consentStatus,
				)
				.toBe('consent_given')
			const stored = await getConsent(admin, token, f.consentId)
			const event = lastEvent(stored)
			expect(event, 'statusEvents must end with the change').toBeTruthy()
			expect(event).toMatchObject({
				field: 'consentStatus',
				from: 'pending',
				to: 'consent_given',
				by: officer.id,
				evidence: 'Signed form received by post on 20 October',
			})
			expect(
				Date.parse(String(event?.at)),
				'the event carries the time',
			).not.toBeNaN()

			// AND the page's status history shows it.
			const history = page.locator('.status-events li').last()
			await expect(history).toContainText(officer.id)
			await expect(history).toContainText(
				'Signed form received by post on 20 October',
			)
		} finally {
			await ctx.close()
		}
	})

	test('consent without evidence is refused and the record is unchanged', async ({
		browser,
	}) => {
		// @e2e consent-management::consent-without-evidence
		const f = await seedPolicyMatchedConsent(
			admin,
			token,
			'none',
			`no-evidence-${stamp}`,
		)
		expect(f.consentStatusCode).toBe(201)

		const ctx = await signedIn(browser, officer)
		try {
			const page = await ctx.newPage()
			await go(page, `consent/${f.consentId}`)
			await chooseConsentStatus(page, 'Consent Given')
			const answer = page.waitForResponse(
				(r) =>
					r.url().includes(`/api/consents/${f.consentId}`)
					&& r.request().method() === 'PUT',
			)
			await page.getByRole('button', { name: 'Save Changes' }).click()
			expect(
				(await answer).status(),
				'a consent without evidence answers 400',
			).toBe(400)

			const stored = await getConsent(admin, token, f.consentId)
			expect(stored.consentStatus).toBe('pending')
			expect(lastEvent(stored), 'no status event is recorded').toBeUndefined()
		} finally {
			await ctx.close()
		}
	})

	test('the person who opened the request can read it but not record its outcome', async ({
		browser,
	}) => {
		// @e2e consent-management::the-person-who-opened-the-request
		// The requester opens the request themselves, so they own the record.
		const ctx = await signedIn(browser, requester)
		try {
			const page = await ctx.newPage()
			await go(page, 'consent')
			const own = await harvestToken(page)
			const entityText = `${POLICY_PREFIX}-requester-${stamp}`
			const made = await ctx.request.post(`${API}/consents`, {
				headers: jsonHeaders(own),
				data: {
					documentId: `${entityText}-doc`,
					entityKey: `${entityText}-key`,
					entityText,
					entityType: 'PERSON',
					scope: 'document',
				},
			})
			expect(
				made.status(),
				`requester opens a consent request (${await made.text()})`,
			).toBe(201)
			const id = (await made.json()).id as string

			// They can still read the record: the detail page shows it.
			await go(page, `consent/${id}`)
			await waitForAppReady(page)
			await expect(page.getByText(entityText).first()).toBeVisible()

			await chooseConsentStatus(page, 'Consent Given')
			await page
				.getByLabel('How did the answer reach you?')
				.fill('Phoned in by the person themselves')
			const answer = page.waitForResponse(
				(r) =>
					r.url().includes(`/api/consents/${id}`)
					&& r.request().method() === 'PUT',
			)
			await page.getByRole('button', { name: 'Save Changes' }).click()
			expect(
				(await answer).status(),
				'the requester may not record the outcome',
			).toBe(403)
			await expect(
				page.getByText(
					'Only a consent officer can record the outcome of a consent request.',
				),
			).toBeVisible()

			expect((await getConsent(admin, token, id)).consentStatus).toBe(
				'pending',
			)
		} finally {
			await ctx.close()
		}
	})

	test('an undeclared move from objection_received to pending is refused', async ({
		browser,
	}) => {
		// @e2e consent-management::an-undeclared-move
		const f = await seedPolicyMatchedConsent(
			admin,
			token,
			'none',
			`undeclared-${stamp}`,
		)
		expect(f.consentStatusCode).toBe(201)
		const objected = await admin.put(`${API}/consents/${f.consentId}`, {
			headers: jsonHeaders(token),
			data: {
				consentStatus: 'objection_received',
				evidence: 'Objection letter received by post',
			},
		})
		expect(objected.status(), await objected.text()).toBe(200)

		const ctx = await signedIn(browser, officer)
		try {
			const page = await ctx.newPage()
			await go(page, `consent/${f.consentId}`)
			await chooseConsentStatus(page, 'Pending')
			const answer = page.waitForResponse(
				(r) =>
					r.url().includes(`/api/consents/${f.consentId}`)
					&& r.request().method() === 'PUT',
			)
			await page.getByRole('button', { name: 'Save Changes' }).click()
			expect(
				(await answer).status(),
				'objection_received -> pending is not a declared move',
			).toBe(400)

			expect((await getConsent(admin, token, f.consentId)).consentStatus).toBe(
				'objection_received',
			)
		} finally {
			await ctx.close()
		}
	})
})

test.describe('consent-management: a consent request reaches the third party', () => {
	test('a third party without any address: nothing is sent and the consent screen says so', async ({
		page,
	}) => {
		// @e2e consent-management::a-third-party-without-any-address
		const ctx = page.context()
		await go(page, 'consent')
		const own = await harvestToken(page)

		// GIVEN a third party with no email and no postal address,
		// WHEN a consent request is created for it.
		const f = await seedPolicyMatchedConsent(
			ctx.request,
			own,
			'none',
			`no-address-${Date.now()}`,
		)
		expect(f.consentStatusCode).toBe(201)

		// THEN nothing is sent: the record names no channel and no send time.
		const stored = await getConsent(ctx.request, own, f.consentId)
		expect(stored.notificationStatus).toBe('skipped')
		expect(stored.notificationChannel ?? null).toBeNull()
		expect(stored.notificationSentAt ?? null).toBeNull()

		// AND the consent screen says the party has no address.
		await go(page, `consent/${f.consentId}`)
		const unsent = page.locator('tr.consent-request-unsent')
		await expect(unsent).toBeVisible()
		await expect(unsent.locator('th')).toHaveText('Request not sent')
		await expect(unsent.locator('td')).toHaveText(
			'The third party has no email or postal address, so no consent request was sent.',
		)
		await expect(page.locator('tr.consent-request-sent')).toHaveCount(0)
	})
})
