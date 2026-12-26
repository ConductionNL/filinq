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
 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
 */

// No side effects: setPublicPath.js below still runs before anything loads a chunk.
import { onDemandCatalogue } from './l10nOnDemand.js'

// Must stay first among the side effects: sets __webpack_public_path__ / __webpack_nonce__ — see setPublicPath.js.
import './setPublicPath.js'

/* These ids stay on the OLD app id, and MUST match the strings returned by
   the widgets' getId() in lib/Dashboard/ — Nextcloud pairs the registration
   with the widget by exact id, so a mismatch renders an empty tile with no
   error. They are frozen because the Dashboard app persists the chosen ids
   in each user's own layout: renaming them silently drops the widget from
   every dashboard that already has it. */
export const DASHBOARD_WIDGET_IDS = [
	'docudesk-anonymization',
	'docudesk-file-entities',
]

// This script's element, read while it runs, for the catalogue next to it.
const ownScript = (typeof document !== 'undefined' && document.currentScript) || null

let widgets = null

export { catalogueUrl } from './l10nOnDemand.js'

/**
 * Load filinq's catalogue once, unless the page already holds it.
 *
 * @type {() => Promise<void>}
 */
export const loadTranslations = onDemandCatalogue('filinq', ownScript)

/**
 * Load the widgets module once, with filinq's catalogue.
 *
 * @return {Promise<object>} The module.
 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
 */
function loadWidgets() {
	if (widgets === null) {
		const module = import(
			/* webpackChunkName: "dashboard-widgets-app" */ './dashboardWidgetsApp.js'
		)
		widgets = Promise.all([module, loadTranslations()]).then(
			([loaded]) => loaded,
		)
	}
	return widgets
}

for (const id of DASHBOARD_WIDGET_IDS) {
	OCA.Dashboard.register(id, (el, { widget }) =>
		loadWidgets()
			.then((module) => module.mountDashboardWidget(id, el, widget.title))
			.catch((error) => {
				// eslint-disable-next-line no-console
				console.error('[filinq] dashboard widget failed to load', id, error)
			}),
	)
}
