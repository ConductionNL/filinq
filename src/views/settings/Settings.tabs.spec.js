/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * admin-settings-tabs: the admin page's tab strip (board FqInstellingen), the
 * tab the fragment opens, and the path under the title that names the open tab.
 */

import Settings from './Settings.vue'
import { initialTab, settingsTabs } from '../../services/settingsTabs.js'

jest.mock('@nextcloud/auth', () => ({ getRequestToken: () => 'test-token' }))
jest.mock('@nextcloud/dialogs', () => ({
	showError: () => {},
	showSuccess: () => {},
}))
jest.mock('@nextcloud/router', () => ({ generateUrl: (path) => '/index.php' + path }))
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
jest.mock('../../components/AnonymiserBackendWarning.vue', () => ({}))
jest.mock('./DocumentFinalityRuleSettings.vue', () => ({}))
jest.mock('./EmailIngestionSettings.vue', () => ({}))
jest.mock('./MailArchiveImportSettings.vue', () => ({}))
jest.mock('./EntityTypeSelector.vue', () => ({}))
jest.mock('./PageLayoutSettings.vue', () => ({}))
jest.mock('./SignerIdentitySettings.vue', () => ({}))
jest.mock('./SigningSourcesSettings.vue', () => ({}))
jest.mock('./SaveAllBar.vue', () => ({}))
jest.mock('../../services/conformance.js', () => ({
	fetchValidatorStatus: () => new Promise(() => {}),
}))

describe('admin settings tabs', () => {
	afterEach(() => {
		window.location.hash = ''
	})

	it('draws the seven tabs of the board, General first, ids that are fragments', () => {
		expect(settingsTabs().map((tab) => tab.id)).toEqual([
			'general',
			'detection',
			'documents',
			'signing',
			'archiving',
			'mail',
			'privacy',
		])
		for (const tab of settingsTabs()) {
			expect(tab.id).toMatch(/^[a-z]+(-[a-z]+)*$/)
			expect(tab.label).not.toBe('')
		}
	})

	it('opens the tab the fragment names', () => {
		window.location.hash = '#signing'
		expect(initialTab()).toBe('signing')
	})

	it('opens General when the fragment names no tab or an unknown one', () => {
		expect(initialTab()).toBe('general')
		window.location.hash = '#nonsense'
		expect(initialTab()).toBe('general')
	})

	it('names the open tab last in the path under the title', () => {
		const vm = { activeTab: 'mail', tabs: settingsTabs() }
		const crumbs = Settings.computed.breadcrumbs.call(vm)
		expect(crumbs.map((crumb) => crumb.label)).toEqual([
			'Administration settings',
			'Filinq',
			'Mail',
		])
		expect(crumbs[0].href).toBe('/index.php/settings/admin')
	})

	it('falls back to General in the path for an unknown tab', () => {
		const vm = { activeTab: 'nope', tabs: settingsTabs() }
		expect(Settings.computed.breadcrumbs.call(vm)[2].label).toBe('General')
	})
})
