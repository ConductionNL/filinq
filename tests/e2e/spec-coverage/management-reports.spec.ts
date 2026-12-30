/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the management reports
 * (openspec/specs/management-reports/spec.md).
 *
 * The count tests seed real objects through OpenRegister, read the cards
 * before and after, and assert the DIFFERENCE: the report must count what was
 * added, in the right card, and must not count a status it does not report.
 * That is what catches a filter that spells a status in the wrong case, which
 * renders a confident 0.
 */

// @e2e openspec/specs/management-reports/spec.md#a-manager-finds-the-reports
// @e2e openspec/specs/management-reports/spec.md#the-signing-report-counts-real-requests
// @e2e openspec/specs/management-reports/spec.md#the-anonymisation-report-counts-real-batches
// @e2e openspec/specs/management-reports/spec.md#the-produced-documents-report-opens

import type { APIRequestContext, Page, PlaywrightWorkerArgs } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays } from './_helpers.ts'

const APP = '/index.php/apps/filinq'
const OBJECTS = '/index.php/apps/openregister/api/objects/filinq'

/** The reports page is a dashboard of widgets; give each its time to load. */
const LOAD = 45_000

/**
 * An API context signed in as the instance admin (basic auth).
 *
 * @param playwright The Playwright namespace.
 * @return The context.
 */
async function adminApi(
	playwright: PlaywrightWorkerArgs['playwright'],
): Promise<APIRequestContext> {
	const baseURL =
		process.env.PLAYWRIGHT_BASE_URL
		?? process.env.BASE_URL
		?? 'http://localhost:8080'
	return await playwright.request.newContext({
		baseURL,
		httpCredentials: {
			username: process.env.NC_ADMIN_USER ?? 'admin',
			password: process.env.NC_ADMIN_PASS ?? 'admin',
			send: 'always',
		},
		extraHTTPHeaders: { 'OCS-APIRequest': 'true', Accept: 'application/json' },
	})
}

/**
 * Create one object and return its id.
 *
 * @param api    The admin API.
 * @param schema The schema slug.
 * @param body   The object.
 * @return The id.
 */
async function seed(
	api: APIRequestContext,
	schema: string,
	body: Record<string, unknown>,
): Promise<string> {
	const res = await api.post(`${OBJECTS}/${schema}`, { data: body })
	expect(
		res.status(),
		`could not seed ${schema}: ${(await res.text()).slice(0, 200)}`,
	).toBeLessThan(300)
	const json = await res.json()
	return String(json.id ?? json['@self']?.id)
}

/**
 * Read the number on a report's stat card.
 *
 * @param page  The page.
 * @param label The card's label.
 * @return The number, or NaN while the card has not rendered.
 */
async function card(page: Page, label: string): Promise<number> {
	const text = await page
		.locator('main, .app-content')
		.first()
		.innerText()
		.catch(() => '')
	const found = new RegExp(`${label}\\s*\\n\\s*(\\d+)`).exec(text)
	return found ? Number(found[1]) : Number.NaN
}

/**
 * Read all the named cards once every one of them has rendered a number.
 *
 * @param page   The page.
 * @param labels The card labels.
 * @return The numbers by label.
 */
async function cards(page: Page, labels: string[]): Promise<Record<string, number>> {
	await expect
		.poll(
			async () =>
				(await Promise.all(labels.map((l) => card(page, l)))).every(
					(n) => !Number.isNaN(n),
				),
			{ timeout: LOAD },
		)
		.toBe(true)
	const out: Record<string, number> = {}
	for (const l of labels) {
		out[l] = await card(page, l)
	}
	return out
}

/**
 * Open a report page and let the shell settle.
 *
 * @param page The page.
 * @param path The report path under the app.
 */
async function openReport(page: Page, path: string): Promise<void> {
	await page.goto(`${APP}/${path}`, {
		waitUntil: 'domcontentloaded',
		timeout: LOAD,
	})
	await dismissOverlays(page)
}

