<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Remove password dialog the Intake page opens from a row with a
password-protected PDF; the page refreshes once the copy is made. A row
that is not a PDF gets a message instead, because the manifest can only
offer the action on rows with a file that has no unlocked copy yet.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<PdfPasswordModal
		v-if="isPdf"
		:show="true"
		:intakeUuid="object.uuid"
		@unlocked="refresh"
		@close="$emit('close')" />
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import PdfPasswordModal from '../../modals/PdfPasswordModal.vue'
import { mayRemovePassword } from '../../services/pdfPassword.js'

export default {
	name: 'IntakeUnlockRowDialog',
	components: { PdfPasswordModal },

	props: {
		/** The intake document of the row. */
		object: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	computed: {
		/** Whether the row is a PDF whose password can still be removed. */
		isPdf() {
			return mayRemovePassword(this.object)
		},
	},

	/**
	 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
	 */
	mounted() {
		if (!this.isPdf) {
			showError(t('filinq', 'Only a PDF that is still locked can have its password removed.'))
			this.$emit('close')
		}
	},

	methods: {
		/**
		 * Show the unlocked copy in the list.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		refresh() {
			emit('cn:page:refresh', {})
		},
	},
}
</script>
