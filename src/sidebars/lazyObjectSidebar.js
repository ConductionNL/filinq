/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { defineAsyncComponent } from 'vue'

/**
 * Load the library's object sidebar module.
 *
 * Its own module, not the library index: a static import from the index put
 * the sidebar and every tab it carries (files browser with webdav, notes
 * with the rich text box, audit trail) in the first bundle of every page,
 * though it renders only for a published record. CnAppRoot loads this same
 * module on demand, so both share one chunk.
 *
 * @return {Promise<object>} The CnObjectSidebar component.
 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
 */
export function loadObjectSidebar() {
	return import('@conduction/nextcloud-vue/dist/esm/components/CnObjectSidebar/CnObjectSidebar.vue.js').then(
		(m) => m.default,
	)
}

/** CnObjectSidebar, fetched the first time a record page renders it. */
export default defineAsyncComponent(loadObjectSidebar)
