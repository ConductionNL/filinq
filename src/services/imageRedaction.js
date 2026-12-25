/**
 * Image redaction: what an extract or anonymise answer says about image
 * content, and the calls for a page, page-range or whole-document redaction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The server decides; these helpers carry its answer to the screen. Image
 * content that was not looked at or not burned is never shown as clean.
 *
 * @spec openspec/specs/image-redaction/spec.md#requirement-missing-image-capability-degrades-fail-flagged-never-fail-silent-req-ddimr-002
 */

import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'

/**
 * The scopes a decision may take.
 *
 * @type {string[]}
 */
export const SCOPES = ['page', 'pageRange', 'document']

/**
 * The scope endpoint of a document.
 *
 * @param {number|string} fileId The document.
 * @return {string} The URL.
 */
function base(fileId) {
	return generateUrl(
		`/apps/filinq/api/anonymization/scope/${encodeURIComponent(fileId)}`,
	)
}

/**
 * The warning for images the extract run did not look at.
 *
 * @param {object} skipped The extract answer's imageDetectionSkipped.
 * @return {string} The warning.
 */
function skippedImagesWarning(skipped) {
	if (skipped.reason === 'backend_unavailable') {
		return t(
			'filinq',
			'This document contains images, and no image detection is available here, so the images were not checked for personal data. Review them by hand.',
		)
	}
	return t(
		'filinq',
		'The images in this document could not be checked for personal data. Review them by hand.',
	)
}

/**
 * The warning for the image content of an extract answer.
 *
 * @param {object} data The extract endpoint's answer.
 * @return {string|null} The warning, or null when the image content was looked at.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function imageExtractionWarning(data) {
	if (!data) {
		return null
	}
	if (data.imageDetectionSkipped) {
		return skippedImagesWarning(data.imageDetectionSkipped)
	}
	if (data.objectDetection === 'not-run') {
		return t(
			'filinq',
			'Signature detection is not available on this instance, so signatures were not looked for.',
		)
	}
	return null
}

/**
 * The warning for the image content of an anonymise answer.
 *
 * @param {object} result The anonymise endpoint's answer.
 * @return {string|null} The warning, or null when nothing is pending.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function imageRedactionWarning(result) {
	if (result && result.imageRedactionPending === true) {
		return t(
			'filinq',
			'The images in this copy were not redacted, so they may still show personal data. Do not publish it as it is.',
		)
	}
	return null
}

/**
 * Copy the image warning onto a queue entry.
 *
 * @param {object} entry The queue entry.
 * @param {object} data The extract endpoint's answer.
 * @return {boolean} True when image content was not looked at, so an empty
 *                   entity list must not mark it done.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function applyImageFlags(entry, data) {
	entry.imageWarning = imageExtractionWarning(data)
	return Boolean(data && data.imageDetectionSkipped)
}

/**
 * Copy the image redaction state of an anonymise answer onto a queue entry.
 *
 * @param {object} entry The queue entry.
 * @param {object} data The anonymise endpoint's answer.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function applyImageRedactionResult(entry, data) {
	// Image content the seam did not burn (image-redaction REQ-DDIMR-006).
	entry.imageRedactionPending = data.imageRedactionPending === true
	entry.burnedRegionCount = data.burnedRegionCount ?? null
}

/**
 * The burned-region count of a run, for the line beside its replacement count.
 *
 * Only regions the seam actually burned are counted (REQ-DDIMR-006), so a run
 * that burned nothing, or a record without the field, shows no line.
 *
 * @param {object} entry The queue entry or anonymization link.
 * @return {string|null} The line, or null when no region was burned.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function burnedRegionLine(entry) {
	const count = Number(entry?.burnedRegionCount)
	if (!Number.isInteger(count) || count < 1) {
		return null
	}
	return n('filinq', '%n image region burned', '%n image regions burned', count)
}

/**
 * Whether an entity row was found in an image.
 *
 * @param {object} entity The entity row.
 * @return {boolean} True for an image-origin row.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.1
 */
export function isImageEntity(entity) {
	return Boolean(entity && entity.origin === 'image')
}

/**
 * OpenRegister stores a detector-only region (a face, a signature) under an
 * internal value of the form `SIGNATURE region p1 0.1562,0.7004,0.3125,0.0801`:
 * the region has no text. This is that form.
 */
const DETECTOR_REGION_VALUE =
	/^[A-Z][A-Z0-9_]* region p(\d+) -?[\d.]+,-?[\d.]+,-?[\d.]+,-?[\d.]+$/

/**
 * The text to show for an entity row's value: a detector-only region reads as
 * where it was found instead of OpenRegister's internal region value.
 *
 * @param {object} entity The entity row.
 * @return {string} The value to show; empty when the row has none.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.2
 */
export function entityDisplayValue(entity) {
	const value = typeof entity?.value === 'string' ? entity.value : ''
	const match = DETECTOR_REGION_VALUE.exec(value.trim())
	if (match === null) {
		return value
	}
	return t('filinq', 'Found in an image on page {page}', {
		page: Number(match[1]),
	})
}

