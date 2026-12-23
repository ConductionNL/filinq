/**
 * The waarmerk admin settings label an interim local key custody as local
 * custody, and only the broker mode asks for a credential reference.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-waarmerk-certification/spec.md
 */

import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it, vi } from 'vitest'
import { parse } from 'vue/compiler-sfc'
import { createInstance, loadSfcOptions } from './sfc/sfcOptions.js'

vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one) => one,
}))
vi.mock('@nextcloud/axios', () => ({
	default: { get: async () => ({ data: {} }), put: async () => ({ data: {} }) },
}))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/dialogs', () => ({ showError: () => {}, showSuccess: () => {} }))

const FILE = join(
	import.meta.dirname,
	'../../src/views/settings/WaarmerkSettings.vue',
)

/**
 * Every element node of a template AST, depth first.
 *
 * @param {object} node The node to start from.
 * @return {Array<object>} The element nodes.
 */
function elements(node) {
	const out = []
	for (const child of node.children || []) {
		if (child.type === 1) {
			out.push(child, ...elements(child))
		}
	}
	return out
}

/**
 * The text a node renders, interpolations included.
 *
 * @param {object} node The node.
 * @return {string} Its source text.
 */
function sourceOf(node) {
	return node.loc.source
}

describe('waarmerk key custody in the admin settings', () => {
	it('offers local custody under a label that says it is local custody', async () => {
		const vm = createInstance(await loadSfcOptions(FILE))
		const local = vm.custodyOptions.find((option) => option.id === 'local')
		expect(local.label).toBe('Local custody (interim)')
		expect(vm.custodyOptions.map((option) => option.id)).toEqual([
			'broker',
			'local',
		])
	})

	it('shows the stored local mode as local, and anything else as the broker', async () => {
		const vm = createInstance(await loadSfcOptions(FILE))
		vm.apply({ custody: 'local', credentialRef: '' })
		expect(vm.form.custody).toBe('local')
		vm.apply({ custody: 'something', credentialRef: 'cred-1' })
		expect(vm.form.custody).toBe('broker')
		expect(vm.form.credentialRef).toBe('cred-1')
	})

	it('warns in words that the key is held locally whenever the broker is not chosen', () => {
		const { descriptor } = parse(readFileSync(FILE, 'utf8'))
		const all = elements(descriptor.template.ast)

		const brokerField = all.find((el) =>
			el.props.some(
				(prop) =>
					prop.name === 'if'
					&& prop.exp
					&& prop.exp.content.replace(/\s/g, '')
						=== "form.custody==='broker'",
			),
		)
		expect(
			brokerField,
			'the credential reference is shown for the broker mode only',
		).toBeTruthy()
		expect(sourceOf(brokerField)).toContain('Credential reference')

		// The v-else branch belonging to that v-if: the next element sibling.
		const parent = all.find((el) => el.children.includes(brokerField))
		const siblings = parent.children.filter((child) => child.type === 1)
		const otherwise = siblings[siblings.indexOf(brokerField) + 1]
		expect(otherwise.props.some((prop) => prop.name === 'else')).toBe(true)
		const note = elements(otherwise).find((el) => el.tag === 'NcNoteCard')
		expect(note.props.find((prop) => prop.name === 'type').value.content).toBe(
			'warning',
		)
		expect(sourceOf(note)).toContain(
			'Local custody (interim): the key is stored encrypted in this Nextcloud.',
		)
	})
})
