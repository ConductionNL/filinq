/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * intake-ocr-on-arrival REQ-IOA-003: a document whose reading failed stays on
 * the intake worklist, its row says "Text could not be read" with the reason,
 * and it can still be assigned.
 *
 * The failed reading is seeded as the arrival job leaves it (readingState
 * `failed` with its readingError) through OpenRegister's objects API: making
 * Tesseract fail on purpose is not the journey, the worklist is.
 */

// @e2e openspec/specs/intake-ocr-on-arrival/spec.md#a-registrar-sees-a-failed-reading

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from './spec-coverage/_helpers.ts'
import { harvestToken, jsonHeaders, TEST_PREFIX } from './workflows/_fixtures.ts'

/** OpenRegister's objects endpoint for intake documents. */
const OR_INTAKE = '/index.php/apps/openregister/api/objects/filinq/intakeDocument'

/** Why the reading failed, as the arrival job records it. */
const REASON = 'The scan has no readable text layer and OCR found no words'

/**
 * The worklist row of a subject.
 *
 * @param page    The page.
 * @param subject The subject.
 * @return The row.
 */
function rowOf(page: Page, subject: string) {
	return page.getByRole('row', { name: new RegExp(subject) })
}

test.describe('A failed reading on the intake worklist', () => {
	let token = ''
	let uuid = ''
	const subject = `${TEST_PREFIX} onleesbare scan`

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		token = await harvestToken(page)
		const created = await page.request.post(OR_INTAKE, {
			headers: jsonHeaders(token),
			data: {
				channel: 'mail',
				subject,
				sender: `${TEST_PREFIX}@voorbeeld.nl`,
				receivedAt: new Date().toISOString(),
				sourceRef: `${TEST_PREFIX}-failed-reading`,
				status: 'received',
				readingState: 'failed',
				readingError: REASON,
				readingUpdatedAt: new Date().toISOString(),
			},
		})
		expect(created.status(), `seed: ${await created.text()}`).toBeLessThan(300)
		const body = await created.json()
		uuid = String(body?.['@self']?.id || body?.id || body?.uuid || '')
		expect(uuid).not.toBe('')
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		const fresh = await harvestToken(page)
		await page.request
			.delete(`${OR_INTAKE}/${uuid}`, { headers: jsonHeaders(fresh) })
			.catch(() => null)
		await page.close()
	})

	test('a registrar sees a failed reading with its reason and can still assign it', async ({
		page,
	}) => {
		await go(page, 'intake')
		const row = rowOf(page, subject)
		await expect(row).toBeVisible({ timeout: 30_000 })

		const badge = row.getByText('Text could not be read', { exact: true })
		await expect(badge).toBeVisible()
		await expect(row.locator(`[title="${REASON}"]`)).toHaveCount(1)

		await row.getByRole('button').last().click()
		const assign = page
			.getByRole('menuitem', { name: 'Assign' })
			.or(page.getByRole('button', { name: 'Assign', exact: true }))
			.first()
		await expect(assign).toBeEnabled()
		await assign.click()
		await expect(page.getByRole('dialog')).toBeVisible()
	})
})
