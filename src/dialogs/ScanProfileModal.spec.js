/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The add scanner profile dialog of the intake channels page: a valid form is
 * added to the declared list and the page refreshes, an invalid one is not
 * sent, and a refused declaration stays in the dialog.
 *
 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
 */

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
}))
jest.mock('@conduction/nextcloud-vue', () => ({ CnDialog: {} }))
jest.mock('@nextcloud/dialogs', () => ({ showSuccess: jest.fn() }))
jest.mock('@nextcloud/event-bus', () => ({ emit: jest.fn() }))
jest.mock('../services/separatorSheets.js', () => ({
	listScanProfiles: jest.fn(),
}))
jest.mock('../services/scanProfiles.js', () => ({
	...jest.requireActual('../services/scanProfiles.js'),
	declareScanProfiles: jest.fn(),
}))

const { showSuccess } = require('@nextcloud/dialogs')
const { emit } = require('@nextcloud/event-bus')
const { renderStubbed } = require('../../tests/jest/renderGolden.js')
const { declareScanProfiles } = require('../services/scanProfiles.js')
const { listScanProfiles } = require('../services/separatorSheets.js')
const ScanProfileModal = require('./ScanProfileModal.vue').default

const EXISTING = {
	id: 'post',
	label: 'Post',
	watchedFolder: 'Scans/Post',
	resolution: 300,
	colourMode: 'colour',
	separatorMode: 'qr',
}

let rendered

/**
 * Mount the dialog.
 *
 * @return {Promise<object>} The rendered dialog and its close spy.
 */
async function mountDialog() {
	const onClose = jest.fn()
	rendered = await renderStubbed(ScanProfileModal, { props: { onClose } })
	return { ...rendered, onClose }
}

beforeEach(() => {
	jest.clearAllMocks()
	listScanProfiles.mockResolvedValue([EXISTING])
	declareScanProfiles.mockResolvedValue([])
})

afterEach(() => {
	rendered?.unmount()
	rendered = null
})

describe('ScanProfileModal', () => {
	it('adds the profile to the declared list, refreshes the page and closes', async () => {
		const { vm, onClose } = await mountDialog()
		Object.assign(vm.form, {
			label: ' Scanner 2e verdieping ',
			watchedFolder: 'Scans/Post/2e',
			resolution: '600',
			colourMode: 'blackAndWhite',
			separatorMode: 'blankPage',
		})

		await vm.add()

		expect(declareScanProfiles).toHaveBeenCalledWith([
			EXISTING,
			{
				id: 'scanner-2e-verdieping',
				label: 'Scanner 2e verdieping',
				watchedFolder: 'Scans/Post/2e',
				resolution: 600,
				colourMode: 'blackAndWhite',
				separatorMode: 'blankPage',
			},
		])
		expect(showSuccess).toHaveBeenCalledWith('Scanner profile added')
		expect(emit).toHaveBeenCalledWith('cn:page:refresh', {})
		expect(onClose).toHaveBeenCalledTimes(1)
		expect(vm.open).toBe(false)
	})

	it('does not send a form without a name or folder, and says what is missing', async () => {
		const { vm, onClose } = await mountDialog()
		vm.form.resolution = 20

		await vm.add()

		expect(declareScanProfiles).not.toHaveBeenCalled()
		expect(Object.keys(vm.errors).sort()).toEqual([
			'label',
			'resolution',
			'watchedFolder',
		])
		expect(onClose).not.toHaveBeenCalled()
	})

	it('keeps a refused declaration in the dialog with the server message', async () => {
		declareScanProfiles.mockRejectedValue({
			response: { data: { error: 'Only administrators declare profiles' } },
		})
		const { vm, onClose } = await mountDialog()
		Object.assign(vm.form, { label: 'Scanner', watchedFolder: 'Scans/X' })

		await vm.add()

		expect(vm.formError).toBe('Only administrators declare profiles')
		expect(vm.open).toBe(true)
		expect(vm.saving).toBe(false)
		expect(emit).not.toHaveBeenCalled()
		expect(onClose).not.toHaveBeenCalled()
	})

	it('closes when cancelled', async () => {
		const { vm, onClose } = await mountDialog()
		vm.onOpenChange(false)
		expect(onClose).toHaveBeenCalledTimes(1)
	})
})
