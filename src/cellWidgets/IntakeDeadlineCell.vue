<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Deadline cell of the Intake page: the handling deadline as a date, with
the working days left as a badge and the reason for the deadline as title.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<span v-if="value" class="intake-deadline" :title="row.deadlineReason || ''">
		{{ day }}
		<CnStatusBadge
			:label="countdown"
			:colorMap="{ [countdown]: tone }"
			data-testid="intake-countdown" />
	</span>
	<span v-else>-</span>
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import { countdownLabel, countdownTone, localToday } from '../services/intakeDeadline.js'

export default {
	name: 'IntakeDeadlineCell',
	components: { CnStatusBadge },

	props: {
		/** The handling deadline, an ISO date. */
		value: {
			type: String,
			default: '',
		},

		/** The intake document of the row. */
		row: {
			type: Object,
			default: () => ({}),
		},
	},

	computed: {
		/**
		 * @return {string} The deadline as the reader writes a date.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		day() {
			const match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(this.value))
			if (!match) {
				return this.value
			}
			return new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3])).toLocaleDateString()
		},

		/**
		 * @return {string} The working days left, or how far past it is.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		countdown() {
			return countdownLabel(this.value, localToday())
		},

		/**
		 * @return {string} The badge colour for that countdown.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		tone() {
			return countdownTone(this.value, localToday())
		},
	},
}
</script>

<style scoped>
.intake-deadline {
	display: inline-flex;
	align-items: center;
	gap: 6px;
}
</style>
