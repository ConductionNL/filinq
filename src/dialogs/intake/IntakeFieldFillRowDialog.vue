<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

Fill fields from document, opened from an Intake row on a record, and
offered again right after an assignment: filinq reads the document, suggests
values for the record's fields, and saves what the clerk accepts. When field
filling is not available the clerk is told so and nothing opens (a row
action cannot yet be hidden on an endpoint's answer); an offer after an
assignment that finds nothing to suggest closes without a message.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<FieldSuggestionDialog
		v-if="suggestion"
		:suggestion="suggestion"
		:saving="saving"
		:error="error"
		@confirm="decide"
		@cancel="$emit('close')" />
</template>

<script>
import { showError } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import FieldSuggestionDialog from '../FieldSuggestionDialog.vue'
import {
	decideFields,
	fetchFieldFillStatus,
	idOf,
	suggestFields,
} from '../../services/fieldFill.js'

export default {
	name: 'IntakeFieldFillRowDialog',
	components: { FieldSuggestionDialog },

	props: {
		/** The intake document of the row. */
		object: {
			type: Object,
			required: true,
		},

		/** The record to fill; the record the document is on when not given. */
		target: {
			type: Object,
			default: null,
		},

		/** True when this is the offer after an assignment rather than the clerk's own choice. */
		offered: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['close'],

	data() {
		return { suggestion: null, saving: false, error: '' }
	},

	mounted() {
		this.suggest()
	},

	methods: {
		/**
		 * Ask filinq for the suggested field values.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		async suggest() {
			const record = this.target || this.object.assignedTo || {}
			const available = await fetchFieldFillStatus()
				.then((status) => status?.available === true, () => false)
			if (!available || !this.object.file) {
				if (!this.offered) {
					showError(t('filinq', 'The fields could not be filled from the document.'))
				}
				this.$emit('close')
				return
			}
			try {
				this.suggestion = await suggestFields({
					fileId: this.object.file,
					register: record.register,
					schema: record.schema,
					objectId: record.id,
				})
			} catch (error) {
				if (!(this.offered && [409, 503].includes(error?.response?.status))) {
					showError(error?.response?.data?.error
						|| t('filinq', 'The fields could not be filled from the document.'))
				}
				this.$emit('close')
			}
		},

		/**
		 * Save the clerk's decisions on the suggested values.
		 *
		 * @param {object} decisions Accepted and rejected values per field.
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		async decide(decisions) {
			const id = idOf(this.suggestion)
			if (!id) {
				return
			}
			this.saving = true
			this.error = ''
			try {
				await decideFields(id, decisions)
				this.$emit('close')
			} catch (error) {
				this.error = error?.response?.data?.error
					|| t('filinq', 'The decisions could not be saved.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
