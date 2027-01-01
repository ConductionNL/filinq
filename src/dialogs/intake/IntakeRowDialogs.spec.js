/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dialogs the Intake page opens from a row or its header: each calls
 * filinq's own route for the row, refreshes the page and closes; a refusal
 * stays in the dialog with its message.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */

const { nextTick } = require('vue')

jest.mock('@nextcloud/l10n', () => ({ translate: (app, text) => text }))
jest.mock('@nextcloud/dialogs', () => ({ showError: jest.fn(), showSuccess: jest.fn() }))
jest.mock('@nextcloud/event-bus', () => ({ emit: jest.fn() }))
jest.mock('../IntakeAssignDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent('IntakeAssignDialog', []),
}))
jest.mock('../IntakeDeadlineDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent('IntakeDeadlineDialog', []),
}))
jest.mock('../FieldSuggestionDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent('FieldSuggestionDialog', []),
}))
jest.mock('../IntakeNotesDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent('IntakeNotesDialog', []),
}))
jest.mock('../../modals/PdfPasswordModal.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent('PdfPasswordModal', []),
}))
jest.mock('../../services/intakeService.js', () => ({
	assignIntakeDocument: jest.fn(),
	changeIntakeDeadline: jest.fn(),
}))
jest.mock('../../services/fieldFill.js', () => ({
	decideFields: jest.fn(),
	fetchFieldFillStatus: jest.fn(),
	idOf: jest.fn((suggestion) => suggestion && suggestion.id),
	suggestFields: jest.fn(),
}))

const { showError } = require('@nextcloud/dialogs')
const { emit } = require('@nextcloud/event-bus')
const { renderStubbed } = require('../../../tests/jest/renderGolden.js')
const { decideFields, fetchFieldFillStatus, suggestFields } = require('../../services/fieldFill.js')
const { assignIntakeDocument, changeIntakeDeadline } = require('../../services/intakeService.js')
const IntakeAssignRowDialog = require('./IntakeAssignRowDialog.vue').default
const IntakeDeadlineRowDialog = require('./IntakeDeadlineRowDialog.vue').default
const IntakeFieldFillRowDialog = require('./IntakeFieldFillRowDialog.vue').default
const IntakeNotesRowDialog = require('./IntakeNotesRowDialog.vue').default
const IntakeUnlockRowDialog = require('./IntakeUnlockRowDialog.vue').default

const ROW = { uuid: 'in-1', file: 42, subject: 'Aanvraag' }
const RECORD = { register: 'cases', schema: 'case', id: 'c-1' }

/**
 * Let pending promises and renders settle.
 *
 * @return {Promise<void>}
 */
async function settle() {
	for (let i = 0; i < 6; i++) {
		await Promise.resolve()
		await nextTick()
	}
}

/**
 * Mount a dialog with its close event recorded.
 *
 * @param {object} component The dialog.
 * @param {object} props Its props besides the close listener.
 * @return {Promise<object>} The rendered dialog and the close spy.
 */
async function mount(component, props = {}) {
	const onClose = jest.fn()
	const rendered = await renderStubbed(component, { props: { object: ROW, ...props, onClose } })
	await settle()
	return { ...rendered, onClose }
}

/**
 * The attributes a stubbed child received.
 *
 * @param {object} rendered The rendered dialog.
 * @param {string} name The child's name.
 * @return {object|undefined} Its attributes.
 */
function child(rendered, name) {
	return [...rendered.stubs].reverse().find((stub) => stub.name === name)?.attrs
}

describe('IntakeAssignRowDialog', () => {
	beforeEach(() => jest.clearAllMocks())

	it('assigns the row to the chosen record, refreshes and offers field filling', async () => {
		assignIntakeDocument.mockResolvedValue({})
		const rendered = await mount(IntakeAssignRowDialog)
		expect(child(rendered, 'IntakeAssignDialog').document).toEqual(ROW)
		await child(rendered, 'IntakeAssignDialog').onConfirm(RECORD)
		await settle()
		expect(assignIntakeDocument).toHaveBeenCalledWith('in-1', RECORD)
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		const offer = child(rendered, 'IntakeFieldFillRowDialog')
		expect(offer.target).toEqual(RECORD)
		expect(offer.offered).toBe(true)
	})

	it('keeps the dialog open with the refusal when the assignment is refused', async () => {
		assignIntakeDocument.mockRejectedValue({ response: { data: { error: 'No write rights on the record' } } })
		const rendered = await mount(IntakeAssignRowDialog)
		await child(rendered, 'IntakeAssignDialog').onConfirm(RECORD)
		await settle()
		expect(child(rendered, 'IntakeAssignDialog').error).toBe('No write rights on the record')
		expect(emit).not.toHaveBeenCalled()
		expect(rendered.onClose).not.toHaveBeenCalled()
	})
})

