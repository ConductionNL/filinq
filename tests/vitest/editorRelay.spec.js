// @vitest-environment jsdom
/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Editor relay (openspec/changes/edit-through-the-open-editor, task 3 "Relay
 * the edit from the companion"): the companion's tool answer reaches the
 * open editor on the same page. The editors' client APIs are the boundary,
 * so they are replaced by recording fakes.
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */

import { afterEach, describe, expect, it, vi } from 'vitest'

const {
	createEditorRelay,
	DELIVERY_EVENT,
	findEditorHandle,
	installEditorRelay,
	isFilinqTool,
	readStoredDocument,
	resultOf,
	TOOL_CALL_EVENT,
	TOOL_RESULT_EVENT,
	windowsOf,
} = await import('../../src/services/editorRelay.js')

const DELIVERY = {
	fileId: 12,
	name: 'besluit.docx',
	delivery: 'editor',
	written: false,
	suite: 'ONLYOFFICE',
	adapter: 'connector',
	replacements: [{ find: 'binnen acht weken', replace: 'binnen zes weken' }],
}

/**
 * A fake ONLYOFFICE-family editor whose connector runs each command against
 * a stand-in Document Builder `Api` in the window that holds the editor.
 *
 * @param {Window} win The window that holds the editor.
 * @param {{text: string}} doc The document text, changed in place.
 * @return {object} The editor.
 */
function fakeOnlyofficeIn(win, doc) {
	const editor = {
		createConnector: vi.fn(() => ({
			callCommand(command, callback) {
				const previous = { Api: globalThis.Api, Asc: globalThis.Asc }
				// The command runs in the editor's window: it reads THAT window's Asc.scope.
				globalThis.Asc = win.Asc
				globalThis.Api = {
					Save: () => true,
					GetDocument: () => ({
						Search: (find) =>
							doc.text.split(find).length > 1
								? new Array(doc.text.split(find).length - 1).fill({})
								: [],
						SearchAndReplace: ({ searchString, replaceString }) => {
							doc.text = doc.text
								.split(searchString)
								.join(replaceString)
						},
					}),
				}
				try {
					callback(command())
				} finally {
					globalThis.Api = previous.Api
					globalThis.Asc = previous.Asc
				}
			},
		})),
	}
	win.DocsAPI = { DocEditor: { instances: { iframeEditor: editor } } }
	return editor
}

/**
 * The detail of an editDocument answer, as the companion announces it.
 *
 * @param {unknown} result The answer.
 * @param {object} [extra] More detail.
 * @return {object}
 */
function answer(result, extra = {}) {
	return {
		toolId: 'filinq.editDocument',
		arguments: { fileId: 12 },
		result,
		isError: false,
		...extra,
	}
}

afterEach(() => {
	delete window.DocsAPI
	delete window.Asc
	delete window.__filinqEditorRelay
	document.body.innerHTML = ''
	vi.unstubAllGlobals()
})

describe('isFilinqTool', () => {
	it('matches the tool however the agent host prefixes it', () => {
		expect(isFilinqTool('filinq.editDocument', 'editDocument')).toBe(true)
		expect(isFilinqTool('filinq__editDocument', 'editDocument')).toBe(true)
		expect(isFilinqTool('mcp__filinq__editDocument', 'editDocument')).toBe(true)
	})

	it('does not match another app or another tool', () => {
		expect(isFilinqTool('otherfilinq.editDocument', 'editDocument')).toBe(false)
		expect(isFilinqTool('dossiq.editDocument', 'editDocument')).toBe(false)
		expect(isFilinqTool('filinq.editDocumentLater', 'editDocument')).toBe(false)
		expect(isFilinqTool(undefined, 'editDocument')).toBe(false)
	})
})

describe('resultOf', () => {
	it('reads the answer from every envelope an agent host keeps it in', () => {
		expect(resultOf(DELIVERY)).toBe(DELIVERY)
		expect(resultOf(JSON.stringify(DELIVERY))).toEqual(DELIVERY)
		expect(resultOf({ structuredContent: DELIVERY })).toBe(DELIVERY)
		expect(
			resultOf({
				content: [
					{ type: 'image' },
					{ type: 'text', text: 'note' },
					{ type: 'text', text: JSON.stringify(DELIVERY) },
				],
			}),
		).toEqual(DELIVERY)
		expect(resultOf({ result: JSON.stringify(DELIVERY) })).toEqual(DELIVERY)
	})

	it('reads nothing from an answer without a delivery', () => {
		expect(resultOf('not json')).toBeNull()
		expect(resultOf(null)).toBeNull()
		expect(resultOf([DELIVERY])).toBeNull()
		expect(resultOf({ content: [{ type: 'text', text: '{}' }] })).toBeNull()
		expect(resultOf({ fileId: 1 })).toBeNull()
		expect(resultOf(42)).toBeNull()
	})
})

describe('findEditorHandle', () => {
	it('finds the ONLYOFFICE-family connector on the page, once per editor', () => {
		const editor = fakeOnlyofficeIn(window, { text: '' })

		const first = findEditorHandle('connector', window)
		const second = findEditorHandle('connector', window)

		expect(typeof first.callCommand).toBe('function')
		expect(second).toBe(first)
		expect(editor.createConnector).toHaveBeenCalledTimes(1)
	})

	it('finds the editor in a same-origin frame, as the Files viewer opens it', () => {
		const frame = document.createElement('iframe')
		document.body.appendChild(frame)
		fakeOnlyofficeIn(frame.contentWindow, { text: '' })

		expect(windowsOf(window)).toContain(frame.contentWindow)
		expect(findEditorHandle('connector', window)).not.toBeNull()
	})

	it("finds Collabora's frame with the origin its messages come from", () => {
		const frame = document.createElement('iframe')
		frame.id = 'coolframe'
		frame.setAttribute(
			'src',
			'https://office.example.org/browser/abc/cool.html?WOPISrc=x',
		)
		document.body.appendChild(frame)

		const handle = findEditorHandle('postMessage', window)

		expect(handle.window).toBe(frame.contentWindow)
		expect(handle.origin).toBe('https://office.example.org')
		expect(handle.events).toBe(window)
	})

	it('finds the frame the Files viewer posts Collabora into, with the origin of that post', () => {
		const frame = document.createElement('iframe')
		frame.id = 'collaboraframe_jnisx'
		frame.name = 'collaboraframe_jnisx'
		frame.dataset.cy = 'coolframe'
		const form = document.createElement('form')
		form.setAttribute('target', 'collaboraframe_jnisx')
		form.setAttribute(
			'action',
			'https://office.example.org/browser/abc/cool.html?WOPISrc=x',
		)
		document.body.append(frame, form)

		const handle = findEditorHandle('postMessage', window)

		expect(handle.window).toBe(frame.contentWindow)
		expect(handle.origin).toBe('https://office.example.org')
	})

	it('finds no Collabora frame when nothing says where it was loaded from', () => {
		const frame = document.createElement('iframe')
		frame.id = 'collaboraframe_abcde'
		frame.name = 'collaboraframe_abcde'
		document.body.appendChild(frame)

		expect(findEditorHandle('postMessage', window)).toBeNull()
	})

	it('finds nothing for an editor that is not on the page, or an unknown adapter', () => {
		expect(findEditorHandle('connector', window)).toBeNull()
		expect(findEditorHandle('postMessage', window)).toBeNull()
		fakeOnlyofficeIn(window, { text: '' })
		expect(findEditorHandle('somethingElse', window)).toBeNull()
	})

	it('passes over an editor without an automation connector', () => {
		window.DocsAPI = { DocEditor: { instances: { a: {} } } }

		expect(findEditorHandle('connector', window)).toBeNull()
	})
})

describe('the relay', () => {
	it('applies an editDocument answer through the open ONLYOFFICE editor', async () => {
		const doc = { text: 'Wij beslissen binnen acht weken.' }
		fakeOnlyofficeIn(window, doc)
		const notify = vi.fn()
		const outcomes = []
		window.addEventListener(DELIVERY_EVENT, (event) =>
			outcomes.push(event.detail),
		)

		const outcome = await createEditorRelay({
			root: window,
			notify,
		}).onToolResult(answer(JSON.stringify(DELIVERY)))

		expect(doc.text).toBe('Wij beslissen binnen zes weken.')
		expect(outcome).toEqual({ fileId: 12, status: 'applied', applied: 1 })
		expect(outcomes).toEqual([outcome])
		expect(notify).toHaveBeenCalledWith(
			'success',
			'The change was made in "besluit.docx". You can undo it in the editor.',
		)
	})

	it('applies it to an editor in a same-origin frame, with the scope set in that frame', async () => {
		const doc = { text: 'Wij beslissen binnen acht weken.' }
		const frame = document.createElement('iframe')
		document.body.appendChild(frame)
		fakeOnlyofficeIn(frame.contentWindow, doc)

		const outcome = await createEditorRelay({
			root: window,
			notify: vi.fn(),
		}).onToolResult(answer(DELIVERY))

		expect(outcome.status).toBe('applied')
		expect(doc.text).toBe('Wij beslissen binnen zes weken.')
		expect(frame.contentWindow.Asc.scope).toEqual({
			find: 'binnen acht weken',
			replace: 'binnen zes weken',
		})
	})

	it('refuses and names the text when the user changed it since the read', async () => {
		const doc = { text: 'Wij beslissen binnen vier weken.' }
		fakeOnlyofficeIn(window, doc)
		const notify = vi.fn()

		const outcome = await createEditorRelay({
			root: window,
			notify,
		}).onToolResult(answer(DELIVERY))

		expect(outcome.status).toBe('refused')
		expect(outcome.message).toContain(
			'"binnen acht weken" is no longer in the open document',
		)
		expect(doc.text).toBe('Wij beslissen binnen vier weken.')
		expect(notify).toHaveBeenCalledWith('error', outcome.message)
	})

	it('tells the user when the editor is not on this page, and changes nothing', async () => {
		const notify = vi.fn()

		const outcome = await createEditorRelay({
			root: window,
			notify,
		}).onToolResult(answer(DELIVERY))

		expect(outcome).toEqual({
			fileId: 12,
			status: 'no-editor',
			message:
				'"besluit.docx" is open in ONLYOFFICE, but not on this page, so the change was not made. Ask again from the page with the open document.',
		})
		expect(notify).toHaveBeenCalledWith('error', outcome.message)
	})

	it('hands a Collabora delivery the read-back of the stored document', async () => {
		const frame = document.createElement('iframe')
		frame.id = 'coolframe'
		frame.setAttribute('src', 'https://office.example.org/cool.html')
		document.body.appendChild(frame)
		const deliver = vi.fn(async (_delivery, _handle, { read }) => {
			await read()
			return { applied: 1, suite: 'Collabora Online' }
		})
		const readText = vi.fn(async () => ({ blocks: [] }))
		const collabora = {
			...DELIVERY,
			suite: 'Collabora Online',
			adapter: 'postMessage',
		}

		const outcome = await createEditorRelay({
			root: window,
			deliver,
			readText,
			notify: vi.fn(),
		}).onToolResult(answer(collabora))

		expect(outcome.status).toBe('applied')
		expect(deliver.mock.calls[0][1].origin).toBe('https://office.example.org')
		expect(readText).toHaveBeenCalledWith(12)
	})

	it('ignores other tools, errors and answers that were written directly', async () => {
		fakeOnlyofficeIn(window, { text: '' })
		const deliver = vi.fn()
		const relay = createEditorRelay({ root: window, deliver, notify: vi.fn() })

		expect(
			await relay.onToolResult(
				answer(DELIVERY, { toolId: 'filinq.readDocument' }),
			),
		).toBeNull()
		expect(
			await relay.onToolResult(answer(DELIVERY, { isError: true })),
		).toBeNull()
		expect(
			await relay.onToolResult(
				answer({ fileId: 12, output: { mode: 'inPlace' } }),
			),
		).toBeNull()
		expect(await relay.onToolResult(undefined)).toBeNull()
		expect(deliver).not.toHaveBeenCalled()
	})

	it('saves the open editor when the agent starts reading a document', async () => {
		fakeOnlyofficeIn(window, { text: '' })
		const flush = vi.fn(async () => undefined)
		const relay = createEditorRelay({ root: window, flush, notify: vi.fn() })

		expect(
			await relay.onToolCall({
				toolId: 'filinq.readDocument',
				arguments: { fileId: 12 },
			}),
		).toBe(true)
		expect(flush).toHaveBeenCalledWith(
			{ adapter: 'connector' },
			expect.any(Object),
		)
		expect(await relay.onToolCall({ toolId: 'filinq.listTemplates' })).toBe(
			false,
		)
	})

	it('reports no save when no editor is on the page or the save fails', async () => {
		const failing = vi.fn(async () => {
			throw new Error('no')
		})

		expect(
			await createEditorRelay({ root: window, flush: failing }).onToolCall({
				toolId: 'filinq.readDocument',
			}),
		).toBe(false)
		fakeOnlyofficeIn(window, { text: '' })
		expect(
			await createEditorRelay({ root: window, flush: failing }).onToolCall({
				toolId: 'filinq.readDocument',
			}),
		).toBe(false)
	})

	it("listens for the companion's events once, however often it is installed", async () => {
		const doc = { text: 'binnen acht weken' }
		fakeOnlyofficeIn(window, doc)
		const notify = vi.fn()

		const relay = installEditorRelay(window, { notify })
		expect(installEditorRelay(window, { notify })).toBe(relay)

		const delivered = new Promise((resolve) =>
			window.addEventListener(
				DELIVERY_EVENT,
				(event) => resolve(event.detail),
				{ once: true },
			),
		)
		window.dispatchEvent(
			new CustomEvent(TOOL_CALL_EVENT, {
				detail: { toolId: 'filinq.readDocument' },
			}),
		)
		window.dispatchEvent(
			new CustomEvent(TOOL_RESULT_EVENT, { detail: answer(DELIVERY) }),
		)

		expect(await delivered).toEqual({
			fileId: 12,
			status: 'applied',
			applied: 1,
		})
		expect(doc.text).toBe('binnen zes weken')
		expect(notify).toHaveBeenCalledTimes(1)
	})
})

describe('translations', () => {
	it("uses Nextcloud's page translator, unescaped, for the toast text", async () => {
		const translate = vi.fn((_app, text) => 'NL: ' + text)
		vi.stubGlobal('t', translate)
		const notify = vi.fn()

		await createEditorRelay({ root: window, notify }).onToolResult(
			answer(DELIVERY),
		)

		expect(translate).toHaveBeenCalledWith(
			'filinq',
			expect.stringContaining('but not on this page'),
			{ name: 'besluit.docx', suite: 'ONLYOFFICE' },
			undefined,
			{ escape: false },
		)
		expect(notify.mock.calls[0][1]).toMatch(/^NL: /)
	})
})

describe('readStoredDocument', () => {
	it('reads the document back through filinq with the request token', async () => {
		const fetchMock = vi.fn(async () => ({
			ok: true,
			json: async () => ({ blocks: [{ text: 'x' }] }),
		}))
		vi.stubGlobal('fetch', fetchMock)
		vi.stubGlobal('OC', {
			generateUrl: (path) => '/index.php' + path,
			requestToken: 'token-1',
		})

		expect(await readStoredDocument(12)).toEqual({ blocks: [{ text: 'x' }] })
		expect(fetchMock).toHaveBeenCalledWith(
			'/index.php/apps/filinq/api/documents/12/text',
			{
				credentials: 'same-origin',
				headers: { Accept: 'application/json', requesttoken: 'token-1' },
			},
		)
	})

	it('fails when the document cannot be read back', async () => {
		const fetchMock = vi.fn(async () => ({ ok: false }))
		vi.stubGlobal('fetch', fetchMock)

		await expect(readStoredDocument(12)).rejects.toThrow(
			'could not be read back',
		)
		// Without OC (a bare page) the URL is still the app's own route.
		expect(fetchMock.mock.calls[0][0]).toBe(
			'/index.php/apps/filinq/api/documents/12/text',
		)
		expect(fetchMock.mock.calls[0][1].headers.requesttoken).toBe('')
	})
})

describe("the relay words its outcomes after loading filinq's catalogue", () => {
	it('waits for the catalogue before it tells the user', async () => {
		let loaded = null
		const translations = vi.fn(
			() =>
				new Promise((resolve) => {
					loaded = resolve
				}),
		)
		const notify = vi.fn()
		const relay = createEditorRelay({ root: window, notify, translations })
		const outcome = relay.onToolResult({
			toolId: 'filinq.editDocument',
			result: JSON.stringify({
				delivery: 'editor',
				fileId: 7,
				name: 'Brief.docx',
				suite: 'Collabora',
				adapter: 'none',
			}),
		})
		await Promise.resolve()
		expect(translations).toHaveBeenCalledTimes(1)
		expect(notify).not.toHaveBeenCalled()
		loaded()
		await outcome
		expect(notify).toHaveBeenCalledTimes(1)
	})

	it('loads no catalogue for an answer that is not for the editor', async () => {
		const translations = vi.fn(() => Promise.resolve())
		await createEditorRelay({
			root: window,
			notify: vi.fn(),
			translations,
		}).onToolResult({ toolId: 'other.tool', result: '{}' })
		expect(translations).not.toHaveBeenCalled()
	})
})
