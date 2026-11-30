/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dashboard entry. Nextcloud runs every enabled widget's load() on every
 * Dashboard, shown or not, so this entry only registers filinq's widgets with
 * OCA.Dashboard; Vue, pinia, the widget components and nextcloud-vue load
 * (dashboardWidgetApp.js) when the Dashboard draws a filinq widget.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */

import { loadState } from '@nextcloud/initial-state'

// Must come before the font CSS and any chunk load: sets __webpack_public_path__ / __webpack_nonce__ — see setPublicPath.js.
// The widgets module is a chunk loaded from that path.
import './setPublicPath.js'
// The brand font's @font-face rules (a few hundred bytes of CSS) stay with the entry, as
// before: loading them with the widgets would swap the Dashboard's font when one appears.
import './assets/fonts.css'

let widgets = null

/**
 * Load the widgets module once.
 *
 * @return {Promise<object>} The module.
 */
function loadWidgets() {
	if (widgets === null) {
		widgets = import(/* webpackChunkName: "dashboard-widget-app" */ './dashboardWidgetApp.js')
	}
	return widgets
}

/* These ids stay on the OLD app id, and MUST match the strings returned by
   the widgets' getId() in lib/Dashboard/ — Nextcloud pairs the registration
   with the widget by exact id, so a mismatch renders an empty tile with no
   error. They are frozen because the Dashboard app persists the chosen ids
   in each user's own layout: renaming them silently drops the widget from
   every dashboard that already has it. */
const WIDGET_IDS = ['docudesk-anonymization', 'docudesk-file-entities']

// When the user's Dashboard shows a filinq widget, start loading the widgets now,
// beside the page's own scripts, instead of when the Dashboard draws the panel.
try {
	const layout = loadState('dashboard', 'layout', [])
	if (Array.isArray(layout) && layout.some((id) => WIDGET_IDS.includes(id))) {
		loadWidgets().catch(() => {})
	}
} catch {
	// No Dashboard layout on this page: load on the first drawn widget.
}

for (const id of WIDGET_IDS) {
	OCA.Dashboard.register(id, (el, { widget }) => loadWidgets()
		.then((module) => module.mountDashboardWidget(id, el, widget.title))
		.catch((error) => {
			// eslint-disable-next-line no-console
			console.error('[filinq] dashboard widget failed to load', id, error)
		}))
}
