/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Gate-19 e2e spec-coverage: the parts of openspec/specs/anonymization/spec.md
 * that an operator sees in the browser, beyond the backend-warning banner
 * (anonymiser-backend-warning.spec.ts) and the pipeline itself
 * (anonymization.spec.ts):
 *
 *   - the default output format control on the Detection tab (three modes,
 *     `pdf-only` persists and a save never coerces it away);
 *   - KENTEKEN in the "Entity types to detect" selector, on by default;
 *   - the upload widget accepting ODT from the picker and by extension on a
 *     drop, and still skipping an unsupported file with a message;
 *   - the "Publish always" / "Publish never" labels and their menu entries.
 *
 * The rest of the spec's uncovered scenarios are API contracts (outputFormat,
 * appendBasisSummary, prohibitionMatch, the skip-marked-relation gate): those
 * belong in the Newman collection, not here.
 *
 * Every test that changes a setting puts the value it found back afterwards,
 * through the same settings API the page saves to.
 */

import type { APIRequestContext, Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { dismissOverlays, go, navClick, waitForNcContentReady } from './_helpers.ts'

// @e2e openspec/specs/anonymization/spec.md#admin-selects-pdf-only-and-it-persists
// @e2e openspec/specs/anonymization/spec.md#saving-the-panel-never-clobbers-pdf-only
// @e2e openspec/specs/anonymization/spec.md#kenteken-is-selectable-in-settings
// @e2e openspec/specs/anonymization/spec.md#kenteken-is-enabled-by-default
// @e2e openspec/specs/anonymization/spec.md#an-odt-selected-from-the-file-picker-is-accepted
// @e2e openspec/specs/anonymization/spec.md#an-odt-dropped-without-a-mime-type-is-accepted-by-extension
// @e2e openspec/specs/anonymization/spec.md#previously-supported-formats-still-pass-and-unsupported-formats-are-still-rejected
// @e2e openspec/specs/anonymization/spec.md#menu-shows-the-renamed-labels
// @e2e openspec/specs/anonymization/spec.md#page-titles-and-addedit-dialogs-use-the-new-labels
// @e2e openspec/specs/anonymization/spec.md#both-policy-pages-open-from-the-menu

const DETECTION_TAB = '/index.php/settings/admin/filinq#detection'
const API_SETTINGS = '/index.php/apps/filinq/api/settings'
const OCS = { 'OCS-APIRequest': 'true' }

const OUTPUT_FORMAT_KEY = 'filinq.anonymisation.default_output_format'
const ENTITY_TYPES_KEY = 'filinq.anonymisation.enabled_entity_types'

const PDF_ONLY =
	/^(PDF only: delete the native anonymised file \(recommended\)|Alleen PDF.*)$/
const PDF_AND_NATIVE = /^(PDF and native file \(keep both\)|PDF en origineel.*)$/

/**
 * Read Filinq's settings as the admin.
 *
 * @param request The admin's API context.
 * @return The settings object.
 */
async function readSettings(
	request: APIRequestContext,
): Promise<Record<string, unknown>> {
	const res = await request.get(API_SETTINGS, { headers: OCS })
	expect(res.status(), `GET ${API_SETTINGS}`).toBe(200)
	return await res.json()
}

/**
 * Write some of Filinq's settings as the admin.
 *
 * @param request The admin's API context.
 * @param values  The keys to write.
 */
async function writeSettings(
	request: APIRequestContext,
	values: Record<string, unknown>,
): Promise<void> {
	const res = await request.post(API_SETTINGS, { headers: OCS, data: values })
	expect(res.status(), `POST ${API_SETTINGS}`).toBe(200)
}

/**
 * Open the admin settings on the Detection tab and wait for the settings to load.
 *
 * @param page The page.
 */
async function openDetectionTab(page: Page): Promise<void> {
	// Going to the same URL again only moves the fragment; reopening the
	// panel needs a real reload.
	if (page.url().includes('/settings/admin/filinq')) {
		await page.reload({ waitUntil: 'domcontentloaded' })
	} else {
		await page.goto(DETECTION_TAB, { waitUntil: 'domcontentloaded' })
	}
	await waitForNcContentReady(page)
	await dismissOverlays(page)
	// The entity-type switches come from the settings read: once they are
	// there, every control on the tab holds the stored value.
	await expect(
		page.locator('.entity-type-selector input[role="switch"]').first(),
	).toBeAttached({ timeout: 60_000 })
	await expect(
		page
			.getByRole('button', {
				name: /Save All Settings|Alle instellingen opslaan/,
			})
			.first(),
	).toBeEnabled({ timeout: 30_000 })
}

/**
 * The radio of one output-format option.
 *
 * @param page  The page.
 * @param label The option's label.
 * @return The radio input.
 */
function outputFormatRadio(page: Page, label: RegExp) {
	return page.getByRole('radio', { name: label })
}

/**
 * Click Save All Settings on the open tab and wait for the write.
 *
 * @param page The page.
 */
async function saveAll(page: Page): Promise<void> {
	const saved = page.waitForResponse(
		(r) =>
			new URL(r.url()).pathname.endsWith('/apps/filinq/api/settings')
			&& r.request().method() === 'POST',
		{ timeout: 60_000 },
	)
	await page
		.getByRole('button', { name: /Save All Settings|Alle instellingen opslaan/ })
		.first()
		.click()
	expect((await saved).status()).toBe(200)
}

test.describe('anonymization: the default output format control', () => {
	test.describe.configure({ mode: 'serial' })

	let original: unknown

	test.beforeAll(async ({ request }) => {
		original = (await readSettings(request))[OUTPUT_FORMAT_KEY]
	})

	test.afterAll(async ({ request }) => {
		await writeSettings(request, { [OUTPUT_FORMAT_KEY]: original ?? 'pdf-only' })
	})

	test('the admin selects PDF only, saves, and the panel opens on PDF only again', async ({
		page,
		request,
	}) => {
		// Start from another mode, so choosing PDF only is a real change.
		await writeSettings(request, { [OUTPUT_FORMAT_KEY]: 'pdf' })
		await openDetectionTab(page)

		// Three modes, not a two-state toggle.
		await expect(
			page.locator('input[name="anonymisation_output_format"]'),
		).toHaveCount(3)
		await expect(outputFormatRadio(page, PDF_AND_NATIVE)).toBeChecked()

		await outputFormatRadio(page, PDF_ONLY).check({ force: true })
		await saveAll(page)

		expect((await readSettings(request))[OUTPUT_FORMAT_KEY]).toBe('pdf-only')

		await openDetectionTab(page)
		await expect(outputFormatRadio(page, PDF_ONLY)).toBeChecked()
		await expect(outputFormatRadio(page, PDF_AND_NATIVE)).not.toBeChecked()
	})

	test('saving the panel without touching the control keeps pdf-only', async ({
		page,
		request,
	}) => {
		await writeSettings(request, { [OUTPUT_FORMAT_KEY]: 'pdf-only' })
		await openDetectionTab(page)
		await expect(outputFormatRadio(page, PDF_ONLY)).toBeChecked()

		await saveAll(page)

		expect((await readSettings(request))[OUTPUT_FORMAT_KEY]).toBe('pdf-only')
	})
})

test.describe('anonymization: KENTEKEN in the entity-type selector', () => {
	test.describe.configure({ mode: 'serial' })

	let original: unknown

	test.beforeAll(async ({ request }) => {
		original = (await readSettings(request))[ENTITY_TYPES_KEY]
	})

	test.afterAll(async ({ request }) => {
		await writeSettings(request, {
			[ENTITY_TYPES_KEY]: Array.isArray(original) ? original : [],
		})
	})

	/**
	 * The KENTEKEN switch in the "Entity types to detect" section.
	 *
	 * @param page The page.
	 * @return The switch input.
	 */
	function kentekenSwitch(page: Page) {
		return page
			.locator('.entity-type-selector')
			.getByRole('switch', { name: 'KENTEKEN', exact: true })
	}

	test('with no stored selection every type is on, KENTEKEN included', async ({
		page,
		request,
	}) => {
		// An empty selection is "nothing stored": every curated type is detected.
		await writeSettings(request, { [ENTITY_TYPES_KEY]: [] })
		await openDetectionTab(page)

		await expect(kentekenSwitch(page)).toBeVisible()
		await expect(kentekenSwitch(page)).toBeChecked()
		const switches = page.locator('.entity-type-selector').getByRole('switch')
		const count = await switches.count()
		expect(count, 'the curated list is more than one type').toBeGreaterThan(1)
		for (let i = 0; i < count; i++) {
			await expect(switches.nth(i)).toBeChecked()
		}
		await expect(page.locator('.entity-type-selector__hint')).toHaveText(
			/All entity types are detected|Alle entiteittypen/,
		)
	})

	test('KENTEKEN can be switched off and back on, and the choice is stored', async ({
		page,
		request,
	}) => {
		await writeSettings(request, { [ENTITY_TYPES_KEY]: [] })
		await openDetectionTab(page)

		await kentekenSwitch(page).click({ force: true })
		await expect(kentekenSwitch(page)).not.toBeChecked()
		await saveAll(page)

		const stored = (await readSettings(request))[ENTITY_TYPES_KEY] as string[]
		expect(stored).not.toContain('KENTEKEN')
		expect(stored.length, 'the other types stay on').toBeGreaterThan(0)

		await openDetectionTab(page)
		await expect(kentekenSwitch(page)).not.toBeChecked()
		await kentekenSwitch(page).click({ force: true })
		await expect(kentekenSwitch(page)).toBeChecked()
		await saveAll(page)

		expect(
			(await readSettings(request))[ENTITY_TYPES_KEY] as string[],
		).toContain('KENTEKEN')
	})
})

test.describe('anonymization: the upload widget accepts ODT', () => {
	const ODT_MIME = 'application/vnd.oasis.opendocument.text'

	/**
	 * The upload widget's hidden file input.
	 *
	 * @param page The page.
	 * @return The input.
	 */
	function fileInput(page: Page) {
		return page.locator('.drop-zone input[type="file"]').first()
	}

	/**
	 * The error toast that names the skipped files.
	 *
	 * @param page The page.
	 * @return The toast.
	 */
	function skipToast(page: Page) {
		return page.locator('span').filter({ hasText: /Skipped:|Overgeslagen:/ })
	}

	/**
	 * The upload dialog.
	 *
	 * @param page The page.
	 * @return The dialog.
	 */
	function uploadDialog(page: Page) {
		return page.getByRole('dialog').filter({
			hasText: /Continue to anonymization|Doorgaan naar anonimisering/,
		})
	}

	test.beforeEach(async ({ page }) => {
		await go(page, 'anonymization')
		await expect(page.locator('.drop-zone')).toBeVisible()
	})

	test('an ODT picked in the file picker opens the upload dialog for that document', async ({
		page,
	}) => {
		await expect(fileInput(page)).toHaveAttribute('accept', /(^|,)\.odt(,|$)/)
		await expect(fileInput(page)).toHaveAttribute(
			'accept',
			new RegExp(ODT_MIME.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')),
		)

		await fileInput(page).setInputFiles({
			name: 'brief.odt',
			mimeType: ODT_MIME,
			buffer: Buffer.from('odt'),
		})

		await expect(uploadDialog(page)).toBeVisible()
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'brief.odt',
		)
		await expect(skipToast(page)).toHaveCount(0)

		await uploadDialog(page)
			.getByRole('button', { name: /^(Cancel|Annuleren)$/ })
			.click()
		await expect(uploadDialog(page)).toHaveCount(0)
	})

	test('an ODT dropped without a MIME type is accepted on its extension', async ({
		page,
	}) => {
		await page.locator('.drop-zone').evaluate((zone) => {
			const transfer = new DataTransfer()
			transfer.items.add(new File(['odt'], 'brief.odt', { type: '' }))
			zone.dispatchEvent(
				new DragEvent('drop', {
					dataTransfer: transfer,
					bubbles: true,
					cancelable: true,
				}),
			)
		})

		await expect(uploadDialog(page)).toBeVisible()
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'brief.odt',
		)
		await expect(skipToast(page)).toHaveCount(0)
	})

	test('a batch keeps docx, odt, pdf, txt and eml and skips the xlsx with a message', async ({
		page,
	}) => {
		await fileInput(page).setInputFiles([
			{
				name: 'a.docx',
				mimeType:
					'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
				buffer: Buffer.from('x'),
			},
			{ name: 'b.odt', mimeType: ODT_MIME, buffer: Buffer.from('x') },
			{ name: 'c.pdf', mimeType: 'application/pdf', buffer: Buffer.from('x') },
			{ name: 'd.txt', mimeType: 'text/plain', buffer: Buffer.from('x') },
			{ name: 'e.eml', mimeType: 'message/rfc822', buffer: Buffer.from('x') },
			{
				name: 'report.xlsx',
				mimeType:
					'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				buffer: Buffer.from('x'),
			},
		])

		// The skip message names the xlsx, and only the xlsx.
		const skipped = skipToast(page)
		await expect(skipped).toBeVisible()
		await expect(skipped).toContainText('report.xlsx')
		for (const name of ['a.docx', 'b.odt', 'c.pdf', 'd.txt', 'e.eml']) {
			await expect(skipped).not.toContainText(name)
		}

		// Five accepted files: the dialog asks for a dossier name.
		await expect(uploadDialog(page)).toBeVisible()
		await expect(
			uploadDialog(page).getByRole('textbox', {
				name: /Dossier name|Dossiernaam/,
			}),
		).toBeVisible()
	})

	test('an xlsx next to one ODT leaves exactly that ODT', async ({ page }) => {
		await fileInput(page).setInputFiles([
			{ name: 'brief.odt', mimeType: ODT_MIME, buffer: Buffer.from('x') },
			{
				name: 'report.xlsx',
				mimeType:
					'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
				buffer: Buffer.from('x'),
			},
		])

		await expect(skipToast(page)).toContainText('report.xlsx')
		await expect(uploadDialog(page).locator('.single-file__name')).toHaveText(
			'brief.odt',
		)
	})
})

