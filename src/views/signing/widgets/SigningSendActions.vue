<!--
  - SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="signing-send-actions">
		<NcButton
			variant="secondary"
			:disabled="disabled || !answers.documentFileId || !answers.documentName"
			@click="bulkOpen = true">
			{{ t('filinq', 'Send to many from a list') }}
		</NcButton>
		<NcButton
			variant="secondary"
			:disabled="disabled || !signersAreComplete(signerRows)"
			@click="envelopeOpen = true">
			{{ t('filinq', 'Send several documents together') }}
		</NcButton>
		<BulkSendModal
			v-if="bulkOpen"
			:show="bulkOpen"
			:settings="bulk"
			@close="bulkOpen = false" />
		<SigningEnvelopeModal
			v-if="envelopeOpen"
			:show="envelopeOpen"
			:settings="envelope"
			@close="envelopeOpen = false" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import BulkSendModal from '../../../modals/BulkSendModal.vue'
import SigningEnvelopeModal from '../../../modals/SigningEnvelopeModal.vue'
import { signersAreComplete } from '../signerRows.js'
import { bulkSettings, envelopeSettings } from './signingAnswers.js'

/**
 * The two other ways to send, on the declared New Signing Request form page:
 * one document to many recipients from a list, and several documents to the
 * same signers as one envelope. Both take the form's answers as they stand.
 *
 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-envelopes-group-documents-into-one-ceremony-with-per-document-records-req-ddbsf-004
 */
export default {
	name: 'SigningSendActions',
	components: { BulkSendModal, NcButton, SigningEnvelopeModal },
	props: {
		/** The form's live answers. */
		answers: { type: Object, default: () => ({}) },
		/** True while the form submits. */
		disabled: { type: Boolean, default: false },
	},

	data() {
		return { bulkOpen: false, envelopeOpen: false }
	},

	computed: {
		/**
		 * The signer rows as they stand, always a list.
		 *
		 * @return {Array<object>}
		 *
		 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-envelopes-group-documents-into-one-ceremony-with-per-document-records-req-ddbsf-004
		 */
		signerRows() {
			return Array.isArray(this.answers.signers) ? this.answers.signers : []
		},

		/**
		 * The send-to-many dialog's settings, taken from the form's answers.
		 *
		 * @return {object}
		 *
		 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-envelopes-group-documents-into-one-ceremony-with-per-document-records-req-ddbsf-004
		 */
		bulk() {
			return bulkSettings(this.answers)
		},

		/**
		 * The envelope dialog's settings, taken from the form's answers.
		 *
		 * @return {object}
		 *
		 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-envelopes-group-documents-into-one-ceremony-with-per-document-records-req-ddbsf-004
		 */
		envelope() {
			return envelopeSettings(this.answers)
		},
	},

	methods: { t, signersAreComplete },
}
</script>

<style scoped>
.signing-send-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 8px;
}
</style>
