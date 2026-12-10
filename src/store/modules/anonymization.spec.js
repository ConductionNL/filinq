/**
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */
import axios from '@nextcloud/axios'
import { createPinia, setActivePinia } from 'pinia'
import { reviewSignature } from '../../services/reviewMark.js'
import { entryIsChecked, useAnonymizationStore } from './anonymization.js'

// The store reaches for these Nextcloud helpers and the file-viewer service
// at module load / inside actions. Mock them so the store can be exercised
// in isolation — only `axios.patch` / `axios.post` matter for these tests.
jest.mock('@nextcloud/axios', () => ({
	__esModule: true,
	default: {
		patch: jest.fn(),
		post: jest.fn(),
		get: jest.fn(),
	},
}))
jest.mock('@nextcloud/router', () => ({
	generateUrl: (path) => path,
	generateRemoteUrl: (path) => path,
}))
jest.mock('@nextcloud/auth', () => ({
	getCurrentUser: () => ({ uid: 'tester' }),
}))
jest.mock('../../services/fileViewerService.js', () => ({
	extractDocumentText: jest.fn(),
}))

/**
 * Build a minimal `extracted` queue entry with one entity whose decision
 * defaults mirror what `decorateEntities` produces: `_decisionBases` is a
 * copy of `bases` and `_decisionSkip` mirrors `skipAnonymization`. This is
 * the shape the sidebar holds when the user never edits a card.
 *
 * @param {object} overrides Per-entity field overrides.
 * @return {object} Queue entry ready for `anonymiseEntry`.
 */
function makeEntry(overrides = {}) {
	const bases = overrides.bases ?? null
	const entry = {
		id: 'file-1',
		name: 'doc.pdf',
		status: 'extracted',
		fileId: 42,
		entities: [
			{
				type: 'PERSON',
				value: 'Claudia Fischer',
				confidence: 0.9,
				included: true,
				relationIds: [101],
				bases,
				_decisionBases: Array.isArray(bases) ? [...bases] : [],
				skipAnonymization: false,
				_decisionSkip: false,
				_patchError: null,
				...overrides,
			},
		],
	}
	entry.reviewMark = checkedMarkFor(entry)
	return entry
}

/**
 * The mark a reviewer's click records over the entry's included entities.
 *
 * @param {object} entry Queue entry.
 * @return {{checkedBy: string, checkedAt: string, signature: string}}
 */
function checkedMarkFor(entry) {
	return {
		checkedBy: 'tester',
		checkedAt: '2026-10-16T09:00:00+00:00',
		signature: reviewSignature(
			entry.entities.filter((e) => e.included !== false),
		),
	}
}

describe('anonymiseEntry — PATCH suppression when nothing changed', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		// Every run ends in the anonymise POST; give it a usable response.
		axios.post.mockResolvedValue({
			data: {
				anonymizedFileId: 99,
				anonymizedFileName: 'doc-anon.pdf',
				anonymizedFilePath: '/files/doc-anon.pdf',
				replacementCount: 1,
			},
		})
	})

	it('sends no entity-relation PATCH when grondslagen are untouched (no backend bases)', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })

		await store.anonymiseEntry(entry)

		expect(axios.patch).not.toHaveBeenCalled()
		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(entry.status).toBe('completed')
	})

	it('clears the re-anonymise flag once the run completes', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })
		// Mid re-anonymise sub-flow: the entry was flagged by prepareReanonymize.
		entry.reanonymize = true

		await store.anonymiseEntry(entry)

		expect(entry.status).toBe('completed')
		expect(entry.reanonymize).toBe(false)
	})

	it('sends no PATCH when backend bases exist but the user changed nothing', async () => {
		const store = useAnonymizationStore()
		// _decisionBases is a value-copy of bases — JSON compare must match.
		const entry = makeEntry({ bases: ['persoonsgegevens'] })

		await store.anonymiseEntry(entry)

		expect(axios.patch).not.toHaveBeenCalled()
		expect(axios.post).toHaveBeenCalledTimes(1)
	})

	it('anonymises with the default-included entities when grondslagen are off', async () => {
		// Grondslagen UIT: the cards are read-only, the user touches nothing,
		// so the anonymise call must still carry the default-included entity.
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })

		await store.anonymiseEntry(entry)

		expect(axios.patch).not.toHaveBeenCalled()
		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(axios.post).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/anonymize/42',
			{
				entities: [
					{ type: 'PERSON', value: 'Claudia Fischer', confidence: 0.9 },
				],
				scope: 'document',
			},
		)
		expect(entry.status).toBe('completed')
		expect(entry.anonymizedFilePath).toBe('/files/doc-anon.pdf')
	})

	it('omits entities the review excluded from the anonymise payload', async () => {
		// Even with grondslagen off the inclusion default is `true`; an entity
		// explicitly de-selected (included=false) must drop out of the payload.
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null, included: false })

		await store.anonymiseEntry(entry)

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/anonymize/42',
			{ entities: [], scope: 'document' },
		)
	})

	it('PATCHes once per relation when the user edits the grondslagen', async () => {
		axios.patch.mockResolvedValue({ data: {} })
		const store = useAnonymizationStore()
		const entry = makeEntry({
			bases: ['persoonsgegevens'],
			// User picked an extra basis via the dropdown (grondslagen on).
			_decisionBases: ['persoonsgegevens', 'strafrechtelijk'],
		})

		await store.anonymiseEntry(entry)

		expect(axios.patch).toHaveBeenCalledTimes(1)
		// Skips route through filinq's OWN guarded endpoint since #164
		// ("route skips through the guarded endpoint + lock prohibited
		// entities", 2026-07-08) — it applies the prohibition guard before
		// forwarding. This assertion still named OpenRegister's
		// /api/entity-relations/{id}, which the store stopped calling here;
		// it went unnoticed because the whole suite failed to load on an
		// unrelated '@nextcloud/axios' resolution error.
		expect(axios.patch).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/relations/101',
			{
				bases: ['persoonsgegevens', 'strafrechtelijk'],
				skipAnonymization: false,
			},
		)
		expect(axios.post).toHaveBeenCalledTimes(1)
	})
})

