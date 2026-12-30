/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'
import { defineStore } from 'pinia'
import { WOO_BASES } from '../../constants/grondslagen.js'
import {
	markChecked,
	redactionPayload,
	reviewIsCurrent,
} from '../../services/reviewMark.js'

/**
 * The entities every per-file anonymise call of this folder sends, and each
 * file's check covers.
 *
 * @param {Array<object>} entities The consolidated folder entities.
 * @return {Array<{type: string, value: string, confidence: number}>}
 */
function folderPayload(entities) {
	return redactionPayload(
		entities
			.filter((e) => e.included)
			.map((e) => ({
				type: e.type,
				value: e.value,
				confidence: e.highestConfidence,
			})),
	)
}

/**
 * The PATCH body for a consolidated entity's review decision, or null when
 * the entity is excluded or carries no decision.
 *
 * @param {object} entity Consolidated folder entity.
 * @return {{bases: Array<string>, skipAnonymization: boolean}|null}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
function folderDecisionPayload(entity) {
	if (!entity.included) {
		return null
	}
	const hasBases =
		Array.isArray(entity._decisionBases) && entity._decisionBases.length > 0
	const hasSkip = !!entity._decisionSkip
	if (!hasBases && !hasSkip) {
		return null
	}
	return {
		bases: hasBases ? [...entity._decisionBases] : [],
		skipAnonymization: hasSkip,
	}
}

/**
 * PATCH a consolidated entity's decision onto every relation row it spans,
 * through filinq's route so the publish-never check runs on a skip. A
 * failure is kept on the entity and the other relations still go through.
 *
 * @param {object} entity Consolidated folder entity.
 * @return {Promise<void>}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
async function patchFolderEntityDecision(entity) {
	const payload = folderDecisionPayload(entity)
	if (payload === null) {
		return
	}
	const relationIds = Array.isArray(entity.relationIds) ? entity.relationIds : []
	if (relationIds.length === 0) {
		entity._patchError = 'No relation ids — decisions cannot persist.'
		return
	}
	for (const relationId of relationIds) {
		try {
			await axios.patch(
				generateUrl(
					`/apps/filinq/api/anonymization/relations/${relationId}`,
				),
				payload,
			)
		} catch (err) {
			entity._patchError = err.response?.data?.error || err.message
		}
	}
}

/**
 * The body every per-file anonymise call of a folder sends.
 *
 * Dossier scope with the folder id as key keeps placeholder numbering
 * consistent across the separate calls; without a folder id OpenRegister
 * falls back to the parent folder. The summary is only produced when
 * `appendBasisSummary` and `outputFormat` travel together.
 *
 * @param {object} store The folder anonymisation store (entities, folderId, appendBasisSummary).
 * @return {object}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
function folderAnonymizeBody(store) {
	const entities = folderPayload(store.entities)
	return {
		entities,
		scope: 'dossier',
		// Folder copies go into the output subfolder, like a batch run.
		outputLayout: 'subfolder',
		...(store.folderId ? { dossierKey: String(store.folderId) } : {}),
		...(store.appendBasisSummary
			? { appendBasisSummary: true, outputFormat: 'pdf-only' }
			: {}),
	}
}

/**
 * Anonymise one file of a folder through the single-file endpoint and
 * record the result on it.
 *
 * @param {object} file A checked file of the batch.
 * @param {object} body The folder's anonymise body.
 * @return {Promise<string|null>} The error message, or null on success.
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
async function anonymizeFolderFile(file, body) {
	try {
		const r = await axios.post(
			generateUrl(`/apps/filinq/api/anonymization/anonymize/${file.fileId}`),
			body,
		)
		file.status = 'completed'
		file.anonymizedFileId = r.data.anonymizedFileId
		file.replacementCount = r.data.replacementCount || 0
		file.complete = r.data.complete !== false
		file.residualCount = r.data.residualCount || 0
		file.anonymizeError = null
		return null
	} catch (err) {
		file.status = 'error'
		file.anonymizeError = err.response?.data?.error || err.message
		return file.anonymizeError
	}
}

/**
 * The batch status and message after the per-file calls of a folder run.
 *
 * @param {number} succeeded Number of files anonymised.
 * @param {string|null} lastError The last per-file error, if any.
 * @return {{batchStatus: string, error: string|null}}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
function folderRunOutcome(succeeded, lastError) {
	if (succeeded > 0) {
		return {
			batchStatus: 'completed',
			error: lastError ? `Some files failed: ${lastError}` : null,
		}
	}
	return {
		batchStatus: 'error',
		error: lastError || 'No files could be anonymised.',
	}
}

/**
 * Anonymise every checked file of a folder in turn, keeping the store's
 * progress current. A failing file does not stop the others.
 *
 * @param {object} store The folder anonymisation store.
 * @param {{targets: Array<object>, body: object}} run The checked files and the folder's anonymise body.
 * @return {Promise<{batchStatus: string, error: string|null}>}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
async function anonymizeFolderFiles(store, run) {
	const { targets, body } = run
	let succeeded = 0
	let lastError = null
	for (const file of targets) {
		const fileError = await anonymizeFolderFile(file, body)
		if (fileError === null) {
			succeeded++
		} else {
			lastError = fileError
		}
		store.progress = Math.round((succeeded / targets.length) * 100)
	}
	return folderRunOutcome(succeeded, lastError)
}

/**
 * Write every entity decision, then anonymise the checked files, and keep
 * the run's status and message on the store.
 *
 * @param {object} store The folder anonymisation store.
 * @param {Array<object>} targets The checked files, taken before the decisions were written.
 * @return {Promise<void>}
 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
 */
