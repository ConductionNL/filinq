<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

@spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md#requirement-office-files-are-accepted-as-first-class-templates-req-ddota-001
-->

<template>
	<CnDialog
		:name="t('filinq', 'Upload a Word template')"
		size="normal"
		@closing="$emit('close')">
		<form class="office-upload-modal" @submit.prevent="submit">
			<p class="office-upload-modal__help">
				{{
					t(
						'filinq',
						'A DOCX or ODT file with merge tags such as ${applicant.name}. Files with macros are refused.',
					)
				}}
			</p>
			<label class="office-upload-modal__label" for="office-upload-file">
				{{ t('filinq', 'File') }}
			</label>
			<input
				id="office-upload-file"
				type="file"
				accept=".docx,.odt"
				required
				@change="pick" />
			<NcTextField
				v-model="fields.name"
				:label="t('filinq', 'Name')"
				required />
			<NcTextField
				v-model="fields.namespace"
				:label="t('filinq', 'Namespace')"
				required />
			<NcTextField
				v-model="fields.category"
				:label="t('filinq', 'Category')" />
			<NcTextField
				v-model="fields.boundRegister"
				:label="t('filinq', 'Register to check the tags against')" />
			<NcTextField
				v-model="fields.boundSchema"
				:label="t('filinq', 'Schema to check the tags against')" />
			<NcNoteCard v-if="error" type="error">
				{{ error }}
			</NcNoteCard>
		</form>
		<template #actions>
			<NcButton @click="$emit('close')">
				{{ t('filinq', 'Cancel') }}
			</NcButton>
			<NcButton variant="primary" :disabled="!file || saving" @click="submit">
				{{ t('filinq', 'Upload') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard, NcTextField } from '@nextcloud/vue'
import { uploadOfficeTemplate } from '../services/officeTemplates.js'

export default {
	name: 'OfficeTemplateUploadModal',
	components: { CnDialog, NcButton, NcNoteCard, NcTextField },
	props: {
		namespace: { type: String, default: 'filinq' },
	},

	emits: ['close', 'created'],
	data() {
		return {
			file: null,
			fields: {
				name: '',
				namespace: this.namespace,
				category: '',
				boundRegister: '',
				boundSchema: '',
			},

			saving: false,
			error: '',
		}
	},

	methods: {
		t,
		/**
		 * pick.
		 *
		 * @param {Event} event The file input change event.
		 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
		 */
		pick(event) {
			this.file = (event.target.files && event.target.files[0]) || null
			if (this.file && this.fields.name === '') {
				this.fields.name = this.file.name.replace(/\.[^.]+$/, '')
			}
		},

		/**
		 * submit.
		 *
		 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
		 */
		async submit() {
			this.saving = true
			this.error = ''
			const result = await uploadOfficeTemplate(this.file, this.fields)
			this.saving = false
			if (!result.ok) {
				this.error =
					result.error || t('filinq', 'The file could not be uploaded.')
				return
			}
			this.$emit('created', result.data)
		},
	},
}
</script>

<style scoped>
.office-upload-modal {
	display: flex;
	flex-direction: column;
	gap: 12px;
}

.office-upload-modal__help {
	color: var(--color-text-maxcontrast);
}
</style>