describe('anonymiseEntry — grondslagen summary flags', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockResolvedValue({
			data: {
				anonymizedFileId: 99,
				anonymizedFileName: 'doc-anon.pdf',
				anonymizedFilePath: '/files/doc-anon.pdf',
			},
		})
	})

	it('appends both flags when summary + format are supplied (grondslagen on)', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })

		await store.anonymiseEntry(entry, {
			appendBasisSummary: true,
			outputFormat: 'pdf',
		})

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/anonymize/42',
			{
				entities: [
					{ type: 'PERSON', value: 'Claudia Fischer', confidence: 0.9 },
				],
				scope: 'document',
				appendBasisSummary: true,
				outputFormat: 'pdf',
			},
		)
	})

	it('omits both flags when no options are given (grondslagen off)', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })

		await store.anonymiseEntry(entry)

		const payload = axios.post.mock.calls[0][1]
		expect(payload.appendBasisSummary).toBeUndefined()
		expect(payload.outputFormat).toBeUndefined()
	})

	it('omits both flags when only one of the pair is supplied', async () => {
		// The backend needs appendBasisSummary AND outputFormat together;
		// a lone flag is a silent no-op, so the store must not send it alone.
		const store = useAnonymizationStore()
		const entry = makeEntry({ bases: null })

		await store.anonymiseEntry(entry, { appendBasisSummary: true })

		const payload = axios.post.mock.calls[0][1]
		expect(payload.appendBasisSummary).toBeUndefined()
		expect(payload.outputFormat).toBeUndefined()
	})
})

describe('anonymiseEntry: the human check comes first', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockReset()
	})

	it('sends nothing when nobody checked the findings', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.reviewMark = null

		await store.anonymiseEntry(entry)

		expect(axios.post).not.toHaveBeenCalled()
		expect(entry.status).toBe('extracted')
		expect(entry.reviewRequired).toBe(true)
	})

	it('records the check over exactly the entities the anonymise call sends', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.reviewMark = null
		axios.post
			.mockResolvedValueOnce({
				data: {
					checkedBy: 'ingrid',
					checkedAt: '2026-10-16T10:00:00+00:00',
				},
			})
			.mockResolvedValueOnce({ data: { anonymizedFileId: 99 } })

		await store.markEntryChecked(entry)
		expect(entryIsChecked(entry)).toBe(true)
		expect(entry.reviewMark.checkedBy).toBe('ingrid')

		await store.anonymiseEntry(entry)

		const [checkUrl, checkBody] = axios.post.mock.calls[0]
		const [anonUrl, anonBody] = axios.post.mock.calls[1]
		expect(checkUrl).toBe('/apps/filinq/api/redaction/documents/42/checked')
		expect(anonUrl).toBe('/apps/filinq/api/anonymization/anonymize/42')
		expect(checkBody.entities).toEqual(anonBody.entities)
		expect(entry.status).toBe('completed')
	})

	it('asks for a new check when the selection changes after the check', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.entities[0].included = false

		await store.anonymiseEntry(entry)

		expect(entryIsChecked(entry)).toBe(false)
		expect(axios.post).not.toHaveBeenCalled()
		expect(entry.reviewRequired).toBe(true)
	})

	it('goes back to review when the server holds no check for this run', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		const refusal = new Error('Request failed with status code 409')
		refusal.response = {
			status: 409,
			data: {
				error: 'Controleer eerst de gevonden gegevens',
				reviewRequired: 'never_checked',
			},
		}
		axios.post.mockRejectedValueOnce(refusal)

		await store.anonymiseEntry(entry)

		expect(entry.status).toBe('extracted')
		expect(entry.reviewMark).toBeNull()
		expect(entry.error).toBe('Controleer eerst de gevonden gegevens')
	})

	it('keeps the document unchecked when the check cannot be recorded', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.reviewMark = null
		const failure = new Error('boom')
		failure.response = {
			data: { error: 'De controle kon niet worden vastgelegd' },
		}
		axios.post.mockRejectedValueOnce(failure)

		await store.markEntryChecked(entry)

		expect(entryIsChecked(entry)).toBe(false)
		expect(entry.reviewError).toBe('De controle kon niet worden vastgelegd')
		expect(entry.reviewing).toBe(false)
	})
})

