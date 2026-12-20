/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Only a maintainer is offered changes on the custom dictionary pages
 * (custom-dictionary-recognition): anybody else sees the dictionaries and
 * their terms without Add, Delete, Import, Add term or term removal.
 */

// @spec openspec/specs/custom-dictionary-recognition/spec.md

import { createApp, defineComponent, h, nextTick } from 'vue'
import CustomDictionaryDetail from './CustomDictionaryDetail.vue'
import CustomDictionaryIndex from './CustomDictionaryIndex.vue'
import { renderStubbed } from '../../../tests/jest/renderGolden.js'

global.mockDictionaryState ??= {}

// The Delete row action's label (the template also says "Delete" in a comment).
const DELETE_ACTION = /<x-slot name="default">\s*Delete\s*<\/x-slot>/

jest.mock('@nextcloud/l10n', () => ({
	getLanguage: () => 'en',
	translate: (app, text, vars) =>
		vars ? text + ' ' + JSON.stringify(vars) : text,
	translatePlural: (app, one, many, count) =>
		(count === 1 ? one : many) + ' #' + count,
}))
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: {
		get: () => Promise.resolve({ data: {} }),
		post: () => Promise.resolve({ data: {} }),
		put: () => Promise.resolve({ data: {} }),
	},
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (url) => '/index.php' + url,
}))
jest.mock('@conduction/nextcloud-vue', () => {
	const { defineComponent, h } = require('vue')
	const { stubComponent } = require('../../../tests/jest/renderGolden.js')
	return {
		CnConfirmDialog: stubComponent('CnConfirmDialog', []),
		CnStatusBadge: stubComponent('CnStatusBadge', []),
		// Renders one row's actions, and says whether the page offers Add.
		CnIndexPage: defineComponent({
			name: 'CnIndexPage',
			inheritAttrs: false,
			setup(props, { attrs, slots }) {
				return () =>
					h('x-cnindexpage', { 'data-show-add': String(attrs.showAdd) }, [
						slots['row-actions']
							? slots['row-actions']({
									row: { id: 'd-1', label: 'Codenames' },
								})
							: null,
					])
			},
		}),
	}
})
jest.mock('@nextcloud/vue', () => {
	const { stubComponent } = require('../../../tests/jest/renderGolden.js')
	return {
		__esModule: true,
		NcActionButton: stubComponent('NcActionButton', []),
		NcActions: stubComponent('NcActions', []),
		NcButton: stubComponent('NcButton', []),
		NcEmptyContent: stubComponent('NcEmptyContent', []),
		NcLoadingIcon: stubComponent('NcLoadingIcon', []),
		NcTextField: stubComponent('NcTextField', []),
	}
})
// vue3-jest compiles the script and the template of a `<script setup>`
// component separately and both name their first import `_vue`, so the
// template's `$setup.X` reads `vue.X`. Expose the library stubs there.
jest.mock('vue', () => {
	const vue = { ...jest.requireActual('vue') }
	for (const name of ['NcActionButton', 'NcActions']) {
		Object.defineProperty(vue, name, {
			get: () => require('@nextcloud/vue')[name],
		})
	}
	for (const name of ['CnIndexPage', 'CnStatusBadge', 'CnConfirmDialog']) {
		Object.defineProperty(vue, name, {
			get: () => require('@conduction/nextcloud-vue')[name],
		})
	}
	return vue
})
jest.mock('../../dialogs/CustomDictionaryFormDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent(
		'CustomDictionaryFormDialog',
		[],
	),
}))
jest.mock('../../dialogs/CustomDictionaryImportDialog.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent(
		'CustomDictionaryImportDialog',
		[],
	),
}))
jest.mock('vue-material-design-icons/Delete.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent(
		'DeleteIcon',
		[],
	),
}))
jest.mock('vue-material-design-icons/DotsHorizontal.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent(
		'DotsHorizontalIcon',
		[],
	),
}))
jest.mock('vue-material-design-icons/Pencil.vue', () => ({
	__esModule: true,
	default: require('../../../tests/jest/renderGolden.js').stubComponent(
		'PencilIcon',
		[],
	),
}))
jest.mock('../../store/store.js', () => ({
	customDictionaryStore: new Proxy((global.mockDictionaryState ??= {}), {
		get(target, key) {
			if (key in target) {
				return target[key]
			}
			return () => Promise.resolve([])
		},
	}),
}))

/**
 * Reset the faked store, for a maintainer or not.
 *
 * @param {boolean} canMaintain Whether the server says the user maintains dictionaries.
 * @return {void}
 */
function storeFor(canMaintain) {
	for (const key of Object.keys(global.mockDictionaryState)) {
		delete global.mockDictionaryState[key]
	}
	Object.assign(global.mockDictionaryState, {
		canMaintain,
		loading: false,
		termsLoading: false,
		error: '',
		dictionaries: [{ id: 'd-1', label: 'Codenames' }],
		dictionaryItem: {
			id: 'd-1',
			label: 'Codenames',
			matchMode: 'exact',
			active: true,
		},
		terms: [{ id: 't-1', value: 'Zilverreiger', label: '' }],
		importResult: null,
	})
}

/**
 * Mount the index page with the real index-page mock, stubs for the rest.
 *
 * @return {Promise<object>} `{ html, unmount }`.
 */
async function renderIndex() {
	const el = document.createElement('div')
	document.body.appendChild(el)
	const host = defineComponent({ render: () => h(CustomDictionaryIndex) })
	const app = createApp(host)
	app.config.globalProperties.$router = { push: () => {} }
	app.config.globalProperties.$route = { params: {}, query: {} }
	app.mount(el)
	await nextTick()
	await nextTick()
	return {
		html: () => el.innerHTML,
		unmount: () => {
			app.unmount()
			el.remove()
		},
	}
}

/**
 * Mount the detail page of dictionary d-1.
 *
 * @return {Promise<object>} The render.
 */
function renderDetail() {
	return renderStubbed(CustomDictionaryDetail, {
		globals: {
			$route: { params: { id: 'd-1' } },
			$router: { push: () => {} },
		},
	})
}

describe('custom dictionaries for an organisation member who is not a maintainer', () => {
	beforeEach(() => storeFor(false))

	it('lists the dictionaries without an Add or a Delete action', async () => {
		const page = await renderIndex()

		expect(page.html()).toContain('data-show-add="false"')
		expect(page.html()).toContain('Manage terms')
		expect(page.html()).not.toMatch(DELETE_ACTION)
		page.unmount()
	})

	it('shows a dictionary and its terms without Import, Add term or Remove', async () => {
		const page = await renderDetail()

		expect(page.html()).toContain('Zilverreiger')
		expect(page.html()).not.toContain('Import…')
		expect(page.html()).not.toContain('Add term')
		expect(page.html()).not.toContain('Remove')
		page.unmount()
	})
})

describe('custom dictionaries for a maintainer', () => {
	beforeEach(() => storeFor(true))

	it('offers Add and Delete on the index', async () => {
		const page = await renderIndex()

		expect(page.html()).toContain('data-show-add="true"')
		expect(page.html()).toMatch(DELETE_ACTION)
		page.unmount()
	})

	it('shows Import, Add term and term removal on a dictionary', async () => {
		const page = await renderDetail()

		expect(page.html()).toContain('Zilverreiger')
		expect(page.html()).toContain('Import…')
		expect(page.html()).toContain('Add term')
		expect(page.html()).toContain('Remove')
		page.unmount()
	})
})
