/*!
 * The Consent page is manifest configuration: an index over the consent
 * overview endpoint with a summary of key figures and a row click to the detail.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages-g1-1/specs/consent-management/spec.md#requirement-the-consent-page-is-a-manifest-index-page-with-key-figures
 */

import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const page = effectiveManifest().pages.find((candidate) => candidate.id === 'Consent')

describe('the Consent page', () => {
	it('is an index page over the overview endpoint, not a routed custom page', () => {
		expect(page.route).toBe('/consent')
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/filinq/api/consents/overview')
		expect(page.config.sourceConfig.rowsPath).toBe('results')
	})

	it('shows the four key figures from the answer above the table', () => {
		expect(page.config.sourceConfig.summary).toEqual([
			{ label: 'Total', path: 'stats.total' },
			{ label: 'Pending', path: 'stats.pending' },
			{ label: 'Approved', path: 'stats.approved' },
			{ label: 'Objected', path: 'stats.objected' },
		])
	})

	it('opens the detail page on a row click', () => {
		expect(page.config.rowRoute).toBe('ConsentDetail')
		expect(effectiveManifest().pages.find((candidate) => candidate.id === 'ConsentDetail').route).toBe('/consent/:id')
	})

	it('words the statuses and draws the policy marker as its own column', () => {
		const byKey = Object.fromEntries(page.config.columns.map((column) => [column.key, column]))
		expect(byKey.consentStatus.formatterOptions.map.consent_given).toBe('Approved')
		expect(byKey.publicationDecision.formatterOptions.map.publish_with_consent).toBe('Publish')
		expect(byKey.policyFlag.formatterOptions.map).toEqual({ policy: 'policy' })
	})
})
