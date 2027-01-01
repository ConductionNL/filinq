/*!
 * The ConsentDetail page is manifest config: a type:detail page over the
 * consent controller whose body is the registered ConsentDetailBody section.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const ROOT = join(import.meta.dirname, '../..')
const page = effectiveManifest().pages.find((p) => p.id === 'ConsentDetail')
const registry = readFileSync(join(ROOT, 'src/registry.js'), 'utf8')
const body = readFileSync(join(ROOT, 'src/views/consent/ConsentDetailBody.vue'), 'utf8')

describe('the ConsentDetail page', () => {
	it('is a detail page over the consent controller, no longer a custom page', () => {
		expect(page.type).toBe('detail')
		expect(page.route).toBe('/consent/:id')
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/filinq/api/consents/{id}')
		expect(page.config.indexRoute).toBe('Consent')
		expect(page.component).toBeUndefined()
	})

	it('mounts the ConsentDetailBody section with the record id', () => {
		const [widget] = page.config.bodyWidgets
		expect(widget.component).toBe('ConsentDetailBody')
		expect(widget.props.objectId).toBe('@objectId')
		expect(registry).toMatch(/ConsentDetailBody: \{ kind: 'section'/)
		expect(registry).not.toMatch(/ConsentDetail: \{ kind: 'page'/)
	})

	it('keeps the sidebar on the publication consent schema', () => {
		expect(page.config.sidebar).toMatchObject({
			enabled: true,
			register: 'filinq',
			schema: 'publicationConsent',
		})
	})

	it('still offers every function of the old page from the body', () => {
		for (const fragment of [
			'Anonymise this entity in the published document',
			'Consent Status',
			'Notification Status',
			'Publication Decision',
			'Status history',
			'Save Changes',
		]) {
			expect(body, fragment).toContain(fragment)
		}
		expect(body).toContain('saveChanges')
		expect(body).toContain('onToggleAnonymise')
	})
})
