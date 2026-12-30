/*!
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

/* eslint-disable no-console */
import { getCurrentUser } from '@nextcloud/auth'
import axios from '@nextcloud/axios'
import { generateRemoteUrl, generateUrl } from '@nextcloud/router'
/**
 * Anonymisation store — queue-based pipeline with a manual review step
 * and optional dossier-folder placement.
 *
 * Per-file lifecycle:
 *   queued -> uploading -> (moving) -> extracting -> extracted
 *     [user reviews per-entity bases + skipAnonymization]
 *     -> anonymising -> completed
 *
 * Two entry points:
 *   - `addFiles(fileList)` — uploads to /DocuDesk/ root, then queues
 *     for extract + review.
 *   - `addFilesAsDossier(fileList, folderName)` — creates
 *     /DocuDesk/<folderName>/ via WebDAV MKCOL (idempotent on 405),
 *     uploads into root, then MOVEs each file into the dossier folder
 *     before extraction. The Nextcloud file id is preserved by MOVE so
 *     the extract+anonymise pipeline still references the same node.
 *
 * Review-then-anonymise is the canonical UX (Wave 1.3
 * entity-relation-grondslagen requires per-entity bases assignment for
 * compliance). The widget collects decisions and calls
 * `anonymiseEntry(entry)`, which PATCHes each modified relation through
 * OpenRegister's `/api/entity-relations/{id}` endpoint and then triggers
 * the anonymise step on the OR side.
 *
 * `addFiles` / `addFilesAsDossier` no longer auto-anonymise. The widget
 * must call `anonymiseEntry` (or `anonymiseAllExtracted`) once the user
 * is done reviewing.
 */
import { defineStore } from 'pinia'
import { applyDetectionNotice } from '../../services/detectionProvider.js'
import { extractDocumentText } from '../../services/fileViewerService.js'
import { FOUR_EYES_REASONS } from '../../services/fourEyes.js'
import {
	applyImageFlags,
	applyImageRedactionResult,
} from '../../services/imageRedaction.js'
import { applyOcrFlags } from '../../services/ocr.js'
import {
	markChecked,
	redactionPayload,
	reviewIsCurrent,
} from '../../services/reviewMark.js'

let fileCounter = 0

/**
 * Matches any bracketed token `[ … ]` so the inner text can be inspected
 * for the anonymisation placeholder `[<TYPE>: <entity_id>]` produced by
 * OpenRegister's DocumentProcessingHandler.
 *
 * The two-step (match brackets, then validate inner) approach is
 * deliberate: pdfjs rebuilds a PDF's text by joining positioned glyph
 * runs with spaces, so a single `[LOCATION: 205]` can surface as
 * `[ LOCATION : 2 0 5 ]` — spaces injected around the type, the colon AND
 * between the digits. A single strict regex can't anticipate every split,
 * so we grab the bracket then strip whitespace from the candidate type
 * and id before validating. The type stays all-caps + the id all-digits,
 * which rejects ordinary bracketed prose (`[zie bijlage 2]`).
 *
 * @type {RegExp}
 */
const PLACEHOLDER_RE = /\[([^[\]]{1,60})\]/g

/**
 * Scan anonymised document text for `[<TYPE>: <entity_id>]` placeholders.
 * Returns one record per distinct entity id, preserving first-appearance
 * order and counting how often each id occurs in the document.
 *
 * @param {string} text Plain text of the anonymised document.
 * @return {Array<{entityId: number, type: string, count: number}>}
 */
function parsePlaceholders(text) {
	if (typeof text !== 'string' || text.length === 0) {
		return []
	}
	const byId = new Map()
	for (const match of text.matchAll(PLACEHOLDER_RE)) {
		const placeholder = placeholderOf(match[1])
		if (placeholder !== null) {
			countPlaceholder(byId, placeholder)
		}
	}
	return Array.from(byId.values())
}

/**
 * Count one occurrence of a placeholder, keyed by its entity id in first-appearance order.
 *
 * @param {Map<number, {entityId: number, type: string, count: number}>} byId The records so far.
 * @param {{entityId: number, type: string}} placeholder The placeholder found.
 * @return {void}
 */
function countPlaceholder(byId, placeholder) {
	const existing = byId.get(placeholder.entityId)
	if (existing) {
		existing.count += 1
	} else {
		byId.set(placeholder.entityId, { ...placeholder, count: 1 })
	}
}

/**
 * Read the inside of one bracketed match as a `<TYPE>: <entity_id>` placeholder.
 * Splits on the first colon and strips whitespace pdfjs may have injected
 * inside the type token and between the id's digits.
 *
 * @param {string} inner The text between the brackets.
 * @return {{entityId: number, type: string}|null} The placeholder, or null when it is not one.
 */
function placeholderOf(inner) {
	const colon = inner.indexOf(':')
	if (colon === -1) {
		return null
	}
	const type = inner.slice(0, colon).replace(/\s+/g, '')
	const idText = inner.slice(colon + 1).replace(/\s+/g, '')
	if (!/^[A-Z][A-Z0-9_]*$/.test(type) || !/^\d+$/.test(idText)) {
		return null
	}
	const entityId = Number(idText)
	return Number.isFinite(entityId) ? { entityId, type } : null
}

/**
 * Collapse duplicate entity rows that represent the same removed value.
 *
 * The OpenRegister extract pipeline appends entity_relation rows on each
 * run instead of replacing them, so a source file accumulates several rows
 * for the same `(type, value)` (see the entity-double-extract TODO — DB
 * shows e.g. 188 rows where 47 distinct values exist). This is a display
 * band-aid: it does not clean the DB, it just shows each distinct value
 * once with its occurrence counts summed. Keyed on `(type, value)` —
 * resolving the same PII text once regardless of how many duplicate
 * `openregister_entities.id`s the appends minted.
 *
 * @param {Array<object>} entities Resolved anonymised-card entities.
 * @return {Array<object>} Deduplicated list, first-appearance order preserved.
 */
function dedupeAnonEntities(entities) {
	const byKey = new Map()
	for (const e of entities || []) {
		// Fall back to entityId/placeholder when the value is hidden/unresolved,
		// so unresolved rows still collapse on their stable id.
		const key = `${e.type}\u0000${e.value ?? e.entityId ?? e.placeholder ?? ''}`
		const existing = byKey.get(key)
		if (existing) {
			existing.count += e.count || 1
			// Union of grondslagen across the merged rows.
			existing.bases = [
				...new Set([...(existing.bases || []), ...(e.bases || [])]),
			]
		} else {
			byKey.set(key, { ...e, count: e.count || 1 })
		}
	}
	return Array.from(byKey.values())
}

/**
 * Build the WebDAV base URL for the currently logged-in user.
 *
 * @return {string} Absolute URL like https://host/remote.php/dav/files/<uid>
 * @throws {Error} If no user is logged in.
 */
function davBaseUrl() {
	const uid = getCurrentUser()?.uid
	if (!uid) {
		throw new Error('Not logged in')
	}
	return generateRemoteUrl('dav/files/' + uid)
}

/**
 * Encode each path segment for safe inclusion in a URL.
 * Preserves `/` separators while escaping spaces, accents, etc.
 *
 * @param {string} path Raw path (segments separated by /).
 * @return {string} Path with each segment URL-encoded.
 */
function encodePath(path) {
	return path.split('/').map(encodeURIComponent).join('/')
}

/**
 * The fields every queue entry starts with, in one shape: a fresh id, the
 * given name, status, file and dossier, no entities yet and no result.
 *
 * @param {{name: string, status: string, fileId: number|null, filePath: string|null, dossier: string|null}} start Where the entry starts.
 * @return {object}
 */
function queueEntry(start) {
	return {
		id: `file-${++fileCounter}`,
		name: start.name,
		status: start.status,
		error: null,
		fileId: start.fileId,
		filePath: start.filePath,
		entities: [],
		entityCount: 0,
		replacementCount: 0,
		anonymizedFileId: null,
		anonymizedFileName: null,
		anonymizedFilePath: null,
		dossier: start.dossier,
		// Read-only files_confidential sensitivity signal (files-confidential-labels).
		// Both stay null until an extract response resolves a label.
		confidentialityLabel: null,
		confidentialityLevel: null,
	}
}

/**
 * Upload the entry's file into /DocuDesk/ and note where it landed.
 *
 * @param {object} entry Queue entry with its source `_file`.
 * @return {Promise<void>}
 */
async function uploadToDocuDesk(entry) {
	entry.status = 'uploading'
	const formData = new FormData()
	formData.append('file', entry._file)
	const uploadResponse = await axios.post(
		generateUrl('/apps/filinq/api/anonymization/upload'),
		formData,
		{ headers: { 'Content-Type': 'multipart/form-data' } },
	)
	entry.fileId = uploadResponse.data.fileId
	entry.filePath = uploadResponse.data.filePath
	delete entry._file
}

/**
 * Run entity extraction on the entry's file and seed per-row review state
 * on every detected entity, in the shape `EntityReviewTable` expects. The
 * grouped rows are counted, not the raw append-bug rows.
 *
 * @param {object} entry Queue entry with a file id.
 * @return {Promise<{found: number, unseen: boolean}>} What the extraction found.
 */
