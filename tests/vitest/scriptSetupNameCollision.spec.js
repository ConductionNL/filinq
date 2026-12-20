/**
 * A view with a `<script setup>` block exposes the top-level names of its
 * plain `<script>` block to its template, ahead of `data()`. A top-level
 * function with the same name as a data key then reaches the template
 * instead of the data: the consent detail page handed its three status
 * selects a function instead of a list, so NcSelect threw
 * "this.options.concat is not a function" and showed only placeholders.
 * The same page watched the path 'consentStore.consentItem', but a
 * `<script setup>` import is not on `this` in a production build, so the
 * watcher never fired and the selects never got the record's values.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/consent-management/spec.md#requirement-consent-ui-req-cons-10
 */

import { readdirSync, readFileSync, statSync } from 'node:fs'
import { join, relative } from 'node:path'
import { describe, expect, it } from 'vitest'

const SRC = join(__dirname, '..', '..', 'src')

/**
 * Every .vue file under a folder.
 *
 * @param {string} dir The folder.
 * @return {string[]} Absolute paths.
 */
function vueFiles(dir) {
	return readdirSync(dir).flatMap((name) => {
		const path = join(dir, name)
		if (statSync(path).isDirectory()) {
			return vueFiles(path)
		}
		return name.endsWith('.vue') ? [path] : []
	})
}

/**
 * The names a plain `<script>` block declares at top level as functions,
 * and the keys its `data()` returns, for a file that also has `<script setup>`.
 *
 * @param {string} source The SFC source.
 * @return {string[]} Names that are both, empty when the file has no `<script setup>`.
 */
export function collidingNames(source) {
	if (!/^<script setup[^>]*>/m.test(source)) {
		return []
	}
	const plain = source.match(
		/^<script(?![^>]*\bsetup\b)[^>]*>([\s\S]*?)^<\/script>/m,
	)
	if (!plain) {
		return []
	}
	const body = plain[1]
	const functions = [
		...body.matchAll(/^(?:async\s+)?function\s+([A-Za-z0-9_$]+)/gm),
	].map((m) => m[1])
	const dataStart = body.search(/^\tdata\(\)\s*\{/m)
	if (dataStart < 0) {
		return []
	}
	const dataEnd = body.indexOf('\n\t},', dataStart)
	const dataBody = body.slice(dataStart, dataEnd < 0 ? undefined : dataEnd)
	const keys = new Set(
		[...dataBody.matchAll(/^\t{3}([A-Za-z0-9_$]+):/gm)].map((m) => m[1]),
	)
	return functions.filter((name) => keys.has(name))
}

/**
 * Path watchers ('name.path') whose first name is imported in `<script setup>`
 * only: in a production build that name is not on `this`, so they never fire.
 *
 * @param {string} source The SFC source.
 * @return {string[]} The watcher keys, empty when the file has no `<script setup>`.
 */
export function setupOnlyPathWatchers(source) {
	const setup = source.match(/^<script setup[^>]*>([\s\S]*?)^<\/script>/m)
	if (!setup) {
		return []
	}
	const imported = new Set(
		[
			...setup[1].matchAll(/^import\s+(?:\{([^}]*)\}|([A-Za-z0-9_$]+))/gm),
		].flatMap((m) =>
			(m[1] ?? m[2])
				.split(',')
				.map((name) =>
					name
						.trim()
						.split(/\s+as\s+/)
						.pop(),
				)
				.filter(Boolean),
		),
	)
	return [...source.matchAll(/^\t\t'([A-Za-z0-9_$]+)\.[A-Za-z0-9_$.]+'\s*[:(]/gm)]
		.filter((m) => imported.has(m[1]))
		.map((m) => m[0].trim().replace(/\s*[:(]$/, ''))
}

describe('script setup name collisions', () => {
	it('finds a top-level function that shares its name with a data key', () => {
		const source = [
			'<script setup>',
			"import { t } from '@nextcloud/l10n'",
			'</script>',
			'<script>',
			'function statusOptions() {',
			'\treturn []',
			'}',
			'export default {',
			'\tdata() {',
			'\t\treturn {',
			'\t\t\tstatusOptions: statusOptions(),',
			'\t\t\tother: 1,',
			'\t\t}',
			'\t},',
			'}',
			'</script>',
		].join('\n')
		expect(collidingNames(source)).toEqual(['statusOptions'])
		expect(
			collidingNames(
				source.replace(/^<script setup>[\s\S]*?<\/script>\n/m, ''),
			),
		).toEqual([])
	})

	it('finds a path watcher on a name imported in script setup only', () => {
		const source = [
			'<script setup>',
			"import { fooStore } from './store.js'",
			'</script>',
			'<script>',
			'export default {',
			'\twatch: {',
			"\t\t'fooStore.item': {",
			'\t\t\thandler() {},',
			'\t\t},',
			"\t\t'local.item'() {},",
			'\t},',
			'}',
			'</script>',
		].join('\n')
		expect(setupOnlyPathWatchers(source)).toEqual(["'fooStore.item'"])
	})

	it('no view watches a path that is not on this', () => {
		const found = vueFiles(SRC).flatMap((path) =>
			setupOnlyPathWatchers(readFileSync(path, 'utf8')).map(
				(key) => relative(SRC, path) + ': ' + key,
			),
		)
		expect(found).toEqual([])
	})

	it('no view hands its template a function where data is meant', () => {
		const found = vueFiles(SRC).flatMap((path) =>
			collidingNames(readFileSync(path, 'utf8')).map(
				(name) => relative(SRC, path) + ': ' + name,
			),
		)
		expect(found).toEqual([])
	})
})
