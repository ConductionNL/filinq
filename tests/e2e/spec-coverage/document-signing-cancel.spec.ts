/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: document-signing, the initiator withdrawing a
 * signing request from its detail page.
 *
 * The request and its audit trail are answered by route handlers, so the page
 * shows what the server would record before and after the DELETE. The server
 * half (status CANCELLED, pending signers cancelled, the audit entry) is
 * proven by the PHPUnit suite of SigningService.
 */

// @e2e openspec/specs/document-signing/spec.md#initiator-cancels-a-signing-request

import { expect, test } from '@playwright/test'
import { go } from './_helpers.ts'

test.describe('document-signing cancellation', () => {
	test('the initiator withdraws an open request and it reads cancelled', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-signing/spec.md#initiator-cancels-a-signing-request
		let cancelled = false
		const deletes: string[] = []
		const base = {
			id: 'sr-cancel',
			uuid: 'sr-cancel',
			documentName: 'Besluit-2026-041.pdf',
			signatureLevel: 'SES',
			signingMode: 'sequential',
			provider: 'native',
			initiatorUserId: 'admin',
			recipients: [],
		}
		await page.route(
			'**/apps/filinq/api/signing/requests/sr-cancel/audit',
			(route) =>
				route.fulfill({
					json: cancelled
						? [
								{
									id: 'a2',
									action: 'CANCELLED',
									actorDisplayName: 'admin',
									timestamp: '2026-12-15T10:00:00Z',
								},
							]
						: [
								{
									id: 'a1',
									action: 'INITIATED',
									actorDisplayName: 'admin',
									timestamp: '2026-12-15T09:00:00Z',
								},
							],
				}),
		)
		await page.route(
			'**/apps/filinq/api/signing/requests/sr-cancel',
			async (route) => {
				const method = route.request().method()
				if (method === 'DELETE') {
					deletes.push(method)
					cancelled = true
					await route.fulfill({ json: {} })
					return
				}
				await route.fulfill({
					json: { ...base, status: cancelled ? 'CANCELLED' : 'PENDING' },
				})
			},
		)

		await go(page, 'signing/sr-cancel')

		await expect(
			page.getByRole('heading', { name: 'Besluit-2026-041.pdf' }).first(),
		).toBeVisible()
		await expect(page.locator('.detail-grid')).toContainText('PENDING')

		await page.getByTestId('signing-request-withdraw').click()
		await page
			.getByRole('dialog')
			.getByRole('button', { name: 'Withdraw', exact: true })
			.click()

		await expect(
			page.getByText('The signing request was withdrawn.'),
		).toBeVisible()
		await expect(page.locator('.detail-grid')).toContainText('CANCELLED')
		await expect(page.locator('.signing-request-detail')).toContainText(
			'CANCELLED',
		)
		expect(deletes).toHaveLength(1)
		// The button is gone once the request is no longer open.
		await expect(page.getByTestId('signing-request-withdraw')).toHaveCount(0)
	})
})
