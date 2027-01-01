<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Acknowledged cell of the Intake page: whether the sender was told the
document arrived, as a badge, with the detail (the address, or why it was
refused) as its title.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<CnStatusBadge
		v-if="label"
		:label="label"
		:colorMap="colorMap"
		:title="detail"
		data-testid="intake-acknowledgement" />
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import {
	acknowledgementColorMap,
	acknowledgementDetail,
	acknowledgementLabel,
} from '../services/intakeAcknowledgement.js'

export default {
	name: 'IntakeAcknowledgementCell',
	components: { CnStatusBadge },

	props: {
		/** The row's acknowledgement block. */
		value: {
			type: Object,
			default: null,
		},
	},

	computed: {
		/**
		 * @return {string} The status in words, empty without one.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		label() {
			return acknowledgementLabel(this.value)
		},

		/**
		 * @return {object} The badge colour per label.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		colorMap() {
			return acknowledgementColorMap()
		},

		/**
		 * @return {string} The address it went to, or why it was refused.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		detail() {
			return acknowledgementDetail(this.value)
		},
	},
}
</script>
