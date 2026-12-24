/**
 * The review workbench's per-document checked mark and the pure helpers its
 * screen is built from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The server keeps the mark (`documentReview`) and decides whether it still
 * holds: any toggle, grondslag change or manual entity after the check voids
 * it. The screen only reads that verdict back after every change.
 *
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.4
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * The review endpoint of one file.
 *
 * @param {number} fileId The document.
 * @param {string} [suffix] A path below it.
 * @return {string} The URL.
 */
function reviewUrl(fileId, suffix = '') {
	return generateUrl(`/apps/filinq/api/review/${fileId}${suffix}`)
}

/**
 * Where one document's review stands.
 *
 * @param {number} fileId The document.
 * @return {Promise<object>} `{ checked, stale, extracted, entityCount, manualEntityCount, review, gateMode }`.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.4
 */
export async function fetchReview(fileId) {
	const response = await axios.get(reviewUrl(fileId))
	return response.data
}

/**
 * Mark one document as reviewed by the signed-in person.
 *
 * @param {number} fileId The document.
 * @param {string} [note] The reviewer's note.
 * @param {object} [options] What the reviewer confirms with the mark.
 * @param {boolean} [options.byEye] Every page was read by eye (needed without a text layer).
 * @param {Array<number>} [options.decided] Relation ids of the uncertain findings the reviewer decided.
 * @return {Promise<object>} The status after the check.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.4
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
 */
export async function checkReview(fileId, note = '', options = {}) {
	const body = { note }
	if (options.byEye === true) {
		body.byEye = true
	}
	if (Array.isArray(options.decided) && options.decided.length > 0) {
		body.decided = options.decided
	}
	const response = await axios.post(reviewUrl(fileId, '/check'), body)
	return response.data
}

/**
 * Whether a finding is uncertain: detected (not added by hand) with a confidence below certain-from.
 *
 * @param {object} entity A review row.
 * @param {number|null|undefined} certainFrom The organisation's certain-from; anything but a number means no split.
 * @return {boolean} True when uncertain.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
 */
export function isUncertain(entity, certainFrom) {
	if (typeof certainFrom !== 'number' || !entity) {
		return false
	}
	if ((entity.detectionMethod ?? entity.method) === 'manual') {
		return false
	}
	return Number(entity.highestConfidence ?? entity.confidence ?? 0) < certainFrom
}

/**
 * The relation ids of the uncertain findings the reviewer included or skipped in the workbench.
 *
 * @param {Array<object>} entities The review rows.
 * @param {number|null|undefined} certainFrom The organisation's certain-from.
 * @return {Array<number>} The relation ids.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
 */
export function decidedUncertainRelationIds(entities, certainFrom) {
	const ids = []
	for (const entity of Array.isArray(entities) ? entities : []) {
		if (isDecidedUncertain(entity, certainFrom)) {
			ids.push(...relationIdsOf(entity).map(Number))
		}
	}
	return ids
}

/**
 * Whether the reviewer explicitly decided this uncertain finding.
 *
 * @param {object} entity A review row.
 * @param {number|null|undefined} certainFrom The organisation's certain-from.
 * @return {boolean} True for an explicitly decided, uncertain row.
 */
function isDecidedUncertain(entity, certainFrom) {
	return entity?._explicitDecision === true && isUncertain(entity, certainFrom)
}

/**
 * A row's relation ids: its list when it has one, else its single id, else none.
 *
 * @param {object} entity A review row.
 * @return {Array<unknown>} The relation ids, not yet numbers.
 */
function relationIdsOf(entity) {
	if (Array.isArray(entity.relationIds) && entity.relationIds.length > 0) {
		return entity.relationIds
	}
	return entity.relationId !== null && entity.relationId !== undefined
		? [entity.relationId]
		: []
}

/**
 * The values of the findings a refused check names, for the reviewer.
 *
 * @param {Array<object>} entities The review rows.
 * @param {Array<{relationId: number}>} findings The undecided findings the server named.
 * @return {Array<string>} The values, in the server's order, without repeats.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.3
 */
export function findingValues(entities, findings) {
	const rows = Array.isArray(entities) ? entities : []
	const values = []
	for (const finding of Array.isArray(findings) ? findings : []) {
		const value = findingValue(rows, finding)
		if (!values.includes(value)) {
			values.push(value)
		}
	}
	return values
}

/**
 * The value of the row that holds a finding's relation, else `#<relation id>`.
 *
 * @param {Array<object>} rows The review rows.
 * @param {{relationId: number}} finding One finding the server named.
 * @return {string} The value.
 */
