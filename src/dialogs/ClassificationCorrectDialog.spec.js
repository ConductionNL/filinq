/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The correction dialog of the suggestions page: it confirms the suggestion
 * with only what the person changed, refreshes the page and closes; a
 * refusal stays on the page with its message and the dialog open.
 *
 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
 */

const { nextTick } = require('vue')

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/dialogs', () => ({
	showError: jest.fn(),
	showSuccess: jest.fn(),
}))
jest.mock('@nextcloud/event-bus', () => ({ emit: jest.fn() }))
jest.mock('../modals/ClassificationCorrectModal.vue', () => ({
	__esModule: true,
	default: require('../../tests/jest/renderGolden.js').stubComponent(
		'ClassificationCorrectModal',
		[],
	),
}))
jest.mock('../services/classification.js', () => ({
	confirm: jest.fn(),
	confirmBody: jest.fn((record, choices) => ({ ...choices })),
	dossierOptions: jest.fn(() => Promise.resolve([{ id: 'd-1', label: 'Dossier one' }])),
}))

const { showError, showSuccess } = require('@nextcloud/dialogs')
const { emit } = require('@nextcloud/event-bus')
const { renderStubbed } = require('../../tests/jest/renderGolden.js')
const { confirm } = require('../services/classification.js')
const ClassificationCorrectDialog = require('./ClassificationCorrectDialog.vue').default

const ROW = { fileId: 812010, suggestedDocumentType: 'factuur' }

/**
 * Let pending promises and renders settle.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 4; i++) {
		await Promise.resolve()
		await nextTick()
	}
}

/**
 * Mount the dialog with its close event recorded.
 *
 * @return {Promise<object>} The rendered dialog and the close spy.
 */
async function mountDialog() {
	const onClose = jest.fn()
	const rendered = await renderStubbed(ClassificationCorrectDialog, {
		props: { object: ROW, onClose },
	})
	await settle()
	return { ...rendered, onClose }
}

/**
 * Confirm with a choice, as the correction modal does.
 *
 * @param {object} rendered The rendered dialog.
 * @param {object} choices The picker choices.
 * @return {Promise<void>}
 */
async function submit(rendered, choices) {
	await rendered.stubs
		.find((stub) => stub.name === 'ClassificationCorrectModal')
		.attrs.onConfirm(choices)
	await settle()
}

describe('ClassificationCorrectDialog', () => {
	beforeEach(() => jest.clearAllMocks())

	it('hands the modal the row and the dossiers it can file in', async () => {
		const rendered = await mountDialog()
		const attrs = rendered.stubs.find(
			(stub) => stub.name === 'ClassificationCorrectModal',
		).attrs
		expect(attrs.record).toEqual(ROW)
		expect(attrs.dossiers).toEqual([{ id: 'd-1', label: 'Dossier one' }])
	})

	it('confirms with the changed fields, refreshes the page and closes', async () => {
		confirm.mockResolvedValue({ ok: true })
		const rendered = await mountDialog()
		await submit(rendered, { documentType: 'besluit' })
		expect(confirm).toHaveBeenCalledWith(812010, { documentType: 'besluit' })
		expect(showSuccess).toHaveBeenCalledWith('Confirmed with your corrections')
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('says someone decided first on a 409 and stays open', async () => {
		confirm.mockResolvedValue({ ok: false, status: 409 })
		const rendered = await mountDialog()
		await submit(rendered, { documentType: 'besluit' })
		expect(showError).toHaveBeenCalledWith('Someone already decided this suggestion.')
		expect(emit).not.toHaveBeenCalled()
		expect(rendered.onClose).not.toHaveBeenCalled()
	})
})
