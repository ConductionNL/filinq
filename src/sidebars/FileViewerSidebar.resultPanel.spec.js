/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The just-finished result panel (image-redaction, live-a5 22:58Z): the
 * removed values are the run's own detected entities, the incomplete banner
 * shows only for an incomplete run, and the image warnings sit above the
 * result list instead of under the sticky action bar.
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */

import { readFileSync } from 'fs'
import { join } from 'path'
import FileViewerSidebar from './FileViewerSidebar.vue'

jest.mock('@nextcloud/router', () => ({
	generateUrl: (url, params) => 'url:' + JSON.stringify([url, params ?? null]),
	generateRemoteUrl: (service) => 'remote:' + service,
}))
jest.mock('@nextcloud/l10n', () => ({
	translate: (a, s) => s,
	translatePlural: (a, s) => s,
}))
jest.mock('@nextcloud/dialogs', () => ({
	showError: () => {},
	showSuccess: () => {},
}))
jest.mock('@nextcloud/vue', () => ({}))
jest.mock('@conduction/nextcloud-vue', () => ({ CnDialog: { name: 'CnDialog' } }))
jest.mock('@nextcloud/auth', () => ({ getCurrentUser: () => null }))
jest.mock('../store/modules/settings.js', () => ({
	useSettingsStore: () => ({ getConfig: null }),
}))
jest.mock('jszip', () => ({}))
jest.mock('../store/store.js', () => ({}))
jest.mock('../store/modules/anonymization.js', () => ({
	entryIsChecked: () => false,
}))
jest.mock('../services/bases.js', () => ({}))
jest.mock('../services/entityTypes.js', () => ({
	ENTITY_TYPES: [],
	entityTypeLabel: () => '',
}))
jest.mock('../services/pseudonymisation.js', () => ({}))
jest.mock('../services/redactionAccessibility.js', () => ({}))
jest.mock('../services/sanitization.js', () => ({}))
jest.mock('../services/documentLeafTabs.js', () => ({}))
jest.mock('../assets/upload.png', () => 'upload.png')
jest.mock('vue-material-design-icons/FileDocumentOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/Download.vue', () => ({}))
jest.mock('vue-material-design-icons/FileHidden.vue', () => ({}))
jest.mock('vue-material-design-icons/KeyVariant.vue', () => ({}))
jest.mock('vue-material-design-icons/Plus.vue', () => ({}))
jest.mock('vue-material-design-icons/ShieldLockOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/ShieldRefreshOutline.vue', () => ({}))
jest.mock('vue-material-design-icons/CertificateOutline.vue', () => ({}))
jest.mock('../components/ClassificationCard.vue', () => ({}))
jest.mock('../components/DocumentLeafTabs.vue', () => ({}))
jest.mock('../components/DdEntityCard.vue', () => ({}))
jest.mock('../components/DdRemovedEntitiesList.vue', () => ({}))
jest.mock('../components/DdSearchBar.vue', () => ({}))
jest.mock('../components/DdToggle.vue', () => ({}))
jest.mock('../components/ReviewMarkCard.vue', () => ({}))
jest.mock('../dialogs/ProhibitionBlockedDialog.vue', () => ({}))
jest.mock('../dialogs/RestoreOriginalDialog.vue', () => ({}))
jest.mock('../dialogs/ScopeRedactionDialog.vue', () => ({}))

const removedEntities = FileViewerSidebar.computed.removedEntities
const source = readFileSync(join(__dirname, 'FileViewerSidebar.vue'), 'utf8')

describe('FileViewerSidebar result panel', () => {
	it("lists the run's detected entities, a signature region included, not the looked-up placeholders", () => {
		const rows = removedEntities.call({
			isCompletedResult: true,
			entry: {
				entities: [
					{
						type: 'SIGNATURE',
						value: 'SIGNATURE region p1 0.1,0.2,0.3,0.1',
						included: true,
					},
					{ type: 'SSN', value: '111222333', included: true, count: 3 },
					{ type: 'EMAIL', value: 'a@b.nl', included: true, count: 2 },
					{ type: 'PERSON', value: 'kept', included: false },
				],
				resolvedEntities: [
					{ type: 'SIGNATURE', value: 'x', placeholder: '[SSN: 3]' },
					{ type: 'SSN', value: 'y', placeholder: '[EMAIL: 2]' },
				],
			},
		})

		expect(rows.map((r) => [r.type, r.value, r.count])).toEqual([
			['SIGNATURE', 'SIGNATURE region p1 0.1,0.2,0.3,0.1', 1],
			['SSN', '111222333', 3],
			['EMAIL', 'a@b.nl', 2],
		])
	})

	it('shows the incomplete banner only for an incomplete run', () => {
		const card = source.slice(
			0,
			source.indexOf("t('filinq', 'Anonymisation incomplete')"),
		)
		const opening = card.slice(card.lastIndexOf('<NcNoteCard'))

		expect(opening).toContain('v-if="entry.complete === false"')
		expect(opening).not.toContain('v-else')
	})

	it('puts the image warnings above the result states', () => {
		const warning = source.indexOf('data-testid="image-redaction-warning"')
		const states = source.indexOf('<div v-if="isLoading" class="entities-list">')

		expect(warning).toBeGreaterThan(-1)
		expect(warning).toBeLessThan(states)
	})
})
