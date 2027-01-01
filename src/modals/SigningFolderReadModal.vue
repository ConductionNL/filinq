<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The "Read" row action of the signing folder page: opens the row's document
without leaving the folder.

@spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
-->

<template>
	<SigningFolderDocumentModal
		:show="true"
		:documentName="entry.documentName"
		:recordLabel="entry.caseLabel"
		:fileId="entry.documentFileId"
		@close="$emit('close')" />
</template>

<script>
import SigningFolderDocumentModal from './SigningFolderDocumentModal.vue'
import { folderRow } from '../services/signingFolderPass.js'

export default {
	name: 'SigningFolderReadModal',
	components: { SigningFolderDocumentModal },
	props: {
		/** The folder row the action was picked on. */
		object: { type: Object, default: () => ({}) },
	},

	emits: ['close'],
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
	},
}
</script>
