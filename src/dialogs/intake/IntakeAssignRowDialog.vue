<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Assign dialog the Intake page opens from a row: the clerk picks the
record, filinq's assign route files the document there (it checks write
rights on both the intake schema and that record), the page refreshes, and
when field filling is available it offers to fill the record's fields.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<IntakeFieldFillRowDialog
		v-if="assignedTo"
		:object="object"
		:target="assignedTo"
		:offered="true"
		@close="$emit('close')" />
	<IntakeAssignDialog
		v-else
		:document="object"
		:saving="saving"
		:error="error"
		@confirm="assign"
		@cancel="$emit('close')" />
</template>

<script>
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import IntakeAssignDialog from '../IntakeAssignDialog.vue'
import IntakeFieldFillRowDialog from './IntakeFieldFillRowDialog.vue'
import { assignIntakeDocument } from '../../services/intakeService.js'

export default {
	name: 'IntakeAssignRowDialog',
	components: { IntakeAssignDialog, IntakeFieldFillRowDialog },

	props: {
		/** The intake document of the row. */
		object: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return { saving: false, error: '', assignedTo: null }
	},

	methods: {
		/**
		 * File the document on the chosen record.
		 *
		 * @param {object} target The record the clerk chose.
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		async assign(target) {
			this.saving = true
			this.error = ''
			try {
				await assignIntakeDocument(this.object.uuid, target)
				emit('cn:page:refresh', {})
				this.assignedTo = target
			} catch (error) {
				this.error = error?.response?.data?.error
					|| t('filinq', 'The assignment was refused.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
