<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

@spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-5.2
-->

<template>
	<CnDialog
		:name="t('filinq', 'New erasure request')"
		:noClose="busy"
		size="normal"
		@closing="$emit('close')">
		<template #default>
			<div class="new-subject-erasure">
				<NcTextField
					v-model="subject"
					:label="t('filinq', 'Person to remove')"
					:required="true" />
				<NcTextArea
					v-model="identifiers"
					:label="
						t(
							'filinq',
							'Other ways the documents name this person, one per line (email address, phone number, other spellings)',
						)
					" />
				<NcTextField
					v-model="ground"
					:label="t('filinq', 'Legal ground')"
					:required="true" />
				<NcTextField
					v-model="dueAt"
					type="date"
					:label="
						t('filinq', 'Answer due (optional, default one month)')
					" />
				<NcNoteCard v-if="error" type="error">
					{{ error }}
				</NcNoteCard>
			</div>
		</template>
		<template #actions>
			<CnDialogActions
				:saving="busy"
				:canSubmit="complete"
				:confirmLabel="t('filinq', 'Record request')"
				@cancel="$emit('close')"
				@submit="onCreate" />
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog, CnDialogActions } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcNoteCard, NcTextArea, NcTextField } from '@nextcloud/vue'
import { createDialogSubmit } from '../mixins/createDialogSubmit.js'
import { createRequest, parseLines } from '../services/subjectErasures.js'

/**
 * Record an erasure request: the person, how the documents name them, and the
 * legal ground. Nothing is looked up or changed until the preview.
 *
 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-5.2
 */
export default {
	name: 'NewSubjectErasureDialog',
	components: { CnDialogActions, CnDialog, NcNoteCard, NcTextArea, NcTextField },
	mixins: [createDialogSubmit],

	emits: ['close', 'created'],

	data() {
		return {
			subject: '',
			identifiers: '',
			ground: '',
			dueAt: '',
			busy: false,
			error: '',
		}
	},

	computed: {
		/**
		 * Whether the person and the ground are filled in.
		 *
		 * @return {boolean}
		 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-5.2
		 */
		complete() {
			return this.subject.trim() !== '' && this.ground.trim() !== ''
		},
	},

	methods: {
		t,
		/**
		 * Record the request and hand it back.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-09-29-erase-a-person-while-the-records-stay/tasks.md#task-5.2
		 */
		onCreate() {
			return this.submitCreate(() =>
				createRequest({
					subject: this.subject.trim(),
					identifiers: parseLines(this.identifiers),
					ground: this.ground.trim(),
					dueAt: this.dueAt,
				}),
			)
		},
	},
}
</script>

<style scoped>
.new-subject-erasure {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline, 4px) * 2);
}
</style>
