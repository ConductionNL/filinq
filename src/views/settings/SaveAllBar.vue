<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<!-- The Save button under each tab whose sections save together (General, Detection and anonymisation,
     Documents, Signing): one save for the whole page's settings, so a tab never loses another tab's edits. -->
<template>
	<div class="button-container">
		<NcButton
			variant="primary"
			:disabled="saving || loading"
			@click="$emit('save')">
			<template #icon>
				<NcLoadingIcon v-if="saving" :size="20" />
				<Plus v-else :size="20" />
			</template>
			{{ t('filinq', 'Save All Settings') }}
		</NcButton>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon } from '@nextcloud/vue'
import Plus from 'vue-material-design-icons/Plus.vue'

export default {
	name: 'SaveAllBar',
	components: { NcButton, NcLoadingIcon, Plus },
	props: {
		/** A save is running. */
		saving: {
			type: Boolean,
			default: false,
		},

		/** The page is still reading the stored settings: a save now would write defaults over them. */
		loading: {
			type: Boolean,
			default: false,
		},
	},

	emits: ['save'],
	methods: { t },
}
</script>

<style scoped>
.button-container {
	display: flex;
	justify-content: flex-end;
	margin-top: 16px;
	padding: 16px;
}
</style>
