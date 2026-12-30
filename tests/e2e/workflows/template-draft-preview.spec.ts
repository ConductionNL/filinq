/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e coverage: an author previews a DRAFT template with sample data
 * (openspec/specs/template-management/spec.md, "The author previews with
 * sample data").
 *
 * A template created through `POST /api/templates` starts as a draft
 * (`TemplateService::createTemplate` sets `status: draft`). The test opens it
 * on `/templates/:id`, checks the page marks it as a draft, types sample data
 * into the Preview tab and asserts the rendered preview is the draft's content
 * filled with exactly that data, not with the placeholders and not with data
 * from an earlier render.
 */

// @e2e openspec/specs/template-management/spec.md#the-author-previews-with-sample-data

import { expect, test } from '@playwright/test'
import {
	appUrl,
	dismissOverlays,
	waitForAppReady,
} from '../spec-coverage/_helpers.ts'
import { API, createTemplate, harvestToken, TEST_FAMILY } from './_fixtures.ts'

test.afterAll(async ({ request }) => {
	const res = await request.get(`${API}/templates`)
	const body = await res.json().catch(() => ({ results: [] }))
	for (const t of body.results ?? []) {
		if (String(t.name ?? '').startsWith(TEST_FAMILY) && t.id) {
			await request.delete(`${API}/templates/${t.id}`).catch(() => {})
		}
	}
})

test('the author previews a draft template filled with the sample data typed in', async ({
	page,
}) => {
	const token = await harvestToken(page)
	const tmpl = await createTemplate(page.request, token, {
		content: '<p>Beste {{naam}}, uw aanvraag {{zaaknummer}} is ontvangen.</p>',
	})

	await page.goto(await appUrl(page, `templates/${tmpl.id}`), {
		waitUntil: 'domcontentloaded',
	})
	await waitForAppReady(page)
	await dismissOverlays(page)

	// GIVEN the same draft: the page says so and offers Publish.
	await expect(page.getByTestId('template-draft-badge')).toBeVisible({
		timeout: 30_000,
	})
	await expect(page.getByTestId('template-publish')).toBeVisible()

	// WHEN the author fills in sample data and chooses preview.
	await page
		.locator('.template-detail__tab', { hasText: /^\s*(Preview|Voorbeeld)\s*$/ })
		.click()
	const sample = page.getByRole('textbox', {
		name: /Sample data \(JSON\)|Voorbeeldgegevens/,
	})
	await expect(sample).toBeVisible()
	const output = page.locator('.template-detail__preview-output')

	await sample.fill(
		JSON.stringify({ naam: 'Petra de Vries', zaaknummer: 'Z-2026-0412' }),
	)
	let rendered = page.waitForResponse(
		(r) =>
			r.request().method() === 'POST' && /\/templates\/preview/.test(r.url()),
		{ timeout: 60_000 },
	)
	await page
		.getByRole('button', { name: /Refresh preview|Voorbeeld vernieuwen/ })
		.click()
	expect((await rendered).ok(), 'the preview request succeeded').toBe(true)

	// THEN the preview shows the draft filled with that data.
	await expect(output).toContainText(
		'Beste Petra de Vries, uw aanvraag Z-2026-0412 is ontvangen.',
	)
	await expect(output).not.toContainText('{{')

	// Other sample data gives another preview: it is this data, not a cached render.
	await sample.fill(
		JSON.stringify({ naam: 'Karim Bakker', zaaknummer: 'Z-2026-0999' }),
	)
	rendered = page.waitForResponse(
		(r) =>
			r.request().method() === 'POST' && /\/templates\/preview/.test(r.url()),
		{ timeout: 60_000 },
	)
	await page
		.getByRole('button', { name: /Refresh preview|Voorbeeld vernieuwen/ })
		.click()
	await rendered
	await expect(output).toContainText(
		'Beste Karim Bakker, uw aanvraag Z-2026-0999 is ontvangen.',
	)
	await expect(output).not.toContainText('Petra de Vries')

	// The preview did not publish the draft.
	await expect(page.getByTestId('template-draft-badge')).toBeVisible()
})
