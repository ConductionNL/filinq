<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Duplicate cell of the Intake page: a badge on a document whose file
arrived before, naming the earlier document in its title.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<CnStatusBadge
		v-if="value"
		:label="label"
		:colorMap="{ [label]: 'warning' }"
		:title="title"
		data-testid="intake-duplicate-badge" />
</template>

<script>
import { CnStatusBadge } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'

export default {
	name: 'IntakeDuplicateCell',
	components: { CnStatusBadge },

	props: {
		/** The uuid of the earlier document with the same file. */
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
		 * @return {string} The badge text.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		label() {
			return t('filinq', 'Possible duplicate')
		},

		/**
		 * @return {string} Which document arrived first.
		 *
		 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
		 */
		title() {
			return t('filinq', 'The same file arrived before as "{subject}"', {
				subject: this.row.duplicateOfSubject || this.value,
			})
		},
	},
}
</script>
