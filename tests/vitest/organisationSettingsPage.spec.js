/*!
 * The Organisation settings page is a manifest `type: "settings"` page whose
 * one section is the registered OrganisationSettingsSection, which keeps the
 * save through filinq's own endpoint and its admin check.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/declarative-pages/specs/declarative-pages/spec.md#requirement-the-organisation-settings-page-is-a-manifest-settings-page
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'
import { effectiveManifest } from './support/effectiveManifest.js'

const ROOT = join(import.meta.dirname, '../..')
const registrySource = readFileSync(join(ROOT, 'src/registry.js'), 'utf8')
const page = effectiveManifest().pages.find(
	(entry) => entry.id === 'OrganisationSettings',
)

describe('the Organisation settings page', () => {
	it('is a settings page on /organisation-settings, not a custom page', () => {
		expect(page).toBeDefined()
		expect(page.route).toBe('/organisation-settings')
		expect(page.type).toBe('settings')
		expect(page.component).toBeUndefined()
	})

	it('carries the page heading and description in the manifest', () => {
		expect(page.title).toBe('Organisation settings')
		expect(page.description).toContain('active organisation only')
		expect(page.icon).toBe('OfficeBuildingCog')
		// Shown, as the old page header was, not only to screen readers.
		expect(page.config.showTitle).toBe(true)
	})

	it('has one section, the registered OrganisationSettingsSection', () => {
		expect(page.config.sections).toEqual([
			{ component: 'OrganisationSettingsSection' },
		])
		// CnSettingsPage resolves a section component against customComponents,
		// which src/main.js builds from the registry's kind:"page" entries.
		expect(registrySource).toMatch(
			/OrganisationSettingsSection:\s*\{\s*kind:\s*'page',\s*component:\s*OrganisationSettingsSection,?\s*\}/,
		)
		expect(registrySource).not.toMatch(/\bOrganisationSettings:\s*\{/)
	})

	it('saves only from the section, never through a page-level endpoint', () => {
		// The section saves through filinq's api/organisation-settings, which
		// admits only an admin of the active organisation or an instance admin.
		expect(page.config.saveEndpoint).toBeUndefined()
		expect(page.config.showSaveBar).toBe(false)
		const section = readFileSync(
			join(ROOT, 'src/views/organisation/OrganisationSettingsSection.vue'),
			'utf8',
		)
		expect(section).toContain('saveOrganisationSettings')
		expect(section).toContain('v-if="canEdit"')
	})
})
