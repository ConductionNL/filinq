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
			if (!(await this.canSuggest())) {
				this.giveUp(null)
				return
			}
			try {
				this.suggestion = await suggestFields(this.suggestionRequest())
			} catch (error) {
				this.giveUp(error)
			}
		},

		/**
		 * The request for the record the document is assigned to.
		 *
		 * @return {object} The file and the record to suggest values for.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		suggestionRequest() {
			const record = this.target || this.object.assignedTo || {}
			return {
				fileId: this.object.file,
				register: record.register,
				schema: record.schema,
				objectId: record.id,
			}
		},

		/**
		 * Whether filling is on and the document has a file to read.
		 *
		 * @return {Promise<boolean>} True when a suggestion can be asked for.
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		async canSuggest() {
			const available = await fetchFieldFillStatus()
				.then((status) => status?.available === true, () => false)
			return available && Boolean(this.object.file)
		},

		/**
		 * Close the dialog, saying why unless the list offered it unasked.
		 *
		 * @param {object|null} error The failed request, or null when filling is off.
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		giveUp(error) {
			const quiet = this.offered && (!error || [409, 503].includes(error?.response?.status))
			if (!quiet) {
				showError(error?.response?.data?.error
					|| t('filinq', 'The fields could not be filled from the document.'))
			}
			this.$emit('close')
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
				this.error = this.decisionError(error)
			}
			this.saving = false
		},

		/**
		 * The words for a failed save.
		 *
		 * @param {object} error The failed request.
		 *
		 * @return {string} The server's reason, else a general one.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		decisionError(error) {
			return error?.response?.data?.error
				|| t('filinq', 'The decisions could not be saved.')
		},
	},
}
</script>