describe('anonymiseAllExtracted: only checked files are written', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockReset()
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
	})

	it('anonymises the checked file and lists the unchecked one', async () => {
		const store = useAnonymizationStore()
		const unchecked = { ...makeEntry(), id: 'file-2', fileId: 2, name: 'b.pdf' }
		unchecked.reviewMark = null
		store.files = [{ ...makeEntry(), id: 'file-1', fileId: 1 }, unchecked]

		await store.anonymiseAllExtracted()

		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(axios.post.mock.calls[0][0]).toBe(
			'/apps/filinq/api/anonymization/anonymize/1',
		)
		expect(store.batch.unreviewed).toEqual([{ fileId: 2, name: 'b.pdf' }])
		expect(store.findByFileId(2).status).toBe('extracted')
	})
})

describe('addManualEntity — add selected text as a new entity', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		// Default: the manual-entities POST returns one matched relation.
		axios.post.mockResolvedValue({
			data: {
				entity: { value: 'Kuipers', type: 'PERSON', reused: false },
				relations: [
					{ id: 555, chunkId: 7, positionStart: 10, positionEnd: 17 },
				],
				matchCount: 1,
				matchesSkipped: 0,
			},
		})
		axios.patch.mockResolvedValue({ data: {} })
	})

	/**
	 * Entry with one pre-existing detected entity, so we can assert the new
	 * one is prepended (lands at index 0).
	 *
	 * @return {object}
	 */
	function entryWithOne() {
		return {
			id: 'file-1',
			name: 'doc.txt',
			status: 'extracted',
			fileId: 42,
			entities: [{ type: 'EMAIL', value: 'a@b.nl', relationIds: [101] }],
			entityCount: 1,
		}
	}

	it('POSTs the value/type and prepends the new entity to the list', async () => {
		const store = useAnonymizationStore()
		const entry = entryWithOne()

		await store.addManualEntity(entry, { value: '  Kuipers  ', type: 'PERSON' })

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/openregister/api/files/42/manual-entities',
			{
				value: 'Kuipers',
				type: 'PERSON',
				wholeWord: true,
				caseSensitive: true,
			},
		)
		// Prepended: newest is index 0, the original detected entity follows.
		expect(entry.entities).toHaveLength(2)
		expect(entry.entities[0]).toMatchObject({
			value: 'Kuipers',
			type: 'PERSON',
			included: true,
			relationIds: [555],
		})
		expect(entry.entities[1].value).toBe('a@b.nl')
		expect(entry.entityCount).toBe(2)
	})

	it('PATCHes the chosen grondslagen onto the new relations', async () => {
		const store = useAnonymizationStore()
		const entry = entryWithOne()

		await store.addManualEntity(entry, {
			value: 'Kuipers',
			type: 'PERSON',
			bases: ['persoonsgegevens'],
		})

		expect(axios.patch).toHaveBeenCalledTimes(1)
		expect(axios.patch).toHaveBeenCalledWith(
			'/apps/openregister/api/entity-relations/555',
			{ bases: ['persoonsgegevens'], skipAnonymization: false },
		)
		// Persisted: bases === _decisionBases, so anonymiseEntry won't re-PATCH.
		expect(entry.entities[0].bases).toEqual(['persoonsgegevens'])
		expect(entry.entities[0]._decisionBases).toEqual(['persoonsgegevens'])
	})

	it('does not PATCH when no grondslagen are supplied', async () => {
		const store = useAnonymizationStore()
		await store.addManualEntity(entryWithOne(), {
			value: 'Kuipers',
			type: 'PERSON',
		})
		expect(axios.patch).not.toHaveBeenCalled()
	})

	it('rejects when value or type is missing', async () => {
		const store = useAnonymizationStore()
		await expect(
			store.addManualEntity(entryWithOne(), { value: '', type: 'PERSON' }),
		).rejects.toThrow()
		await expect(
			store.addManualEntity(entryWithOne(), { value: 'x', type: '' }),
		).rejects.toThrow()
		expect(axios.post).not.toHaveBeenCalled()
	})

	it('rejects when the entry has no fileId', async () => {
		const store = useAnonymizationStore()
		await expect(
			store.addManualEntity({ entities: [] }, { value: 'x', type: 'PERSON' }),
		).rejects.toThrow()
	})
})

