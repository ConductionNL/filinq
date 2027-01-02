<!--
  - SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="signing-field-placement-field">
		<NcCheckboxRadioSwitch
			:modelValue="placing"
			type="switch"
			:disabled="disabled || !fileId"
			@update:modelValue="togglePlacing">
			{{ t('filinq', 'Place fields on the document') }}
		</NcCheckboxRadioSwitch>
		<FieldPlacementEditor
			v-if="placing && fileId"
			:modelValue="placements"
			:fileId="fileId"
			:signers="signerLabels"
			@update:modelValue="(next) => $emit('update:modelValue', next)" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcCheckboxRadioSwitch } from '@nextcloud/vue'
import FieldPlacementEditor from '../FieldPlacementEditor.vue'
import { dropSignerPlacements } from '../fieldPlacement.js'
import { removedRowIndex, signerLabels } from './signingAnswers.js'

/**
 * The fields to place on the chosen document, on the declared New Signing
 * Request form page. Off by default; turning it off sends no placements.
 * A removed signer takes its placements along.
 *
 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
 */
export default {
	name: 'SigningFieldPlacementField',
	components: { FieldPlacementEditor, NcCheckboxRadioSwitch },
	props: {
		/** The placements so far. */
		value: { type: Array, default: () => [] },
		/** The form's live answers: `documentFileId` and `signers`. */
		answers: { type: Object, default: () => ({}) },
		/** True while the form submits. */
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],
	data() {
		return { placing: false }
	},

	computed: {
		/**
		 * The chosen document's file id, or empty.
		 *
		 * @return {string|number}
		 *
		 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
		 */
		fileId() {
			return this.answers.documentFileId || ''
		},

		/**
		 * The placements so far, always a list.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
		 */
		placements() {
			return Array.isArray(this.value) ? this.value : []
		},

		/**
		 * A label per signer row, for the placement editor.
		 *
		 * @return {string[]}
		 *
		 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
		 */
		signerLabels() {
			return signerLabels(this.answers.signers)
		},
	},

	watch: {
		'answers.signers': function (next, previous) {
			const index = removedRowIndex(previous, next)
			if (index >= 0 && this.placements.length) {
				this.$emit(
					'update:modelValue',
					dropSignerPlacements(this.placements, index),
				)
			}
		},
	},

	methods: {
		t,
		/**
		 * Switch placing on or off; off sends no placements.
		 *
		 * @param {boolean} on Whether to place fields.
		 * @spec openspec/changes/archive/2026-09-30-bulk-signing-field-builder/tasks.md#task-3.3
		 */
		togglePlacing(on) {
			this.placing = on
			if (!on) {
				this.$emit('update:modelValue', [])
			}
		},
	},
}
</script>
