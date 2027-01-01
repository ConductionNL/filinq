<!--
  SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  Add a scanner profile: the create dialog of the intake channels page, a
  registry modal (kind "modal") the manifest index page opens with Add
  (createModal). Profiles are instance settings declared as one list, so the
  dialog reads the current list, adds the new profile and declares the whole
  list again through the scan profile route; declaring is for administrators
  only, and a refusal stays in the dialog.

  @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
-->
<template>
	<CnDialog
		v-if="open"
		:name="t('filinq', 'Add scanner profile')"
		:open="open"
		size="normal"
		@update:open="onOpenChange">
		<form
			class="scan-profile-form"
			data-testid="scan-profile-form"
			@submit.prevent="add">
			<NcTextField
				v-model="form.label"
				:label="t('filinq', 'Name')"
				:error="Boolean(errors.label)"
				:helperText="errors.label ? t('filinq', 'Give the profile a name.') : ''" />
			<NcTextField
				v-model="form.watchedFolder"
				:label="t('filinq', 'Watched folder')"
				:error="Boolean(errors.watchedFolder)"
				:helperText="
					errors.watchedFolder
						? t('filinq', 'Name the folder the scanner writes to.')
						: ''
				" />
			<NcTextField
				v-model="form.resolution"
				type="number"
				:label="t('filinq', 'Resolution (dpi)')"
				:error="Boolean(errors.resolution)"
				:helperText="
					errors.resolution
						? t('filinq', 'Choose a resolution from 75 to 1200 dpi.')
						: ''
				" />
			<NcSelect
				v-model="form.colourMode"
				:inputLabel="t('filinq', 'Colour mode')"
				:options="colourOptions"
				:clearable="false"
				label="label"
				:reduce="(option) => option.id" />
			<NcSelect
				v-model="form.separatorMode"
				:inputLabel="t('filinq', 'Separator')"
				:options="separatorOptions"
				:clearable="false"
				label="label"
				:reduce="(option) => option.id" />
			<p v-if="formError" class="scan-profile-form__error" role="alert">
				{{ formError }}
			</p>
		</form>

		<template #actions>
			<NcButton :disabled="saving" @click="close">
				{{ t('filinq', 'Cancel') }}
			</NcButton>
			<NcButton
				variant="primary"
				:disabled="saving"
				data-testid="scan-profile-add"
				@click="add">
				{{ t('filinq', 'Add scanner profile') }}
			</NcButton>
		</template>
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { showSuccess } from '@nextcloud/dialogs'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcSelect, NcTextField } from '@nextcloud/vue'
import {
	declareScanProfiles,
	emptyProfileForm,
	profileFormErrors,
	withNewProfile,
} from '../services/scanProfiles.js'
import { listScanProfiles } from '../services/separatorSheets.js'

export default {
	name: 'ScanProfileModal',
	components: { CnDialog, NcButton, NcSelect, NcTextField },

	emits: ['close'],

	data() {
		return {
			open: true,
			saving: false,
			form: emptyProfileForm(),
			errors: {},
			formError: '',
		}
	},

	computed: {
		/**
		 * @return {Array<object>} The colour modes.
		 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
		 */
		colourOptions() {
			return [
				{ id: 'colour', label: t('filinq', 'Colour') },
				{ id: 'greyscale', label: t('filinq', 'Greyscale') },
				{ id: 'blackAndWhite', label: t('filinq', 'Black and white') },
			]
		},

		/**
		 * @return {Array<object>} The separator modes.
		 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
		 */
		separatorOptions() {
			return [
				{ id: 'qr', label: t('filinq', 'Separator sheet with QR code') },
				{ id: 'blankPage', label: t('filinq', 'Blank page') },
				{ id: 'none', label: t('filinq', 'None: one document per batch') },
			]
		},
	},

	methods: {
		t,

		/**
		 * Add the profile in the form to the declared list, then refresh the
		 * page and close; a refusal stays in the dialog.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
		 */
		async add() {
			this.errors = profileFormErrors(this.form)
			if (Object.keys(this.errors).length > 0) {
				return
			}
			this.saving = true
			this.formError = ''
			try {
				const current = await listScanProfiles()
				await declareScanProfiles(withNewProfile(current, this.form))
				showSuccess(t('filinq', 'Scanner profile added'))
				emit('cn:page:refresh', {})
				this.close()
			} catch (err) {
				this.formError =
					err?.response?.data?.error
					|| t('filinq', 'The scanner profile could not be added.')
			} finally {
				this.saving = false
			}
		},

		/**
		 * Close when the dialog closes itself.
		 *
		 * @param {boolean} now Whether it is open.
		 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
		 */
		onOpenChange(now) {
			if (!now) {
				this.close()
			}
		},

		/**
		 * Close the dialog.
		 *
		 * @spec openspec/changes/archive/2026-11-25-scan-intake-with-separator-sheets/tasks.md#task-4.2
		 */
		close() {
			this.open = false
			this.$emit('close')
		},
	},
}
</script>

<style scoped>
.scan-profile-form {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 2);
}

.scan-profile-form__error {
	color: var(--color-error-text);
}
</style>