async function extractEntities(entry) {
	const extractResponse = await axios.post(
		generateUrl(`/apps/filinq/api/anonymization/extract/${entry.fileId}`),
	)
	return applyExtractResponse(entry, extractResponse.data)
}

/**
 * Build a fresh queue entry. Shared between addFiles + addFilesAsDossier
 * so the entry shape stays a single source of truth.
 *
 * @param {File} file Source File object.
 * @param {string|null} dossier Dossier folder name (under /DocuDesk/) or null.
 * @return {object}
 */
function makeEntry(file, dossier) {
	return {
		...queueEntry({
			name: file.name,
			status: 'queued',
			fileId: null,
			filePath: null,
			dossier,
		}),
		_file: file,
	}
}

/**
 * Build a synthetic queue entry for a file that wasn't uploaded this
 * session (e.g. opened from FolderFilesNavigation). The entry mirrors
 * makeEntry's shape minus the source `_file` blob, and starts in the
 * `extracting` state so the sidebar can render a skeleton until the
 * backend returns its cached entities.
 *
 * @param {object} fileMeta File descriptor from the viewer store.
 * @param {number} fileMeta.fileId Nextcloud file id.
 * @param {string} fileMeta.fileName File name with extension.
 * @param {string} fileMeta.path Absolute path inside the user's storage.
 * @return {object}
 */
function makeSyntheticEntry(fileMeta) {
	return queueEntry({
		name: fileMeta.fileName,
		status: 'extracting',
		fileId: fileMeta.fileId,
		filePath: fileMeta.path,
		dossier: inferDossier(fileMeta.path),
	})
}

/**
 * Infer the dossier folder name from a file path. Returns the segment
 * after `/DocuDesk/` when the file sits inside a sub-folder, else null.
 *
 * @param {string} path Absolute path (e.g. /DocuDesk/Foo/bar.pdf).
 * @return {string|null}
 */
function inferDossier(path) {
	if (typeof path !== 'string') {
		return null
	}
	const m = path.match(/\/DocuDesk\/([^/]+)\/[^/]+$/)
	return m ? m[1] : null
}

/**
 * The read-only review entry of an anonymised file, before its entities are
 * known: no entities, the replacement count and source of its link.
 *
 * @param {object} fileMeta File descriptor (fileId, fileName, path).
 * @param {object|null} link The file's `anonymizationLink`, if any.
 * @return {object}
 */
function anonymizedEntry(fileMeta, link) {
	return {
		id: `file-${++fileCounter}`,
		name: fileMeta.fileName,
		status: 'completed',
		viewMode: 'anonymized',
		error: null,
		fileId: fileMeta.fileId,
		filePath: fileMeta.path,
		entities: [],
		entityCount: 0,
		replacementCount: link?.replacementCount ?? 0,
		// The image redaction state the run recorded (image-redaction REQ-DDIMR-006).
		burnedRegionCount: link?.burnedRegionCount ?? null,
		imageRedactionPending: link?.imageRedactionPending === true,
		anonymizedFileId: null,
		anonymizedFileName: null,
		anonymizedFilePath: null,
		...linkedSource(link),
		dossier: inferDossier(fileMeta.path),
	}
}

/**
 * Entry field name → `anonymizationLink` field it is read from.
 *
 * @type {Object<string, string>}
 */
const LINKED_SOURCE_FIELDS = {
	sourceFileId: 'sourceFileId',
	sourceFileName: 'sourceFileName',
	sourceFilePath: 'sourceFilePath',
	anonymizationLinkId: 'id',
	runCount: 'runCount',
}

/**
 * The source mapping (feat #107) an entry takes from its link, null per
 * field when no link was recorded.
 *
 * @param {object|null} link The file's `anonymizationLink`, if any.
 * @return {object}
 */
function linkedSource(link) {
	return Object.fromEntries(
		Object.entries(LINKED_SOURCE_FIELDS).map(([key, field]) => [
			key,
			link?.[field] ?? null,
		]),
	)
}

/**
 * The replacement count of an anonymised file: the link's count when it
 * records one, else the occurrences of its resolved placeholders.
 *
 * @param {object|null} link The file's `anonymizationLink`, if any.
 * @param {Array<object>} entities The resolved placeholder rows.
 * @return {number}
 */
function replacementCountOf(link, entities) {
	return link?.replacementCount ?? entities.reduce((sum, e) => sum + e.count, 0)
}

/**
 * The text of an anonymised file, or '' when it cannot be read.
 *
 * @param {object} fileMeta File descriptor (path, mimeType, fileName).
 * @return {Promise<string>}
 */
async function readAnonymizedText(fileMeta) {
	try {
		return await extractDocumentText({
			path: fileMeta.path,
			mimeType: fileMeta.mimeType,
			fileName: fileMeta.fileName,
		})
	} catch (err) {
		console.error(`Failed to read text for ${fileMeta.fileName}:`, err)
		return ''
	}
}

/**
 * The review row for one `[<TYPE>: <n>]` placeholder of a produced file.
 *
 * The number is the placeholder's scope-local number (OpenRegister's
 * PlaceholderIdTranslator: 1, 2, 3 per document or dossier), not an entity
 * id, so it is never looked up as one: `/api/entities/<n>` answers some other
 * entity, and its value and type would show beside the wrong marker. The row
 * carries the marker and its count; withSourceValues fills in the value.
 *
 * @param {{entityId: number, type: string, count: number}} ph The placeholder.
 * @return {object} The review row.
 */
function placeholderRow(ph) {
	return {
		type: ph.type,
		value: null,
		confidence: null,
		entityId: ph.entityId,
		count: ph.count,
		bases: [],
		placeholder: `[${ph.type}: ${ph.entityId}]`,
		_resolveError: null,
	}
}

/**
 * The `type:entityId` key of the first placeholder in a relation's anonymised value.
 *
 * @param {{anonymizedValue?: string}} rel The entity relation.
 * @return {string|null} The key, or null when it holds no placeholder.
 */
function placeholderKey(rel) {
	const [ph] = parsePlaceholders(rel.anonymizedValue || '')
	return ph ? `${ph.type}:${ph.entityId}` : null
}

/**
 * Records a relation under its placeholder key, the first one per key winning.
 *
 * @param {Map<string, object>} byPlaceholder The relations so far.
 * @param {{entityId?: string, bases?: Array<string>, anonymizedValue?: string}} rel The entity relation.
 * @return {void}
 */
function addPlaceholderRelation(byPlaceholder, rel) {
	const key = placeholderKey(rel)
	if (!key || !rel.entityId || byPlaceholder.has(key)) {
		return
	}
	byPlaceholder.set(key, {
		entityId: rel.entityId,
		bases: Array.isArray(rel.bases) ? rel.bases : [],
	})
}

/**
 * The entity id behind each placeholder of a source file's last run, keyed
 * `<TYPE>:<number>`. OpenRegister records the exact placeholder it emitted on
 * each anonymised relation (`anonymizedValue`), so the scope-local number is
 * matched against the source file's own relations, never used as an id.
 *
 * @param {number} sourceFileId The file the copy was made from.
 * @return {Promise<Map<string, {entityId: number, bases: Array<string>}>>} Empty on failure.
 */
async function placeholderEntityIds(sourceFileId) {
	const byPlaceholder = new Map()
	try {
		const r = await axios.get(
			generateUrl('/apps/openregister/api/entity-relations'),
			{ params: { fileId: sourceFileId } },
		)
		for (const rel of r.data?.results || []) {
			addPlaceholderRelation(byPlaceholder, rel)
		}
	} catch (err) {
		console.error(`Failed to read the relations of file ${sourceFileId}:`, err)
	}
	return byPlaceholder
}

/**
 * Fill in each placeholder row's original value from the source file: the
 * relation that carries the placeholder names the entity, and the entity
 * names the value. A row whose placeholder no relation carries, or whose
 * entity cannot be read, keeps its marker without a value.
 *
 * @param {Array<object>} rows Placeholder rows (see placeholderRow).
 * @param {number|null} sourceFileId The file the copy was made from.
 * @return {Promise<Array<object>>} The rows.
 */
async function withSourceValues(rows, sourceFileId) {
	if (!sourceFileId || rows.length === 0) {
		return rows
	}
	const byPlaceholder = await placeholderEntityIds(sourceFileId)
	return Promise.all(
		rows.map(async (row) => {
			const match = byPlaceholder.get(`${row.type}:${row.entityId}`)
			if (!match) {
				return row
			}
			try {
				const r = await axios.get(
					generateUrl(`/apps/openregister/api/entities/${match.entityId}`),
				)
				const data = r.data?.data || {}
				return {
					...row,
					type: data.type || row.type,
					value: data.value ?? null,
					confidence: data.confidence ?? null,
					bases: match.bases,
				}
			} catch (err) {
				return {
					...row,
					_resolveError:
						err.response?.status === 404
							? 'Entity no longer exists'
							: err.response?.data?.message || err.message,
				}
			}
		}),
	)
}

