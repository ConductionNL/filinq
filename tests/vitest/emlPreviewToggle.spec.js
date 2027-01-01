// @vitest-environment jsdom
/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Toggling an .eml between its original and its anonymised PDF: the file viewer
 * store swaps the current file, and the viewer routing the page binds gives the
 * original the server-rendered EML preview and the anonymised side its WebDAV path.
 *
 * @spec openspec/specs/eml-preview/spec.md#scenario-toggle-switches-between-original-preview-and-anonymised-pdf
 */

import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { emlPreviewUrl } from '../../src/services/fileViewerService.js'
import { detectViewer, viewerComponentFor, viewerPropsFor } from '../../src/services/viewerRouting.js'
import { useFileViewerStore } from '../../src/store/modules/fileViewer.js'

const ORIGINAL = { fileId: 42, fileName: 'offerte.eml', mimeType: 'message/rfc822', path: '/Mail/offerte.eml' }
const ANONYMISED = { fileId: 43, fileName: 'offerte_anonymized.pdf', mimeType: 'application/pdf', path: '/Mail/offerte_anonymized.pdf' }

// What FileViewerPage binds for the current file: viewerKind, viewerComponent, viewerProps.
function shown (store) {
	const kind = detectViewer(store.currentFile)
	return { component: viewerComponentFor(kind), props: viewerPropsFor(store.currentFile, kind) }
}

describe('eml preview toggle', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
	})

	it('shows the preview endpoint for the original and the WebDAV path for the anonymised PDF', () => {
		const store = useFileViewerStore()
		store.open(ORIGINAL)
		store.setAnonymizedVariant(ANONYMISED, { show: false })

		const original = shown(store)
		expect(original.component).toBe('PdfViewer')
		expect(original.props.url).toBe(emlPreviewUrl(42))

		store.toggleAnonymized()
		const anonymised = shown(store)
		expect(store.showAnonymized).toBe(true)
		expect(anonymised.component).toBe('PdfViewer')
		expect(anonymised.props).toEqual({ path: '/Mail/offerte_anonymized.pdf' })

		store.toggleAnonymized()
		expect(shown(store).props.url).toBe(emlPreviewUrl(42))
	})
})