function findingValue(rows, finding) {
	const relationId = Number(finding.relationId)
	const entity = rows.find((e) => holdsRelation(e, relationId))
	return entity ? String(entity.value ?? '') : '#' + finding.relationId
}

/**
 * Whether a review row holds a relation, in its list or as its single id.
 *
 * @param {object} entity A review row.
 * @param {number} relationId The relation id.
 * @return {boolean} True when the row holds it.
 */
function holdsRelation(entity, relationId) {
	if (
		Array.isArray(entity?.relationIds)
		&& entity.relationIds.map(Number).includes(relationId)
	) {
		return true
	}
	return Number(entity?.relationId) === relationId
}

/**
 * The file the workbench shows as the original: the converted review rendition
 * next to its source, or the source itself.
 *
 * @param {{fileId: number, fileName: string, mimeType: string, path: string}} original The source's pane.
 * @param {object|null} rendition The review rendition from the status.
 * @return {{fileId: number, fileName: string, mimeType: string, path: string}} The pane.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-5.1
 */
export function renditionPane(original, rendition) {
	if (
		!rendition
		|| rendition.kind !== 'converted'
		|| !rendition.fileName
		|| !original?.path
	) {
		return original
	}
	const folder = original.path.slice(0, original.path.lastIndexOf('/'))
	return {
		fileId: Number(rendition.fileId),
		fileName: String(rendition.fileName),
		mimeType: 'application/pdf',
		path: folder + '/' + rendition.fileName,
	}
}

/**
 * Clear one document's reviewed mark.
 *
 * @param {number} fileId The document.
 * @return {Promise<object>} The status after the uncheck.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.4
 */
export async function uncheckReview(fileId) {
	const response = await axios.delete(reviewUrl(fileId, '/check'))
	return response.data
}

/**
 * The state the review card shows.
 *
 * @param {object|null} status The status from the server.
 * @return {'reviewed'|'stale'|'unchecked'|'unknown'} The state.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.4
 */
export function reviewState(status) {
	if (!status || typeof status !== 'object') {
		return 'unknown'
	}
	if (status.checked === true) {
		return 'reviewed'
	}
	if (status.stale === true) {
		return 'stale'
	}
	return 'unchecked'
}

/**
 * The policy badges of one entity: the prohibition or the standing consent
 * that pre-applied to it, each with the list it links to.
 *
 * A prohibition wins on conflict, so at most one badge is ever returned.
 *
 * @param {object} entity A review row.
 * @return {Array<{kind: 'prohibition'|'standingConsent', ruleId: string, ruleName: string, route: object}>} The badges.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.3
 */
export function policyBadges(entity) {
	const prohibition = entity?.prohibitionMatch
	if (prohibition && prohibition.ruleId) {
		return [
			{
				kind: 'prohibition',
				ruleId: String(prohibition.ruleId),
				ruleName: prohibition.ruleName || '',
				route: {
					name: 'Prohibitions',
					query: { rule: String(prohibition.ruleId) },
				},
			},
		]
	}
	const consent = entity?.standingConsentMatch
	if (consent && consent.ruleId) {
		return [
			{
				kind: 'standingConsent',
				ruleId: String(consent.ruleId),
				ruleName: consent.ruleName || '',
				route: {
					name: 'StandingConsents',
					query: { rule: String(consent.ruleId) },
				},
			},
		]
	}
	return []
}

/**
 * Whether an entity's grondslagen are a proposal the reviewer has not touched:
 * filled from a matched rule, or from the per-type proposal mapping.
 *
 * The mapping's proposal is written onto the relations at extraction time
 * without a marker, so a row whose bases are exactly what the mapping proposes
 * for its type counts as proposed until the reviewer picks.
 *
 * @param {object} entity A review row.
 * @param {object|null} mapping `filinq.grondslagen.entity_type_bases`, when known.
 * @return {boolean} True while the bases are proposed.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.3
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/specs/anonymization-review-workbench/spec.md#requirement-grondslag-auto-proposal-surfaced-and-overridable-req-ddarw-006
 */
export function basesAreProposed(entity, mapping = null) {
	const bases = untouchedBases(entity)
	if (bases === null) {
		return false
	}
	return (
		isMarkedProposed(entity)
		|| equalsProposed(proposedBasesFor(mapping, entity.type), bases)
	)
}

