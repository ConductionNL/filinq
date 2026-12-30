/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * filinq's Nextcloud Dashboard widgets: the components, Vue, pinia and the
 * library code. Loaded by the dashboard entry (src/dashboard.js) when the
 * Dashboard draws a filinq widget, never on a Dashboard without one.
 *
 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
 */

import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import AnonymizationWidget from './views/anonymization/AnonymizationWidget.vue'
import FileEntitiesDashboardWidget from './views/widgets/FileEntitiesDashboardWidget.vue'
import pinia from './pinia.js'

import './assets/fonts.css'

/** The component of each widget id (see src/dashboard.js for the frozen ids). */
const WIDGETS = {
	'docudesk-anonymization': AnonymizationWidget,
	'docudesk-file-entities': FileEntitiesDashboardWidget,
}

/**
 * Mount one Nextcloud dashboard widget into the element the Dashboard app
 * hands us.
 *
 * Vue 3 has no `Vue.extend()` + `new View({ propsData }).$mount(el)` path:
 * `createApp` takes the props directly and plugins are registered per app
 * instance rather than globally. Registering `t`/`n` and pinia per widget is
 * therefore required — there is no global `Vue.mixin` left to leak them in.
 *
 * @param {string} id The widget id the Dashboard drew.
 * @param {HTMLElement} el The element supplied by OCA.Dashboard.
 * @param {string} title The widget title from the Dashboard registration.
 * @return {void}
 * @spec openspec/changes/archive/2026-12-05-dashboard-widgets-on-demand/specs/dashboard/spec.md
 */
export function mountDashboardWidget(id, el, title) {
	const component = WIDGETS[id]
	if (!component) {
		return
	}
	const app = createApp({
		render: () => h(component, { title }),
	})
	app.mixin({ methods: { t, n } })
	app.use(pinia)
	app.mount(el)
}
