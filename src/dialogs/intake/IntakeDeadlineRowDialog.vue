<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Change deadline dialog the Intake page opens from a row: the new
deadline and the reason go to filinq's deadline route, the page refreshes.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<IntakeDeadlineDialog
		:document="object"
		:saving="saving"
		:error="error"
		@confirm="change"
		@cancel="$emit('close')" />
</template>

<script>
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import IntakeDeadlineDialog from '../IntakeDeadlineDialog.vue'
import { changeIntakeDeadline } from '../../services/intakeService.js'

export default {
	name: 'IntakeDeadlineRowDialog',
	components: { IntakeDeadlineDialog },

	props: {
		/** The intake document of the row. */
		object: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],

	data() {
		return { saving: false, error: '' }
	},

	methods: {
		/**
		 * Move the deadline.
		 *
		 * @param {{deadline: string, reason: string}} change The new deadline and why.
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		async change(change) {
			this.saving = true
			this.error = ''
			try {
				await changeIntakeDeadline(this.object.uuid, change.deadline, change.reason)
				emit('cn:page:refresh', {})
				this.$emit('close')
			} catch (error) {
				this.error = error?.response?.data?.error
					|| t('filinq', 'The deadline was not changed.')
			} finally {
				this.saving = false
			}
		},
	},
}
</script>
