<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="dashboard-anonymization">
		<!-- Anonymiser backend warning: admin-only, above the quick upload it concerns. -->
		<AnonymiserBackendWarning
			v-if="isAdmin"
			:showWarning="anonymiserBackend.showWarning"
			:appApiInstalled="anonymiserBackend.appApiInstalled"
			:warning="anonymiserBackend.warning"
			:activeMethod="anonymiserBackend.activeMethod"
			:effectiveMethod="anonymiserBackend.effectiveMethod"
			@dismissed="onAnonymiserWarningDismissed" />
		<AnonymizationWidget />
	</div>
</template>

<script>
import AnonymiserBackendWarning from '../../components/AnonymiserBackendWarning.vue'
import AnonymizationWidget from '../anonymization/AnonymizationWidget.vue'
import pinia from '../../pinia.js'
import {
	backendStateFromSettings,
	emptyBackendState,
} from '../../services/anonymiserBackendState.js'
import { useSettingsStore } from '../../store/modules/settings.js'

/**
 * The Dashboard's Quick Anonymization widget: the upload drop zone, with the
 * admin-only anonymiser backend warning above it. The Dashboard itself is a
 * manifest dashboard page; this is the one cell it cannot declare, because
 * the warning depends on the settings the store loads.
 *
 * @spec openspec/changes/declarative-pages/specs/declarative-pages/spec.md#requirement-the-dashboard-is-a-manifest-dashboard-page
 */
export default {
	name: 'DashboardAnonymizationWidget',
	components: {
		AnonymiserBackendWarning,
		AnonymizationWidget,
	},

	data() {
		return {
			isAdmin: false,
			anonymiserBackend: emptyBackendState(),
		}
	},

	mounted() {
		this.fetchAnonymiserBackendState()
	},

	methods: {
		/**
		 * Read the anonymiser backend state to decide whether to show the warning.
		 *
		 * @spec openspec/changes/archive/2026-06-14-anonymiser-backend-warning/tasks.md#task-7
		 */
		async fetchAnonymiserBackendState() {
			try {
				// The settings the store already loads for this page, not a second request.
				const data = await useSettingsStore(pinia).ensureSettings()
				if (!data) {
					return
				}
				this.isAdmin = data.isAdmin ?? false
				if (data.anonymiserBackend) {
					this.anonymiserBackend = backendStateFromSettings(
						data.anonymiserBackend,
					)
				}
			} catch {
				// Non-critical: the upload still works without the warning.
			}
		},

		/**
		 * Hide the warning once it is dismissed.
		 *
		 * @spec openspec/changes/archive/2026-06-14-anonymiser-backend-warning/tasks.md#task-8
		 */
		onAnonymiserWarningDismissed() {
			this.anonymiserBackend = {
				...this.anonymiserBackend,
				showWarning: false,
				warningDismissed: true,
			}
		},
	},
}
</script>

<style scoped>
.dashboard-anonymization {
	display: flex;
	flex-direction: column;
	gap: 12px;
	height: 100%;
}
</style>
