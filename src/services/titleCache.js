/**
 * Titles of OpenRegister schemas and registers by id, for places that are
 * handed only the id and must answer at once, such as a table cell formatter.
 *
 * A title not read yet is asked for once in the background and the id stands
 * in until it arrives; the cache is reactive, so whatever rendered the id
 * renders again with the title. An id whose title cannot be read keeps
 * standing in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */

import { reactive } from 'vue'
import { loadTitles } from './destructionLists.js'

const titles = reactive({ schemas: {}, registers: {} })
const asked = { schemas: new Set(), registers: new Set() }
let reader = loadTitles

/**
 * The title of a schema or register, or the id itself while (or when) no
 * title is known. Asks for an unknown title once.
 *
 * @param {'schemas'|'registers'} kind Which OpenRegister collection the id is in.
 * @param {unknown} id The id, as text or a number.
 * @return {string} The title, else the id as text, else empty.
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */
export function titleOf(kind, id) {
	const key = idKey(id)
	if (key === '' || titles[kind] === undefined) {
		return key
	}
	const known = titles[kind][key]
	if (typeof known === 'string') {
		return known
	}
	askOnce(kind, key)
	return key
}

/**
 * An id as a lookup key: a finite number as text, text trimmed, anything else empty.
 *
 * @param {unknown} id The id.
 * @return {string} The key.
 */
function idKey(id) {
	if (typeof id === 'number' && Number.isFinite(id)) {
		return String(id)
	}
	return typeof id === 'string' ? id.trim() : ''
}

/**
 * Ask the reader for one unknown title, at most once per key, and keep a non-empty answer.
 *
 * @param {'schemas'|'registers'} kind Which OpenRegister collection the id is in.
 * @param {string} key The id as a key.
 * @return {void}
 */
function askOnce(kind, key) {
	if (asked[kind].has(key)) {
		return
	}
	asked[kind].add(key)
	new Promise((resolve) => resolve(reader(kind, [key])))
		.then((found) => {
			const title = found?.[key]
			if (isTitle(title)) {
				titles[kind][key] = title
			}
		})
		.catch(() => {})
}

/**
 * Whether a found title is worth keeping: non-empty text.
 *
 * @param {unknown} title The title the reader found.
 * @return {boolean} True for non-empty text.
 */
function isTitle(title) {
	return typeof title === 'string' && title.trim() !== ''
}

/**
 * Forget every title and use another reader. For tests.
 *
 * @param {(kind: string, ids: Array<string>) => Promise<object>} [read] The reader, answering titles by id; the OpenRegister read by default.
 * @return {void}
 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-verklaring-van-vernietiging-is-listed-and-permanent-req-ddare-005
 */
export function resetTitleCache(read = loadTitles) {
	reader = read
	for (const kind of Object.keys(asked)) {
		asked[kind].clear()
		for (const id of Object.keys(titles[kind])) {
			delete titles[kind][id]
		}
	}
}