describe('IntakeDeadlineRowDialog', () => {
	beforeEach(() => jest.clearAllMocks())

	it('moves the deadline with the reason, refreshes and closes', async () => {
		changeIntakeDeadline.mockResolvedValue({})
		const rendered = await mount(IntakeDeadlineRowDialog)
		await child(rendered, 'IntakeDeadlineDialog').onConfirm({ deadline: '2027-02-01', reason: 'Asked for more time' })
		await settle()
		expect(changeIntakeDeadline).toHaveBeenCalledWith('in-1', '2027-02-01', 'Asked for more time')
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('shows the fallback message when the move is refused without one', async () => {
		changeIntakeDeadline.mockRejectedValue(new Error('down'))
		const rendered = await mount(IntakeDeadlineRowDialog)
		await child(rendered, 'IntakeDeadlineDialog').onConfirm({ deadline: '2027-02-01', reason: 'x' })
		await settle()
		expect(child(rendered, 'IntakeDeadlineDialog').error).toBe('The deadline was not changed.')
		expect(rendered.onClose).not.toHaveBeenCalled()
	})
})

describe('IntakeFieldFillRowDialog', () => {
	beforeEach(() => jest.clearAllMocks())

	it('suggests values for the record the document is on and saves the decisions', async () => {
		fetchFieldFillStatus.mockResolvedValue({ available: true })
		suggestFields.mockResolvedValue({ id: 's-1', fields: [] })
		decideFields.mockResolvedValue({})
		const rendered = await mount(IntakeFieldFillRowDialog, { object: { ...ROW, assignedTo: RECORD } })
		expect(suggestFields).toHaveBeenCalledWith({ fileId: 42, register: 'cases', schema: 'case', objectId: 'c-1' })
		await child(rendered, 'FieldSuggestionDialog').onConfirm({ title: 'accept' })
		await settle()
		expect(decideFields).toHaveBeenCalledWith('s-1', { title: 'accept' })
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('says so and closes when field filling is not available', async () => {
		fetchFieldFillStatus.mockResolvedValue({ available: false })
		const rendered = await mount(IntakeFieldFillRowDialog, { target: RECORD })
		expect(suggestFields).not.toHaveBeenCalled()
		expect(showError).toHaveBeenCalledWith('The fields could not be filled from the document.')
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('closes quietly when an offer finds field filling not available', async () => {
		fetchFieldFillStatus.mockResolvedValue({ available: false })
		const rendered = await mount(IntakeFieldFillRowDialog, { target: RECORD, offered: true })
		expect(showError).not.toHaveBeenCalled()
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('says nothing when an offer after an assignment finds nothing to suggest', async () => {
		fetchFieldFillStatus.mockResolvedValue({ available: true })
		suggestFields.mockRejectedValue({ response: { status: 409 } })
		const rendered = await mount(IntakeFieldFillRowDialog, { target: RECORD, offered: true })
		expect(showError).not.toHaveBeenCalled()
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})

	it('says why when the clerk asked and the fields could not be filled', async () => {
		fetchFieldFillStatus.mockResolvedValue({ available: true })
		suggestFields.mockRejectedValue({ response: { status: 409 } })
		const rendered = await mount(IntakeFieldFillRowDialog, { target: RECORD })
		expect(showError).toHaveBeenCalledWith('The fields could not be filled from the document.')
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
	})
})

describe('IntakeNotesRowDialog and IntakeUnlockRowDialog', () => {
	beforeEach(() => jest.clearAllMocks())

	it('opens the notes of the row', async () => {
		const rendered = await mount(IntakeNotesRowDialog)
		expect(child(rendered, 'IntakeNotesDialog').document).toEqual(ROW)
	})

	it('unlocks the row\'s PDF and refreshes once the copy is made', async () => {
		const rendered = await mount(IntakeUnlockRowDialog, { object: { ...ROW, fileName: 'scan.PDF' } })
		const modal = child(rendered, 'PdfPasswordModal')
		expect(modal.intakeUuid).toBe('in-1')
		modal.onUnlocked({ fileId: 7 })
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
	})

	it('says a file that is not a PDF cannot be unlocked and closes', async () => {
		const rendered = await mount(IntakeUnlockRowDialog, { object: { ...ROW, fileName: 'brief.docx' } })
		expect(showError).toHaveBeenCalledWith('Only a PDF that is still locked can have its password removed.')
		expect(rendered.onClose).toHaveBeenCalledTimes(1)
		expect(child(rendered, 'PdfPasswordModal')).toBeUndefined()
	})
})
