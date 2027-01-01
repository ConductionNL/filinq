/*!
 * The Versions page is manifest config: where each function of the old
 * VersionsView is reachable now, and the Download handler it names.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-own-gap/specs/document-versions/spec.md
 */

import { afterEach, describe, expect, it, vi } from 'vitest'
import registry from '../../src/registry.js'
import { openVersionDownload } from '../../src/services/versionService.js'
import { effectiveManifest } from './support/effectiveManifest.js'

vi.mock('@nextcloud/axios', () => ({ default: { get: vi.fn(), post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params) =>
		path.replace(/\{(\w+)\}/g, (m, key) =>
			params && key in params ? params[key] : m,
		),
}))

/**
 * The Versions page entry of the effective manifest.
 *
 * @return {object} The page.
 */
function versionsPage() {
	return effectiveManifest().pages.find((page) => page.id === 'Versions')
}

/**
 * One declared row action of the Versions page.
 *
 * @param {string} id The action id.
 * @return {object} The action.
 */
function action(id) {
	return versionsPage().config.actions.find((entry) => entry.id === id)
}

describe('the Versions page', () => {
	afterEach(() => {
		vi.unstubAllGlobals()
	})

	it('is a shared index page, not a custom one', () => {
		const page = versionsPage()
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(registry.VersionsView).toBeUndefined()
	})

	it('reads the version list of the file in its address', () => {
		const source = versionsPage().config.sourceConfig
		expect(versionsPage().config.entitySource).toBe('endpoint')
		expect(source.url).toBe('/apps/filinq/api/documents/{fileId}/versions')
		expect(source.queryParams).toEqual(['fileId'])
		expect(source.rowsPath).toBe('versions')
	})

	it('shows when, who, how large and which version is current', () => {
		const keys = versionsPage().config.columns.map((column) => column.key)
		expect(keys).toEqual(['modifiedAt', 'author', 'sizeLabel', 'isCurrent'])
	})

	it('labels every row in the Current column, earlier versions included', async () => {
		const { formatValueMap } =
			await import('@conduction/nextcloud-vue/src/utils/builtInFormatters.js')
		const column = versionsPage().config.columns.find(
			(c) => c.key === 'isCurrent',
		)
		expect(formatValueMap(true, {}, {}, column.formatterOptions)).toBe(
			'Current version',
		)
		// An empty label falls back to the raw value, which rendered "false".
		expect(formatValueMap(false, {}, {}, column.formatterOptions)).toBe(
			'Earlier version',
		)
	})

	it('offers restore only on a row that may be restored, behind a confirmation', () => {
		const restore = action('restore')
		expect(restore.type).toBe('open-modal')
		expect(restore.target).toBe('CnActionDialog')
		expect(restore.visibleWhen).toEqual({ field: 'restorable', value: true })
		expect(restore.props.config.confirm.request).toEqual({
			method: 'POST',
			url: '/apps/filinq/api/documents/@object.fileId/versions/@object.downloadTimestamp/restore',
		})
	})

	it('compares a prior version with the current content', () => {
		const compare = action('compare')
		expect(compare.handler).toBe('navigate')
		expect(compare.route).toBe('Comparison')
		expect(compare.query).toEqual({
			left: '{fileId}',
			leftVersion: '{timestamp}',
			right: '{fileId}',
		})
		expect(compare.visibleWhen).toEqual({ field: 'comparable', value: true })
		expect(
			effectiveManifest().pages.some((page) => page.id === 'Comparison'),
		).toBe(true)
	})

	it('keeps the final-document controls in its actions slot', () => {
		expect(versionsPage().actionsComponent).toBe('DocumentFinalActions')
		expect(registry.DocumentFinalActions.kind).toBe('widget')
	})

	it('downloads through a registered handler', () => {
		expect(action('download').handler).toBe('downloadVersion')
		expect(registry.downloadVersion).toEqual({
			kind: 'handler',
			handler: openVersionDownload,
		})
	})
})

describe('openVersionDownload', () => {
	it('opens the version bytes of the row in a new tab', () => {
		const open = vi.fn()
		vi.stubGlobal('window', { open })
		openVersionDownload({ item: { fileId: 7, downloadTimestamp: 1500 } })
		expect(open).toHaveBeenCalledWith(
			'/apps/filinq/api/documents/7/versions/1500/download',
			'_blank',
			'noopener',
		)
	})

	it('opens the current content as version 0', () => {
		const open = vi.fn()
		vi.stubGlobal('window', { open })
		openVersionDownload({ item: { fileId: 7 } })
		expect(open).toHaveBeenCalledWith(
			'/apps/filinq/api/documents/7/versions/0/download',
			'_blank',
			'noopener',
		)
	})

	it('opens nothing for a row without a file', () => {
		const open = vi.fn()
		vi.stubGlobal('window', { open })
		openVersionDownload({ item: {} })
		expect(open).not.toHaveBeenCalled()
	})
})
