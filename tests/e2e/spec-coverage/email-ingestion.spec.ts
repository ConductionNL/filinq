/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: email-ingestion.
 *
 * Drives the Email ingestion page, an index page over the endpoint source:
 * a filed email whose PDF copy failed is converted again, a dropped .msg
 * shows on the Not filed tab with what to do, and the Filed and Not filed
 * tabs each ask the endpoint for their own status. The api/email-ingestion routes
 * are answered by route handlers with the controller's shape; the server half
 * is proven by tests/unit/Service/EmailIngestionServiceTest.php
 * (testConversionOutageStillCapturesTheMail,
 * testMsgIsAVisibleFailureThatStaysInTheInbox) and
 * tests/unit/Controller/EmailIngestionControllerTest.php.
 */

// @e2e openspec/specs/email-ingestion/spec.md#conversion-outage-still-captures-the-mail
// @e2e openspec/specs/email-ingestion/spec.md#a-dropped-msg-is-a-visible-failure
// @e2e openspec/specs/email-ingestion/spec.md#status-page-shows-filed-and-failed-rows

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { appUrl, dismissOverlays, waitForAppReady } from './_helpers.ts'

// The view under test, named after its component file (gate-26 matches on the stem).
const EmailIngestion = 'email-ingestion'

const NOT_CONVERTED = {
	uuid: 'email-2',
	subject: 'Zienswijze bestemmingsplan',
	fromAddress: 'inwoner@example.nl',
	status: 'filed',
	sourceFileRef: '201',
	pdfFileRef: null,
	conversion: 'not-converted',
	ingestedAt: '2026-09-30T10:00:00+00:00',
	dossierRef: 'dossier-1',
}

const MSG_FAILED = {
	uuid: 'email-3',
	status: 'failed',
	failureReason: 'unsupported-format',
	sourceFileRef: '301',
	ingestedAt: '2026-09-30T10:01:00+00:00',
	dossierRef: 'dossier-1',
}

/**
 * Open the status page.
 *
 * @param page The page
 */
async function goStatus(page: Page): Promise<void> {
	await page.goto(await appUrl(page, EmailIngestion), {
		waitUntil: 'domcontentloaded',
	})
	await waitForAppReady(page)
	await dismissOverlays(page)
}

/**
 * Answer GET api/email-ingestion with the rows of the asked status, and
 * record each status asked.
 *
 * @param page The page
 * @param rows The rows the endpoint holds
 * @return The statuses asked, in order
 */
async function stubList(
	page: Page,
	rows: () => Array<Record<string, unknown>>,
): Promise<string[]> {
	const asked: string[] = []
	await page.route(/\/apps\/filinq\/api\/email-ingestion(\?.*)?$/, (route) => {
		const status = new URL(route.request().url()).searchParams.get('status') ?? ''
		asked.push(status)
		return route.fulfill({
			json: {
				results: rows().filter((row) => status === '' || row.status === status),
			},
		})
	})
	return asked
}

/**
 * Pick one of the row's actions, opening the row menu first when the
 * action is not drawn inline.
 *
 * @param page The page
 * @param name The action's label
 */
async function rowAction(page: Page, name: string): Promise<void> {
	const inline = page.getByRole('button', { name, exact: true })
	if ((await inline.count()) === 0) {
		await page.getByRole('button', { name: /actions/i }).first().click()
		await page.getByRole('menuitem', { name }).click()
		return
	}
	await inline.first().click()
}

test.describe('email ingestion status', () => {
	test('a filed email without its PDF copy is converted again', async ({
		page,
	}) => {
		// @e2e openspec/specs/email-ingestion/spec.md#conversion-outage-still-captures-the-mail
		let converted = false
		await page.route(
			'**/apps/filinq/api/email-ingestion/email-2/convert',
			(route) => {
				converted = true
				return route.fulfill({
					json: { ...NOT_CONVERTED, pdfFileRef: '202', conversion: 'converted' },
				})
			},
		)
		await stubList(page, () => [
			converted
				? { ...NOT_CONVERTED, pdfFileRef: '202', conversion: 'converted' }
				: NOT_CONVERTED,
		])
		await goStatus(page)

		await expect(page.getByRole('main')).toContainText('Not converted')
		await rowAction(page, 'Convert again')
		await expect.poll(() => converted).toBe(true)
		await expect(page.getByRole('main')).not.toContainText('Not converted')
	})

	test('a dropped .msg shows as a failure with what to do', async ({ page }) => {
		// @e2e openspec/specs/email-ingestion/spec.md#a-dropped-msg-is-a-visible-failure
		await stubList(page, () => [MSG_FAILED])
		await goStatus(page)

		await page.getByRole('tab', { name: /Not filed/ }).click()
		await expect(page.getByRole('main')).toContainText('.eml')
	})

	test('the Filed and Not filed tabs each ask for their own status', async ({
		page,
	}) => {
		// @e2e openspec/specs/email-ingestion/spec.md#status-page-shows-filed-and-failed-rows
		const asked = await stubList(page, () => [NOT_CONVERTED, MSG_FAILED])
		await goStatus(page)

		await expect(page.getByRole('main')).toContainText(NOT_CONVERTED.subject)
		await expect.poll(() => asked).toContain('filed')

		await page.getByRole('tab', { name: /Not filed/ }).click()
		await expect.poll(() => asked).toContain('failed')
		await expect(page.getByRole('main')).not.toContainText(NOT_CONVERTED.subject)
		await expect(page.getByRole('main')).toContainText('Outlook .msg')
	})
})
