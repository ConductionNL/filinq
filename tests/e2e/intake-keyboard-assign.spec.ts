/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * keyboard-and-screen-reader-access: a clerk who uses no mouse assigns an
 * intake document. Every step is a key press (Tab to the row's actions,
 * Enter, the arrow keys in the menu, typing into the register, schema and
 * record pickers, Enter on Assign), and after each step the focused element
 * must show its focus (`:focus-visible`). The waiting document and the record
 * it goes to (a dossier) are seeded through OpenRegister's objects API.
 */

// @e2e openspec/specs/keyboard-and-screen-reader-access/spec.md#a-clerk-assigns-an-intake-document-with-the-keyboard

import type { Page } from '@playwright/test'

import { expect, test } from '@playwright/test'
import { go } from './spec-coverage/_helpers.ts'
import { harvestToken, jsonHeaders, TEST_PREFIX } from './workflows/_fixtures.ts'

/** OpenRegister's objects endpoint. */
const OBJECTS = '/index.php/apps/openregister/api/objects/filinq'

/**
 * Whether the focused element shows its focus.
 *
 * @param page The page.
 * @return What has focus and whether it is visibly focused.
 */
async function focusState(page: Page): Promise<{ tag: string; visible: boolean }> {
	return page.evaluate(() => {
		const el = document.activeElement as HTMLElement | null
		if (!el || el === document.body) {
			return { tag: 'body', visible: false }
		}
		// Visible means the browser treats the focus as one to show AND the
		// element (or the wrapper styling it) draws an outline or a ring.
		const drawn = (node: HTMLElement | null): boolean => {
			for (
				let n = node, depth = 0;
				n && depth < 3;
				n = n.parentElement, depth++
			) {
				const style = getComputedStyle(n)
				if (
					(style.outlineStyle !== 'none'
						&& parseFloat(style.outlineWidth) > 0)
					|| style.boxShadow !== 'none'
				) {
					return true
				}
			}
			return false
		}
		return {
			tag: el.tagName,
			visible: el.matches(':focus-visible') && drawn(el),
		}
	})
}

/**
 * Press a key and require visible focus afterwards.
 *
 * @param page The page.
 * @param key  The key.
 * @param step What the step is, for the failure message.
 * @return Resolves when checked.
 */
async function press(page: Page, key: string, step: string): Promise<void> {
	await page.keyboard.press(key)
	const state = await focusState(page)
	expect(state.visible, `focus is visible after ${step} (${state.tag})`).toBe(true)
}

/**
 * Type into the focused picker, choose the highlighted option with Enter.
 *
 * @param page The page.
 * @param text What to type.
 * @param step The step.
 * @return Resolves when chosen.
 */
async function pick(page: Page, text: string, step: string): Promise<void> {
	await page.keyboard.type(text)
	await expect(
		page
			.locator(
				'.vs__dropdown-option--highlight, [role="option"][aria-selected="true"]',
			)
			.first(),
	).toBeVisible({ timeout: 15_000 })
	await press(page, 'Enter', step)
}