test.describe('anonymization: Publish always and Publish never', () => {
	/**
	 * The navigation entry with this label.
	 *
	 * @param page  The page.
	 * @param label The entry's label.
	 * @return The entry.
	 */
	function navEntry(page: Page, label: string) {
		return page
			.locator(
				`#app-navigation a[title="${label}"], .app-navigation a[title="${label}"]`,
			)
			.first()
	}

	test('the menu lists Publish always and Publish never beneath Consent Management', async ({
		page,
	}) => {
		await go(page, '')

		const consent = navEntry(page, 'Consent Management')
		const always = navEntry(page, 'Publish always')
		const never = navEntry(page, 'Publish never')
		await expect(consent).toBeVisible()
		await expect(always).toBeVisible()
		await expect(never).toBeVisible()
		await expect(always).toContainText('Publish always')
		await expect(never).toContainText('Publish never')

		// The old names are gone from the menu.
		await expect(
			page.locator('#app-navigation, .app-navigation').first(),
		).not.toContainText(/Standing consents?|Prohibitions?/i)

		// Directly beneath Consent Management, in that order.
		const labels = await page
			.locator('#app-navigation a[title], .app-navigation a[title]')
			.evaluateAll((links) => links.map((a) => a.getAttribute('title')))
		const at = labels.indexOf('Consent Management')
		expect(at, 'Consent Management is in the menu').toBeGreaterThanOrEqual(0)
		expect(labels.slice(at + 1, at + 3)).toEqual([
			'Publish always',
			'Publish never',
		])

		// Each carries an icon.
		await expect(always.locator('svg').first()).toBeVisible()
		await expect(never.locator('svg').first()).toBeVisible()
	})

	for (const surface of [
		{
			label: 'Publish always',
			path: /\/policy\/standing-consents$/,
			add: 'Add publish-always rule',
		},
		{
			label: 'Publish never',
			path: /\/policy\/prohibitions$/,
			add: 'Add publish-never rule',
		},
	]) {
		test(`${surface.label} opens from the menu, titled and with its own add dialog`, async ({
			page,
		}) => {
			await go(page, '')
			await navClick(page, surface.label)

			await expect(page).toHaveURL(surface.path)
			await expect(
				page
					.getByRole('heading', { name: surface.label, exact: true })
					.first(),
			).toBeVisible()

			await page
				.getByRole('button', { name: /^(Add|Toevoegen)/ })
				.first()
				.click()
			const dialog = page.getByRole('dialog').filter({ hasText: surface.add })
			await expect(dialog).toBeVisible()
			await expect(
				dialog.getByRole('heading', { name: surface.add }),
			).toBeVisible()
		})
	}
})
