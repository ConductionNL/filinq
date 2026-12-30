/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The step-up dialog showed its title twice: NcModal's `name` printed it in the
 * modal header above the box, and the dialog's own h2 printed it again inside.
 * On the dialog shell (CnDialog) the title is its `name`: the one visible
 * heading and the accessible name. No hand-rolled h2 prints it a second time.
 */

import { parse } from '@vue/compiler-sfc'
import { readFileSync } from 'fs'
import * as path from 'path'
import { describe, expect, it } from 'vitest'

const FILE = path.resolve(__dirname, '../../src/modals/SignerStepUpModal.vue')

/**
 * Find the first element with a tag in a compiled template tree.
 *
 * @param {object} node A template AST node.
 * @param {string} tag The tag.
 * @return {object|null} The element.
 */
function find(node, tag) {
	if (node.tag === tag) {
		return node
	}
	for (const child of node.children || []) {
		const hit = find(child, tag)
		if (hit) {
			return hit
		}
	}
	return null
}

/**
 * A static or bound attribute of an element.
 *
 * @param {object} element The element.
 * @param {string} name The attribute.
 * @return {string|undefined} Its raw value.
 */
function attr(element, name) {
	for (const prop of element.props) {
		if (prop.type === 6 && prop.name === name) {
			return prop.value?.content
		}
		if (prop.type === 7 && prop.name === 'bind' && prop.arg?.content === name) {
			return prop.exp?.content
		}
	}
	return undefined
}

describe('SignerStepUpModal title', () => {
	const { descriptor } = parse(readFileSync(FILE, 'utf8'))
	const root = descriptor.template.ast
	const dialog = find(root, 'CnDialog')
	const heading = find(root, 'h2')

	it('prints the title once, as the shell heading', () => {
		expect(dialog).not.toBeNull()
		expect(attr(dialog, 'name')).toContain('Confirm who you are')
		expect(heading, 'no second title in the body').toBeNull()
	})
})
