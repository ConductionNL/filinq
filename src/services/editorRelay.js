/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Editor relay: hands an agent edit from the companion to the OPEN office
 * editor on the same page.
 *
 * The companion runs on the editor's page (Hermiq mounts it on every page)
 * and announces each tool answer as a `cn-ai:tool-result` window event
 * (nextcloud-vue `AI_TOOL_RESULT_EVENT`). When filinq's `editDocument`
 * answers `delivery: "editor"`, the backend wrote nothing: this relay finds
 * the editor's live handle on the page and applies the replacements through
 * `editorDelivery.js`, so the editor stays the only writer and the user sees
 * the change as an edit they can undo.
 *
 * ⚠️ ADR-087 §5: finding the handle is the only suite-specific step here, and
 * it is keyed by the ADAPTER the backend names, never by a suite. Nothing in
 * this file decides what changes.
 *
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */

import { deliverEdit, flushOpenEditor } from './editorDelivery.js'

// ⚠️ NO @nextcloud/* IMPORTS. This script lands on every Files page and on
// the editor apps' pages; the libraries would add ~50 KB there (measured:
// 55 KB with l10n, router and auth, most of it event-bus, semver and
// dompurify). Nextcloud core puts `t`, `OC.generateUrl` and `OC.requestToken`
// on every signed-in page, so the relay uses those.

/**
 * Translate with Nextcloud's page global, unescaped: the text goes into a toast as text.
 *
 * @param {string} app The app id.
 * @param {string} text The English source.
 * @param {object} [vars] Placeholder values.
 * @return {string}
 */
function t(app, text, vars = {}) {
	if (typeof globalThis.t === 'function') {
		return globalThis.t(app, text, vars, undefined, { escape: false })
	}

	return text.replace(/{(\w+)}/g, (match, key) =>
		Object.hasOwn(vars, key) ? String(vars[key]) : match,
	)
}

/**
 * The companion's window event for a tool call (nextcloud-vue `AI_TOOL_CALL_EVENT`).
 *
 * @type {string}
 */
export const TOOL_CALL_EVENT = 'cn-ai:tool-call'

/**
 * The companion's window event for a tool answer (nextcloud-vue `AI_TOOL_RESULT_EVENT`).
 *
 * @type {string}
 */
export const TOOL_RESULT_EVENT = 'cn-ai:tool-result'

/**
 * The window event this relay fires with each delivery's outcome.
 *
 * `detail`: `{ fileId, status: 'applied'|'refused'|'no-editor', applied?, message? }`.
 *
 * @type {string}
 */
export const DELIVERY_EVENT = 'filinq:editor-delivery'

/**
 * How deep the relay looks into same-origin frames for the editor.
 *
 * The Files viewer opens an editor app's page in a frame, and that page
 * holds the editor (ONLYOFFICE's DocsAPI, Collabora's frame) one level down.
 *
 * @type {number}
 */
const FRAME_DEPTH = 3

/**
 * Collabora's editor frame, by the ids and names the Nextcloud integration gives it.
 *
 * In the Files viewer richdocuments 11 names it `collaboraframe_<random>` and marks it `data-cy="coolframe"`.
 *
 * @type {string}
 */
const POSTMESSAGE_FRAME =
	'iframe#coolframe, iframe#loleafletframe, iframe[name="coolframe"], iframe[name="loleafletframe"], iframe[data-cy="coolframe"], iframe[id^="collaboraframe"]'

/**
 * Whether a tool id names this filinq tool, however the agent host prefixes it.
 *
 * @param {string|undefined} toolId The tool id (`filinq.editDocument`, `filinq__editDocument`, ...).
 * @param {string} name The tool name.
 * @return {boolean}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function isFilinqTool(toolId, name) {
	return new RegExp(`(^|[^A-Za-z0-9])filinq[^A-Za-z0-9]+${name}$`).test(
		String(toolId ?? ''),
	)
}

/**
 * The `editDocument` delivery meant for the open editor, or null for any other tool event.
 *
 * @param {object} detail The tool-result event detail.
 * @return {object|null} The delivery.
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function editorDeliveryOf(detail) {
	if (
		isFilinqTool(detail?.toolId, 'editDocument') === false
		|| detail?.isError === true
	) {
		return null
	}
	const delivery = resultOf(detail.result)
	if (delivery?.delivery !== 'editor') {
		return null
	}

	return delivery
}

/**
 * The file id, name and suite of a delivery, as the user-facing outcomes name them.
 *
 * @param {object} delivery The editor delivery.
 * @return {{fileId: (number|string|null), name: string, suite: string}}
 */
