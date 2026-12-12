<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

Correct a suggestion and confirm it in one step. The record keeps what the
classifier suggested beside what the person chose.

@spec openspec/changes/archive/2026-11-25-inbound-auto-classification/tasks.md#3-1
-->

<template>
	<CnDialog
		v-if="record"
		:name="t('filinq', 'Correct and confirm')"
		size="normal"
		@closing="$emit('close')">
		<div
			class="classification-correct"
			data-testid="classification-correct-modal">
			<p class="classification-correct__file">
				{{ record.fileName }}
			</p>
			<ClassificationChoices
				:record="record"
				:dossiers="dossiers"
				@change="choices = $event" />
		</div>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('filinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="busy"
				data-testid="classification-correct-confirm"
				@click="$emit('confirm', choices)">
				{{ t('filinq', 'Confirm') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton } from '@nextcloud/vue'
import ClassificationChoices from '../components/ClassificationChoices.vue'

export default {
	name: 'ClassificationCorrectModal',
	components: { ClassificationChoices, CnDialog, NcButton },

	props: {
		record: {
			type: Object,
			default: null,
		},

		dossiers: {
			type: Array,
			default: () => [],
		},

		busy: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['close', 'confirm'],

	data() {
		return { choices: {} }
	},

	methods: { t },
}
</script>

<style scoped>
.classification-correct__file {
	color: var(--color-text-maxcontrast);
	margin-block-end: 12px;
}
</style>
