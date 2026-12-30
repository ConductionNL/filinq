<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="anonymization-page">
		<AnonymizationWidget :showRecent="true" />
	</div>
</template>

<script>
import AnonymizationWidget from './AnonymizationWidget.vue'

/**
 * The Anonymization page's one widget: the upload drop zone with the recent
 * documents under it. The page itself is a manifest dashboard page and
 * supplies the heading; this wrapper only sets `showRecent`, which the
 * widget leaves off on the Dashboard cell and the Nextcloud tile.
 *
 * @spec openspec/changes/declarative-pages/specs/declarative-pages/spec.md
 */
export default {
	name: 'AnonymizationRecentWidget',
	components: {
		AnonymizationWidget,
	},
}
</script>
