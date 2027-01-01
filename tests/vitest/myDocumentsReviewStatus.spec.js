// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * My documents shows per file whether a person checked it. The status is read
 * in one call for the files on the page, and a file nobody checked says so.
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#scenario-a-page-of-documents
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { loadSfcOptions } from './sfc/sfcOptions.js'

const nl = JSON.parse(
	readFileSync(join(process.cwd(), 'l10n/source/nl.json'), 'utf8'),
).translations

const fetchReviewMarks = vi.hoisted(() => vi.fn())
vi.mock('@nextcloud/axios', () => ({ default: vi.fn() }))
vi.mock('../../src/store/store.js', () => ({
	fileViewerStore: {},
	myDocumentsStore: {},
}))
vi.mock('../../src/services/reviewMark.js', () => ({ fetchReviewMarks }))
vi.mock('@nextcloud/dialogs', () => ({ showError: vi.fn(), showSuccess: vi.fn() }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars = {}) =>
		(nl[text] ?? text).replace(/\{(\w+)\}/g, (m, k) => vars[k] ?? m),
	translatePlural: (app, one) => one,
}))

const options = await loadSfcOptions(
	join(process.cwd(), 'src/views/myDocuments/MyDocumentsIndex.vue'),
)

const CHECKED = { fileId: 11, isFolder: false }
const UNCHECKED = { fileId: 12, isFolder: false }

/**
 * A stand-in instance of the page with the methods the status column uses.
 *
 * @return {object} The instance.
 */
function page() {
	const instance = { reviewMarks: {} }
	for (const name of [
		'loadReviewMarks',
		'statusLabel',
		'statusTitle',
		'formatDate',
	]) {
		instance[name] = options.methods[name].bind(instance)
	}
	return instance
}

describe('My documents: the status of a page of documents', () => {
	beforeEach(() => {
		fetchReviewMarks.mockReset()
		// The server answers for the checked file only; the unchecked one is absent.
		fetchReviewMarks.mockResolvedValue({
			11: { checkedBy: 'anna', checkedAt: '2026-11-02T10:00:00Z' },
		})
	})

	it('reads the marks of the whole page in one call', async () => {
		const vm = page()
		await vm.loadReviewMarks([
			CHECKED,
			UNCHECKED,
			{ fileId: 13, isFolder: true },
		])
		expect(fetchReviewMarks).toHaveBeenCalledTimes(1)
		expect(fetchReviewMarks).toHaveBeenCalledWith([11, 12])
	})

	it('says Gecontroleerd on the checked row and Niet gecontroleerd on the other', async () => {
		const vm = page()
		await vm.loadReviewMarks([CHECKED, UNCHECKED])
		expect(vm.statusLabel(CHECKED)).toBe('Gecontroleerd')
		expect(vm.statusLabel(UNCHECKED)).toBe('Niet gecontroleerd')
	})

	it('names who checked the file only on the checked row', async () => {
		const vm = page()
		await vm.loadReviewMarks([CHECKED, UNCHECKED])
		expect(vm.statusTitle(CHECKED)).toMatch(/^Gecontroleerd door anna op /)
		expect(vm.statusTitle(UNCHECKED)).toBe('')
	})

	it('keeps saying Niet gecontroleerd when the marks cannot be read', async () => {
		fetchReviewMarks.mockRejectedValue(new Error('offline'))
		const vm = page()
		await vm.loadReviewMarks([CHECKED, UNCHECKED])
		expect(vm.statusLabel(CHECKED)).toBe('Niet gecontroleerd')
	})
})
