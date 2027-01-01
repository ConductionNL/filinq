<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The Notes dialog the Intake page opens from a row with a file.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<IntakeNotesDialog :document="object" @close="$emit('close')" />
</template>

<script>
import IntakeNotesDialog from '../IntakeNotesDialog.vue'

export default {
	name: 'IntakeNotesRowDialog',
	components: { IntakeNotesDialog },

	props: {
		/** The intake document of the row. */
		object: {
			type: Object,
			required: true,
		},
	},

	emits: ['close'],
}
</script>