/**
 * Map a raw entity payload (as returned by the extract endpoint) to the
 * shape `EntityReviewTable` expects. Centralised so both `addFiles` and
 * `ensureExtracted` produce identical entry.entities.
 *
 * Rows are grouped by `(type, value)`: OpenRegister's extract pipeline
 * appends entity_relation rows on each run (force=true) instead of
 * replacing them, so a single occurrence of e.g. "Claudia Fischer" comes
 * back as several rows — each with its own `relationId`. Showing one card
 * per raw row makes a value that appears once look like it appears twice
 * (see the entity-double-extract TODO). Grouping collapses them to one
 * review row while keeping **every** `relationId` in `relationIds`, so the
 * decision PATCH + anonymise still cover all duplicate relations.
 *
 * @param {Array<object>} entities Raw entities array.
 * @return {Array<object>}
 */
function decorateEntities(entities) {
	const byKey = new Map()
	for (const e of entities || []) {
		const row = entityReviewRow(e)
		const key = `${row.type}\u0000${row.value}`
		const existing = byKey.get(key)
		if (existing) {
			mergeDuplicateEntity(existing, e)
		} else {
			byKey.set(key, row)
		}
	}
	return Array.from(byKey.values())
}

/**
 * The review row for the first raw row of a `(type, value)` group.
 *
 * @param {object} e Raw entity row.
 * @return {object}
 */
function entityReviewRow(e) {
	const relationId = e.relationId ?? null
	return {
		...e,
		type: e.type ?? 'UNKNOWN',
		value: e.value ?? '',
		included: !e.skipAnonymization,
		confidence: e.confidence ?? 0,
		highestConfidence: e.confidence ?? 0,
		fileCount: 1,
		count: 1,
		relationId,
		relationIds: relationId != null ? [relationId] : [],
		...rowBases(e),
		// Read-only prohibition hint from the extract response: null, or
		// { ruleId, ruleName, highConfidence }. Drives the skip-toggle lock.
		prohibitionMatch: e.prohibitionMatch ?? null,
		_decisionSkip: !!e.skipAnonymization,
		_patchError: null,
	}
}

/**
 * The grondslagen of a first raw row: as shown, and as the starting decision.
 *
 * @param {object} e Raw entity row.
 * @return {{bases: (Array<string>|null), _decisionBases: Array<string>}}
 */
function rowBases(e) {
	if (Array.isArray(e.bases)) {
		return { bases: [...e.bases], _decisionBases: [...e.bases] }
	}
	return { bases: e.bases ?? null, _decisionBases: [] }
}

/**
 * Merge a duplicate raw row (from the append bug) into the first card of
 * its `(type, value)` group.
 *
 * @param {object} existing The group's review row.
 * @param {object} e The duplicate raw row.
 * @return {void}
 */
function mergeDuplicateEntity(existing, e) {
	const relationId = e.relationId ?? null
	if (relationId != null && existing.relationIds.includes(relationId) === false) {
		existing.relationIds.push(relationId)
	}
	existing.count += 1
	existing.highestConfidence = Math.max(
		existing.highestConfidence,
		e.confidence ?? 0,
	)
	existing.confidence = existing.highestConfidence
	adoptRowMetadata(existing, e)
}

/**
 * Adopt grondslagen and skip metadata from a duplicate row that carries it.
 *
 * @param {object} existing The group's review row.
 * @param {object} e The duplicate raw row.
 * @return {void}
 */
function adoptRowMetadata(existing, e) {
	if (
		(existing.bases == null || existing.bases.length === 0)
		&& Array.isArray(e.bases)
		&& e.bases.length > 0
	) {
		existing.bases = [...e.bases]
		existing._decisionBases = [...e.bases]
	}
	if (e.skipAnonymization) {
		existing.skipAnonymization = true
		existing._decisionSkip = true
		existing.included = false
	}
}

/**
 * The review decisions on a list of rows, keyed by `(type, value)`.
 *
 * @param {Array<object>} entities Review rows.
 * @return {Map<string, {bases: Array<string>, skip: boolean}>}
 */
function decisionsByValue(entities) {
	const decisions = new Map()
	for (const e of entities || []) {
		decisions.set(`${e.type}\u0000${e.value}`, {
			bases: Array.isArray(e._decisionBases) ? [...e._decisionBases] : [],
			skip: !!e._decisionSkip,
		})
	}
	return decisions
}

/**
 * Carry earlier decisions over to freshly extracted rows with the same
 * `(type, value)`; new rows keep the extract defaults.
 *
 * @param {Array<object>} entities Fresh review rows, changed in place.
 * @param {Map<string, {bases: Array<string>, skip: boolean}>} decisions Earlier decisions.
 * @return {void}
 */
function restoreDecisions(entities, decisions) {
	for (const e of entities) {
		const prior = decisions.get(`${e.type}\u0000${e.value}`)
		if (prior) {
			e._decisionBases = prior.bases
			e._decisionSkip = prior.skip
		}
	}
}

/**
 * Put an extract response's entities, confidentiality label, detection
 * engine and OCR warning on a queue entry.
 *
 * @param {object} entry Queue entry.
 * @param {object} data Extract endpoint response body.
 * @return {{found: number, unseen: boolean}} The raw entity count, and
 *         whether detection did not see the document.
 */
function applyExtractResponse(entry, data) {
	const entities = data.entities || []
	entry.entities = decorateEntities(entities)
	entry.entityCount = entry.entities.length
	// Read-only files_confidential signal, present only when the backend
	// resolved a matching label (files-confidential-labels).
	entry.confidentialityLabel = data.confidentialityLabel ?? null
	entry.confidentialityLevel = data.confidentialityLevel ?? null
	// Which engine produced the entities, and the warning when the
	// organisation's language model could not run (llm-entity-detection-provider).
	applyDetectionNotice(entry, data)
	// A scan detection could not read is not "nothing to anonymise".
	const unseen = applyOcrFlags(entry, data)
	// Nor are images nobody looked at (image-redaction REQ-DDIMR-002).
	const imagesUnseen = applyImageFlags(entry, data)
	return { found: entities.length, unseen: unseen || imagesUnseen }
}

/**
 * Extract a Nextcloud file id from a WebDAV PROPFIND response.
 *
 * @param {string} xmlText Response body.
 * @return {number|null} Numeric file id or null when missing/malformed.
 */
function parseFileIdFromPropfind(xmlText) {
	if (typeof xmlText !== 'string' || xmlText.length === 0) {
		return null
	}
	try {
		const doc = new DOMParser().parseFromString(xmlText, 'text/xml')
		const node = doc.getElementsByTagNameNS(
			'http://owncloud.org/ns',
			'fileid',
		)[0]
		if (!node) {
			return null
		}
		const id = Number(node.textContent)
		return Number.isFinite(id) ? id : null
	} catch {
		return null
	}
}

/**
 * The trimmed name of a dossier folder.
 *
 * @param {string|null} folderName Folder name under /DocuDesk/.
 * @return {string}
 * @throws {Error} When the name is empty.
 */
function dossierFolderName(folderName) {
	const cleanName = (folderName || '').trim()
	if (!cleanName) {
		throw new Error('Folder name is required')
	}
	return cleanName
}

/**
 * Read a /DocuDesk/ folder's Nextcloud node id through a PROPFIND.
 *
 * @param {string} folderName Folder name under /DocuDesk/.
 * @return {Promise<number>}
 * @throws {Error} When the request fails or the answer holds no id.
 */
async function readFolderId(folderName) {
	const response = await axios({
		method: 'PROPFIND',
		url: `${davBaseUrl()}/DocuDesk/${encodePath(folderName)}/`,
		headers: { Depth: '0', 'Content-Type': 'application/xml' },
		data: `<?xml version="1.0"?>
						<d:propfind xmlns:d="DAV:" xmlns:oc="http://owncloud.org/ns">
							<d:prop>
								<oc:fileid />
							</d:prop>
						</d:propfind>`,
	})
	const folderId = parseFileIdFromPropfind(response.data)
	if (folderId === null) {
		throw new Error(`Failed to read folder id for ${folderName}`)
	}
	return folderId
}

/**
 * The bases a new dossier starts with: the given ones, else
 * `persoonsgegevens`.
 *
 * @param {Array<string>|undefined} bases The requested bases.
 * @return {Array<string>}
 */
function dossierBases(bases) {
	return Array.isArray(bases) && bases.length > 0 ? bases : ['persoonsgegevens']
}

/**
 * The UUID of a created OpenRegister object.
 *
 * @param {object|null} data The create response body.
 * @return {string}
 * @throws {Error} When the response carries no UUID.
 */
function createdUuid(data) {
	const uuid = data?.['@self']?.id ?? data?.id ?? null
	if (uuid === null) {
		throw new Error('Dossier created but no UUID returned')
	}
	return uuid
}