describe('addManualEntity: characterization of the review row', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockReset()
		axios.patch.mockReset()
	})

	it('builds the full review row and returns the response body', async () => {
		const data = {
			entity: { value: 'Kuipers', type: 'PERSON' },
			relations: [{ id: 5 }, { id: null }, { id: 6 }],
		}
		axios.post.mockResolvedValue({ data })
		axios.patch.mockResolvedValue({ data: {} })
		const store = useAnonymizationStore()
		const entry = { fileId: 42, entities: [] }

		const result = await store.addManualEntity(entry, {
			value: 'kuipers',
			type: 'NAME',
			bases: ['b1'],
		})

		expect(result).toBe(data)
		expect(axios.patch).toHaveBeenCalledTimes(2)
		expect(entry.entities[0]).toEqual({
			type: 'PERSON',
			value: 'Kuipers',
			included: true,
			confidence: 1.0,
			highestConfidence: 1.0,
			fileCount: 1,
			count: 2,
			relationId: 5,
			relationIds: [5, 6],
			bases: ['b1'],
			_decisionBases: ['b1'],
			_decisionSkip: false,
			skipAnonymization: false,
			_patchError: null,
		})
		expect(entry.entityCount).toBe(1)
	})

	it('keeps the input value and type and counts one when nothing matched', async () => {
		axios.post.mockResolvedValue({ data: null })
		const store = useAnonymizationStore()
		const entry = { fileId: 42, entities: [] }

		const result = await store.addManualEntity(entry, {
			value: 'Kuipers',
			type: 'PERSON',
			bases: ['b1'],
			wholeWord: false,
			caseSensitive: false,
		})

		expect(result).toEqual({})
		expect(axios.post.mock.calls[0][1]).toEqual({
			value: 'Kuipers',
			type: 'PERSON',
			wholeWord: false,
			caseSensitive: false,
		})
		expect(axios.patch).not.toHaveBeenCalled()
		expect(entry.entities[0]).toMatchObject({
			type: 'PERSON',
			value: 'Kuipers',
			count: 1,
			relationId: null,
			relationIds: [],
			bases: [],
			_decisionBases: ['b1'],
		})
	})

	it('leaves the bases empty when persisting them fails, so anonymise retries', async () => {
		axios.post.mockResolvedValue({ data: { relations: [{ id: 5 }] } })
		axios.patch.mockRejectedValue(new Error('denied'))
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		const store = useAnonymizationStore()
		const entry = { fileId: 42, entities: [] }

		await store.addManualEntity(entry, {
			value: 'x',
			type: 'PERSON',
			bases: ['b1'],
		})

		expect(entry.entities[0].bases).toEqual([])
		expect(entry.entities[0]._decisionBases).toEqual(['b1'])
		spy.mockRestore()
	})

	it('names the missing input with status 0', async () => {
		const store = useAnonymizationStore()

		await expect(
			store.addManualEntity({ entities: [] }, { value: 'x', type: 'PERSON' }),
		).rejects.toMatchObject({ message: 'Entry has no fileId yet.', status: 0 })
		await expect(
			store.addManualEntity(
				{ fileId: 1, entities: [] },
				{ value: '   ', type: 'PERSON' },
			),
		).rejects.toMatchObject({
			message: 'A value and a type are required.',
			status: 0,
		})
		await expect(
			store.addManualEntity({ fileId: 1, entities: [] }),
		).rejects.toMatchObject({
			message: 'A value and a type are required.',
		})
	})

	it('lets a failing manual-entities call reject', async () => {
		axios.post.mockRejectedValue(new Error('server'))
		const store = useAnonymizationStore()
		const entry = { fileId: 42, entities: [] }

		await expect(
			store.addManualEntity(entry, { value: 'x', type: 'PERSON' }),
		).rejects.toThrow('server')
		expect(entry.entities).toEqual([])
	})
})

