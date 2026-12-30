/*!
 * The Anonymisation page, the Filinq dashboard and the Nextcloud dashboard
 * tile all mount the one AnonymizationWidget component.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 */

import { readFileSync } from 'node:fs'
import { dirname, join, resolve } from 'node:path'
import { describe, expect, it } from 'vitest'
import { parse } from 'vue/compiler-sfc'

const ROOT = join(import.meta.dirname, '../..')
const WIDGET = resolve(ROOT, 'src/views/anonymization/AnonymizationWidget.vue')

/**
 * The file a default import of `name` in `file` resolves to.
 *
 * @param {string} file The importing file, relative to the repo root.
 * @param {string} source Its source text.
 * @param {string} name The local name of the default import.
 * @return {string|null} The absolute path, or null when there is no such import.
 */
function importedFile(file, source, name) {
	const match = source.match(
		new RegExp('import\\s+' + name + '\\s+from\\s+[\'"]([^\'"]+)[\'"]'),
	)
	return match ? resolve(dirname(resolve(ROOT, file)), match[1]) : null
}

/**
 * Every element tag in a template AST, depth first.
 *
 * @param {object} node The node to start from.
 * @return {Array<string>} The tags.
 */
function tags(node) {
	const out = []
	for (const child of node.children || []) {
		if (child.type === 1) {
			out.push(child.tag, ...tags(child))
		}
	}
	return out
}

describe('one anonymisation upload widget on every surface', () => {
	for (const view of [
		'src/views/anonymization/AnonymizationRecentWidget.vue',
		'src/views/dashboard/DashboardAnonymizationWidget.vue',
	]) {
		it(view + ' mounts AnonymizationWidget', () => {
			const source = readFileSync(resolve(ROOT, view), 'utf8')
			const { descriptor } = parse(source)
			expect(tags(descriptor.template.ast)).toContain('AnonymizationWidget')
			expect(
				importedFile(view, descriptor.script.content, 'AnonymizationWidget'),
			).toBe(WIDGET)
		})
	}

	it('the Nextcloud dashboard tile mounts AnonymizationWidget for its widget id', () => {
		const app = 'src/dashboardWidgetsApp.js'
		const source = readFileSync(resolve(ROOT, app), 'utf8')
		expect(importedFile(app, source, 'AnonymizationWidget')).toBe(WIDGET)
		expect(source).toMatch(/'docudesk-anonymization':\s*AnonymizationWidget,/)

		// The id the tile is drawn under is the one the server registers.
		const php = readFileSync(
			resolve(ROOT, 'lib/Dashboard/AnonymizationWidget.php'),
			'utf8',
		)
		expect(php).toContain("return 'docudesk-anonymization';")
	})
})
