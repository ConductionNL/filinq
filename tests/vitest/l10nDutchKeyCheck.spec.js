// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The l10n check flags a Dutch word used as a translation key, so every key
 * stays English and Dutch lives only in l10n/source/nl.json.
 *
 * @spec openspec/specs/nl-locale-parity/spec.md
 */
import { execFileSync } from 'node:child_process'
import { mkdirSync, mkdtempSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join, resolve } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const SCRIPT = resolve(dirname(fileURLToPath(import.meta.url)), '../l10n/check-l10n.js')

/**
 * Run the check over a throwaway app with one component and the given catalogues.
 *
 * @param {string} call The t() call the component makes.
 * @param {object} en The translations of l10n/source/en.json.
 * @param {object} nl The translations of l10n/source/nl.json.
 * @return {{status: number, output: string}} The exit code and everything it printed.
 */
function check(call, en, nl) {
	const root = mkdtempSync(join(tmpdir(), 'l10n-dutch-'))
	mkdirSync(join(root, 'src'))
	mkdirSync(join(root, 'l10n/source'), { recursive: true })
	writeFileSync(join(root, 'package.json'), '{"name":"filinq"}')
	writeFileSync(join(root, 'src/Page.vue'), `<template><p>{{ ${call} }}</p></template>\n`)
	writeFileSync(join(root, 'l10n/source/en.json'), JSON.stringify({ translations: en }))
	writeFileSync(join(root, 'l10n/source/nl.json'), JSON.stringify({ translations: nl }))
	try {
		const output = execFileSync('node', [SCRIPT], { cwd: root, encoding: 'utf8', stdio: 'pipe' })
		return { status: 0, output }
	} catch (error) {
		return { status: error.status, output: `${error.stdout}${error.stderr}` }
	}
}

describe('the Dutch-key check of npm run test:l10n', () => {
	it('exits non-zero and names the call site when a key is a Dutch word', () => {
		const { status, output } = check(
			"t('filinq', 'Grondslagen')",
			{ 'Legal bases': 'Legal bases' },
			{ 'Legal bases': 'Grondslagen' },
		)
		expect(status).toBe(1)
		expect(output).toContain('Dutch-language key')
		expect(output).toContain('"Grondslagen"')
		expect(output).toContain('src/Page.vue:1')
	})

	it('flags a key that holds a Dutch word when nl.json has no entry for it', () => {
		const { status, output } = check(
			"t('filinq', 'Bestand opslaan')",
			{ 'Bestand opslaan': 'Bestand opslaan' },
			{},
		)
		expect(status).toBe(1)
		expect(output).toContain('the Dutch word "bestand"')
	})

	it('leaves a key with a Dutch word alone when nl.json has an entry for it', () => {
		const { output } = check(
			"t('filinq', 'Bestand opslaan')",
			{ 'Bestand opslaan': 'Bestand opslaan' },
			{ 'Bestand opslaan': 'Bestand opslaan' },
		)
		expect(output).not.toContain('Dutch-language key')
	})

	it('reports no violation for an English key with its Dutch text in nl.json', () => {
		const { status, output } = check(
			"t('filinq', 'Legal bases')",
			{ 'Legal bases': 'Legal bases' },
			{ 'Legal bases': 'Grondslagen' },
		)
		expect(status).toBe(0)
		expect(output).not.toContain('Dutch-language key')
	})

	it('treats an English cognate with its own nl entry as English', () => {
		const { status } = check(
			"t('filinq', 'Status')",
			{ Status: 'Status', State: 'State' },
			{ Status: 'Status', State: 'Status' },
		)
		expect(status).toBe(0)
	})
})