test.describe('A clerk assigns an intake document with the keyboard', () => {
	let token = ''
	let docId = ''
	let dossierId = ''
	const subject = `${TEST_PREFIX} toetsenbord`
	const dossierName = `${TEST_PREFIX} Dossier toetsenbord`

	test.beforeAll(async ({ browser }) => {
		const page = await browser.newPage()
		token = await harvestToken(page)
		const doc = await page.request.post(`${OBJECTS}/intakeDocument`, {
			headers: jsonHeaders(token),
			data: {
				channel: 'mail',
				subject,
				sender: `${TEST_PREFIX}@voorbeeld.nl`,
				receivedAt: new Date().toISOString(),
				sourceRef: `${TEST_PREFIX}-keyboard`,
				status: 'received',
			},
		})
		expect(doc.status(), await doc.text()).toBeLessThan(300)
		const docBody = await doc.json()
		docId = String(docBody?.['@self']?.id || docBody?.id || '')
		const dossier = await page.request.post(`${OBJECTS}/dossier`, {
			headers: jsonHeaders(token),
			data: { name: dossierName, bases: [] },
		})
		expect(dossier.status(), await dossier.text()).toBeLessThan(300)
		const dossierBody = await dossier.json()
		dossierId = String(dossierBody?.['@self']?.id || dossierBody?.id || '')
		await page.close()
	})

	test.afterAll(async ({ browser }) => {
		const page = await browser.newPage()
		const fresh = await harvestToken(page)
		for (const path of [`intakeDocument/${docId}`, `dossier/${dossierId}`]) {
			await page.request
				.delete(`${OBJECTS}/${path}`, { headers: jsonHeaders(fresh) })
				.catch(() => null)
		}
		await page.close()
	})

	test('the document is assigned with only the keyboard and focus stays visible', async ({
		page,
	}) => {
		await go(page, 'intake')
		const row = page.getByRole('row', { name: new RegExp(subject) })
		await expect(row).toBeVisible({ timeout: 30_000 })
		const actions = row.getByRole('button').last()

		// Tab through the page until the row's actions button has focus.
		let reached = false
		for (let i = 0; i < 200 && !reached; i++) {
			await page.keyboard.press('Tab')
			reached = await actions.evaluate((el) => el === document.activeElement)
		}
		expect(reached, 'Tab reaches the row actions').toBe(true)
		expect(
			(await focusState(page)).visible,
			'focus is visible on the row actions',
		).toBe(true)

		await press(page, 'Enter', 'opening the row menu')
		const assignItem = page.getByRole('menuitem', { name: 'Assign' })
		await expect(assignItem).toBeVisible()
		for (let i = 0; i < 10; i++) {
			if (
				await assignItem.evaluate(
					(el) =>
						el === document.activeElement
						|| el.contains(document.activeElement),
				)
			) {
				break
			}
			await press(page, 'ArrowDown', 'moving through the menu')
		}
		await press(page, 'Enter', 'choosing Assign')

		const dialog = page
			.getByTestId('intake-assign-dialog')
			.or(page.getByRole('dialog'))
			.first()
		await expect(dialog).toBeVisible()

		// Register, schema, record: Tab to each picker, type, Enter.
		for (const [label, text] of [
			['Register', 'filinq'],
			['Schema', 'dossier'],
		]) {
			const picker = dialog
				.getByRole('combobox', { name: new RegExp(label, 'i') })
				.first()
			for (let i = 0; i < 15; i++) {
				if (await picker.evaluate((el) => el === document.activeElement)) {
					break
				}
				await press(page, 'Tab', `tabbing to ${label}`)
			}
			await pick(page, text, `choosing the ${label.toLowerCase()}`)
		}
		const record = dialog.getByRole('combobox', { name: /Record/i }).first()
		await expect(record).toBeEnabled({ timeout: 15_000 })
		for (let i = 0; i < 15; i++) {
			if (await record.evaluate((el) => el === document.activeElement)) {
				break
			}
			await press(page, 'Tab', 'tabbing to the record')
		}
		await pick(page, dossierName, 'choosing the record')

		const confirm = dialog.getByRole('button', { name: 'Assign', exact: true })
		await expect(confirm).toBeEnabled()
		for (let i = 0; i < 15; i++) {
			if (await confirm.evaluate((el) => el === document.activeElement)) {
				break
			}
			await press(page, 'Tab', 'tabbing to Assign')
		}
		await page.keyboard.press('Enter')
		await expect(dialog).toBeHidden({ timeout: 30_000 })

		const stored = await (
			await page.request.get(`${OBJECTS}/intakeDocument/${docId}`, {
				headers: jsonHeaders(token),
			})
		).json()
		const object = stored.object ?? stored
		expect(object.status).toBe('assigned')
		expect(JSON.stringify(object)).toContain(dossierId)
	})
})
