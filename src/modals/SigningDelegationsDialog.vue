<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The "Delegations" header action of the signing folder page: the signer's
delegations (given and received) in a dialog, so the folder list keeps the
page's full height.

@spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
-->

<template>
	<CnDialog
		:open="true"
		:name="t('filinq', 'Delegations')"
		size="normal"
		@closing="$emit('close')">
		<SigningDelegations />
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import SigningDelegations from '../views/signing/SigningDelegations.vue'

export default {
	name: 'SigningDelegationsDialog',
	components: { CnDialog, SigningDelegations },
	emits: ['close'],
	methods: { t },
}
</script>
