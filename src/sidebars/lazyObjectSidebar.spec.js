/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The record sidebar loads the library's CnObjectSidebar module on demand
 * instead of from the library index, so it is not in the first bundle.
 *
 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
 */

import LazyObjectSidebar, { loadObjectSidebar } from './lazyObjectSidebar.js'

const mockSidebar = { name: 'CnObjectSidebar' }

jest.mock(
	'@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js',
	() => ({
		__esModule: true,
		default: mockSidebar,
	}),
	{ virtual: true },
)

describe('lazyObjectSidebar', () => {
	it("resolves to the library sidebar module's component", async () => {
		await expect(loadObjectSidebar()).resolves.toBe(mockSidebar)
	})

	it('is an async component over that loader', () => {
		expect(LazyObjectSidebar.name).toBe('AsyncComponentWrapper')
		expect(typeof LazyObjectSidebar.__asyncLoader).toBe('function')
	})
})