test.describe('management-reports', () => {
	test.setTimeout(150_000)

	test('a manager finds the reports and each card opens its report', async ({
		page,
	}) => {
		await openReport(page, 'reports')
		const content = page.locator('#app-content-vue, #app-content').first()
		for (const [name, path] of [
			['Signing', 'reports/signing'],
			['Anonymisation', 'reports/anonymization'],
			['Documents produced', 'reports/documents'],
		] as const) {
			await expect(
				content.getByRole('link', { name: new RegExp(`^${name}`) }).first(),
			).toBeVisible({ timeout: LOAD })
			await content
				.getByRole('link', { name: new RegExp(`^${name}`) })
				.first()
				.click()
			await expect(page).toHaveURL(new RegExp(`/apps/filinq/${path}(\\?|$)`), {
				timeout: 15_000,
			})
			await expect(page.getByRole('heading', { name }).first()).toBeVisible({
				timeout: LOAD,
			})
			await page.goBack()
			await expect(page).toHaveURL(/\/apps\/filinq\/reports(\?|$)/, {
				timeout: 15_000,
			})
		}
	})

	test('the signing report counts the requests in each status', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const ids: string[] = []
		try {
			await openReport(page, 'reports/signing')
			const labels = ['Awaiting signature', 'Part-signed', 'Completed']
			const before = await cards(page, labels)

			const base = {
				documentFileId: '0',
				documentName: 'Report count',
				initiatorUserId: 'admin',
				signatureLevel: 'SES',
				signingMode: 'sequential',
				provider: 'native',
			}
			for (const [status, n] of [
				['PENDING', 2],
				['IN_PROGRESS', 3],
				['COMPLETED', 4],
				['DECLINED', 5],
			] as const) {
				for (let i = 0; i < n; i++) {
					ids.push(await seed(api, 'signingRequest', { ...base, status }))
				}
			}

			await page.reload({ waitUntil: 'domcontentloaded' })
			await dismissOverlays(page)
			// Each card moved by exactly the requests in its own status; the
			// five declined requests belong to no card.
			await expect
				.poll(async () => await cards(page, labels), { timeout: LOAD })
				.toEqual({
					'Awaiting signature': before['Awaiting signature'] + 2,
					'Part-signed': before['Part-signed'] + 3,
					Completed: before.Completed + 4,
				})
		} finally {
			for (const id of ids) {
				await api.delete(`${OBJECTS}/signingRequest/${id}`).catch(() => {})
			}
			await api.dispose()
		}
	})

	test('the anonymisation report counts the batches in review, completed and failed', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const ids: string[] = []
		try {
			await openReport(page, 'reports/anonymization')
			const labels = ['Waiting for review', 'Completed', 'Failed']
			const before = await cards(page, labels)

			let serial = 0
			for (const [status, n] of [
				['review', 2],
				['completed', 3],
				['error', 4],
				['queued', 5],
			] as const) {
				for (let i = 0; i < n; i++) {
					serial++
					ids.push(
						await seed(api, 'anonymizationBatch', {
							batchId: `report-${Date.now()}-${serial}`,
							userId: 'admin',
							status,
							sourceType: 'upload',
						}),
					)
				}
			}

			await page.reload({ waitUntil: 'domcontentloaded' })
			await dismissOverlays(page)
			await expect
				.poll(async () => await cards(page, labels), { timeout: LOAD })
				.toEqual({
					'Waiting for review': before['Waiting for review'] + 2,
					Completed: before.Completed + 3,
					Failed: before.Failed + 4,
				})
		} finally {
			for (const id of ids) {
				await api
					.delete(`${OBJECTS}/anonymizationBatch/${id}`)
					.catch(() => {})
			}
			await api.dispose()
		}
	})

	test('the produced-documents report opens from the list and counts generated and failed documents', async ({
		page,
		playwright,
	}) => {
		const api = await adminApi(playwright)
		const ids: string[] = []
		try {
			await openReport(page, 'reports')
			const content = page.locator('#app-content-vue, #app-content').first()
			await content
				.getByRole('link', { name: /^Documents produced/ })
				.first()
				.click()
			await expect(page).toHaveURL(
				/\/apps\/filinq\/reports\/documents(\?|$)/,
				{ timeout: 15_000 },
			)
			await expect(
				page.getByRole('heading', { name: 'Documents produced' }).first(),
			).toBeVisible({ timeout: LOAD })
			const labels = ['Documents generated', 'Failed to generate']
			const before = await cards(page, labels)

			const base = {
				templateId: 'report-template',
				format: 'pdf',
				generatedAt: '2026-12-15T10:00:00+00:00',
				generatedBy: 'admin',
			}
			for (const [status, n] of [
				['generated', 2],
				['failed', 3],
				['pending', 4],
			] as const) {
				for (let i = 0; i < n; i++) {
					ids.push(
						await seed(api, 'generatedDocument', { ...base, status }),
					)
				}
			}

			await page.reload({ waitUntil: 'domcontentloaded' })
			await dismissOverlays(page)
			await expect
				.poll(async () => await cards(page, labels), { timeout: LOAD })
				.toEqual({
					'Documents generated': before['Documents generated'] + 2,
					'Failed to generate': before['Failed to generate'] + 3,
				})
		} finally {
			for (const id of ids) {
				await api
					.delete(`${OBJECTS}/generatedDocument/${id}`)
					.catch(() => {})
			}
			await api.dispose()
		}
	})
})
