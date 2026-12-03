/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard entry. Nextcloud's Dashboard runs every enabled widget's
 * load() on every Dashboard page, whether the user shows that widget or not,
 * so this entry only registers filinq's widget ids with OCA.Dashboard. The
 * widgets (dashboardWidgetsApp.js, with Vue, pinia and the shared library
 * chunks) and filinq's translations load when the Dashboard draws a filinq
 * widget. It imports nothing from Vue or the library on purpose: one import
 * would make every Dashboard load the shared chunks again.
 *
 * The PHP widget adds this entry under a file name holding "l10n", which is
 * Nextcloud's own rule for leaving out the app's translations (Util::addScript
 * otherwise adds filinq's whole catalogue to every Dashboard).
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard/spec.md
 */

// Must stay first: sets __webpack_public_path__ / __webpack_nonce__ — see setPublicPath.js.
import './setPublicPath.js'

/* These ids stay on the OLD app id, and MUST match the strings returned by
   the widgets' getId() in lib/Dashboard/ — Nextcloud pairs the registration
   with the widget by exact id, so a mismatch renders an empty tile with no
   error. They are frozen because the Dashboard app persists the chosen ids
   in each user's own layout: renaming them silently drops the widget from
   every dashboard that already has it. */
export const DASHBOARD_WIDGET_IDS = ['docudesk-anonymization', 'docudesk-file-entities']

// The cache key this script was served with, reused for the catalogue.
const version = (() => {
	try {
		return new URL(document.currentScript.src).searchParams.get('v') || ''
	} catch {
		return ''
	}
})()

// Where this script was served from, and its CSP nonce, for the catalogue.
const ownScript = (typeof document !== 'undefined' && document.currentScript) || null

let widgets = null
let translations = null

/**
 * The URL of filinq's catalogue in the page's language, next to this script
 * (`apps/filinq/l10n/<lang>.js`), or null when the page names no language.
 *
 * @param {HTMLScriptElement|null} script This entry's script element.
 * @param {string} lang The page's language (`<html lang>`, `nl` or `de-DE`).
 * @return {string|null} The URL.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard/spec.md
 */
export function catalogueUrl(script, lang) {
	if (!script || !script.src || !lang) {
		return null
	}
	try {
		const url = new URL(`../l10n/${lang.replace(/-/g, '_')}.js`, script.src)
		if (version) {
			url.searchParams.set('v', version)
		}
		return url.toString()
	} catch {
		return null
	}
}

/**
 * Load filinq's catalogue once, unless the page already holds it. A
 * catalogue that does not load leaves the widgets in English.
 *
 * @return {Promise<void>} Settles when the catalogue is in, or failed.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard/spec.md
 */
export function loadTranslations() {
	if (translations === null) {
		translations = new Promise((resolve) => {
			const registry = typeof window !== 'undefined' ? window._oc_l10n_registry_translations : null
			const lang = typeof document !== 'undefined' ? document.documentElement.getAttribute('lang') || '' : ''
			const src = catalogueUrl(ownScript, lang)
			if ((registry && registry.filinq) || src === null) {
				resolve()
				return
			}
			const tag = document.createElement('script')
			tag.src = src
			if (ownScript && ownScript.nonce) {
				tag.nonce = ownScript.nonce
			}
			tag.onload = () => resolve()
			tag.onerror = () => resolve()
			document.head.appendChild(tag)
		})
	}
	return translations
}

/**
 * Load the widgets module once, with filinq's catalogue.
 *
 * @return {Promise<object>} The module.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard/spec.md
 */
function loadWidgets() {
	if (widgets === null) {
		const module = import(/* webpackChunkName: "dashboard-widgets-app" */ './dashboardWidgetsApp.js')
		widgets = Promise.all([module, loadTranslations()]).then(([loaded]) => loaded)
	}
	return widgets
}

for (const id of DASHBOARD_WIDGET_IDS) {
	OCA.Dashboard.register(id, (el, { widget }) => loadWidgets()
		.then((module) => module.mountDashboardWidget(id, el, widget.title))
		.catch((error) => {
			// eslint-disable-next-line no-console
			console.error('[filinq] dashboard widget failed to load', id, error)
		}))
}
