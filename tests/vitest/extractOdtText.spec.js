// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * extractDocumentText on a real .odt container (document-preview, "ODT
 * placeholder text extraction MUST unzip the container"): the ODT is built
 * with the real JSZip and served as bytes by a stubbed WebDAV fetch, so the
 * unzip and the content.xml/styles.xml read are the real ones.
 */

import JSZip from 'jszip'
import { describe, expect, it, vi } from 'vitest'

const served = { bytes: null }

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: vi.fn(async (url, opts) => ({
			data:
				opts?.responseType === 'arraybuffer'
					? served.bytes
					: new TextDecoder('latin1').decode(served.bytes),
		})),
	},
}))

const { extractDocumentText } =
	await import('../../src/services/fileViewerService.js')

/**
 * An ODT whose body names a person and a BSN.
 *
 * @return {Promise<ArrayBuffer>} The container's bytes.
 */
async function odt() {
	const zip = new JSZip()
	zip.file('mimetype', 'application/vnd.oasis.opendocument.text', {
		compression: 'STORE',
	})
	zip.file(
		'content.xml',
		'<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><office:body><office:text><text:p>Aanvrager: Jan Jansen</text:p><text:p>BSN 123456789</text:p></office:text></office:body></office:document-content>',
	)
	zip.file(
		'styles.xml',
		'<office:document-styles xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0"/>',
	)
	return zip.generateAsync({ type: 'arraybuffer' })
}

describe('extractDocumentText on an .odt', () => {
	// @spec openspec/specs/document-preview/spec.md#odt-text-extraction-returns-readable-content
	it('returns the readable text of content.xml, not the ZIP transport bytes', async () => {
		served.bytes = await odt()

		const text = await extractDocumentText({
			path: '/Documents/besluit.odt',
			mimeType: 'application/vnd.oasis.opendocument.text',
			fileName: 'besluit.odt',
		})

		expect(text).toContain('Jan Jansen')
		expect(text).toContain('123456789')
		expect(text).not.toContain('PK')
		expect(text).not.toContain('content.xml')
		expect(text).not.toContain('<text:p>')
	})
})
