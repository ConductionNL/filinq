/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Save All never wipes the stored register/schema bindings it has not read yet.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-settings-rest-api-req-set-06
 */

import Settings from './Settings.vue'

jest.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'test-token' }))
jest.mock('@nextcloud/dialogs', () => ({
	showError: () => {},
	showSuccess: () => {},
}))
jest.mock('@conduction/nextcloud-vue', () => ({ CnAdminSettingsShell: {} }))
jest.mock('@nextcloud/vue', () => ({
	NcButton: {},
	NcCheckboxRadioSwitch: {},
	NcLoadingIcon: {},
	NcNoteCard: {},
	NcSelect: {},
	NcSettingsSection: {},
	NcTextField: {},
}))
jest.mock('vue-material-design-icons/AccountSearchOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/FileExportOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/OpenInNew.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/Restart.vue', () => ({}))
jest.mock('./EmailIngestionSettings.vue', () => ({}))
jest.mock('./MailArchiveImportSettings.vue', () => ({}))
jest.mock('./EntityTypeSelector.vue', () => ({}))
jest.mock('./PageLayoutSettings.vue', () => ({}))
jest.mock('./SignerIdentitySettings.vue', () => ({}))
jest.mock('./SigningSourcesSettings.vue', () => ({}))
jest.mock('../../services/conformance.js', () => ({
	fetchValidatorStatus: () => new Promise(() => {}),
}))

/**
 * Run saveAll on a minimal page state and return the POSTed payload.
 *
 * @param {object} state The page state that differs per test.
 * @return {object} The JSON body sent to api/settings.
 */
function savedPayload(state) {
	const fetch = jest.fn(() =>
		Promise.resolve({ ok: true, json: () => Promise.resolve({}) }),
	)
	global.fetch = fetch
	const context = {
		outputSubfolderError: null,
		unattendedThresholdError: null,
		ocrLanguages: { eng: true },
		settings: {},
		enabledEntityTypes: [],
		entityTypeBases: {},
		objectTypes: ['publicationConsent', 'template'],
		saving: false,
		...state,
	}

	Settings.methods.saveAll.call(context)

	const [url, init] = fetch.mock.calls[0]
	expect(url).toBe('/index.php/apps/filinq/api/settings')
	return JSON.parse(init.body)
}

beforeEach(() => {
	global.t = (app, text) => text
})

test('a save before the bindings were read leaves them out', () => {
	const payload = savedPayload({
		bindingsLoaded: false,
		sections: {
			publicationConsent: { selectedRegister: '', selectedSchema: '' },
			template: { selectedRegister: '', selectedSchema: '' },
		},
	})

	expect(payload).not.toHaveProperty('publicationConsent_register')
	expect(payload).not.toHaveProperty('publicationConsent_schema')
	expect(payload).not.toHaveProperty('template_register')
})

test('a save after the bindings were read sends them, an emptied one as empty', () => {
	const payload = savedPayload({
		bindingsLoaded: true,
		sections: {
			publicationConsent: {
				selectedRegister: { value: '27' },
				selectedSchema: { value: '43' },
			},
			template: { selectedRegister: '', selectedSchema: '' },
		},
	})

	expect(payload.publicationConsent_register).toBe('27')
	expect(payload.publicationConsent_schema).toBe('43')
	expect(payload.template_register).toBe('')
})
