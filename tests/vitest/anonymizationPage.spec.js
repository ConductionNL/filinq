/*!
 * The Anonymization page is a manifest `type: "dashboard"` page whose one
 * widget is the registered AnonymizationRecentWidget, not a routed custom page.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/declarative-pages/spec.md#scenario-the-anonymization-page-loads
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const ROOT = join(import.meta.dirname, '../..')
const registrySource = readFileSync(join(ROOT, 'src/registry.js'), 'utf8')
const page = effectiveManifest().pages.find((entry) => entry.id === 'Anonymization')

describe('the Anonymization page', () => {
	it('is a dashboard page on /anonymization, not a custom page', () => {
		expect(page).toBeDefined()
		expect(page.route).toBe('/anonymization')
		expect(page.type).toBe('dashboard')
		expect(page.component).toBeUndefined()
	})

	it('has one widget, placed in the layout, mounted from AnonymizationRecentWidget', () => {
		expect(page.config.widgets).toHaveLength(1)
		const [widget] = page.config.widgets
		expect(widget.type).toBe('custom')
		expect(page.config.layout.map((item) => item.widgetId)).toEqual([widget.id])
		expect(page.slots).toEqual({
			[`widget-${widget.id}`]: 'AnonymizationRecentWidget',
		})
		expect(registrySource).toMatch(
			/AnonymizationRecentWidget:\s*\{\s*kind:\s*'page',\s*component:\s*AnonymizationRecentWidget,?\s*\}/,
		)
	})

	it('is no longer a routed AnonymizationIndex page', () => {
		expect(registrySource).not.toMatch(/\bAnonymizationIndex\b/)
	})
})
