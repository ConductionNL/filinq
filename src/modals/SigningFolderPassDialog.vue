<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

The "Sign selected" bulk action of the signing folder page: signs the selected
documents in one pass and shows, per document, what happened. A document that
asks for a stronger identity offers the step-up from here.

@spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
-->

<template>
	<CnDialog
		:open="true"
		:name="t('filinq', 'Sign selected documents')"
		size="normal"
		@closing="$emit('close')">
		<div class="signing-folder-pass">
			<p v-if="outcomes.length === 0 && !failed">
				{{
					n(
						'filinq',
						'Sign the selected document in one pass?',
						'Sign the {count} selected documents in one pass?',
						selectedIds.length,
						{ count: selectedIds.length },
					)
				}}
			</p>
			<NcNoteCard v-if="failed" type="error">
				{{ t('filinq', 'The documents could not be signed. Try again later.') }}
			</NcNoteCard>
			<ul v-if="outcomes.length > 0" class="signing-folder-pass__results">
				<li v-for="outcome in outcomes" :key="outcome.requestId">
					<span v-if="outcome.kind === 'signed'">
						{{ t('filinq', 'Signed: {document}', { document: outcome.document }) }}
					</span>
					<span v-else-if="outcome.kind === 'accepted'">
						{{ t('filinq', 'Accepted: {document}', { document: outcome.document }) }}
					</span>
					<span v-else-if="outcome.kind === 'held' && outcome.reason === 'fields'">
						{{ t('filinq', 'Not signed: {document} has fields to fill in. Use Fill in and sign on its row.', { document: outcome.document }) }}
					</span>
					<span v-else-if="outcome.kind === 'held'">
						{{ t('filinq', 'Not signed: you accept {document} instead. Use Accept on its row.', { document: outcome.document }) }}
					</span>
					<span v-else>
						{{ t('filinq', 'Not signed: {reason}', { reason: outcome.reason }) }}
						<NcButton
							v-if="outcome.stepUp"
							variant="secondary"
							@click="stepUp = outcome">
							{{ t('filinq', 'Confirm my identity') }}
						</NcButton>
					</span>
				</li>
			</ul>
		</div>
		<template #actions>
			<NcButton variant="secondary" @click="$emit('close')">
				{{ outcomes.length > 0 ? t('filinq', 'Close') : t('filinq', 'Cancel') }}
			</NcButton>
			<NcButton
				v-if="outcomes.length === 0"
				variant="primary"
				:disabled="busy || selectedIds.length === 0"
				@click="sign">
				{{ t('filinq', 'Sign') }}
			</NcButton>
		</template>
		<SignerStepUpModal
			v-if="stepUp"
			:show="true"
			:requestId="stepUp.requestId"
			:signerId="stepUp.signerId"
			:requiredAssurance="stepUp.stepUp.requiredAssurance"
			@close="stepUp = null"
			@ready="stepUp = null" />
	</CnDialog>
</template>

<script>
import { CnDialog } from '@conduction/nextcloud-vue'
import { emit } from '@nextcloud/event-bus'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import SignerStepUpModal from './SignerStepUpModal.vue'
import { passOutcomes, splitSelection } from '../services/signingFolderPass.js'
import { useSigningStore } from '../store/modules/signing.js'

export default {
	name: 'SigningFolderPassDialog',
	components: { CnDialog, NcButton, NcNoteCard, SignerStepUpModal },
	props: {
		/** The signing requests selected on the folder page (the rows' `requestId`). */
		selectedIds: { type: Array, default: () => [] },
	},

	emits: ['close'],

	data() {
		return { outcomes: [], busy: false, failed: false, stepUp: null }
	},

	methods: {
		t,
		n,

		/**
		 * Sign the selection in one pass, show each document's outcome and
		 * have the folder page read its rows again. Documents with fields and
		 * accept-only documents are held back with the reason, as the old
		 * folder kept them out of the selection.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-10-09-signing-folder-across-cases/specs/document-signing/spec.md
		 */
		async sign() {
			this.busy = true
			this.failed = false
			const store = useSigningStore()
			const folder = await store.fetchSigningFolder(500, 0)
			const { signable, heldBack } = splitSelection(this.selectedIds, folder?.entries ?? [])
			let signed = []
			if (signable.length > 0) {
				const response = await store.signFolderSelection(signable)
				if (response === null) {
					this.busy = false
					this.failed = true
					return
				}
				signed = passOutcomes(response)
			}
			this.busy = false
			this.outcomes = [...signed, ...heldBack]
			emit('cn:page:refresh', { source: 'signing-folder-pass' })
		},
	},
}
</script>

<style scoped>
.signing-folder-pass__results {
	display: flex;
	flex-direction: column;
	gap: 8px;
}
</style>
