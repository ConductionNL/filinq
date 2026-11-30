/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The async half of the Nextcloud Dashboard widgets (see dashboard.js): Vue,
 * pinia, the widget components (with nextcloud-vue) and the fonts, loaded only
 * when the Dashboard draws a filinq widget.
 *
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { createApp, h } from 'vue'
import AnonymizationWidget from './views/anonymization/AnonymizationWidget.vue'
import FileEntitiesDashboardWidget from './views/widgets/FileEntitiesDashboardWidget.vue'
import pinia from './pinia.js'

import './assets/fonts.css'

/**
 * Mount one Nextcloud dashboard widget into the element the Dashboard app
 * hands us.
 *
 * Vue 3 has no `Vue.extend()` + `new View({ propsData }).$mount(el)` path:
 * `createApp` takes the props directly and plugins are registered per app
 * instance rather than globally. Registering `t`/`n` and pinia per widget is
 * therefore required — there is no global `Vue.mixin` left to leak them in.
 *
 * @param {object} component The widget SFC to render.
 * @param {HTMLElement} el The element supplied by OCA.Dashboard.
 * @param {string} title The widget title from the Dashboard registration.
 * @return {void}
 */
export function mountWidget(component, el, title) {
	const app = createApp({
		render: () => h(component, { title }),
	})
	app.mixin({ methods: { t, n } })
	app.use(pinia)
	app.mount(el)
}

/** The widget components, by the frozen Dashboard id (see dashboard.js). */
export const WIDGETS = {
	'docudesk-anonymization': AnonymizationWidget,
	'docudesk-file-entities': FileEntitiesDashboardWidget,
}

/**
 * Mount the widget registered under `id` into the Dashboard's element.
 *
 * @param {string} id The frozen widget id.
 * @param {HTMLElement} el The widget's content element.
 * @param {string} title The widget title.
 * @return {boolean} Whether a widget with that id was mounted.
 * @spec openspec/changes/dashboard-widgets-on-demand/specs/dashboard-widgets-on-demand/spec.md
 */
export function mountDashboardWidget(id, el, title) {
	if (!WIDGETS[id]) {
		return false
	}
	mountWidget(WIDGETS[id], el, title)
	return true
}
