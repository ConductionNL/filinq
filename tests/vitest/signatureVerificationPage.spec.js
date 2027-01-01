/*!
 * The signature verification page is manifest config: a detail page over the
 * verify endpoint, with the verdict as the status pill and one row per
 * signature. The hand-written view is gone.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g1-3/tasks.md
 */

import { existsSync, readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const page = effectiveManifest().pages.find((p) => p.id === 'SignatureVerification')

describe('SignatureVerification page', () => {
	it('is a detail page over the verify endpoint, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/signing/verify/:id')
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/filinq/api/signing/verify/{id}',
		)
	})

	it('attributes the verdict to the signing engine', () => {
		expect(page.config.description).toBe(
			'Verification provided by the signing engine.',
		)
	})

	it('writes each reason in words, with nothing for a verified row', () => {
		const list = page.config.widgets.find((w) => w.type === 'record-list')
		const meta = list.content.meta
		const byReason = Object.fromEntries(
			meta.cases.map((c) => [c.when.value, c.text]),
		)
		expect(byReason['mac-mismatch']).toBe(
			'Signature no longer matches the document',
		)
		expect(Object.keys(byReason).sort()).toEqual([
			'external-signature-unsupported',
			'legacy-assertion-v1',
			'mac-mismatch',
			'signing-secret-not-configured',
		])
		expect(
			meta.cases.every((c) => c.when.field === 'reason' && c.when.op === 'eq'),
		).toBe(true)
		expect(meta.text).toBe('')
	})

	it('shows the backend verdict as the pill with every tri-state label', () => {
		const pill = page.config.statusPill
		expect(pill.field).toBe('verdict')
		expect(Object.keys(pill.labels).sort()).toEqual([
			'mixed',
			'tampered',
			'unverifiable',
			'verified',
		])
		expect(Object.keys(pill.colorMap).sort()).toEqual(
			Object.keys(pill.labels).sort(),
		)
	})

	it('lists each signature with its own status pill', () => {
		const list = page.config.widgets.find((w) => w.type === 'record-list')
		expect(list.content.objectRows.path).toBe('signatures')
		expect(list.content.title).toBe('{signer}')
		expect(list.content.pill.field).toBe('status')
		expect(Object.keys(list.content.pill.labels).sort()).toEqual([
			'invalid',
			'unverifiable',
			'verified',
		])
	})

	it('is no longer registered as a component and its view is deleted', () => {
		const registry = readFileSync('src/registry.js', 'utf8')
		expect(registry).not.toContain('views/signing/SignatureVerification.vue')
		expect(existsSync('src/views/signing/SignatureVerification.vue')).toBe(false)
	})

	it('is opened from the signing request with the file id as the id param', () => {
		const detail = readFileSync(
			'src/views/signing/SigningRequestActions.vue',
			'utf8',
		)
		expect(detail).toContain("name: 'SignatureVerification'")
		expect(detail).toContain(
			'id: String(this.signingStore.signingRequest.documentFileId)',
		)
	})
})
