<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

@spec openspec/specs/document-validation-checks/spec.md
-->

<template>
	<CnDialog
		:open="show"
		:name="t('filinq', 'Document validation')"
		size="normal"
		@closing="$emit('close')">
		<div class="validation-result-modal">
			<NcLoadingIcon v-if="loading" :size="32" />
			<NcNoteCard v-else-if="error" type="error">
				{{ error }}
			</NcNoteCard>
			<ValidationFindingsPanel
				v-else
				:status="status"
				:findings="findings"
				@ocr="$emit('ocr', $event)"
				@removePassword="$emit('removePassword', $event)" />
		</div>
	</CnDialog>
</template>

<script>
// @nextcloud/vue v9 dropped the `dist/Components/Nc*.js` path layout in
// favour of an exports map; the old deep specifiers resolve to nothing.
import { CnDialog } from '@conduction/nextcloud-vue'
import { NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import ValidationFindingsPanel from '../components/ValidationFindingsPanel.vue'

export default {
	name: 'ValidationResultModal',
	components: { CnDialog, NcLoadingIcon, NcNoteCard, ValidationFindingsPanel },
	props: {
		show: { type: Boolean, default: false },
		loading: { type: Boolean, default: false },
		error: { type: String, default: '' },
		status: { type: String, default: '' },
		findings: { type: Array, default: () => [] },
	},
}
</script>

<style scoped>
.validation-result-modal {
	min-width: 320px;
}
</style>
