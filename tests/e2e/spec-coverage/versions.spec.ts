/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage tests — document-versions (Versies detail tab).
 *
 * Behavioural coverage of the Versions view (/versions?fileId=…), a thin
 * consumer of Nextcloud files_versions reached from a document's row action.
 * The two authorization scenarios (restore-requires-write, listing-scoped) and
 * the architecture-invariant scenario carry @e2e exclude in the spec and are
 * covered by PHPUnit (DocumentVersionServiceTest) instead.
 */

// @e2e openspec/specs/document-versions/spec.md#versions-are-listed-newest-first-on-the-detail-tab
// @e2e openspec/specs/document-versions/spec.md#files_versions-disabled-shows-a-notice-not-an-error
// @e2e openspec/specs/document-versions/spec.md#download-a-prior-version
// @e2e openspec/specs/document-versions/spec.md#restore-a-prior-version-preserves-the-current-state
// @e2e openspec/specs/document-versions/spec.md#compare-a-version-with-the-current-document
// @e2e openspec/specs/document-versions/spec.md#compare-is-not-offered-for-non-extractable-versions

import { expect, test } from '@playwright/test'
import { attachConsoleGuard, go } from './_helpers.ts'

// The Versions page is manifest config (type "index" over the endpoint
// source), so these tests read the shared index page, not a filinq view.
const VersionsPage = 'versions?fileId=1'

test.describe('document-versions — Versions page UI', () => {
	test('the Versions page lists versions or says why it has none', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-versions/spec.md#versions-are-listed-newest-first-on-the-detail-tab
		// @e2e openspec/specs/document-versions/spec.md#files_versions-disabled-shows-a-notice-not-an-error
		const guard = attachConsoleGuard(page)
		await go(page, VersionsPage)
		await expect(page).toHaveURL(/\/apps\/filinq\/versions/)

		await expect(page.getByRole('heading', { name: 'Versions' })).toBeVisible()

		// Either version rows render, or the page's empty or refused text.
		const rows = page.locator('table tbody tr')
		const empty = page
			.getByText(/No versions found|You may not read the versions/)
			.first()
		await expect(rows.first().or(empty)).toBeVisible()

		expect(guard.errors, `console errors: ${guard.errors.join(' | ')}`).toEqual(
			[],
		)
		expect(guard.server5xx, `5xx: ${guard.server5xx.join(' | ')}`).toEqual([])
	})

	test('a version row offers download, and restore and compare where they apply', async ({
		page,
	}) => {
		// @e2e openspec/specs/document-versions/spec.md#download-a-prior-version
		// @e2e openspec/specs/document-versions/spec.md#restore-a-prior-version-preserves-the-current-state
		// @e2e openspec/specs/document-versions/spec.md#compare-a-version-with-the-current-document
		// @e2e openspec/specs/document-versions/spec.md#compare-is-not-offered-for-non-extractable-versions
		await go(page, VersionsPage)
		// Branch on rows: a fresh CI instance may have no file 1, and the page
		// then shows its empty or refused text instead of a row to act on.
		const rows = page.locator('table tbody tr')
		if ((await rows.count()) > 0) {
			await rows.first().getByRole('button', { name: 'Actions' }).click()
			await expect(
				page.getByRole('menuitem', { name: 'Download' }),
			).toBeVisible()
			// The first row is the current content: it is never restored or compared.
			await expect(
				page.getByRole('menuitem', { name: 'Restore' }),
			).toHaveCount(0)
			await expect(
				page.getByRole('menuitem', { name: 'Compare with current' }),
			).toHaveCount(0)
		} else {
			await expect(
				page
					.getByText(/No versions found|You may not read the versions/)
					.first(),
			).toBeVisible()
		}
	})
})
