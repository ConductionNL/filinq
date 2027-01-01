<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

Routing per record type, opened from the Intake page's header: where a
document filed against a declared record type goes, and whether it waits
for acceptance.

@spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
-->

<template>
	<CnDialog :name="t('filinq', 'Routing per record type')" @closing="$emit('close')">
		<IntakeRoutingDeclaration />
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import IntakeRoutingDeclaration from '../../components/intake/IntakeRoutingDeclaration.vue'

export default {
	name: 'IntakeRoutingDialog',
	components: { CnDialog, IntakeRoutingDeclaration },
	emits: ['close'],
	methods: { t },
}
</script>