describe('anonymiseAllExtracted — batch run over a dossier', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockResolvedValue({
			data: {
				anonymizedFileId: 99,
				anonymizedFileName: 'doc-anon.pdf',
				anonymizedFilePath: '/files/doc-anon.pdf',
				replacementCount: 1,
			},
		})
	})

	/**
	 * Seed the store queue with three `extracted` entries on distinct fileIds.
	 *
	 * @param {object} store The active anonymization store.
	 * @return {void}
	 */
	function seedThree(store) {
		store.files = [
			{ ...makeEntry(), id: 'file-1', fileId: 1 },
			{ ...makeEntry(), id: 'file-2', fileId: 2 },
			{ ...makeEntry(), id: 'file-3', fileId: 3 },
		]
	}

	it('anonymises every extracted file when no scope is given', async () => {
		const store = useAnonymizationStore()
		seedThree(store)

		await store.anonymiseAllExtracted()

		expect(axios.post).toHaveBeenCalledTimes(3)
		expect(store.files.every((f) => f.status === 'completed')).toBe(true)
		expect(store.batch).toEqual({
			running: false,
			total: 3,
			done: 3,
			failed: 0,
			unreviewed: [],
		})
	})

	it('only anonymises files whose fileId is in the scope', async () => {
		const store = useAnonymizationStore()
		seedThree(store)

		await store.anonymiseAllExtracted({ fileIds: [1, 3] })

		expect(axios.post).toHaveBeenCalledTimes(2)
		expect(store.findByFileId(2).status).toBe('extracted')
		expect(store.batch.total).toBe(2)
		expect(store.batch.done).toBe(2)
	})

	it('skips entries that are not in the extracted state', async () => {
		const store = useAnonymizationStore()
		seedThree(store)
		store.files[1].status = 'completed'

		await store.anonymiseAllExtracted()

		expect(axios.post).toHaveBeenCalledTimes(2)
		expect(store.batch.total).toBe(2)
	})

	it('counts a failed file without aborting the rest', async () => {
		const store = useAnonymizationStore()
		seedThree(store)
		// Second file's anonymise POST rejects; the run must continue.
		axios.post
			.mockResolvedValueOnce({
				data: { anonymizedFileId: 99, replacementCount: 1 },
			})
			.mockRejectedValueOnce(new Error('boom'))
			.mockResolvedValueOnce({
				data: { anonymizedFileId: 99, replacementCount: 1 },
			})

		await store.anonymiseAllExtracted()

		expect(store.batch.done).toBe(2)
		expect(store.batch.failed).toBe(1)
		expect(store.batch.running).toBe(false)
	})

	it('extracts dossier files the user never opened before anonymising', async () => {
		const store = useAnonymizationStore()
		// Only file 1 is in the queue (the file the user opened); files 2 and 3
		// were uploaded but never opened, so they must be extracted on the fly
		// before the batch can anonymise them.
		store.files = [{ ...makeEntry(), id: 'file-1', fileId: 1 }]

		axios.post.mockImplementation((url) => {
			if (String(url).includes('/extract/')) {
				return Promise.resolve({
					data: {
						entities: [
							{
								type: 'PERSON',
								value: 'X',
								confidence: 0.9,
								relationIds: [1],
							},
						],
					},
				})
			}
			return Promise.resolve({
				data: { anonymizedFileId: 99, replacementCount: 1 },
			})
		})

		await store.anonymiseAllExtracted({
			fileIds: [1, 2, 3],
			files: [
				{ fileId: 2, fileName: 'b.pdf', path: '/DocuDesk/D/b.pdf' },
				{ fileId: 3, fileName: 'c.pdf', path: '/DocuDesk/D/c.pdf' },
			],
		})

		// Extracted so they can be reviewed, but nobody checked them, so the
		// run leaves them alone and names them.
		expect(store.findByFileId(2).status).toBe('extracted')
		expect(store.findByFileId(3).status).toBe('extracted')
		expect(store.batch.total).toBe(1)
		expect(store.batch.done).toBe(1)
		expect(store.batch.unreviewed.map((f) => f.fileId)).toEqual([2, 3])
		expect(store.findByFileId(1).status).toBe('completed')
	})

	it('does not forward the fileIds scope as an anonymise option', async () => {
		const store = useAnonymizationStore()
		store.files = [{ ...makeEntry(), id: 'file-1', fileId: 1 }]

		await store.anonymiseAllExtracted({
			fileIds: [1],
			appendBasisSummary: true,
			outputFormat: 'pdf',
		})

		const body = axios.post.mock.calls[0][1]
		expect(body).not.toHaveProperty('fileIds')
		expect(body.appendBasisSummary).toBe(true)
		expect(body.outputFormat).toBe('pdf')
	})
})

