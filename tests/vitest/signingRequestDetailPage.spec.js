/*!
 * The signing request detail page is manifest config: a detail page over
 * filinq's own request endpoint, with the status as the pill, the recipients
 * as rows of the record and the audit trail read from its endpoint. What acts
 * on the request stays reachable through the SigningRequestActions section.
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
const page = manifest.pages.find((p) => p.id === 'SigningRequestDetail')
const registerEnum = JSON.parse(
	readFileSync('lib/Settings/filinq_register.json', 'utf8'),
).components.schemas.signingRequest.properties.status.enum

describe('SigningRequestDetail page', () => {
	it('is a detail page over the request endpoint, not a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.component).toBeUndefined()
		expect(page.route).toBe('/signing/:id')
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe(
			'/apps/filinq/api/signing/requests/{id}',
		)
		expect(page.config.titleField).toBe('documentName')
	})

	it('stays after the static /signing/new route', () => {
		const ids = manifest.pages.map((p) => p.id)
		expect(ids.indexOf('SigningRequestForm')).toBeLessThan(
			ids.indexOf('SigningRequestDetail'),
		)
	})

	it('labels every status the register allows', () => {
		const pill = page.config.statusPill
		expect(pill.field).toBe('status')
		expect(Object.keys(pill.labels).sort()).toEqual([...registerEnum].sort())
		expect(Object.keys(pill.colorMap).sort()).toEqual([...registerEnum].sort())
	})

	it('shows level, mode and provider in the header', () => {
		expect(page.config.headerFields).toEqual([
			'signatureLevel',
			'signingMode',
			'provider',
		])
	})

	it('lists the recipients from the record with their state', () => {
		const list = page.config.widgets.find((w) => w.id === 'signing-recipients')
		expect(list.type).toBe('record-list')
		expect(list.content.objectRows.path).toBe('recipients')
		expect(list.content.meta).toBe('{roleLabel}')
		expect(list.content.pill.field).toBe('status')
		expect(Object.keys(list.content.pill.labels).sort()).toEqual([
			'ACCEPTED',
			'DECLINED',
			'PENDING',
			'SIGNED',
		])
	})

	it('reads the audit trail from the request audit endpoint', () => {
		const list = page.config.widgets.find((w) => w.id === 'signing-audit-trail')
		expect(list.content.endpointSource.url).toBe(
			'/apps/filinq/api/signing/requests/@objectId/audit',
		)
		expect(list.content.meta).toBe('{userName} · {created|date}')
	})

	it('lays out every declared widget', () => {
		const ids = page.config.layout.map((l) => l.widgetId).sort()
		expect(ids).toEqual(page.config.widgets.map((w) => w.id).sort())
	})

	it('mounts the actions section with the record id', () => {
		const section = page.config.bodyWidgets.find(
			(w) => w.component === 'SigningRequestActions',
		)
		expect(section.props.objectId).toBe('@objectId')
		const registry = readFileSync('src/registry.js', 'utf8')
		expect(registry).toContain(
			"SigningRequestActions: { kind: 'section', component: SigningRequestActions }",
		)
	})

	it('keeps every action of the old page in the section', () => {
		const section = readFileSync(
			'src/views/signing/SigningRequestActions.vue',
			'utf8',
		)
		for (const piece of [
			'toggleLeafSidebar',
			'<SigningEnvelopePanel',
			'<SignerStepUpModal',
			'signNow',
			"name: 'SignatureVerification'",
			'<SigningEvidenceCard',
			'signing-request-withdraw',
		]) {
			expect(section).toContain(piece)
		}
	})

	it('no longer registers or ships the hand-written page', () => {
		const registry = readFileSync('src/registry.js', 'utf8')
		expect(registry).not.toContain('views/signing/SigningRequestDetail.vue')
		expect(existsSync('src/views/signing/SigningRequestDetail.vue')).toBe(false)
	})
})
