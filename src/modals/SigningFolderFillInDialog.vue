<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The "Fill in and sign" row action of the signing folder page: a document with
fields for this signer is signed on its own, through the field dialog. When the
document asks for a stronger identity, the step-up opens here.

@spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
-->

<template>
	<div>
		<FillInAndSignDialog
			v-if="!stepUp"
			:show="true"
			:requestId="entry.requestId"
			:signerId="entry.signerId"
			:documentName="entry.documentName"
			:fields="entry.fields"
			@close="$emit('close')"
			@signed="onSigned"
			@stepUp="stepUp = $event" />
		<SignerStepUpModal
			v-else
			:show="true"
			:requestId="stepUp.requestId"
			:signerId="stepUp.signerId"
			:requiredAssurance="stepUpLevel"
			@close="$emit('close')"
			@ready="$emit('close')" />
	</div>
</template>

<script>
import { emit } from '@nextcloud/event-bus'
import FillInAndSignDialog from './FillInAndSignDialog.vue'
import SignerStepUpModal from './SignerStepUpModal.vue'
import { stepUpHint } from '../services/signerStepUp.js'
import { folderRow } from '../services/signingFolderPass.js'

export default {
	name: 'SigningFolderFillInDialog',
	components: { FillInAndSignDialog, SignerStepUpModal },
	props: {
		/** The folder row the action was picked on. */
		object: { type: Object, default: () => ({}) },
	},

	emits: ['close'],
	data() {
		return { stepUp: null }
	},

	computed: {
		/**
		 * The row with every field the dialog reads present.
		 *
		 * @return {object} The row.
		 *
		 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
		 */
		entry() {
			return folderRow(this.object)
		},

		/**
		 * The assurance level the step-up asks for.
		 *
		 * @return {string} The level, substantial when the hint names none.
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		stepUpLevel() {
			return stepUpHint(this.stepUp)?.requiredAssurance ?? 'substantial'
		},
	},

	methods: {
		/**
		 * The document is signed: have the folder read its rows again and close.
		 *
		 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
		 */
		onSigned() {
			emit('cn:page:refresh', { source: 'signing-folder-fill-in' })
			this.$emit('close')
		},
	},
}
</script>
