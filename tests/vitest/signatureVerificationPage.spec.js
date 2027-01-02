/*!
 * The signature verification page is manifest config: a detail page over filinq's
 * verify endpoint, with the document verdict as the pill and the signatures as rows.
 * The page shows what the backend answers and decides nothing itself.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g1-3/tasks.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const manifest = effectiveManifest()
const page = manifest.pages.find((p) => p.id === 'SignatureVerification')

describe('SignatureVerification page', () => {
	it('is a detail page over the verify endpoint, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/signing/verify/:fileId')
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.idParam).toBe('@route.fileId')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/filinq/api/signing/verify/{id}',
		)
		expect(page.config.titleField).toBe('fileName')
	})

	it('shows every document verdict the service can answer as the pill', () => {
		const verdicts = ['mixed', 'tampered', 'unverifiable', 'verified']
		const pill = page.config.statusPill
		expect(pill.field).toBe('verdict')
		expect(Object.keys(pill.labels).sort()).toEqual(verdicts)
		expect(Object.keys(pill.colorMap).sort()).toEqual(verdicts)
		expect(pill.colorMap.tampered).toBe('error')
		expect(pill.colorMap.verified).toBe('success')
	})

	it('lists each signature with its status and reason', () => {
		const list = page.config.widgets.find((w) => w.id === 'signature-verdicts')
		expect(list.type).toBe('record-list')
		expect(list.content.objectRows.path).toBe('signatures')
		expect(list.content.title).toBe('{signer}')
		expect(list.content.meta).toBe('{reason}')
		expect(Object.keys(list.content.pill.labels).sort()).toEqual([
			'invalid',
			'unverifiable',
			'verified',
		])
		expect(page.config.layout.map((cell) => cell.widgetId)).toEqual([
			'signature-verdicts',
		])
	})

	it('stays reachable from the request detail and its component is gone', () => {
		const section = readFileSync(
			'src/views/signing/SigningRequestActions.vue',
			'utf8',
		)
		expect(section).toContain("name: 'SignatureVerification'")
		expect(existsSync('src/views/signing/SignatureVerification.vue')).toBe(false)
		expect(readFileSync('src/registry.js', 'utf8')).not.toContain(
			'SignatureVerification.vue',
		)
	})
})