async function runFolderAnonymisation(store, targets) {
	for (const entity of store.entities) {
		await patchFolderEntityDecision(entity)
	}

	const body = folderAnonymizeBody(store)
	const outcome = await anonymizeFolderFiles(store, { targets, body })
	store.batchStatus = outcome.batchStatus
	store.error = outcome.error
}

/**
 * Put the store in its anonymising state for a run with checked files.
 *
 * @param {object} store The folder anonymisation store.
 */
function markAnonymising(store) {
	store.reviewRequired = false
	store.processing = true
	store.error = null
	store.batchStatus = 'anonymizing'
}

/**
 * The name and id of each file an anonymise run leaves alone.
 *
 * @param {Array<object>} files The unreviewed files.
 * @return {Array<{fileId: number, fileName: string}>}
 */
function skippedFileSummaries(files) {
	return files.map((f) => ({
		fileId: f.fileId,
		fileName: f.fileName,
	}))
}

/**
 * The create body of a folder's dossier, bound through `@self.folder`.
 *
 * @param {object} state The store state (dossier, folderPath, folderId).
 * @return {{name: string, description: string, bases: Array<string>, '@self': {folder: string}}}
 */
function folderDossierPayload(state) {
	return {
		name: state.dossier.name || state.folderPath || 'Dossier',
		description: state.dossier.description || '',
		bases: state.dossier.bases || [],
		'@self': { folder: String(state.folderId) },
	}
}

/**
 * The UUID of a created OpenRegister object, or null when the response
 * carries none.
 *
 * @param {object|null} data The create response body.
 * @return {string|null}
 */
function createdObjectUuid(data) {
	return data?.['@self']?.id || data?.id || data?.uuid || null
}

/**
 * The store's fields as a fresh store and reset() have them; the poll timer
 * is left out because reset() clears it through stopPolling(). Copied on
 * every use, so a change to the store never reaches these defaults.
 */
const FOLDER_DEFAULTS = Object.freeze({
	folderPath: '',
	folderId: null,
	batchId: null,
	batchStatus: null,
	files: [],
	entities: [],
	progress: 0,
	totalFiles: 0,
	totalEntities: 0,
	error: null,
	processing: false,
	minConfidence: 0.0,
	// Set when anonymise was asked for while no file was checked.
	reviewRequired: false,
	// Files the last anonymise run left alone because nobody checked them.
	skippedUnreviewed: [],

	// Wave 4a (anonymisation-grondslagen-summary) state.
	// Operator can optionally create a dossier for the chosen folder so
	// the per-dossier grondslagen report has something to operate on.
	dossier: {
		uuid: null,
		name: '',
		description: '',
		bases: ['art-5-1-2-e'],
		creating: false,
		error: null,
	},
	appendBasisSummary: true,
	report: {
		generating: false,
		result: null,
		error: null,
	},
})

