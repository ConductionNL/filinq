/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * template-management lock scenarios driven through the UI: the template
 * editor takes the edit lock when it opens and gives it back on Cancel. The
 * outcome is asserted on screen and the stored template is read back.
 *
 * The duplicate scenarios have no UI to drive: the Duplicate button lives in
 * TemplateIndex.vue, which no route mounts (the list is the manifest index).
 */

import { expect, test } from '@playwright/test'
import {
	appUrl,
	dismissOverlays,
	waitForAppReady,
} from '../spec-coverage/_helpers.ts'
import {
	API,
	createTemplate,
	deleteTemplate,
	getTemplate,
	harvestToken,
	TEST_FAMILY,
	TEST_PREFIX,
} from './_fixtures.ts'

test.afterAll(async ({ request }) => {
	const res = await request.get(`${API}/templates?_limit=500`)
	const body = await res.json().catch(() => ({ results: [] }))
	for (const t of body.results ?? []) {
		if (String(t.name ?? '').startsWith(TEST_FAMILY) && t.id) {
			await request.delete(`${API}/templates/${t.id}`).catch(() => {})
		}
	}
})

// @e2e openspec/specs/template-management/spec.md#acquire-on-an-unlocked-template
// @e2e openspec/specs/template-management/spec.md#release-by-the-holder
test('Opening an unlocked template takes the lock for the user and Cancel gives it back', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const req = page.request
	const tmpl = await createTemplate(req, token, {
		name: `${TEST_PREFIX}-ownlock`,
		content: '<p>x</p>',
	})
	try {
		expect(
			(await getTemplate(req, token, tmpl.id)).body.lockedBy ?? null,
		).toBeNull()

		await page.goto(await appUrl(page, `templates/${tmpl.id}`), {
			waitUntil: 'domcontentloaded',
		})
		await waitForAppReady(page)
		await dismissOverlays(page)
		const detail = page.locator('.template-detail')
		await expect(
			detail.getByRole('button', { name: 'Save', exact: true }),
		).toBeEnabled({ timeout: 30_000 })
		await expect(
			detail.locator('.template-detail__lock-warning'),
			'my own lock shows no warning',
		).toHaveCount(0)
		await expect
			.poll(async () => (await getTemplate(req, token, tmpl.id)).body.lockedBy)
			.toBe('admin')
		const held = (await getTemplate(req, token, tmpl.id)).body
		expect(
			Number.isNaN(Date.parse(held.lockedAt)),
			'lockedAt is a timestamp',
		).toBe(false)

		await detail.getByRole('button', { name: 'Cancel', exact: true }).click()
		await expect(
			page.getByRole('heading', { name: 'Templates', exact: true }),
		).toBeVisible()
		expect(page.url()).not.toContain(tmpl.id)
		await expect
			.poll(
				async () =>
					(await getTemplate(req, token, tmpl.id)).body.lockedBy ?? null,
			)
			.toBeNull()
		expect(
			(await getTemplate(req, token, tmpl.id)).body.lockedAt ?? null,
		).toBeNull()
	} finally {
		await deleteTemplate(req, token, tmpl.id)
	}
})