function deliveryLabels(delivery) {
	return {
		fileId: delivery.fileId ?? null,
		name: String(delivery.name ?? ''),
		suite: String(delivery.suite ?? ''),
	}
}

/**
 * The tool's answer as an object, whatever envelope the agent host kept it in.
 *
 * Accepts the object itself, its JSON text, an MCP result (`structuredContent`
 * or a `content` list with a JSON text item) or a `{ result }` wrapper.
 *
 * @param {unknown} result The tool answer.
 * @param {number} [depth] Guard against a self-wrapping answer.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function resultOf(result, depth = 0) {
	if (depth > 4) {
		return null
	}
	const value = typeof result === 'string' ? parseJson(result) : result
	if (value === null || typeof value !== 'object' || Array.isArray(value)) {
		return null
	}
	if (typeof value.delivery === 'string') {
		return value
	}

	return innerAnswersOf(value).reduce(
		(found, inner) => found ?? resultOf(inner, depth + 1),
		null,
	)
}

/**
 * JSON text as a value, or null when it is not JSON.
 *
 * @param {string} text The text.
 * @return {unknown}
 */
function parseJson(text) {
	try {
		return JSON.parse(text)
	} catch {
		return null
	}
}

/**
 * Where an envelope keeps the answer: MCP's `structuredContent`, its text
 * `content` items, or a `{ result }` wrapper.
 *
 * @param {object} envelope The envelope.
 * @return {Array<unknown>}
 */
function innerAnswersOf(envelope) {
	if (envelope.structuredContent) {
		return [envelope.structuredContent]
	}
	if (Array.isArray(envelope.content)) {
		return envelope.content
			.filter((item) => item?.type === 'text')
			.map((item) => item.text)
	}

	return envelope.result !== undefined ? [envelope.result] : []
}

/**
 * The window and every same-origin frame under it, nearest first.
 *
 * A cross-origin frame cannot be looked into and is passed over.
 *
 * @param {Window} root The page's window.
 * @param {number} [depth] How many frame levels to descend.
 * @return {Array<Window>}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function windowsOf(root, depth = FRAME_DEPTH) {
	const found = [root]
	if (depth <= 0) {
		return found
	}
	const frames = root?.document?.querySelectorAll
		? root.document.querySelectorAll('iframe')
		: []
	for (const frame of frames) {
		const child = sameOriginWindowOf(frame)
		if (child !== null) {
			found.push(...windowsOf(child, depth - 1))
		}
	}

	return found
}

/**
 * A frame's window when the page may look into it, else null.
 *
 * @param {HTMLIFrameElement} frame The frame.
 * @return {Window|null}
 */
function sameOriginWindowOf(frame) {
	try {
		const child = frame.contentWindow
		// Reading the document throws for a cross-origin frame.
		return child && child.document ? child : null
	} catch {
		return null
	}
}

/**
 * Connectors already made, per editor, so one editor gets one connector.
 *
 * @type {WeakMap<object, object>}
 */
const connectors = new WeakMap()

/**
 * The automation connector of an ONLYOFFICE-family editor in one window, or null.
 *
 * The connector serialises each command in the editor's own window and reads
 * `Asc.scope` there, so the scope `editorDelivery.js` sets on this page is
 * copied into that window just before each command.
 *
 * @param {Window} win The window to look in.
 * @param {Window} root The relay's own window, where the scope is set.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
function connectorIn(win, root) {
	const instances = win?.DocsAPI?.DocEditor?.instances
	if (!instances || typeof instances !== 'object') {
		return null
	}
	for (const editor of Object.values(instances)) {
		if (typeof editor?.createConnector !== 'function') {
			continue
		}
		if (connectors.has(editor) === false) {
			const connector = editor.createConnector()
			connectors.set(editor, {
				/**
				 * Run one command in the editor's window, with this page's scope.
				 *
				 * @param {function(): unknown} command The fixed command.
				 * @param {function(unknown): void} callback Receives its result.
				 * @return {unknown}
				 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
				 */
				callCommand(command, callback) {
					win.Asc = win.Asc ?? {}
					win.Asc.scope = {
						...(root?.Asc?.scope ?? globalThis.Asc?.scope ?? {}),
					}
					return connector.callCommand(command, callback)
				},
			})
		}
		return connectors.get(editor)
	}

	return null
}

/**
 * Collabora's editor frame in one window, as the postMessage adapter addresses it, or null.
 *
 * @param {Window} win The window to look in.
 * @return {{window: Window, origin: string, events: Window}|null}
 */
