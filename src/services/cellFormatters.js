/*!
 * Cell formatters for manifest index columns (`columns[].formatter`), for
 * values the library's built-in formatters do not write: a list of names, and
 * counts grouped by a few keys.
 *
 * Each formatter is `(value, row, property, options) => string`, the shape
 * CnAppRoot's `formatters` registry takes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */

import { titleOf } from './titleCache.js'

/**
 * A scalar as text; anything else as empty.
 *
 * @param {unknown} value The value.
 * @return {string} The text.
 */
function textOf(value) {
	if (typeof value === 'string') {
		return value.trim()
	}
	return typeof value === 'number' || typeof value === 'boolean'
		? String(value)
		: ''
}

/**
 * A list as one line, its entries joined by commas; empty entries left out.
 * A single value is written as it is.
 *
 * @param {unknown} value The list.
 * @return {string} The line.
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */
export function formatJoinedList(value) {
	const entries = Array.isArray(value) ? value : [value]
	return entries
		.map(textOf)
		.filter((text) => text !== '')
		.join(', ')
}

/**
 * The keys of a `titles` option that name a kind of title the cache knows,
 * each with that kind; any other entry left out.
 *
 * @param {unknown} titles The column's `formatterOptions.titles`.
 * @return {{[key: string]: 'schemas'|'registers'}} The usable entries.
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */
function titledKeys(titles) {
	if (titles === null || typeof titles !== 'object') {
		return {}
	}
	return Object.fromEntries(
		Object.entries(titles).filter(
			([, kind]) => kind === 'schemas' || kind === 'registers',
		),
	)
}

/**
 * Whether a value is a plain object (not null, not an array).
 *
 * @param {unknown} value The value.
 * @return {boolean} True for a plain object.
 */
function isPlainObject(value) {
	return value !== null && typeof value === 'object' && !Array.isArray(value)
}

/**
 * The name of one group: its key values, joined.
 *
 * @param {object} group The group.
 * @param {{keys: Array<string>, titled: object}} naming The keys that name it, and the keys whose value is an id to write as a title.
 * @return {string} The name, empty when no key has a value.
 */
function groupName(group, { keys, titled }) {
	return keys
		.map((key) =>
			titled[key] ? titleOf(titled[key], group[key]) : textOf(group[key]),
		)
		.filter((text) => text !== '')
		.join(' / ')
}

/**
 * One group as "name: count", or only the count when it has no name.
 *
 * @param {object} group The group.
 * @param {{declared: ?Array<string>, countKey: string, titled: object}} context How to read it.
 * @return {string} The text.
 */
function groupLabel(group, { declared, countKey, titled }) {
	const keys = declared ?? Object.keys(group).filter((key) => key !== countKey)
	const name = groupName(group, { keys, titled })
	const count = textOf(group[countKey]) || '0'
	return name === '' ? count : name + ': ' + count
}

/**
 * Counts grouped by a few keys as one line: each group's key values joined by
 * " / ", then its count, the groups separated by "; ".
 * `[{ schema: 12, classification: '1.1', count: 3 }]` with keys
 * `['schema', 'classification']` reads "12 / 1.1: 3". A key listed in
 * `titles` holds the id of an OpenRegister schema or register and is written
 * as that one's title (the id until the title is read, or when it cannot be):
 * with `titles: { schema: 'schemas' }` the same group reads "Brief / 1.1: 3".
 *
 * @param {unknown} value The groups.
 * @param {object} [_row] The full row (unused).
 * @param {object} [_property] The schema property (unused).
 * @param {{keys?: Array<string>, countKey?: string, titles?: {[key: string]: 'schemas'|'registers'}}} [options] The column's `formatterOptions`: which keys name a group (every key but the count by default), which holds the count (`count`), and which keys hold an id to write as a title.
 * @return {string} The line, or empty when there are no groups.
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */
export function formatGroupCounts(value, _row, _property, options = {}) {
	const context = {
		countKey: countKeyOf(options),
		titled: titledKeys(options?.titles),
		declared: declaredKeysOf(options),
	}
	return (Array.isArray(value) ? value : [])
		.filter(isPlainObject)
		.map((group) => groupLabel(group, context))
		.join('; ')
}

/**
 * The key holding a group's count: the column's `countKey`, else `count`.
 *
 * @param {object} options The column's `formatterOptions`.
 * @return {string} The key.
 */
function countKeyOf(options) {
	const key = options?.countKey
	return typeof key === 'string' && key !== '' ? key : 'count'
}

/**
 * The keys the column declares as naming a group, or null to use every key.
 *
 * @param {object} options The column's `formatterOptions`.
 * @return {Array<string>|null} The keys.
 */
function declaredKeysOf(options) {
	if (!Array.isArray(options?.keys)) {
		return null
	}
	return options.keys.filter((key) => typeof key === 'string')
}

/**
 * A value further down the row, named by a dotted path, as text. For a
 * column whose value sits inside an object of the row, such as
 * `retention.archiefactiedatum`, so the column keeps a key of its own.
 *
 * @param {unknown} _value The column's own value (unused).
 * @param {object} row The full row.
 * @param {object} [_property] The schema property (unused).
 * @param {{path?: string}} [options] The column's `formatterOptions`: the dotted path to read.
 * @return {string} The text, or empty when the path leads nowhere or to no scalar.
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-transfer-to-archive-state-for-permanent-records-req-ddare-006
 */
export function formatRowField(_value, row, _property, options = {}) {
	const path = typeof options?.path === 'string' ? options.path : ''
	if (path === '') {
		return ''
	}
	const found = path.split('.').reduce(stepInto, { value: row })
	return found === null ? '' : textOf(found.value)
}

/**
 * One step down a dotted path: the next value, or null once the path left
 * the objects (a scalar, an array or nothing on the way).
 *
 * @param {{value: unknown}|null} found Where the path is so far, or null.
 * @param {string} segment The next key.
 * @return {{value: unknown}|null} Where the path is now, or null.
 */
function stepInto(found, segment) {
	const current = found?.value
	if (current === null || typeof current !== 'object' || Array.isArray(current)) {
		return null
	}
	return { value: current[segment] }
}

/** The app's cell formatters, by the id a manifest column names. */
/**
 * A policy rule's match rules as `type:value` pairs, or `-` when it has none.
 *
 * @param {unknown} value The match rules.
 * @return {string} The line.
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
 */
export function formatMatchRules(value) {
	if (!Array.isArray(value) || value.length === 0) {
		return '-'
	}
	return value
		.filter(isPlainObject)
		.map((rule) => `${textOf(rule.type)}:${textOf(rule.value)}`)
		.join(', ')
}

export const CELL_FORMATTERS = Object.freeze({
	joinedList: formatJoinedList,
	groupCounts: formatGroupCounts,
	rowField: formatRowField,
	matchRules: formatMatchRules,
})
