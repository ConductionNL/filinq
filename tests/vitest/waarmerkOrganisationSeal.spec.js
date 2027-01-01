/*!
 * The waarmerk is described as an organisation seal, never as a qualified seal.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The seal dialog and the admin settings say in so many words that a waarmerk
 * is an organisation seal and not a qualified electronic seal, and no source
 * file calls the waarmerk a qualified seal.
 *
 * @spec openspec/specs/document-waarmerk-certification/spec.md#requirement-a-processed-pdf-can-be-sealed-with-a-waarmerk-req-ddwmk-002
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join } from 'node:path'
import { describe, expect, it } from 'vitest'

function read(path) {
	return readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8')
}

function sourceFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return sourceFiles(path)
		}
		return /\.(vue|js)$/.test(name) && !/\.spec\.js$/.test(name) ? [path] : []
	})
}

describe('the waarmerk is an organisation seal', () => {
	it('the seal dialog says it is not a qualified electronic seal', () => {
		expect(read('src/modals/WaarmerkSealModal.vue')).toContain(
			'A waarmerk is an organisation seal, not a qualified electronic seal.',
		)
	})

	it('the admin settings name it an organisation seal', () => {
		const settings = read('src/views/settings/WaarmerkSettings.vue')
		expect(settings).toContain("t('filinq', 'Waarmerk (organisation seal)')")
		expect(settings).toContain(
			'This is an organisation seal, not a qualified electronic seal.',
		)
	})

	it('the stamp page prints the mark, the facts and the QR, and says it is no qualified seal', () => {
		const stamp = read('lib/Resources/templates/waarmerk/stamp.twig')
		expect(stamp).toContain('<h1>Waarmerk {{ stamp.organisation|escape }}</h1>')
		for (const field of ['sealedAt', 'verificationCode', 'verificationUrl']) {
			expect(stamp).toContain(`{{ stamp.${field}|escape }}`)
		}
		expect(stamp).toContain('<img class="qr" src="{{ stamp.qr }}"')
		expect(stamp).toContain('geen gekwalificeerd zegel')
	})

	it('no source file calls the waarmerk a qualified seal', () => {
		const root = new URL('../../src', import.meta.url).pathname
		const claims = sourceFiles(root).filter((file) => {
			const text = readFileSync(file, 'utf8').replace(
				/not a qualified electronic seal/g,
				'',
			)
			return (
				/waarmerk/i.test(text) && /qualified (electronic )?seal/i.test(text)
			)
		})
		expect(claims).toEqual([])
	})
})