function postMessageFrameIn(win) {
	const frame = win?.document?.querySelector
		? win.document.querySelector(POSTMESSAGE_FRAME)
		: null
	const address = frame?.contentWindow ? frameAddressOf(win, frame) : ''
	if (address === '') {
		return null
	}
	try {
		return {
			window: frame.contentWindow,
			origin: new URL(address, win.location.href).origin,
			events: win,
		}
	} catch {
		return null
	}
}

/**
 * Where a frame's editor was loaded from: its src, or the form posted into it.
 *
 * richdocuments loads Collabora by posting a form into the frame, so the frame carries no src.
 *
 * @param {Window} win The window that holds the frame.
 * @param {HTMLIFrameElement} frame The frame.
 * @return {string} The address, or '' when neither is there.
 */
function frameAddressOf(win, frame) {
	const src = frame.getAttribute('src') ?? ''
	if (src !== '' && src !== 'about:blank') {
		return src
	}
	const name = frame.getAttribute('name') ?? ''
	if (name === '') {
		return ''
	}
	const form = [...win.document.querySelectorAll('form[target]')].find(
		(candidate) => candidate.getAttribute('target') === name,
	)

	return form?.getAttribute('action') ?? ''
}

/**
 * The open editor's live handle for this adapter, found on the page, or null.
 *
 * @param {string} adapter The adapter the backend named (`connector`, `postMessage`).
 * @param {Window} root The page's window.
 * @return {object|null}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function findEditorHandle(adapter, root) {
	for (const win of windowsOf(root)) {
		const handle =
			adapter === 'connector'
				? connectorIn(win, root)
				: adapter === 'postMessage'
					? postMessageFrameIn(win)
					: null
		if (handle !== null) {
			return handle
		}
	}

	return null
}

/**
 * Read the stored document back, as the agent's readDocument would.
 *
 * @param {number} fileId The file id.
 * @return {Promise<object>} The read (`blocks`, ...).
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export async function readStoredDocument(fileId) {
	const path =
		'/apps/filinq/api/documents/' + encodeURIComponent(String(fileId)) + '/text'
	const url =
		typeof globalThis.OC?.generateUrl === 'function'
			? globalThis.OC.generateUrl(path)
			: '/index.php' + path
	const response = await fetch(url, {
		credentials: 'same-origin',
		headers: {
			Accept: 'application/json',
			requesttoken: String(globalThis.OC?.requestToken ?? ''),
		},
	})
	if (response.ok === false) {
		throw new Error(
			t(
				'filinq',
				'The document could not be read back after the edit, so it is not known whether the change was made. Check the open document.',
			),
		)
	}

	return response.json()
}

/**
 * Show the user what happened, with Nextcloud's toast where the page has one.
 *
 * @param {'success'|'error'} kind The kind.
 * @param {string} message The message.
 * @return {void}
 */
function toast(kind, message) {
	const toasts = globalThis.OCP?.Toast
	if (toasts && typeof toasts[kind] === 'function') {
		toasts[kind](message)
	}
}

/**
 * The relay's two handlers, one per companion event.
 *
 * @typedef {object} EditorRelay
 * @property {function(object): Promise<boolean>} onToolCall Saves the open editor before a read.
 * @property {function(object): Promise<object|null>} onToolResult Applies an answer meant for the open editor.
 */

/**
 * The page and the seams a relay reports and delivers through.
 *
 * @typedef {object} RelaySeams
 * @property {Window} root The page's window.
 * @property {function(object, object, object): Promise<{applied: number}>} deliver Applies a delivery through a handle.
 * @property {function(number): Promise<object>} readText Reads the stored document back by file id.
 * @property {function(string, string): void} notify Tells the user: `(kind, message)`.
 */