describe('prepareReanonymize — re-open an anonymised file for another run', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	/**
	 * A completed source entry that already produced an anonymised output,
	 * with one reviewed entity carrying non-default decisions.
	 *
	 * @return {object} Queue entry.
	 */
	function completedEntry() {
		return {
			id: 'file-1',
			name: 'doc.pdf',
			status: 'completed',
			viewMode: 'anonymized',
			fileId: 42,
			filePath: '/DocuDesk/doc.pdf',
			entities: [
				{
					type: 'PERSON',
					value: 'Claudia Fischer',
					_decisionBases: ['strafrechtelijk'],
					_decisionSkip: true,
				},
			],
			entityCount: 1,
			anonymizedFileId: 99,
			anonymizedFileName: 'doc_anonymized.pdf',
			anonymizedFilePath: '/DocuDesk/doc_anonymized.pdf',
		}
	}

	it('re-extracts the source and flips the entry back to extracted', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: {
				entities: [
					{
						type: 'PERSON',
						value: 'Claudia Fischer',
						confidence: 0.9,
						relationId: 1,
					},
				],
			},
		})

		await store.prepareReanonymize(entry)

		expect(axios.post).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/extract/42',
		)
		expect(entry.status).toBe('extracted')
		expect(entry.viewMode).toBeUndefined()
		expect(entry.entities).toHaveLength(1)
	})

	it('flags the re-anonymise sub-flow so the dossier sidebar can offer the per-file button', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: {
				entities: [
					{
						type: 'PERSON',
						value: 'Claudia Fischer',
						confidence: 0.9,
						relationId: 1,
					},
				],
			},
		})

		await store.prepareReanonymize(entry)

		expect(entry.reanonymize).toBe(true)
	})

	it('preserves prior per-entity decisions across the re-extract', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		// Backend returns the same entity with a DIFFERENT default basis plus a
		// newly detected one.
		axios.post.mockResolvedValue({
			data: {
				entities: [
					{
						type: 'PERSON',
						value: 'Claudia Fischer',
						confidence: 0.9,
						bases: ['persoonsgegevens'],
						relationId: 1,
					},
					{
						type: 'EMAIL',
						value: 'a@b.nl',
						confidence: 0.8,
						relationId: 2,
					},
				],
			},
		})

		await store.prepareReanonymize(entry)

		const claudia = entry.entities.find((e) => e.value === 'Claudia Fischer')
		const email = entry.entities.find((e) => e.value === 'a@b.nl')
		// Prior decision wins over the backend default.
		expect(claudia._decisionBases).toEqual(['strafrechtelijk'])
		expect(claudia._decisionSkip).toBe(true)
		// Newly detected entity takes the extract defaults.
		expect(email._decisionSkip).toBe(false)
	})

	it('keeps the existing anonymised output so the viewer toggle still works', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: {
				entities: [
					{
						type: 'PERSON',
						value: 'Claudia Fischer',
						confidence: 0.9,
						relationId: 1,
					},
				],
			},
		})

		await store.prepareReanonymize(entry)

		expect(entry.anonymizedFileId).toBe(99)
		expect(entry.anonymizedFilePath).toBe('/DocuDesk/doc_anonymized.pdf')
	})

	it('settles to completed when the source has no detectable entities', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({ data: { entities: [] } })

		await store.prepareReanonymize(entry)

		expect(entry.status).toBe('completed')
		expect(entry.entities).toHaveLength(0)
	})

	it('marks the entry as errored when re-extraction fails', async () => {
		const store = useAnonymizationStore()
		const entry = completedEntry()
		store.files = [entry]
		axios.post.mockRejectedValue({ message: 'boom' })

		await store.prepareReanonymize(entry)

		expect(entry.status).toBe('error')
		expect(entry.error).toBe('boom')
	})
})

describe('reanalyseEntry — a scan detection could not read', () => {
	// @spec openspec/changes/archive/2026-09-29-ocr-trigger-surface/tasks.md#task-3.2
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('keeps a scan with pending detection open for review instead of marking it done', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.entities = []
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: { entities: [], ocrDetectionPending: true, ocr: { ran: true } },
		})

		await store.reanalyseEntry(42)

		expect(entry.status).toBe('extracted')
		expect(entry.ocrWarning).toContain('scan')
	})

	it('keeps a scan OCR could not run on open, and names why', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: { entities: [], ocrSkipped: 'tesseract_unavailable' },
		})

		await store.reanalyseEntry(42)

		expect(entry.status).toBe('extracted')
		expect(entry.ocrWarning).toContain('not installed')
	})

	it('still marks a born-digital document with nothing to redact as done', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({ data: { entities: [] } })

		await store.reanalyseEntry(42)

		expect(entry.status).toBe('completed')
		expect(entry.ocrWarning).toBeNull()
	})
})

describe('reanalyseEntry: which detection engine ran', () => {
	// @spec openspec/changes/archive/2026-11-24-llm-entity-detection-provider/tasks.md#task-3.2
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('puts a fallback warning on the entry so the review names the engine', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: {
				entities: [],
				detectionProvider: 'default',
				detectionFellBack: true,
				detectionWarning: 'LLM detection unavailable.',
			},
		})

		await store.reanalyseEntry(42)

		expect(entry.detectionProvider).toBe('default')
		expect(entry.detectionFellBack).toBe(true)
		expect(entry.detectionWarning).toBe('LLM detection unavailable.')
	})

	it('records a language-model run without a warning', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		store.files = [entry]
		axios.post.mockResolvedValue({
			data: { entities: [], detectionProvider: 'llm', detectionFellBack: false, detectionWarning: null },
		})

		await store.reanalyseEntry(42)

		expect(entry.detectionProvider).toBe('llm')
		expect(entry.detectionFellBack).toBe(false)
		expect(entry.detectionWarning).toBeNull()
	})
})

