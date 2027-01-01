<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The correction dialog the Classification suggestions page opens from a row:
it loads the dossiers a suggestion can be filed in, confirms the suggestion
with the person's corrections, refreshes the page and closes.

@spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
-->

<template>
	<ClassificationCorrectModal
		:record="object"
		:dossiers="dossiers"
		:busy="busy"
		@close="$emit('close')"
		@confirm="confirmCorrected" />
</template>

<script>
import { showError, showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import ClassificationCorrectModal from '../modals/ClassificationCorrectModal.vue'
import {
	confirm,
	confirmBody,
	dossierOptions,
} from '../services/classification.js'

/**
 * What a refused decision says.
 *
 * @param {number} status The HTTP status of the refusal.
 * @return {string} The message.
 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
 */
function refusalText(status) {
	return status === 409
		? t('filinq', 'Someone already decided this suggestion.')
		: t('filinq', 'The decision could not be saved. Try again.')
}

export default {
	name: 'ClassificationCorrectDialog',
	components: { ClassificationCorrectModal },

	props: {
		/** The suggestion row the dialog was opened for, as the index page passes it. */
		object: {
			type: Object,
			default: null,
		},
	},

	emits: ['close'],

	data() {
		return { dossiers: [], busy: false }
	},

	/**
	 * Load the dossiers a suggestion can be filed in.
	 *
	 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
	 */
	mounted() {
		dossierOptions().then((options) => {
			this.dossiers = options
		})
	},

	methods: {
		/**
		 * Confirm the suggestion with the person's corrections, then refresh.
		 *
		 * @param {object} choices From the correction pickers.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
		 */
		async confirmCorrected(choices) {
			this.busy = true
			const result = await confirm(
				this.object.fileId,
				confirmBody(this.object, choices),
			)
			this.busy = false
			if (!result.ok) {
				showError(refusalText(result.status))
				return
			}
			showSuccess(t('filinq', 'Confirmed with your corrections'))
			emit('cn:page:refresh', {})
			this.$emit('close')
		},
	},
}
</script>