/**
 * A row's bases while the reviewer has not confirmed them, else null; null too without bases.
 *
 * @param {object|null} entity A review row.
 * @return {Array<string>|null} The bases, or null.
 */
function untouchedBases(entity) {
	if (!entity || entity._basesConfirmed === true) {
		return null
	}
	const bases = entity._decisionBases ?? entity.bases
	return hasBases(bases) ? bases : null
}

/**
 * Whether a row's bases carry a proposal marker: filled from a rule, or flagged proposed.
 *
 * @param {object} entity A review row.
 * @return {boolean} True when marked as proposed.
 */
function isMarkedProposed(entity) {
	return entity.basesSource === 'rule' || entity.basesProposed === true
}

/**
 * Whether a value is a non-empty list of bases.
 *
 * @param {unknown} bases The value.
 * @return {boolean} True for a non-empty array.
 */
function hasBases(bases) {
	return Array.isArray(bases) && bases.length > 0
}

/**
 * Whether the bases are exactly the ones the mapping proposes.
 *
 * @param {Array<string>} proposed The proposed bases.
 * @param {Array<string>} bases The entity's bases.
 * @return {boolean} True when both hold the same bases.
 */
function equalsProposed(proposed, bases) {
	return (
		proposed.length === bases.length
		&& proposed.every((slug) => bases.includes(slug))
	)
}

/**
 * The grondslagen proposed for an entity type by the admin mapping.
 *
 * @param {object|null} mapping `filinq.grondslagen.entity_type_bases`: type → slug or slugs.
 * @param {string} type The entity type.
 * @return {Array<string>} The proposed slugs, possibly empty.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.2
 */
export function proposedBasesFor(mapping, type) {
	const value = mapping && typeof mapping === 'object' ? mapping[type] : null
	if (Array.isArray(value)) {
		return value.filter((slug) => typeof slug === 'string' && slug !== '')
	}
	if (typeof value === 'string' && value !== '') {
		return [value]
	}
	return []
}

/**
 * The text a reviewer selected inside one pane, trimmed and on one line;
 * empty when the selection lies outside it or is blank.
 *
 * No offsets are taken: OpenRegister finds every occurrence itself.
 *
 * @param {{toString: function(): string, anchorNode: Node|null, focusNode: Node|null}|null} selection The window selection.
 * @param {Node|null} pane The pane the selection must fall in.
 * @return {string} The selected text.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.2
 */
export function selectedTextIn(selection, pane) {
	if (!selection || !pane) {
		return ''
	}
	const inside = (node) =>
		!!node && typeof pane.contains === 'function' && pane.contains(node)
	if (!inside(selection.anchorNode) || !inside(selection.focusNode)) {
		return ''
	}
	return String(selection.toString()).replace(/\s+/g, ' ').trim()
}

/**
 * The manual-entity request a selection becomes: value, type and grondslagen.
 *
 * @param {string} value The selected text.
 * @param {string} type The chosen entity type.
 * @param {Array<string>} bases The chosen grondslagen.
 * @return {{value: string, type: string, bases: Array<string>}} The payload for `addManualEntity`.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.2
 */
export function manualEntityPayload(value, type, bases) {
	return {
		value: String(value || '').trim(),
		type: String(type || ''),
		bases: Array.isArray(bases) ? [...bases] : [],
	}
}

/**
 * The anonymised pane's file, from the file's `anonymizationLink`; null while
 * nothing has been committed.
 *
 * @param {object|null} link The link object, or null.
 * @return {{fileName: string, mimeType: string, path: string}|null} The file, or null.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.1
 */
export function anonymizedFileOf(link) {
	if (!link || !link.anonymizedFileId) {
		return null
	}
	const fileName =
		link.anonymizedFileName || link.anonymizedFilePath?.split('/').pop() || ''
	return {
		fileName,
		// The link stores no MIME type; the viewers are picked by file name.
		mimeType: '',
		path: link.anonymizedFilePath || '',
	}
}

/**
 * The link object whose `sourceFileId` is this file, or null.
 *
 * @param {number} fileId The source document.
 * @return {Promise<object|null>} The link.
 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-3.1
 */
export async function fetchAnonymizationLink(fileId) {
	try {
		const response = await axios.get(
			generateUrl('/apps/openregister/api/objects/filinq/anonymizationLink'),
			{ params: { sourceFileId: fileId } },
		)
		const results = response.data?.results || []
		return (
			results.find((row) => Number(row.sourceFileId) === Number(fileId))
			|| null
		)
	} catch {
		return null
	}
}