describe('anonymiseEntry: characterization of the full run', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
		axios.post.mockReset()
		axios.patch.mockReset()
	})

	it('does nothing for an entry that is not extracted', async () => {
		const store = useAnonymizationStore()
		const entry = makeEntry()
		entry.status = 'pending'

		await store.anonymiseEntry(entry)

		expect(axios.post).not.toHaveBeenCalled()
		expect(entry.status).toBe('pending')
		expect(entry.reviewRequired).toBeUndefined()
	})

	it('falls back to the single relationId and patches a changed skip', async () => {
		axios.patch.mockResolvedValue({ data: {} })
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const entry = makeEntry({
			relationIds: [],
			relationId: 7,
			_decisionSkip: true,
		})

		await store.anonymiseEntry(entry)

		expect(axios.patch).toHaveBeenCalledWith(
			'/apps/filinq/api/anonymization/relations/7',
			{ bases: [], skipAnonymization: true },
		)
		expect(entry.entities[0].skipAnonymization).toBe(true)
		expect(entry.entities[0].bases).toEqual([])
		expect(entry.entities[0]._patchError).toBeNull()
	})

	it('patches every duplicate relation of a grouped row', async () => {
		axios.patch.mockResolvedValue({ data: {} })
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const entry = makeEntry({ relationIds: [1, 2], _decisionSkip: true })

		await store.anonymiseEntry(entry)

		expect(axios.patch).toHaveBeenCalledTimes(2)
		expect(axios.patch.mock.calls.map((c) => c[0])).toEqual([
			'/apps/filinq/api/anonymization/relations/1',
			'/apps/filinq/api/anonymization/relations/2',
		])
	})

	it('skips the patch for an entity without any relation id', async () => {
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const entry = makeEntry({
			relationIds: undefined,
			relationId: null,
			_decisionSkip: true,
		})

		await store.anonymiseEntry(entry)

		expect(axios.patch).not.toHaveBeenCalled()
		expect(entry.entities[0].skipAnonymization).toBe(false)
		expect(entry.status).toBe('completed')
	})

	it('records a failed patch on the entity and still anonymises', async () => {
		const failure = new Error('boom')
		failure.response = { data: { error: 'Verboden' } }
		axios.patch.mockRejectedValue(failure)
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const entry = makeEntry({ _decisionSkip: true })

		await store.anonymiseEntry(entry)

		expect(entry.entities[0]._patchError).toBe('Verboden')
		expect(entry.entities[0].skipAnonymization).toBe(false)
		expect(axios.post).toHaveBeenCalledTimes(1)
		expect(entry.status).toBe('completed')
	})

	it('falls back to the error message when a patch failure has no body', async () => {
		axios.patch.mockRejectedValue(new Error('network down'))
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const entry = makeEntry({ _decisionSkip: true })

		await store.anonymiseEntry(entry)

		expect(entry.entities[0]._patchError).toBe('network down')
	})

	it('sends the reversible flag only when it is exactly true', async () => {
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()

		await store.anonymiseEntry(makeEntry(), { reversible: true })
		await store.anonymiseEntry(makeEntry(), { reversible: 'yes' })

		expect(axios.post.mock.calls[0][1].reversible).toBe(true)
		expect(axios.post.mock.calls[1][1].reversible).toBeUndefined()
	})

	it('copies every result field of the anonymise response onto the entry', async () => {
		axios.post.mockResolvedValue({
			data: {
				anonymizedFileId: 99,
				anonymizedFileName: 'doc-anon.pdf',
				anonymizedFilePath: '/files/doc-anon.pdf',
				replacementCount: 3,
				complete: false,
				residualCount: 2,
				residualEntities: [{ value: 'x' }],
				pseudonymisation: { kept: false },
				structurePreservation: { tagged: true },
				sanitizationReport: { removed: 1 },
			},
		})
		const store = useAnonymizationStore()
		store.loadAnonymizedEntities = jest.fn().mockResolvedValue(null)
		const entry = makeEntry()

		await store.anonymiseEntry(entry)

		expect(entry).toMatchObject({
			anonymizedFileId: 99,
			anonymizedFileName: 'doc-anon.pdf',
			anonymizedFilePath: '/files/doc-anon.pdf',
			replacementCount: 3,
			complete: false,
			residualCount: 2,
			residualEntities: [{ value: 'x' }],
			pseudonymisation: { kept: false },
			structurePreservation: { tagged: true },
			sanitizationReport: { removed: 1 },
			reanonymize: false,
			status: 'completed',
		})
		expect(store.loadAnonymizedEntities).toHaveBeenCalledWith(
			{ fileId: 99, fileName: 'doc-anon.pdf', path: '/files/doc-anon.pdf' },
			{ push: false },
		)
		expect(entry.resolvedEntities).toBeUndefined()
	})

	it('defaults the optional result fields when the response omits them', async () => {
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		store.loadAnonymizedEntities = jest.fn().mockResolvedValue({ entities: [] })
		const entry = makeEntry()

		await store.anonymiseEntry(entry)

		expect(entry).toMatchObject({
			replacementCount: 0,
			complete: true,
			residualCount: 0,
			residualEntities: [],
			pseudonymisation: null,
			structurePreservation: null,
			sanitizationReport: null,
		})
		expect(entry.resolvedEntities).toBeUndefined()
	})

	it('keeps the resolved placeholders of the produced file', async () => {
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		const resolved = [{ type: 'PERSON', value: '[Persoon: 1]' }]
		store.loadAnonymizedEntities = jest
			.fn()
			.mockResolvedValue({ entities: resolved })
		const entry = makeEntry()

		await store.anonymiseEntry(entry)

		expect(entry.resolvedEntities).toEqual(resolved)
	})

	it('stays completed when resolving the placeholders fails', async () => {
		axios.post.mockResolvedValue({ data: { anonymizedFileId: 99 } })
		const store = useAnonymizationStore()
		store.loadAnonymizedEntities = jest
			.fn()
			.mockRejectedValue(new Error('parse'))
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		const entry = makeEntry()

		await store.anonymiseEntry(entry)

		expect(entry.status).toBe('completed')
		expect(entry.resolvedEntities).toBeUndefined()
		spy.mockRestore()
	})

	it('marks the entry as failed when the anonymise call fails', async () => {
		const failure = new Error('server down')
		axios.post.mockRejectedValue(failure)
		const spy = jest.spyOn(console, 'error').mockImplementation(() => {})
		const store = useAnonymizationStore()
		const entry = makeEntry()

		await store.anonymiseEntry(entry)

		expect(entry.status).toBe('error')
		expect(entry.error).toBe('server down')
		expect(entry.reviewMark).not.toBeNull()
		expect(entry.reviewRequired).toBe(false)
		spy.mockRestore()
	})
})