/**
 * An operator-facing input error for `addManualEntity`.
 *
 * @param {string} message The message to show.
 * @return {Error}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function manualEntityInputError(message) {
	const err = new Error(message)
	err.status = 0
	return err
}

/**
 * Validate a manual-entity request and build its POST body.
 *
 * @param {object} entry Queue entry (must have fileId).
 * @param {object} payload Manual-entity input (see `addManualEntity`).
 * @return {{value: string, type: string, wholeWord: boolean, caseSensitive: boolean}}
 * @throws {Error} On a missing fileId, value or type.
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function manualEntityBody(entry, payload) {
	if (!entry?.fileId) {
		throw manualEntityInputError('Entry has no fileId yet.')
	}
	const value = (payload?.value || '').trim()
	const type = payload?.type || ''
	if (!value || !type) {
		throw manualEntityInputError('A value and a type are required.')
	}
	return {
		value,
		type,
		wholeWord: payload?.wholeWord ?? true,
		caseSensitive: payload?.caseSensitive ?? true,
	}
}

/**
 * The relation ids a manual-entities response created.
 *
 * @param {object} data Response body of the manual-entities call.
 * @return {Array<number>}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function manualRelationIds(data) {
	const relations = Array.isArray(data.relations) ? data.relations : []
	return relations.map((r) => r.id).filter((id) => id != null)
}

/**
 * PATCH the chosen grondslagen onto the relations of a new manual entity,
 * so they survive a reopen. On failure nothing counts as persisted, so
 * `anonymiseEntry` retries the PATCH when the user anonymises.
 *
 * @param {Array<number>} relationIds The new relation ids.
 * @param {Array<string>} bases The chosen grondslagen.
 * @return {Promise<Array<string>>} The bases that were persisted.
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
async function persistManualBases(relationIds, bases) {
	if (bases.length === 0 || relationIds.length === 0) {
		return []
	}
	try {
		await Promise.all(
			relationIds.map((rid) =>
				axios.patch(
					generateUrl(`/apps/openregister/api/entity-relations/${rid}`),
					{ bases, skipAnonymization: false },
				),
			),
		)
		return bases
	} catch (err) {
		console.error(
			'[anonymization] failed to set grondslagen on manual entity:',
			err,
		)
		return []
	}
}

/**
 * A review row for a manual entity, in the shape `decorateEntities`
 * produces, grouping every matched relation under one card.
 *
 * @param {object} data Response body of the manual-entities call.
 * @param {{value: string, type: string}} body The request body.
 * @param {Array<string>} bases The chosen grondslagen.
 * @param {Array<string>} persistedBases The grondslagen that were persisted.
 * @return {object}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function manualReviewRow(data, body, bases, persistedBases) {
	const relationIds = manualRelationIds(data)
	return {
		type: data?.entity?.type ?? body.type,
		value: data?.entity?.value ?? body.value,
		included: true,
		confidence: 1.0,
		highestConfidence: 1.0,
		fileCount: 1,
		count: relationIds.length || 1,
		relationId: relationIds[0] ?? null,
		relationIds,
		bases: [...persistedBases],
		_decisionBases: [...bases],
		_decisionSkip: false,
		skipAnonymization: false,
		_patchError: null,
	}
}

/**
 * The entities an anonymise call for this entry sends, and a check covers.
 *
 * @param {object} entry Queue entry.
 * @return {Array<{type: string, value: string, confidence: number}>}
 */
function entryPayload(entry) {
	return redactionPayload(
		(entry.entities || []).filter((e) => e.included !== false),
	)
}

/**
 * Whether a person checked exactly what this entry would send now.
 *
 * @param {object} entry Queue entry.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
 */
export function entryIsChecked(entry) {
	return !!entry && reviewIsCurrent(entry.reviewMark, entryPayload(entry))
}

/**
 * A fresh batch progress record.
 *
 * @param {number} total The number of entries the batch runs.
 * @param {Array<{fileId: number, name: string}>} unreviewed The entries it skips.
 * @return {{running: boolean, total: number, done: number, failed: number, unreviewed: Array<object>}}
 */
function batchProgress(total, unreviewed) {
	return { running: true, total, done: 0, failed: 0, unreviewed }
}

/**
 * The extracted entries a batch covers, split into the ones a person
 * checked and the ones left unreviewed.
 *
 * @param {Array<object>} files The queue.
 * @param {Array<number|string>|undefined} fileIds Scope the batch to these file ids.
 * @return {{targets: Array<object>, unreviewed: Array<{fileId: number, name: string}>}}
 */
function batchTargets(files, fileIds) {
	const scope = fileIds ? new Set(fileIds.map(Number)) : null
	// Snapshot the targets up-front: anonymiseEntry mutates each
	// entry's status to 'completed'/'error', so iterating live
	// would be order-sensitive.
	const inScope = files.filter(
		(entry) =>
			entry.status === 'extracted'
			&& (!scope || scope.has(Number(entry.fileId))),
	)
	// Only what a person checked is written; the rest is reported.
	return {
		targets: inScope.filter((entry) => entryIsChecked(entry)),
		unreviewed: inScope
			.filter((entry) => !entryIsChecked(entry))
			.map((entry) => ({ fileId: entry.fileId, name: entry.name })),
	}
}

/**
 * Count a batch entry's outcome. anonymiseEntry can mark 'error' without
 * throwing on partial failures, so the entry's own status decides.
 *
 * @param {object} batch The batch progress record.
 * @param {object} entry The entry that ran.
 * @return {void}
 */
function countOutcome(batch, entry) {
	if (entry.status === 'error') {
		batch.failed++
	} else {
		batch.done++
	}
}

/**
 * The relation rows a reviewed entity owns. A grouped row may own several
 * (append bug); older entries carry a single `relationId`.
 *
 * @param {object} entity Decorated entity row.
 * @return {Array<number|string>}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function relationIdsOf(entity) {
	if (Array.isArray(entity.relationIds) && entity.relationIds.length > 0) {
		return entity.relationIds
	}
	return entity.relationId != null ? [entity.relationId] : []
}

/**
 * Record a persisted skip/include decision (and its bases) on the entity row.
 *
 * @param {object} entity Decorated entity row (mutated).
 * @param {{skip: boolean, bases: (Array<string>|undefined)}} decision Whether the entity is skipped, and the grounds persisted with it, if any.
 * @return {void}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function recordDecision(entity, { skip, bases }) {
	entity._decisionSkip = skip
	entity.skipAnonymization = skip
	entity.included = !skip
	if (Array.isArray(bases)) {
		entity._decisionBases = bases
		entity.bases = [...bases]
	}
	entity._patchError = null
}

/**
 * Whether the reviewer changed the bases or the skip flag of an entity.
 *
 * @param {object} entity Decorated entity row.
 * @param {Array<string>} newBases The bases the reviewer chose.
 * @return {boolean}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function decisionChanged(entity, newBases) {
	const originalBases = Array.isArray(entity.bases) ? entity.bases : []
	const basesChanged = JSON.stringify(originalBases) !== JSON.stringify(newBases)
	return basesChanged || !!entity.skipAnonymization !== !!entity._decisionSkip
}

/**
 * PATCH a changed review decision onto every relation row of an entity.
 * Unchanged decisions are skipped to avoid no-op writes. A failure is kept
 * on the entity so the other entities still go through.
 *
 * @param {object} entity Decorated entity row.
 * @return {Promise<void>}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
async function patchEntityDecision(entity) {
	const relationIds = relationIdsOf(entity)
	const newBases = Array.isArray(entity._decisionBases)
		? entity._decisionBases
		: []
	if (relationIds.length === 0 || !decisionChanged(entity, newBases)) {
		return
	}

	const skipAnonymization = !!entity._decisionSkip
	try {
		// Every duplicate relation gets the decision, so a re-extracted copy
		// cannot slip through unredacted.
		await Promise.all(
			relationIds.map((rid) =>
				axios.patch(
					generateUrl(`/apps/filinq/api/anonymization/relations/${rid}`),
					{ bases: newBases, skipAnonymization },
				),
			),
		)
		entity.bases = newBases
		entity.skipAnonymization = skipAnonymization
		entity._patchError = null
	} catch (err) {
		entity._patchError = err.response?.data?.error || err.message
	}
}

/**
 * The body of a single-document anonymise call.
 *
 * Only `included` entities are sent, the list the review mark was recorded
 * over. The grondslagen summary flags go as a pair or not at all, because
 * the backend ignores a lone flag. `reversible` is only sent when chosen,
 * so the default run stays irreversible and keeps no key.
 *
 * @param {object} entry Queue entry.
 * @param {object} options Anonymisation options (see `anonymiseEntry`).
 * @return {object}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function anonymizePayloadFor(entry, options) {
	const payload = {
		entities: entryPayload(entry),
		// Placeholder numbering is local to this file; the batch path
		// handles dossier-wide numbering.
		scope: 'document',
	}
	if (options.appendBasisSummary && options.outputFormat) {
		payload.appendBasisSummary = true
		payload.outputFormat = options.outputFormat
	}
	if (options.reversible === true) {
		payload.reversible = true
	}
	return payload
}

/**
 * Copy an anonymise response onto its queue entry and mark it completed.
 *
 * `complete === false` means the file was produced but some entities could
 * not be fully removed; the sidebar warns so the operator can refine and
 * re-run.
 *
 * @param {object} entry Queue entry.
 * @param {object} data Response body of the anonymise call.
 * @return {void}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 */
function applyAnonymizeResult(entry, data) {
	entry.anonymizedFileId = data.anonymizedFileId
	entry.anonymizedFileName = data.anonymizedFileName
	entry.anonymizedFilePath = data.anonymizedFilePath
	// The run's record, for its processing certificate (document-waarmerk-certification).
	entry.anonymizationLinkId =
		data.anonymizationLinkId || entry.anonymizationLinkId || null
	entry.replacementCount = data.replacementCount || 0
	entry.complete = data.complete !== false
	entry.residualCount = data.residualCount || 0
	entry.residualEntities = data.residualEntities || []
	entry.pseudonymisation = data.pseudonymisation || null
	entry.structurePreservation = data.structurePreservation || null
	entry.sanitizationReport = data.sanitizationReport || null
	applyImageRedactionResult(entry, data)
	entry.reanonymize = false
	entry.status = 'completed'
}

