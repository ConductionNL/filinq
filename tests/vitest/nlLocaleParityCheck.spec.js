/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The l10n check as the CI step runs it (`npm run test:l10n`): it exits non-zero
 * and names a key the Dutch catalogue lacks, and exits zero when every key has a
 * Dutch value. The real script runs over a temporary app, so the check is shown
 * to be able to fail.
 *
 * @spec openspec/specs/nl-locale-parity/spec.md
 */

import { spawnSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { afterEach, describe, expect, it } from 'vitest'

const SCRIPT = join(import.meta.dirname, '../l10n/check-l10n.js')
const dirs = []

/**
 * A temporary app whose one component uses the given keys.
 *
 * @param {object} catalogues The en and nl catalogues.
 * @param {string} key The key the component translates.
 * @return {string} The app directory.
 */
function app(catalogues, key = 'Example string') {
	const dir = mkdtempSync(join(tmpdir(), 'l10n-parity-'))
	dirs.push(dir)
	mkdirSync(join(dir, 'src'))
	mkdirSync(join(dir, 'l10n', 'source'), { recursive: true })
	writeFileSync(join(dir, 'package.json'), JSON.stringify({ name: 'demoapp' }))
	writeFileSync(
		join(dir, 'src', 'Demo.vue'),
		`<script>\nexport default { methods: { label() { return t('demoapp', '${key}') } } }\n</script>\n`,
	)
	writeFileSync(
		join(dir, 'l10n', 'source', 'en.json'),
		JSON.stringify({ translations: catalogues.en }),
	)
	writeFileSync(
		join(dir, 'l10n', 'source', 'nl.json'),
		JSON.stringify({ translations: catalogues.nl }),
	)
	return dir
}

/**
 * Run the real check over an app directory.
 *
 * @param {string} dir The app directory.
 * @return {object} The exit status and output.
 */
function check(dir) {
	const run = spawnSync(process.execPath, [SCRIPT], { cwd: dir, encoding: 'utf8' })
	return { status: run.status, out: `${run.stdout}${run.stderr}` }
}

afterEach(() => {
	while (dirs.length > 0) {
		rmSync(dirs.pop(), { recursive: true, force: true })
	}
})

describe('the Dutch catalogue parity check', () => {
	it('exits non-zero and lists a key the Dutch catalogue lacks', () => {
		const run = check(
			app({ en: { 'Example string': 'Example string' }, nl: {} }),
		)

		expect(run.status).not.toBe(0)
		expect(run.out).toContain('Example string')
		expect(run.out).toMatch(/MISSING or EMPTY/)
	})

	it('exits zero when every key has a Dutch value', () => {
		const run = check(
			app({
				en: { 'Example string': 'Example string' },
				nl: { 'Example string': 'Voorbeeldtekst' },
			}),
		)

		expect(run.status).toBe(0)
		expect(run.out).toContain('has a value for every key')
	})

	it('accepts an English literal key whose Dutch rendering sits in the Dutch catalogue', () => {
		const run = check(
			app(
				{
					en: { 'Legal bases': 'Legal bases' },
					nl: { 'Legal bases': 'Grondslagen' },
				},
				'Legal bases',
			),
		)

		expect(run.status).toBe(0)
		expect(run.out).not.toMatch(/MISSING or EMPTY/)
	})
})
