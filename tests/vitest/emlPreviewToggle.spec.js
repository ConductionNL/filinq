// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Toggling an .eml between its original and its anonymised PDF: the original
 * side is the PDF the preview endpoint renders, the anonymised side is the
 * anonymised PDF loaded from its WebDAV path. The page derives the viewer
 * and its props from the file the store has on screen, so the test drives
 * the store and reads both through the same routing functions.
 *
 * @spec openspec/specs/eml-preview/spec.md
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { emlPreviewUrl } from '../../src/services/fileViewerService.js'
import {
	detectViewer,
	viewerComponentFor,
	viewerPropsFor,
} from '../../src/services/viewerRouting.js'
import { useFileViewerStore } from '../../src/store/modules/fileViewer.js'

const ORIGINAL = {
	fileId: 42,
	fileName: 'Bericht.eml',
	mimeType: 'message/rfc822',
	path: '/Mail/Bericht.eml',
}
const ANONYMISED = {
	fileId: 43,
	fileName: 'Bericht (anonymised).pdf',
	mimeType: 'application/pdf',
	path: '/Mail/Bericht (anonymised).pdf',
}

/**
 * What the file viewer page mounts for the file the store has on screen.
 *
 * @param {object} store The file viewer store.
 * @return {{component: string|null, props: object}}
 */
function mounted(store) {
	const kind = detectViewer(store.currentFile)
	return {
		component: viewerComponentFor(kind),
		props: viewerPropsFor(store.currentFile, kind),
	}
}

describe('an eml message with an anonymised PDF variant', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('shows the preview endpoint PDF on the original side and the WebDAV PDF on the anonymised side', () => {
		const store = useFileViewerStore()
		store.open(ORIGINAL)
		store.setAnonymizedVariant(ANONYMISED, { show: false })

		expect(mounted(store)).toEqual({
			component: 'PdfViewer',
			props: { path: ORIGINAL.path, url: emlPreviewUrl(ORIGINAL.fileId) },
		})

		store.toggleAnonymized()

		expect(mounted(store)).toEqual({
			component: 'PdfViewer',
			props: { path: ANONYMISED.path },
		})
		expect(mounted(store).props.url).toBeUndefined()

		store.toggleAnonymized()

		expect(mounted(store).props.url).toBe(emlPreviewUrl(ORIGINAL.fileId))
	})

	it('cannot toggle until the anonymised variant exists', () => {
		const store = useFileViewerStore()
		store.open(ORIGINAL)

		expect(store.canToggleVariant).toBe(false)
		store.toggleAnonymized()
		expect(mounted(store).props.url).toBe(emlPreviewUrl(ORIGINAL.fileId))
	})
})
