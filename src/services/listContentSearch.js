// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// Searching a list of the caller's documents by the words in them: ask the
// server which of the listed files hold the words, then order the list with
// the name matches first and the content matches after them, best first.

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/** The most files one search asks about; the server refuses more. */
export const MAX_FILES = 500

/**
 * The file ids of the listed documents, folders left out, each once.
 *
 * @param {Array<object>} documents The listed documents.
 * @return {Array<number>} At most MAX_FILES file ids.
 * @spec openspec/changes/archive/2026-11-29-work-content-search/tasks.md#task-2.1
 */
export function listedFileIds(documents) {
	const ids = []
	for (const doc of documents || []) {
		const id = listedFileId(doc)
		if (id !== null && !ids.includes(id)) {
			ids.push(id)
		}
	}
	return ids.slice(0, MAX_FILES)
}

/**
 * The file id of one listed document, or null for a folder or a missing or invalid id.
 *
 * @param {object} doc The listed document.
 * @return {number|null} The file id.
 */
function listedFileId(doc) {
	if (!doc || doc.isFolder) {
		return null
	}
	const id = Number(doc.fileId)
	return Number.isInteger(id) && id > 0 ? id : null
}

/**
 * Ask which of the listed documents hold the words.
 *
 * @param {string} words The words.
 * @param {Array<object>} documents The listed documents.
 * @return {Promise<{available: boolean, failed: boolean, hits: Array<{fileId: number, snippet: string}>, unread: Array<number>}>} The answer; `failed` when the server could not be asked.
 * @spec openspec/changes/archive/2026-11-29-work-content-search/tasks.md#task-2.1
 */
export async function searchListContent(words, documents) {
	const fileIds = listedFileIds(documents)
	const search = String(words ?? '').trim()
	if (search === '' || fileIds.length === 0) {
		return { available: true, failed: false, hits: [], unread: [] }
	}
	try {
		const { data } = await axios.post(
			generateUrl('/apps/filinq/api/documents/content-search'),
			{ words: search, fileIds },
		)
		return answerOf(data, fileIds)
	} catch {
		return { available: false, failed: true, hits: [], unread: [] }
	}
}

/**
 * The server's content-search answer, kept to the files that were asked about.
 *
 * @param {object} data The response body.
 * @param {Array<number>} fileIds The file ids asked about.
 * @return {{available: boolean, failed: boolean, hits: Array<{fileId: number, snippet: string}>, unread: Array<number>}} The answer.
 */
function answerOf(data, fileIds) {
	return {
		available: data?.available !== false,
		failed: false,
		hits: (Array.isArray(data?.hits) ? data.hits : [])
			.map((hit) => ({
				fileId: Number(hit.fileId),
				snippet: String(hit.snippet ?? ''),
			}))
			.filter((hit) => fileIds.includes(hit.fileId)),
		unread: (Array.isArray(data?.unread) ? data.unread : [])
			.map(Number)
			.filter((id) => fileIds.includes(id)),
	}
}

/**
 * The documents whose name holds the query, then those the content search
 * found, in the order it ranked them; a document is listed once.
 *
 * @param {Array<object>} documents The listed documents.
 * @param {string} query The words as typed.
 * @param {Array<{fileId: number, snippet: string}>} hits The content hits, best first.
 * @return {{rows: Array<object>, snippets: Object<string, string>}} The rows, and the snippet per content match by file id.
 * @spec openspec/changes/archive/2026-11-29-work-content-search/tasks.md#task-2.1
 */
export function nameThenContent(documents, query, hits) {
	const docs = documents || []
	const byName = namedDocuments(docs, query)
	const { rows: byContent, snippets } = contentMatches(docs, {
		named: new Set(byName.map((doc) => Number(doc.fileId))),
		hits,
	})
	return { rows: [...byName, ...byContent], snippets }
}

/**
 * The documents whose file name holds the query; none for an empty query.
 *
 * @param {Array<object>} docs The listed documents.
 * @param {string} query The words as typed.
 * @return {Array<object>} The name matches, in list order.
 */
function namedDocuments(docs, query) {
	const needle = String(query ?? '')
		.trim()
		.toLowerCase()
	if (needle === '') {
		return []
	}
	return docs.filter((doc) => (doc.fileName || '').toLowerCase().includes(needle))
}

/**
 * The listed documents the content search found, best first, leaving out the
 * name matches and any repeated hit, with the snippet per file id.
 *
 * @param {Array<object>} docs The listed documents.
 * @param {{named: Set<number>, hits: Array<{fileId: number, snippet: string}>}} found The file ids already matched
 *   by name, and the content hits, best first.
 * @return {{rows: Array<object>, snippets: Object<string, string>}} The content matches and their snippets.
 */
function contentMatches(docs, { named, hits }) {
	const byId = new Map(docs.map((doc) => [Number(doc.fileId), doc]))
	const seen = { named, snippets: {} }
	const rows = []
	for (const hit of hits || []) {
		const doc = byId.get(Number(hit.fileId))
		if (doc && isNewHit(hit, seen)) {
			rows.push(doc)
			seen.snippets[String(hit.fileId)] = hit.snippet
		}
	}
	return { rows, snippets: seen.snippets }
}

/**
 * Whether a content hit is neither a name match nor a file already hit.
 *
 * @param {{fileId: number}} hit The content hit.
 * @param {{named: Set<number>, snippets: Object<string, string>}} seen The name matches and the snippets so far.
 * @return {boolean} True for a new hit.
 */
function isNewHit(hit, { named, snippets }) {
	return !named.has(Number(hit.fileId)) && !(String(hit.fileId) in snippets)
}

/**
 * Have OpenRegister read the text of these files, one after the other, so
 * a content search can find them. OpenRegister checks each file is the
 * caller's to read.
 *
 * @param {Array<number>} fileIds The files.
 * @return {Promise<{read: number, failed: number}>} How many were read and how many not.
 * @spec openspec/changes/archive/2026-11-29-work-content-search/tasks.md#task-2.1
 */
export async function readListFiles(fileIds) {
	let read = 0
	let failed = 0
	for (const fileId of fileIds || []) {
		try {
			await axios.post(
				generateUrl('/apps/openregister/api/files/{id}/extract', {
					id: fileId,
				}),
			)
			read++
		} catch {
			failed++
		}
	}
	return { read, failed }
}