/**
 * A short label for a scope decision.
 *
 * @param {object} decision The decision.
 * @return {string} The label.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.3
 */
export function scopeLabel(decision) {
	if (!decision) {
		return ''
	}
	if (decision.scope === 'document') {
		return t('filinq', 'Whole document withheld')
	}
	if (decision.scope === 'page' || decision.fromPage === decision.toPage) {
		return t('filinq', 'Page {page} redacted', { page: decision.fromPage })
	}
	return t('filinq', 'Pages {from} to {to} redacted', {
		from: decision.fromPage,
		to: decision.toPage,
	})
}

/**
 * The scope state of a document: its decisions, page count and whether page scopes can be committed.
 *
 * @param {number|string} fileId The document.
 * @return {Promise<{decisions: object[], pageCount: number, pageScopesAvailable: boolean}>} The state.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.3
 */
export async function fetchScope(fileId) {
	const { data } = await axios.get(base(fileId))
	return data
}

/**
 * The request body of a decision.
 *
 * @param {object} decision The decision as entered.
 * @return {object} scope, fromPage, toPage and bases.
 */
function body(decision) {
	const payload = { scope: decision.scope, bases: decision.bases || [] }
	if (decision.scope !== 'document') {
		payload.fromPage = Number(decision.fromPage)
		payload.toPage =
			decision.scope === 'page'
				? Number(decision.fromPage)
				: Number(decision.toPage)
	}
	return payload
}

/**
 * Store one decision, and commit it right after when asked.
 *
 * @param {number|string} fileId The document.
 * @param {object} decision The decision.
 * @param {boolean} commit Whether to commit it too.
 * @return {Promise<{ok: boolean, decision?: object, outcome?: object, error?: string}>} The answer.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.3
 */
export async function decideScope(fileId, decision, commit = false) {
	try {
		const { data } = await axios.post(base(fileId), body(decision))
		if (commit !== true) {
			return { ok: true, decision: data }
		}
		const answer = await axios.post(`${base(fileId)}/commit`, body(decision))
		return { ok: true, decision: data, outcome: answer.data }
	} catch (error) {
		return {
			ok: false,
			error:
				error.response?.data?.error
				|| t('filinq', 'The redaction could not be saved.'),
		}
	}
}

/**
 * A number clamped to the normalised [0..1] range, or null when it is not a number.
 *
 * @param {number|string|null} value The value.
 * @return {number|null} The clamped number.
 */
function unit(value) {
	const number = Number(value)
	if (value === null || value === '' || Number.isFinite(number) === false) {
		return null
	}
	return Math.min(1, Math.max(0, number))
}

/**
 * One normalised box as an overlay rectangle, or null when it cannot be placed.
 *
 * A box without a page or with no area is left out: the entity row stays in
 * the table, which is the source of truth, so a missed overlay hides nothing.
 *
 * @param {object} box `{ page, x, y, w, h }`, normalised to [0..1].
 * @return {{page: number, x: number, y: number, w: number, h: number}|null} The rectangle.
 */
function placeBox(box) {
	const page = pageOf(box)
	const x = unit(box?.x)
	const y = unit(box?.y)
	const w = unit(box?.w)
	const h = unit(box?.h)
	if (page === null || [x, y, w, h].includes(null)) {
		return null
	}
	return clippedBox(page, { x, y, w: Math.min(w, 1 - x), h: Math.min(h, 1 - y) })
}

/**
 * The page a box sits on (a whole number from 1), or null.
 *
 * @param {unknown} box The box.
 * @return {number|null} The page.
 */
function pageOf(box) {
	if (!box || typeof box !== 'object') {
		return null
	}
	const page = Number(box.page)
	return Number.isInteger(page) && page >= 1 ? page : null
}

/**
 * A rectangle clipped to the page, or null when nothing of it is left.
 *
 * @param {number} page The page.
 * @param {{x: number, y: number, w: number, h: number}} rect The clipped rectangle.
 * @return {{page: number, x: number, y: number, w: number, h: number}|null} The rectangle.
 */
function clippedBox(page, rect) {
	if (rect.w <= 0 || rect.h <= 0) {
		return null
	}
	return { page, ...rect }
}

/**
 * The region overlays of the image-origin entity rows.
 *
 * Each overlay mirrors its row's decision: a row the reviewer rejected
 * (`_decisionSkip`) is kept visible and its region is not burned; every other
 * row is redacted. The row's index in the entity list ties the overlay to the
 * table row, so there is one decision and no second state.
 *
 * @param {Array<object>} entities The entity rows of the review.
 * @return {Array<{index: number, page: number, x: number, y: number, w: number, h: number, type: string, state: string}>} The overlays.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.1
 */
export function regionOverlays(entities) {
	if (!Array.isArray(entities)) {
		return []
	}
	return entities.flatMap(entityOverlays)
}

/**
 * The overlays of one entity row: one per box that can be placed, none for a
 * row that did not come from an image.
 *
 * @param {object} entity The entity row.
 * @param {number} index The row's index in the entity list.
 * @return {Array<object>} The overlays.
 */