describe('ensureExtracted: the opened entry stays reactive', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('re-runs a computed over the entities once the extract lands', async () => {
		const { computed, isReactive } = require('vue')
		let resolveExtract
		axios.post.mockReturnValueOnce(new Promise((resolve) => {
			resolveExtract = resolve
		}))
		const store = useAnonymizationStore()
		const pending = store.ensureExtracted({ fileId: 7, fileName: 'scan.pdf' })
		const count = computed(() => store.findByFileId(7)?.entities.length)
		expect(count.value).toBe(0)

		resolveExtract({ data: { entities: [{ type: 'SSN', value: '111222333', confidence: 0.85 }] } })
		const entry = await pending

		expect(isReactive(entry)).toBe(true)
		expect(count.value).toBe(1)
		expect(store.findByFileId(7).status).toBe('extracted')
	})
})

describe('loadAnonymizedEntities: a placeholder number is not an entity id', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		jest.clearAllMocks()
	})

	it('resolves each placeholder through the relation that recorded it', async () => {
		const { extractDocumentText } = jest.requireMock('../../services/fileViewerService.js')
		extractDocumentText.mockResolvedValue('Naam [BSN: 1] mail [EMAIL: 2] en weer [BSN: 1]')
		axios.get.mockImplementation((url, config) => {
			if (url.endsWith('/anonymizationLink')) {
				return Promise.resolve({ data: { results: [{ id: 'l1', sourceFileId: 40, anonymizedFileId: 41 }] } })
			}
			if (url.endsWith('/api/entity-relations')) {
				expect(config.params).toEqual({ fileId: 40 })
				return Promise.resolve({
					data: {
						results: [
							// The signature region: burned, no placeholder in the text.
							{ entityId: 1, anonymizedValue: null },
							{ entityId: 7, anonymizedValue: '[BSN: 1]' },
							{ entityId: 9, anonymizedValue: '[EMAIL: 2]' },
						],
					},
				})
			}
			const values = { 7: ['SSN', '111222333'], 9: ['EMAIL', 'a@b.nl'] }
			const id = Number(url.split('/').pop())
			if (!values[id]) {
				return Promise.reject(new Error('looked up entity ' + id))
			}
			return Promise.resolve({ data: { data: { type: values[id][0], value: values[id][1] } } })
		})

		const store = useAnonymizationStore()
		const entry = await store.loadAnonymizedEntities(
			{ fileId: 41, fileName: 'scan.pdf', path: '/scan.pdf' },
			{ push: false },
		)

		expect(entry.entities.map((e) => [e.type, e.value, e.placeholder, e.count])).toEqual([
			['SSN', '111222333', '[BSN: 1]', 2],
			['EMAIL', 'a@b.nl', '[EMAIL: 2]', 1],
		])
		expect(axios.get).not.toHaveBeenCalledWith('/apps/openregister/api/entities/1')
		expect(axios.get).not.toHaveBeenCalledWith('/apps/openregister/api/entities/2')
	})

	it('leaves a placeholder unresolved when no relation recorded it', async () => {
		const { extractDocumentText } = jest.requireMock('../../services/fileViewerService.js')
		extractDocumentText.mockResolvedValue('[BSN: 3]')
		axios.get.mockImplementation((url) => {
			if (url.endsWith('/anonymizationLink')) {
				return Promise.resolve({ data: { results: [] } })
			}
			return Promise.reject(new Error('unexpected ' + url))
		})

		const store = useAnonymizationStore()
		const entry = await store.loadAnonymizedEntities(
			{ fileId: 41, fileName: 'a.docx', path: '/a.docx' },
			{ push: false },
		)

		expect(entry.entities).toEqual([
			expect.objectContaining({ type: 'BSN', value: null, entityId: null, placeholder: '[BSN: 3]' }),
		])
		expect(axios.get).toHaveBeenCalledTimes(1)
	})
})