/**
 * Report an outcome to the page.
 *
 * @param {Window} root The page's window.
 * @param {object} outcome The outcome.
 * @return {object} The outcome.
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
function report(root, outcome) {
	try {
		root.dispatchEvent(
			new root.CustomEvent(DELIVERY_EVENT, { detail: outcome }),
		)
	} catch {
		// Nothing listens, or the page has no events: the toast still tells the user.
	}
	return outcome
}

/**
 * Tell the user the change was not made because the document is not open here.
 *
 * @param {RelaySeams} seams The page and its seams.
 * @param {{fileId: number, name: string, suite: string}} labels The delivery's labels.
 * @return {object} The reported outcome.
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
function refuseNoEditor({ root, notify }, { fileId, name, suite }) {
	const message = t(
		'filinq',
		'"{name}" is open in {suite}, but not on this page, so the change was not made. Ask again from the page with the open document.',
		{ name, suite },
	)
	notify('error', message)
	return report(root, { fileId, status: 'no-editor', message })
}

/**
 * Deliver the edit through the open editor and report whether it landed.
 *
 * @param {RelaySeams} seams The page and its seams.
 * @param {{delivery: object, handle: object, labels: {fileId: number, name: string}}} target The delivery, the open editor's handle and the delivery's labels.
 * @return {Promise<object>} The reported outcome.
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
async function applyDelivery({ root, deliver, readText, notify }, { delivery, handle, labels }) {
	const { fileId, name } = labels
	try {
		const { applied } = await deliver(delivery, handle, { read: () => readText(fileId) })
		notify('success', t('filinq', 'The change was made in "{name}". You can undo it in the editor.', { name }))
		return report(root, { fileId, status: 'applied', applied })
	} catch (error) {
		const message = String(error?.message ?? error)
		notify('error', message)
		return report(root, { fileId, status: 'refused', message })
	}
}

/**
 * A relay over one page.
 *
 * @param {object} options The page and its seams.
 * @param {Window} options.root The page's window.
 * @param {function(object, object, object): Promise<{applied: number}>} [options.deliver] Applies a delivery through a handle (editorDelivery's `deliverEdit`).
 * @param {function(object, object): Promise<void>} [options.flush] Saves the open editor (editorDelivery's `flushOpenEditor`).
 * @param {function(number): Promise<object>} [options.readText] Reads the stored document back by file id.
 * @param {function(): Promise<void>} [options.translations] Loads filinq's catalogue before an outcome is worded (the relay's script carries none).
 * @param {function(string, string): void} [options.notify] Tells the user: `(kind, message)`.
 * @return {EditorRelay}
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function createEditorRelay({
	root,
	deliver = deliverEdit,
	flush = flushOpenEditor,
	readText = readStoredDocument,
	notify = toast,
	translations = () => Promise.resolve(),
}) {
	const seams = { root, deliver, readText, notify }

	return {
		/**
		 * Save the open editor when the agent starts reading a document.
		 *
		 * The read anchors the STORED bytes, so the user's typing is saved
		 * first (the agent announces that save). The delivery counts each
		 * target in the live document anyway, so a save that lands after the
		 * read is refused at delivery rather than applied blind.
		 *
		 * @param {object} detail The tool-call event detail.
		 * @return {Promise<boolean>} Whether an editor was asked to save.
		 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
		 */
		async onToolCall(detail) {
			if (isFilinqTool(detail?.toolId, 'readDocument') === false) {
				return false
			}
			for (const adapter of ['connector', 'postMessage']) {
				const handle = findEditorHandle(adapter, root)
				if (handle !== null) {
					try {
						await flush({ adapter }, handle)
						return true
					} catch {
						return false
					}
				}
			}
			return false
		},

		/**
		 * Apply an `editDocument` answer meant for the open editor.
		 *
		 * @param {object} detail The tool-result event detail.
		 * @return {Promise<object|null>} The outcome, or null when the answer is not for the editor.
		 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
		 */
		async onToolResult(detail) {
			const delivery = editorDeliveryOf(detail)
			if (delivery === null) {
				return null
			}

			// Every outcome below is worded for the user: filinq's catalogue first.
			await translations()
			const labels = deliveryLabels(delivery)
			const handle = findEditorHandle(delivery.adapter, root)
			if (handle === null) {
				return refuseNoEditor(seams, labels)
			}
			return applyDelivery(seams, { delivery, handle, labels })
		},
	}
}

/**
 * Listen for the companion's tool events on this page, once.
 *
 * @param {Window} root The page's window.
 * @param {object} [options] Seams for {@link createEditorRelay}.
 * @return {EditorRelay} The relay.
 * @spec openspec/changes/archive/2026-12-06-edit-through-the-open-editor/tasks.md#3-deliver-the-edit-through-the-editor
 */
export function installEditorRelay(root, options = {}) {
	if (root.__filinqEditorRelay) {
		return root.__filinqEditorRelay
	}
	const relay = createEditorRelay({ ...options, root })
	root.addEventListener(TOOL_CALL_EVENT, (event) => {
		relay.onToolCall(event.detail)
	})
	root.addEventListener(TOOL_RESULT_EVENT, (event) => {
		relay.onToolResult(event.detail)
	})
	root.__filinqEditorRelay = relay

	return relay
}