export const useFolderAnonymizationStore = defineStore('folderAnonymization', {
	state: () => ({
		...structuredClone(FOLDER_DEFAULTS),
		pollTimer: null,
	}),
	getters: {
		isActive: (state) => state.batchId !== null,
		selectedEntityCount: (state) =>
			state.entities.filter((e) => e.included).length,
		filesWithEntities: (state) =>
			state.files.filter((f) => (f.entityCount || 0) > 0).length,
		extractedCount: (state) =>
			state.files.filter(
				(f) => f.status === 'extracted' || f.status === 'error',
			).length,
		basesOptions: () => WOO_BASES,
		hasDossier: (state) => state.dossier.uuid !== null,
		/**
		 * Extracted files whose check covers the entity selection as it is now.
		 *
		 * @param {object} state Store state.
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		reviewedFiles: (state) => {
			const payload = folderPayload(state.entities)
			return state.files.filter(
				(f) =>
					f.status === 'extracted'
					&& reviewIsCurrent(f.reviewMark, payload),
			)
		},
		/**
		 * Extracted files nobody checked for the current selection.
		 *
		 * @param {object} state Store state.
		 * @return {Array<object>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		unreviewedFiles: (state) => {
			const payload = folderPayload(state.entities)
			return state.files.filter(
				(f) =>
					f.status === 'extracted'
					&& !reviewIsCurrent(f.reviewMark, payload),
			)
		},
	},
	actions: {
		/**
		 * Start a folder batch on an existing Nextcloud folder and begin
		 * polling its extraction progress.
		 *
		 * @param {string} folderPath Absolute Nextcloud path of the folder.
		 * @return {Promise<void>}
		 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-folder-batch-initiation-from-existing-nextcloud-folder
		 */
		async startFolderBatch(folderPath) {
			this.processing = true
			this.error = null
			this.folderPath = folderPath
			try {
				const r = await axios.post(
					generateUrl('/apps/filinq/api/anonymization/batch/folder'),
					{ folderPath },
				)
				this.batchId = r.data.batchId
				this.folderId = r.data.folderId || null
				this.files = r.data.files || []
				this.totalFiles = r.data.fileCount || this.files.length
				this.batchStatus = 'extracting'

				// Default the dossier name to the folder's basename so the
				// operator just hits "Create" if they're happy with defaults.
				if (!this.dossier.name) {
					this.dossier.name =
						this.folderPath.split('/').filter(Boolean).pop()
						|| this.folderPath
				}

				this.startPolling()
			} catch (e) {
				this.error = e.response?.data?.error || e.message
				this.batchStatus = 'error'
			} finally {
				this.processing = false
			}
		},

		/**
		 * Create a dossier bound to the current folder.
		 *
		 * Issues a POST to OR's generic object-create endpoint, with
		 * `@self.folder` set to the folder's node id so subsequent
		 * `renderDossierSummary` calls find the right files. Bases are
		 * defaulted to ['art-5-1-2-e'] (J — persoonlijke levenssfeer) but the operator can multi-select
		 * from the six canonical Woo Art. 5 grondslagen.
		 *
		 * @spec openspec/specs/dossier-register/spec.md
		 */
		async createDossier() {
			if (!this.folderId) {
				this.dossier.error =
					'No folder bound yet — start the folder batch first.'
				return
			}
			this.dossier.creating = true
			this.dossier.error = null
			try {
				const r = await axios.post(
					generateUrl('/apps/openregister/api/objects/filinq/dossier'),
					folderDossierPayload(this),
				)
				this.dossier.uuid = createdObjectUuid(r.data)
				if (!this.dossier.uuid) {
					this.dossier.error =
						'Dossier created but UUID not found in response.'
				}
			} catch (e) {
				this.dossier.error = e.response?.data?.error || e.message
			} finally {
				this.dossier.creating = false
			}
		},

		startPolling() {
			this.stopPolling()
			this.pollTimer = setInterval(() => this.pollStatus(), 3000)
		},

		stopPolling() {
			if (this.pollTimer) {
				clearInterval(this.pollTimer)
				this.pollTimer = null
			}
		},

		/**
		 * Read the batch status endpoint once, refreshing per-file status and
		 * progress; stops polling and loads entities when the batch reaches
		 * `review`.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-status-endpoint
		 */
		async pollStatus() {
			if (!this.batchId) return
			try {
				const r = await axios.get(
					generateUrl(
						'/apps/filinq/api/anonymization/batch/'
							+ this.batchId
							+ '/status',
					),
				)
				this.batchStatus = r.data.batchStatus
				this.files = r.data.files || this.files
				this.progress = r.data.progress || 0
				this.totalFiles = r.data.totalFiles || this.totalFiles

				if (r.data.batchStatus === 'review') {
					this.stopPolling()
					await this.fetchEntities()
				}
			} catch (e) {
				this.error = e.response?.data?.error || e.message
			}
		},

		/**
		 * Load the batch's consolidated entity list, optionally filtered by the
		 * operator's minimum-confidence setting.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-progressive-entity-consolidation-during-extraction
		 */
		async fetchEntities() {
			try {
				let url =
					'/apps/filinq/api/anonymization/batch/'
					+ this.batchId
					+ '/entities'
				if (this.minConfidence > 0) {
					url += '?minConfidence=' + this.minConfidence
				}
				const r = await axios.get(generateUrl(url))
				this.entities = (r.data.entities || []).map((e) => ({
					...e,
					included: true,
					// Per-entity review state — mirrors AnonymizationWidget's
					// single-file flow but operates on the consolidated
					// (multi-file) view. _decisionBases applies to every
					// underlying relationId on submit.
					_decisionBases: [],
					_decisionSkip: false,
					_patchError: null,
				}))
				this.totalEntities = r.data.entityCount || 0
			} catch (e) {
				this.error = e.response?.data?.error || e.message
			}
		},

		toggleEntity(index) {
			if (this.entities[index]) {
				this.entities[index].included = !this.entities[index].included
			}
		},

		setVisibleEntities(indices, included) {
			indices.forEach((i) => {
				if (this.entities[i]) this.entities[i].included = included
			})
		},

		setEntityBases(index, bases) {
			if (this.entities[index]) {
				this.entities[index]._decisionBases = Array.isArray(bases)
					? [...bases]
					: []
				this.entities[index]._patchError = null
			}
		},

		setEntitySkip(index, skip) {
			if (this.entities[index]) {
				this.entities[index]._decisionSkip = !!skip
				this.entities[index]._patchError = null
			}
		},

		/**
		 * Record that the signed-in person checked this file against the
		 * current entity selection. Called only from the reviewer's click.
		 *
		 * @param {object} file A file of this batch in the `extracted` state.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		async markFileChecked(file) {
			if (!file || file.status !== 'extracted') {
				return
			}
			file.reviewing = true
			file.reviewError = null
			try {
				file.reviewMark = await markChecked(
					file.fileId,
					folderPayload(this.entities),
				)
			} catch (err) {
				file.reviewError = err.response?.data?.error || err.message
			} finally {
				file.reviewing = false
			}
		},

		/**
		 * Anonymise the analysed folder by calling the **tested single-file**
		 * endpoint once per file with `scope: 'dossier'`.
		 *
		 * The folder *analysis* still runs through the batch path (it's the
		 * documented folder-analyse flow), but anonymisation deliberately does
		 * NOT use `POST /batch/{id}/anonymize` (lightly tested, off-architecture).
		 * Instead every extracted file goes through
		 * `POST /api/anonymization/anonymize/{fileId}` — the same endpoint the
		 * single-file flow exercises — with a dossier scope so placeholder
		 * numbering stays consistent across the whole folder.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/folder-batch-analysis/spec.md#requirement-anonymized-output-in-source-folder
		 */
		async anonymizeFolder() {
			// Only files a person checked are written; the rest stay listed
			// as unreviewed. With none checked there is nothing to send.
			const targets = this.reviewedFiles
			this.skippedUnreviewed = skippedFileSummaries(this.unreviewedFiles)
			if (targets.length === 0) {
				this.reviewRequired = true
				return
			}
			markAnonymising(this)
			try {
				await runFolderAnonymisation(this, targets)
			} catch (e) {
				this.error = e.response?.data?.error || e.message
				this.batchStatus = 'error'
			} finally {
				this.processing = false
			}
		},

		/**
		 * Trigger the per-dossier grondslagen report regeneration.
		 *
		 * Only meaningful when a dossier has been created via
		 * {@link createDossier}; without a dossier UUID the button stays
		 * disabled on the view side.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#requirement-a-per-dossier-summary-endpoint-must-exist
		 */
		async generateDossierReport() {
			if (!this.dossier.uuid) {
				this.report.error = 'No dossier UUID — create a dossier first.'
				return
			}
			this.report.generating = true
			this.report.error = null
			this.report.result = null
			try {
				const r = await axios.post(
					generateUrl(
						'/apps/filinq/api/anonymization/dossier/'
							+ this.dossier.uuid
							+ '/grondslagen-pdf',
					),
				)
				this.report.result = r.data
			} catch (e) {
				this.report.error = e.response?.data?.error || e.message
			} finally {
				this.report.generating = false
			}
		},

		// Temporarily removed. The batch CSV report
		// (GET /batch/{id}/report) reads per-file anonymisedFileId /
		// replacementCount from the batch state record and requires the batch
		// to be marked 'completed' — both written only by the batch-anonymise
		// step, which the folder flow no longer runs (we anonymise file-by-file
		// via the single-file endpoint instead). This comes back once per-file
		// results are written back to the batch record (or a client-side
		// summary is built).
		// getReportUrl() {
		//     return generateUrl('/apps/filinq/api/anonymization/batch/' + this.batchId + '/report')
		// },

		/**
		 * Clear the batch, the review state and the dossier form.
		 *
		 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-4
		 */
		reset() {
			this.stopPolling()
			Object.assign(this, structuredClone(FOLDER_DEFAULTS))
		},
	},
})