/**
 * Record a failed anonymise call on its entry. When the server holds no
 * review mark for this run the entry goes back to review, so the person can
 * check it and try again.
 *
 * @param {object} entry Queue entry.
 * @param {Error} err The failure.
 * @return {void}
 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
 * @spec openspec/changes/archive/2026-11-20-redaction-four-eyes-setting/specs/redaction-output-guarantee/spec.md#requirement-the-person-who-anonymises-differs-from-the-person-who-checked-req-rwb-09
 */
function applyAnonymizeFailure(entry, err) {
	console.error(`Failed to anonymise ${entry.name}:`, err)
	entry.error = err.response?.data?.error || err.message
	// Four eyes (redaction-four-eyes-setting REQ-RWB-09): the document is
	// checked, only by the person anonymising. The mark stays, so a colleague
	// can anonymise it without checking it again.
	if (FOUR_EYES_REASONS.includes(err.response?.data?.reviewRequired)) {
		entry.fourEyes = err.response.data.reviewRequired
		entry.status = 'extracted'
		return
	}
	if (err.response?.data?.reviewRequired) {
		entry.reviewMark = null
		entry.reviewRequired = true
		entry.status = 'extracted'
		return
	}
	entry.status = 'error'
}

export const useAnonymizationStore = defineStore('anonymization', {
	state: () => ({
		files: [],
		processing: false,
		/**
		 * OR dossier records created during this session. Keyed by
		 * folderName so multiple uploads-as-dossier in the same view
		 * don't clash. Each entry: { folderName, folderId, uuid, name, bases }.
		 *
		 * @type {Array<{folderName: string, folderId: number, uuid: string, name: string, bases: string[]}>}
		 */
		dossiers: [],
		/**
		 * Progress of a batch "anonymise all" run (see `anonymiseAllExtracted`).
		 * `running` gates the dossier nav button; `done`/`failed` drive the
		 * "Anonymizing X/N…" label and the completion summary.
		 *
		 * `unreviewed` lists the files the run left alone because nobody
		 * checked them.
		 *
		 * @type {{running: boolean, total: number, done: number, failed: number, unreviewed: Array<{fileId: number, name: string}>}}
		 */
		batch: { running: false, total: 0, done: 0, failed: 0, unreviewed: [] },
	}),
	getters: {
		hasFiles: (state) => state.files.length > 0,
		hasCompleted: (state) => state.files.some((f) => f.status === 'completed'),
		hasExtracted: (state) => state.files.some((f) => f.status === 'extracted'),
		/**
		 * Queue entries in the `extracted` state whose fileId is in the
		 * given set — i.e. the files a dossier batch run would anonymise.
		 * Used by `FolderFilesNavigation` to label and gate the
		 * "Anonymize all files (N)" button against the dossier's listing.
		 *
		 * @param {object} state Store state.
		 * @return {(fileIds: Array<number>) => Array<object>}
		 */
		extractedInFiles: (state) => (fileIds) => {
			const set = new Set((fileIds || []).map(Number))
			return state.files.filter(
				(f) => f.status === 'extracted' && set.has(Number(f.fileId)),
			)
		},
		allDone: (state) =>
			state.files.length > 0
			&& state.files.every(
				(f) => f.status === 'completed' || f.status === 'error',
			),
		isProcessing: (state) => state.processing,
		/**
		 * Find a queue entry by its Nextcloud file id. Used by the
		 * file-viewer sidebar to look up the entities of whichever
		 * file is currently open in the viewer.
		 *
		 * Matches either the original `fileId` or the post-anonymisation
		 * `anonymizedFileId`, so the sidebar keeps rendering the same
		 * entry (and its success card) after the viewer auto-swaps to
		 * the anonymised file.
		 *
		 * @param {object} state Store state.
		 * @return {(fileId: number) => object | undefined}
		 */
		findByFileId: (state) => (fileId) => {
			if (fileId === null || fileId === undefined) {
				return undefined
			}
			const target = Number(fileId)
			return state.files.find(
				(f) =>
					Number(f.fileId) === target
					|| Number(f.anonymizedFileId) === target,
			)
		},
	},
	actions: {
		/**
		 * Add files to the queue (no dossier) and start uploading + extracting.
		 *
		 * Stops at the `extracted` state — does NOT auto-anonymise.
		 * The widget is responsible for calling `anonymiseEntry`
		 * once the user has reviewed each file's entities.
		 *
		 * @param {File[] | FileList} fileList Files to enqueue.
		 * @return {Promise<void>}
		 */
		async addFiles(fileList) {
			const newEntries = Array.from(fileList).map((file) =>
				makeEntry(file, null),
			)
			this.files.push(...newEntries)
			await this.processQueue()
		},

		/**
		 * Add files to the queue grouped into a dossier folder.
		 *
		 * Creates /DocuDesk/<folderName>/ via WebDAV MKCOL (idempotent —
		 * a 405 means the folder already exists), then pipelines each
		 * file through upload → MOVE-to-dossier → extract. Stops at
		 * `extracted` for review just like `addFiles`. The Nextcloud
		 * file id survives the MOVE, so subsequent steps keep working
		 * with the same fileId.
		 *
		 * @param {File[] | FileList} fileList Files to enqueue.
		 * @param {string} folderName Dossier folder name under /DocuDesk/.
		 * @return {Promise<void>}
		 * @throws {Error} If the folder name is empty or folder creation fails.
		 * @spec openspec/specs/dossier-register/spec.md#requirement-dossier-objects-bind-to-a-nextcloud-folder-via-selffolder
		 */
		async addFilesAsDossier(fileList, folderName) {
			const cleanName = dossierFolderName(folderName)

			try {
				await this.createDossierFolder(cleanName)
			} catch (err) {
				console.error('Failed to create dossier folder:', err)
				throw err
			}

			const newEntries = Array.from(fileList).map((file) =>
				makeEntry(file, cleanName),
			)
			this.files.push(...newEntries)
			await this.processQueue()
		},

		/**
		 * Create the dossier folder under /DocuDesk/ via WebDAV MKCOL.
		 * A 405 response means the folder already exists — we treat
		 * that as success so uploads can still land inside.
		 *
		 * @param {string} folderName Folder name under /DocuDesk/.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md#requirement-auto-dossier-on-multi-upload-req-dddmu-005
		 */
		async createDossierFolder(folderName) {
			const url = `${davBaseUrl()}/DocuDesk/${encodePath(folderName)}/`
			try {
				await axios({ method: 'MKCOL', url })
			} catch (err) {
				if (err.response && err.response.status === 405) {
					// Folder already exists — reuse it.
					return
				}
				throw err
			}
		},

		/**
		 * Move an uploaded file from /DocuDesk/<name> into
		 * /DocuDesk/<folderName>/<name> via WebDAV MOVE.
		 * The Nextcloud file id stays the same, so the extraction
		 * pipeline keeps working with the same fileId.
		 *
		 * @param {string} fileName Original file name.
		 * @param {string} folderName Target dossier folder.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md#requirement-auto-dossier-on-multi-upload-req-dddmu-005
		 */
		async moveToDossier(fileName, folderName) {
			const base = davBaseUrl()
			const source = `${base}/DocuDesk/${encodePath(fileName)}`
			const destination = `${base}/DocuDesk/${encodePath(folderName)}/${encodePath(fileName)}`
			await axios({
				method: 'MOVE',
				url: source,
				headers: { Destination: destination },
			})
		},

		/**
		 * Walk the queue running upload + extract on every `queued` entry.
		 * Guards against concurrent invocations via the `processing` flag.
		 *
		 * @return {Promise<void>}
		 */
		async processQueue() {
			if (this.processing) {
				return
			}

			this.processing = true
			for (const entry of this.files) {
				if (entry.status !== 'queued') {
					continue
				}

				await this.uploadAndExtract(entry)
			}

			this.processing = false
		},

		/**
		 * Upload + (optional) MOVE-to-dossier + extract for a single
		 * entry. Stops at `extracted` so the user can review bases /
		 * skipAnonymization decisions.
		 *
		 * @param {object} entry Queue entry.
		 * @return {Promise<void>}
		 * @spec openspec/specs/anonymization/spec.md#requirement-frontend-file-processing-queue-req-anon-10
		 */
		async uploadAndExtract(entry) {
			try {
				// Step 1: upload. Always lands in /DocuDesk/ root first.
				await uploadToDocuDesk(entry)

				// Step 1b: MOVE into the dossier folder when applicable.
				// The fileId is preserved by MOVE, so later pipeline
				// steps keep referencing the same Nextcloud node.
				if (entry.dossier) {
					entry.status = 'moving'
					await this.moveToDossier(entry.name, entry.dossier)
					entry.filePath = `/DocuDesk/${entry.dossier}/${entry.name}`
				}

				// Step 2: extract. Nothing to anonymise skips review and
				// marks the entry done.
				entry.status = 'extracting'
				const { found, unseen } = await extractEntities(entry)
				entry.status = found === 0 && !unseen ? 'completed' : 'extracted'
			} catch (err) {
				console.error(`Failed to upload/extract ${entry.name}:`, err)
				entry.error = err.response?.data?.error || err.message
				entry.status = 'error'
			}
		},

		/**
		 * Apply review decisions (bases / skipAnonymization) by PATCHing
		 * each relation, then trigger anonymisation. Decisions that
		 * haven't changed from the extracted state are skipped to avoid
		 * no-op writes.
		 *
		 * @param {object} entry Queue entry (must be in `extracted` status).
		 * @param {object} [options] Anonymisation options.
		 * @param {boolean} [options.appendBasisSummary] Append the
		 *   grondslagen summary to the output document. Only takes effect
		 *   when `outputFormat` is also supplied — the backend requires
		 *   both flags before it generates and appends the summary.
		 * @param {string} [options.outputFormat] Output document format
		 *   (e.g. `pdf`). Required alongside `appendBasisSummary`.
		 * @param {boolean} [options.reversible] Keep an encrypted key so a
		 *   permitted user can restore the names later.
		 * @return {Promise<void>}
		 * @spec openspec/specs/anonymization-entity-review/spec.md#requirement-entity-toggle-in-review
		 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-4.1
		 */
		async anonymiseEntry(entry, options = {}) {
			if (entry.status !== 'extracted') {
				return
			}
			if (!entryIsChecked(entry)) {
				entry.reviewRequired = true
				return
			}

			entry.reviewRequired = false
			entry.status = 'anonymising'
			try {
				for (const entity of entry.entities) {
					await patchEntityDecision(entity)
				}

				const anonymizeResponse = await axios.post(
					generateUrl(
						`/apps/filinq/api/anonymization/anonymize/${entry.fileId}`,
					),
					anonymizePayloadFor(entry, options),
				)
				applyAnonymizeResult(entry, anonymizeResponse.data)
			} catch (err) {
				applyAnonymizeFailure(entry, err)
			}
		},

		/**
		 * Record that the signed-in person checked this entry's findings.
		 *
		 * Called only from the reviewer's own click. The mark covers the
		 * entities the next anonymise call sends; changing the selection
		 * afterwards makes it stale and asks for a new check.
		 *
		 * @param {object} entry Queue entry in the `extracted` state.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		async markEntryChecked(entry) {
			if (!entry || entry.status !== 'extracted') {
				return
			}
			entry.reviewing = true
			entry.reviewError = null
			try {
				entry.reviewMark = await markChecked(
					entry.fileId,
					entryPayload(entry),
				)
				entry.reviewRequired = false
				entry.error = null
				entry.fourEyes = null
			} catch (err) {
				entry.reviewError = err.response?.data?.error || err.message
			} finally {
				entry.reviewing = false
			}
		},

		/**
		 * Bulk-anonymise every entry currently in the `extracted` state.
		 * Useful for "review all then run" UX.
		 *
		 * @param {object} [options] Anonymisation options, forwarded to
		 *   `anonymiseEntry` (see its signature for `appendBasisSummary`
		 *   and `outputFormat`).
		 * @param {Array<number>} [options.fileIds] Scope the run to these
		 *   file ids (a dossier's files); omit to run every extracted entry.
		 * @param {Array<object>} [options.files] File descriptors to extract
		 *   before anonymising — covers dossier files the user never opened,
		 *   which are otherwise missing from the queue.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		async anonymiseAllExtracted(options = {}) {
			const { fileIds, files, ...entryOptions } = options

			await this._extractListed(files)
			const { targets, unreviewed } = batchTargets(this.files, fileIds)
			this.batch = batchProgress(targets.length, unreviewed)
			try {
				for (const entry of targets) {
					// anonymiseEntry already sets entry.status = 'error';
					// swallow so one bad file doesn't abort the batch.
					await this.anonymiseEntry(entry, entryOptions).catch((err) =>
						console.error(
							`Batch anonymise failed for ${entry.name}:`,
							err,
						),
					)
					countOutcome(this.batch, entry)
				}
			} finally {
				this.batch.running = false
			}
		},

		/**
		 * Extract the listed files of a dossier batch before it runs.
		 *
		 * @param {Array<object>|undefined} files File descriptors to extract.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		async _extractListed(files) {
			// Dossier batch: the listing may contain files the user never
			// opened in the viewer, so they were never lazily extracted and
			// aren't in the queue yet. Extract them first — otherwise the
			// run silently skips every un-opened file. ensureExtracted is a
			// no-op for files already in the queue, so this is idempotent.
			if (Array.isArray(files) && files.length > 0) {
				this.batch = batchProgress(0, [])
				for (const meta of files) {
					await this.ensureExtracted(meta)
				}
			}
		},

		/**
		 * Ensure a queue entry exists for the given file id with its
		 * entities populated. Backs the file-viewer sidebar — when the
		 * user opens a file that was uploaded earlier (e.g. by clicking
		 * one in `FolderFilesNavigation`), the store wouldn't otherwise
		 * know about it.
		 *
		 * Look-up first; on a miss, create a synthetic entry and POST
		 * `extract/{fileId}` to seed entities. The backend short-circuits
		 * on `isSourceUpToDate`, so this is effectively a DB-cached
		 * lookup for previously processed files.
		 *
		 * @param {object} fileMeta File descriptor.
		 * @param {number} fileMeta.fileId Nextcloud file id.
		 * @param {string} fileMeta.fileName File name with extension.
		 * @param {string} fileMeta.path Absolute path.
		 * @param {string} [fileMeta.mimeType] MIME type (optional, unused server-side).
		 * @return {Promise<object>} The queue entry.
		 * @spec openspec/specs/anonymization/spec.md#requirement-frontend-file-processing-queue-req-anon-10
		 */
		async ensureExtracted(fileMeta) {
			const existing = this.findByFileId(fileMeta.fileId)
			if (existing) {
				return existing
			}

			this.files.push(makeSyntheticEntry(fileMeta))
			// Work on the store's reactive copy: changes made through the raw
			// object never re-run the sidebar's computeds (title, list, regions).
			const entry = this.files[this.files.length - 1]

			try {
				const { found, unseen } = await extractEntities(entry)
				entry.status = found === 0 && !unseen ? 'completed' : 'extracted'
			} catch (err) {
				console.error(`Failed to load entities for ${entry.name}:`, err)
				entry.error = err.response?.data?.error || err.message
				entry.status = 'error'
			}

			return entry
		},

		/**
		 * Force a fresh re-analysis of an already-known file, discarding the
		 * resume/cached path. Use when the operator explicitly asks to
		 * re-analyse (e.g. after changing the enabled entity types). Normal
		 * opens go through `ensureExtracted`, which resumes from the existing
		 * EntityRelations.
		 *
		 * @param {number} fileId Nextcloud file id of a file already in the queue.
		 * @return {Promise<object|null>} The refreshed entry, or null if unknown.
		 * @spec openspec/specs/anonymization/spec.md#requirement-frontend-file-processing-queue-req-anon-10
		 */
		async reanalyseEntry(fileId) {
			const entry = this.findByFileId(fileId)
			if (!entry) {
				return null
			}
			entry.status = 'extracting'
			try {
				const res = await axios.post(
					generateUrl(`/apps/filinq/api/anonymization/extract/${fileId}`),
					{ force: true },
				)
				const { found, unseen } = applyExtractResponse(entry, res.data)
				entry.status = found === 0 && !unseen ? 'completed' : 'extracted'
			} catch (err) {
				entry.error = err.response?.data?.error || err.message
				entry.status = 'error'
			}
			return entry
		},

		/**
		 * Re-open an already-anonymised file for another anonymisation run.
		 *
		 * Re-extraction is the source of truth: an anonymised entry's stored
		 * entities are the *removed* set (read-only, resolved from
		 * placeholders / the source link), not a fresh editable review set
		 * with the relation ids the decision PATCH needs. Re-POSTing
		 * `extract` on the source rebuilds the editable cards. The backend
		 * short-circuits on `isSourceUpToDate`, so this is effectively a
		 * cached lookup.
		 *
		 * Prior per-entity decisions (`_decisionBases` / `_decisionSkip`) are
		 * carried over by `(type, value)` so a re-run does not silently
		 * discard earlier review work; newly detected entities take the
		 * extract defaults.
		 *
		 * The existing `anonymizedFile*` fields are kept so the viewer's
		 * "Show anonymised" toggle still flips to the current result while the
		 * user re-reviews. The next `anonymiseEntry` overwrites that output
		 * (same `_anonymized` name, new file id) and refreshes the fields.
		 *
		 * @param {object} entry Queue entry of an already-anonymised file.
		 * @return {Promise<object>} The same entry, transitioned to `extracted`.
		 * @spec openspec/specs/anonymization/spec.md#requirement-frontend-file-processing-queue-req-anon-10
		 */
		async prepareReanonymize(entry) {
			if (!entry || !entry.fileId) {
				return entry
			}

			// Snapshot prior decisions before re-extraction overwrites the
			// entity list, so grounds / skip choices the user already made
			// survive the re-run.
			const priorDecisions = decisionsByValue(entry.entities)

			entry.status = 'extracting'
			entry.error = null
			try {
				await extractEntities(entry)
				restoreDecisions(entry.entities, priorDecisions)
				// A new detection run needs a new check.
				entry.reviewMark = null
				// Drop the read-only anonymised view so the editable review
				// list + "Anonymize" button take over. Keep anonymizedFile*
				// so the viewer toggle can still show the current result until
				// the re-run lands.
				entry.viewMode = undefined
				entry.detailUnavailable = false
				// Mark the re-anonymise sub-flow so the dossier sidebar can
				// surface the per-file review + "Anonymize" button alongside the
				// batch footer (which otherwise shadows the single-file button).
				// Cleared once the re-run completes in `anonymiseEntry`.
				entry.reanonymize = true
				entry.status = entry.entityCount === 0 ? 'completed' : 'extracted'
			} catch (err) {
				console.error(`Failed to re-extract ${entry.name}:`, err)
				entry.error = err.response?.data?.error || err.message
				entry.status = 'error'
			}

			return entry
		},

		/**
		 * Resolve the source↔anonymised mapping recorded for a file.
		 *
		 * Every successful anonymisation persists an `anonymizationLink`
		 * object in the OpenRegister `document` register (feat #107). Both
		 * `sourceFileId` and `anonymizedFileId` are facetable, so the link
		 * resolves in either direction. The sidebar uses the *reverse*
		 * direction — given the file the user opened, is it the anonymised
		 * output of some source file? — to recognise an already-anonymised
		 * document even when its extracted text carries no parseable
		 * `[<TYPE>: <id>]` placeholders (e.g. a redacted PDF whose text
		 * layout breaks the pattern). Without this, such a file falls
		 * through to `ensureExtracted` and the un-anonymised review flow
		 * starts again on an already-anonymised file.
		 *
		 * @param {number} anonymizedFileId Nextcloud file id of the opened file.
		 * @return {Promise<object|null>} The link object, or null when none / on error.
		 *
		 * @spec openspec/specs/anonymization-link/spec.md
		 */
		async findAnonymizationLink(anonymizedFileId) {
			if (anonymizedFileId === null || anonymizedFileId === undefined) {
				return null
			}
			try {
				const r = await axios.get(
					generateUrl(
						'/apps/openregister/api/objects/filinq/anonymizationLink',
					),
					{ params: { anonymizedFileId } },
				)
				const results = r.data?.results || []
				return results[0] || null
			} catch (err) {
				// Best-effort: a missing register / search failure must not
				// block the placeholder fallback below.
				console.error(
					`Failed to resolve anonymization link for file ${anonymizedFileId}:`,
					err,
				)
				return null
			}
		},

		/**
		 * Build a read-only review entry for an already-anonymised file by
		 * resolving the `[<TYPE>: <entity_id>]` placeholders baked into the
		 * document text back to their source entities.
		 *
		 * Unlike `ensureExtracted` (which detects PII in the *source*
		 * file), this works on the *anonymised output* itself: the
		 * placeholders carry stable `openregister_entities.id` keys, so we
		 * never need the source↔anonymised link. Each id is resolved via
		 * `GET /apps/openregister/api/entities/{id}`, which returns the
		 * original value, type and the entity's relations (bases).
		 *
		 * Detection is anchored on the durable `anonymizationLink` DB
		 * mapping (reverse lookup by file id); placeholder parsing is the
		 * entity source when present. Returns `null` only when the file is
		 * neither linked nor carries placeholders — the caller should then
		 * fall back to `ensureExtracted`. When a link exists but no
		 * placeholders parse (e.g. a redacted PDF), the entities are
		 * resolved from the linked source file instead.
		 *
		 * NOTE: `entity.value` is the *original, un-anonymised* text.
		 * Surfacing it re-exposes the data the file hid — the sidebar
		 * gates this behind an explicit reveal. See [[project-anonymized-pair-persistence]].
		 *
		 * @param {object} fileMeta File descriptor.
		 * @param {number} fileMeta.fileId   Nextcloud file id (anonymised file).
		 * @param {string} fileMeta.fileName File name with extension.
		 * @param {string} fileMeta.path     Absolute path.
		 * @param {string} [fileMeta.mimeType] MIME type (picks the text extractor).
		 * @param {object} [opts] Options.
		 * @param {boolean} [opts.push] Append the resolved entry to the queue
		 *   (default true). Pass false to reuse the resolution for an entry
		 *   already in the queue (e.g. a just-finished run) without creating a
		 *   duplicate card.
		 * @return {Promise<object|null>} The review entry, or null when not anonymised.
		 * @spec openspec/specs/anonymization-link/spec.md
		 */
		async loadAnonymizedEntities(fileMeta, { push = true } = {}) {
			// Authoritative signal: the source↔anonymised DB mapping. A hit
			// means this file IS an anonymised output regardless of whether
			// its text yields parseable placeholders, or any text at all.
			const link = await this.findAnonymizationLink(fileMeta.fileId)
			const placeholders = parsePlaceholders(
				await readAnonymizedText(fileMeta),
			)

			// No parseable placeholders but a DB link exists (e.g. redacted
			// PDF): resolve the removed entities from the linked source file
			// and map them onto the anonymised-card shape.
			if (placeholders.length === 0) {
				return link
					? this.buildLinkedAnonymizedEntry(fileMeta, link, { push })
					: null
			}

			// Collapse rows duplicated by the extract-append bug so the same
			// removed value is shown once (see entity-double-extract TODO).
			const rows = await withSourceValues(
				placeholders.map(placeholderRow),
				link?.sourceFileId ?? null,
			)
			const deduped = dedupeAnonEntities(rows)
			const entry = {
				...anonymizedEntry(fileMeta, link),
				entities: deduped,
				entityCount: deduped.length,
				replacementCount: replacementCountOf(link, deduped),
			}
			return this._queueAnonymized(entry, push)
		},

		/**
		 * Append a read-only anonymised entry to the queue when asked to.
		 *
		 * @param {object} entry The entry.
		 * @param {boolean} push Whether to append it.
		 * @return {object} The entry.
		 * @spec openspec/specs/anonymization-link/spec.md
		 */
		_queueAnonymized(entry, push) {
			if (push) {
				this.files.push(entry)
				return this.files[this.files.length - 1]
			}
			return entry
		},

		/**
		 * Build a read-only summary entry from a DB link alone, for files
		 * whose text yields no parseable `[<TYPE>: <id>]` placeholders
		 * (e.g. a flattened PDF whose redaction markers don't survive text
		 * extraction).
		 *
		 * Deliberately does NOT call the `extract` endpoint: that endpoint
		 * re-runs OpenRegister's `extractFile($id, force: true)`, which
		 * APPENDS entity_relation rows every call (see the
		 * entity-double-extract TODO). Triggering it just to *view* a file
		 * grows the DB on every open/refresh — exactly the bug this avoids.
		 * Opening a file must be read-only. We therefore surface only what
		 * the link object already records (replacement count, source name);
		 * the per-entity list is available on the DOCX twin via the
		 * placeholder path, or once the file's placeholders are readable.
		 *
		 * @param {object} fileMeta File descriptor of the opened (anonymised) file.
		 * @param {object} link The resolved `anonymizationLink` object.
		 * @param {object} [opts] Options.
		 * @param {boolean} [opts.push] Append the entry to the queue (default true).
		 *   Pass false to reuse the resolution for an existing entry without
		 *   creating a duplicate card.
		 * @return {object} The read-only summary entry.
		 * @spec openspec/specs/anonymization-link/spec.md
		 */
		buildLinkedAnonymizedEntry(fileMeta, link, { push = true } = {}) {
			const entry = {
				...anonymizedEntry(fileMeta, link),
				// No readable placeholders → the detailed list can't be shown
				// without a (mutating) re-extract. The sidebar renders a note.
				detailUnavailable: true,
			}
			return this._queueAnonymized(entry, push)
		},

		/**
		 * Create an OpenRegister dossier object for a folder under
		 * `/DocuDesk/`. Mirrors what `folderAnonymization.createDossier`
		 * does, but scoped to this widget's single-file queue.
		 *
		 * 1. PROPFIND the new folder to read its Nextcloud node id.
		 * 2. POST to `/apps/openregister/api/objects/filinq/dossier`
		 *    with `{ name, description, bases, @self: { folder } }`.
		 * 3. Record the result in `state.dossiers` so the sidebar /
		 *    summary actions can look it up by folderName.
		 *
		 * Idempotent on the folderName: if a dossier was already created
		 * in this session for the same folder, returns the cached record
		 * without re-posting.
		 *
		 * @param {string} folderName Folder name under /DocuDesk/.
		 * @param {object} [options] Dossier metadata.
		 * @param {string} [options.description] Free-text description.
		 * @param {string[]} [options.bases] Default grondslagen.
		 * @return {Promise<object>} { folderName, folderId, uuid, name, bases }.
		 * @throws {Error} If the PROPFIND or OR create call fails.
		 * @spec openspec/specs/dossier-register/spec.md#requirement-dossier-objects-bind-to-a-nextcloud-folder-via-selffolder
		 */
		async bindDossier(folderName, options = {}) {
			const cleanName = dossierFolderName(folderName)
			const cached = this.dossiers.find((d) => d.folderName === cleanName)
			if (cached) {
				return cached
			}

			const folderId = await readFolderId(cleanName)
			const bases = dossierBases(options.bases)
			const createResponse = await axios.post(
				generateUrl('/apps/openregister/api/objects/filinq/dossier'),
				{
					name: cleanName,
					description: options.description ?? '',
					bases,
					'@self': { folder: String(folderId) },
				},
			)
			const uuid = createdUuid(createResponse.data)

			const record = {
				folderName: cleanName,
				folderId,
				uuid,
				name: cleanName,
				bases,
			}
			this.dossiers.push(record)
			return record
		},

		/**
		 * Look up the OR dossier record (if any) created during this
		 * session for a given folder name. Returns undefined when the
		 * folder is not bound to an OR dossier yet.
		 *
		 * @param {string} folderName Folder name under /DocuDesk/.
		 * @return {object|undefined}
		 */
		findDossier(folderName) {
			return this.dossiers.find((d) => d.folderName === folderName)
		},

		/**
		 * Flip the `included` flag on a single entity within a file entry.
		 *
		 * Backs the row checkbox in `EntityReviewTable`. Unchecking means
		 * the entity won't be sent to the anonymise call (excluded from
		 * the document mutation).
		 *
		 * @param {object} entry Queue entry that owns the entity.
		 * @param {number} idx Index of the entity in `entry.entities`.
		 * @param {boolean} force Release a sub-threshold prohibition match.
		 * @return {void}
		 */
		async toggleEntity(entry, idx, force = false) {
			const entity = entry?.entities?.[idx]
			if (entity === undefined) {
				return { ok: false, status: 0, body: {} }
			}
			// The include checkbox is the skip decision: currently included =>
			// exclude (skip=true). Fires a guarded PATCH immediately.
			return this._persistEntityDecision(entity, {
				skip: entity.included,
				force,
			})
		},

		/**
		 * Bulk-set the `included` flag for a list of entity indices in a
		 * file entry. Used by the "Select / Deselect All Visible" buttons.
		 *
		 * @param {object} entry Queue entry that owns the entities.
		 * @param {number[]} idxList Indices of entities to update.
		 * @param {boolean} included New inclusion state.
		 * @return {void}
		 */
		setVisibleEntities(entry, idxList, included) {
			if (Array.isArray(entry?.entities) === false) {
				return
			}
			for (const idx of idxList) {
				if (entry.entities[idx]) {
					entry.entities[idx].included = !!included
				}
			}
		},

		/**
		 * Set the grondslagen (Woo Art. 5 bases) decision for a single
		 * entity. Persisted on the relation via the PATCH step inside
		 * `anonymiseEntry`.
		 *
		 * @param {object} entry Queue entry that owns the entity.
		 * @param {number} idx Index of the entity in `entry.entities`.
		 * @param {string[]} bases New bases array.
		 * @return {void}
		 */
		async setEntityBases(entry, idx, bases) {
			const entity = entry?.entities?.[idx]
			if (entity === undefined) {
				return { ok: false, status: 0, body: {} }
			}
			const clean = Array.isArray(bases) ? bases : []
			entity._decisionBases = clean
			return this._persistEntityDecision(entity, {
				skip: !!entity._decisionSkip,
				bases: clean,
			})
		},

		/**
		 * Set the skipAnonymization decision for a single entity. Persisted
		 * on the relation via the PATCH step inside `anonymiseEntry`; the
		 * OR side filters skipAnonymization=true relations out of the
		 * document mutation.
		 *
		 * @param {object} entry Queue entry that owns the entity.
		 * @param {number} idx Index of the entity in `entry.entities`.
		 * @param {boolean} skip New skip state.
		 * @param {boolean} force Release a sub-threshold prohibition match.
		 * @return {void}
		 */
		async setEntitySkip(entry, idx, skip, force = false) {
			const entity = entry?.entities?.[idx]
			if (entity === undefined) {
				return { ok: false, status: 0, body: {} }
			}
			return this._persistEntityDecision(entity, { skip: !!skip, force })
		},

		/**
		 * Persist an entity's skip/bases decision across all its relations via
		 * the guarded endpoint, immediately. Local state is updated only on
		 * success, so a blocked skip reverts and surfaces `_patchError`.
		 * Returns {ok, status, body}; a 422 body carries {threshold,
		 * prohibitionMatch} for a dialog.
		 *
		 * @param {object} entity The entity row (mutated on success).
		 * @param {object} opts Decision: { skip, bases?, force? }.
		 * @param {boolean} opts.skip Whether the entity is skipped (excluded
		 * from the document mutation).
		 * @param {Array<string>} [opts.bases] Legal grounds to persist alongside
		 * the decision; omitted leaves the stored grounds untouched.
		 * @param {boolean} [opts.force] Release a sub-threshold prohibition match.
		 * @return {Promise<{ok: boolean, status: number, body: object}>}
		 */
		async _persistEntityDecision(
			entity,
			{ skip, bases = undefined, force = false },
		) {
			const relationIds = relationIdsOf(entity)
			if (relationIds.length === 0) {
				return { ok: false, status: 0, body: {} }
			}
			const results = await Promise.all(
				relationIds.map((rid) =>
					this.setRelationSkip(rid, skip, force, bases),
				),
			)
			const bad = results.find((r) => !r.ok)
			if (bad) {
				entity._patchError =
					bad.body?.error || 'Kon de wijziging niet opslaan'
				return bad
			}
			recordDecision(entity, { skip, bases })
			return { ok: true, status: 200, body: {} }
		},

		/**
		 * Persist one relation's skip/include decision through Filinq's
		 * guarded endpoint. Returns {ok, status, body}; a 422 body carries
		 * {threshold, prohibitionMatch} so the caller can offer a force retry.
		 *
		 * @param {number} relationId The EntityRelation id.
		 * @param {boolean} skip Whether to skip (true) or include (false).
		 * @param {boolean} force Release a sub-threshold prohibition match.
		 * @param {Array<string>} [bases] Legal grounds to send with the PATCH;
		 * omitted leaves the stored grounds untouched.
		 * @return {Promise<{ok: boolean, status: number, body: object}>}
		 * @spec openspec/specs/anonymisation-prohibition-gate/spec.md#requirement-overrides-must-only-release-low-confidence-prohibition-matches
		 */
		async setRelationSkip(relationId, skip, force = false, bases = undefined) {
			try {
				const body = { skipAnonymization: !!skip, force: !!force }
				if (Array.isArray(bases)) {
					body.bases = bases
				}
				const res = await axios.patch(
					generateUrl(
						`/apps/filinq/api/anonymization/relations/${relationId}`,
					),
					body,
				)
				return { ok: true, status: res.status, body: res.data }
			} catch (err) {
				return {
					ok: false,
					status: err.response?.status ?? 0,
					body: err.response?.data ?? {},
				}
			}
		},

		/**
		 * Add a manually-selected piece of text as a new entity on the file.
		 *
		 * POSTs to the existing OpenRegister manual-entities endpoint, which
		 * persists the entity plus one relation per match in the document,
		 * then prepends the resulting review row so the newest addition sits
		 * at the top of the list. When grondslagen are supplied they are
		 * PATCHed onto the new relations straight away so they survive a
		 * reopen (rather than only at anonymise-time).
		 *
		 * Overwrite priority: the actual document replacement order is decided
		 * in `anonymiseEntry`, which sorts the payload by descending value
		 * length (longest first) so an overlapping longer span always redacts
		 * before a shorter one. Prepending here is purely the list/display
		 * priority; the length sort guarantees correctness.
		 *
		 * @param {object} entry Queue entry (must have fileId).
		 * @param {object} payload Manual-entity input.
		 * @param {string} payload.value Selected text to anonymise.
		 * @param {string} payload.type Entity type tag.
		 * @param {string[]} [payload.bases] Grondslagen to apply to the new relations.
		 * @param {boolean} [payload.wholeWord] Whole-word match flag (default true).
		 * @param {boolean} [payload.caseSensitive] Case-sensitive match flag (default true).
		 * @return {Promise<object>} The backend response payload (entity, relations, matchCount).
		 * @throws {Error} With `.message` operator-facing; on missing fileId/value/type or HTTP error.
		 */
		async addManualEntity(entry, payload) {
			const body = manualEntityBody(entry, payload)
			const response = await axios.post(
				generateUrl(
					`/apps/openregister/api/files/${entry.fileId}/manual-entities`,
				),
				body,
			)
			const data = response.data || {}

			const bases = Array.isArray(payload?.bases) ? payload.bases : []
			const persistedBases = await persistManualBases(
				manualRelationIds(data),
				bases,
			)

			// Prepend so the newest addition sits at the top of the list.
			entry.entities = [
				manualReviewRow(data, body, bases, persistedBases),
				...entry.entities,
			]
			entry.entityCount = entry.entities.length

			return data
		},

		/**
		 * Remove all completed or errored files from the queue.
		 * Used by the "Clear completed" button in the widget.
		 */
		clearCompleted() {
			this.files = this.files.filter(
				(f) => f.status !== 'completed' && f.status !== 'error',
			)
		},

		/**
		 * Reset the queue, processing flag and dossier records completely.
		 *
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		reset() {
			this.files = []
			this.processing = false
			this.dossiers = []
			this.batch = {
				running: false,
				total: 0,
				done: 0,
				failed: 0,
				unreviewed: [],
			}
		},
	},
})