function entityOverlays(entity, index) {
	if (!isImageEntity(entity) || !Array.isArray(entity.boxes)) {
		return []
	}
	const state = entity._decisionSkip === true ? 'keep' : 'redact'
	const type = String(entity.type || '')
	return entity.boxes
		.map(placeBox)
		.filter((placed) => placed !== null)
		.map((placed) => ({ index, ...placed, type, state }))
}

/**
 * The accessible label of one region overlay.
 *
 * @param {{type: string, state: string}} overlay The overlay.
 * @return {string} The label.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.1
 */
export function regionLabel(overlay) {
	if (overlay?.scope === true && overlay.label) {
		return overlay.label
	}
	const type = overlay?.type || t('filinq', 'Unknown')
	if (overlay?.state === 'keep') {
		return t('filinq', 'Image region kept visible: {type}', { type })
	}
	return t('filinq', 'Image region to be redacted: {type}', { type })
}

/**
 * A page count as a positive integer, or null when it is unknown.
 *
 * @param {number|string} pageCount The page count.
 * @return {number|null} The last page.
 */
function lastPage(pageCount) {
	const last = Number(pageCount)
	return Number.isInteger(last) && last > 0 ? last : null
}

/**
 * The first and last page a scope decision covers, or null when it covers none.
 *
 * A whole-document decision covers every page, so it needs the page count.
 * A range past the last page is cut at the last page.
 *
 * @param {object} decision The decision.
 * @param {number|null} last The last page, null when unknown.
 * @return {{from: number, to: number}|null} The covered pages.
 */
function coveredPages(decision, last) {
	if (decision.scope === 'document') {
		return last === null ? null : { from: 1, to: last }
	}
	const range = statedPages(decision)
	if (range === null) {
		return null
	}
	return {
		from: range.from,
		to: last === null ? range.to : Math.min(range.to, last),
	}
}

/**
 * The pages a page or page-range decision names, or null when they are not a valid range.
 *
 * @param {object} decision The decision.
 * @return {{from: number, to: number}|null} The named pages.
 */
function statedPages(decision) {
	const from = Number(decision.fromPage)
	const to = decision.scope === 'page' ? from : Number(decision.toPage)
	return isPageNumber(from) && isPageNumber(to) && to >= from ? { from, to } : null
}

/**
 * Whether a value is a page number: a whole number from 1.
 *
 * @param {number} value The value.
 * @return {boolean}
 */
function isPageNumber(value) {
	return Number.isInteger(value) && value >= 1
}

/**
 * The page overlays of the scope decisions, so the preview marks every page
 * a page, page-range or whole-document decision covers.
 *
 * Each covered page gets one full-page overlay labelled with its decision.
 * A page outside the document, or a decision without valid pages, is left
 * out: the decision row stays in the list, which is the source of truth.
 * A whole-document decision marks every page when the page count is known.
 *
 * @param {Array<object>} decisions The stored scope decisions.
 * @param {number} pageCount The document's page count, 0 when unknown.
 * @return {Array<{index: null, page: number, x: number, y: number, w: number, h: number, type: string, state: string, scope: boolean, label: string}>} The overlays.
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-6.3
 */
export function scopeOverlays(decisions, pageCount = 0) {
	if (!Array.isArray(decisions)) {
		return []
	}
	const last = lastPage(pageCount)
	const marked = new Map()
	for (const decision of decisions) {
		const pages = decisionPages(decision, last)
		if (pages !== null) {
			markPages(marked, { decision, pages })
		}
	}
	return [...marked.values()].sort((a, b) => a.page - b.page)
}

/**
 * The pages a stored scope decision covers, or null for anything that is no valid scope decision.
 *
 * @param {object} decision The stored decision.
 * @param {number|null} last The last page, null when unknown.
 * @return {{from: number, to: number}|null} The covered pages.
 */
function decisionPages(decision, last) {
	return decision && SCOPES.includes(decision.scope)
		? coveredPages(decision, last)
		: null
}

/**
 * Give each page a decision covers its full-page overlay, unless an earlier decision already marked it.
 *
 * @param {Map<number, object>} marked The overlays by page, filled in place.
 * @param {{decision: object, pages: {from: number, to: number}}} cover The scope decision and the pages it covers.
 * @return {void}
 */
function markPages(marked, { decision, pages }) {
	const label = scopeLabel(decision)
	for (let page = pages.from; page <= pages.to; page++) {
		if (!marked.has(page)) {
			marked.set(page, pageOverlay(page, { scope: decision.scope, label }))
		}
	}
}

/**
 * The full-page overlay a scope decision puts on one page.
 *
 * @param {number} page The page.
 * @param {{scope: string, label: string}} decision The decision's scope and label.
 * @return {object} The overlay.
 */
function pageOverlay(page, { scope, label }) {
	return {
		index: null,
		page,
		x: 0,
		y: 0,
		w: 1,
		h: 1,
		type: scope,
		state: 'redact',
		scope: true,
		label,
	}
}
