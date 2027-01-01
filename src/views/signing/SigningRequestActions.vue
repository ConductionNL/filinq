<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="signing-request-actions">
		<NcLoadingIcon
			v-if="signingStore.loading && !signingStore.signingRequest"
			:size="44" />
		<template v-else-if="signingStore.signingRequest">
			<NcButton
				v-if="leafSidebarAvailable"
				variant="tertiary"
				@click="toggleLeafSidebar">
				{{ t('filinq', 'Linked apps') }}
			</NcButton>
			<SigningEnvelopePanel
				v-if="signingStore.signingRequest.envelopeRef"
				:envelopeId="signingStore.signingRequest.envelopeRef"
				@changed="reload" />
			<NcNoteCard v-if="stepUpDone && !signed" type="success">
				{{
					t(
						'filinq',
						'Your identity is confirmed. Sign now; the confirmation counts for 15 minutes.',
					)
				}}
				<NcButton
					variant="primary"
					:disabled="signingStore.loading"
					@click="signNow">
					{{ t('filinq', 'Sign now') }}
				</NcButton>
			</NcNoteCard>
			<NcNoteCard v-if="signed" type="success">
				{{ t('filinq', 'You signed this document.') }}
			</NcNoteCard>
			<SignerStepUpModal
				v-if="signingStore.stepUp"
				:show="true"
				:requestId="id"
				:signerId="returned.signerId"
				:requiredAssurance="signingStore.stepUp.requiredAssurance"
				@close="signingStore.stepUp = null"
				@ready="signNow" />
			<NcButton
				v-if="signingStore.signingRequest.documentFileId"
				variant="secondary"
				@click="openVerify">
				{{ t('filinq', 'Verify') }}
			</NcButton>
			<SigningEvidenceCard
				:requestId="id"
				:status="signingStore.signingRequest.status || ''" />
			<NcButton
				v-if="canWithdraw"
				variant="error"
				data-testid="signing-request-withdraw"
				:disabled="signingStore.loading"
				@click="confirmingWithdraw = true">
				{{ t('filinq', 'Withdraw request') }}
			</NcButton>
			<CancelSigningRequestDialog
				v-if="confirmingWithdraw"
				:busy="signingStore.loading"
				@cancel="confirmingWithdraw = false"
				@confirm="withdraw" />
			<NcNoteCard v-if="withdrawn" type="success">
				{{ t('filinq', 'The signing request was withdrawn.') }}
			</NcNoteCard>
			<NcNoteCard
				v-if="withdrawError"
				type="error"
				data-testid="signing-request-withdraw-error">
				{{ withdrawError }}
			</NcNoteCard>
		</template>
	</div>
</template>

<script>
import { getCurrentUser } from '@nextcloud/auth'
import { emit } from '@nextcloud/event-bus'
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import CancelSigningRequestDialog from '../../dialogs/CancelSigningRequestDialog.vue'
import SignerStepUpModal from '../../modals/SignerStepUpModal.vue'
import SigningEnvelopePanel from './SigningEnvelopePanel.vue'
import SigningEvidenceCard from './SigningEvidenceCard.vue'
import { stepUpReturn } from '../../services/signerStepUp.js'
import { recordLeafSidebarMixin } from '../../sidebars/recordSidebar.js'
import { useSigningStore } from '../../store/modules/signing.js'

/**
 * The states a signing request can still be withdrawn from.
 */
const OPEN_STATUSES = ['DRAFT', 'PENDING', 'IN_PROGRESS']

export default {
	name: 'SigningRequestActions',
	components: {
		CancelSigningRequestDialog,
		NcButton,
		NcLoadingIcon,
		NcNoteCard,
		SignerStepUpModal,
		SigningEnvelopePanel,
		SigningEvidenceCard,
	},

	// leaf-integrations: the registry's leaves (Mail, Calendar) for this request.
	mixins: [
		recordLeafSidebarMixin({
			schema: 'signingRequest',
			record: (vm) => vm.signingStore.signingRequest,
			title: (request) => request.documentName,
		}),
	],

	props: {
		/**
		 * The signing request the detail page shows, as the page's `@objectId`.
		 */
		objectId: { type: String, required: true },
	},

	/**
	 * Load the signing request the actions work on.
	 *
	 * @param {object} props The section's props, with the record id.
	 * @return {object} The signing store and the translate function.
	 * @spec openspec/changes/digital-signing-integration/tasks.md#8-3
	 */
	setup(props) {
		const signingStore = useSigningStore()
		signingStore.fetchSigningRequest(props.objectId)
		return { signingStore, t }
	},

	data() {
		return {
			signed: false,
			confirmingWithdraw: false,
			withdrawn: false,
			withdrawError: '',
		}
	},

	computed: {
		/**
		 * The signing request id the actions work on.
		 *
		 * @return {string} The page's record id.
		 *
		 * @spec openspec/changes/declarative-pages-g1-3/specs/digital-signing-integration/spec.md
		 */
		id() {
			return this.objectId
		},

		/**
		 * Whether the viewer may withdraw this request: only its creator, and
		 * only while it is still open. The server decides; this only hides a
		 * button that would be refused.
		 *
		 * @return {boolean} True for the creator of an open request.
		 *
		 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
		 */
		canWithdraw() {
			const request = this.signingStore.signingRequest || {}
			const uid = getCurrentUser()?.uid || ''
			return (
				uid !== ''
				&& request.initiatorUserId === uid
				&& OPEN_STATUSES.includes(String(request.status || '').toUpperCase())
			)
		},

		/**
		 * What the identity broker left in the query when it sent the signer back.
		 *
		 * @return {object} `{ status, signerId }`.
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		returned() {
			return stepUpReturn(this.$route?.query)
		},

		/**
		 * Did the signer come back from a confirmed step-up for a signer record.
		 *
		 * @return {boolean} True when the signature can be tried again.
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		stepUpDone() {
			return this.returned.status === 'done' && this.returned.signerId !== ''
		},
	},

	methods: {
		/**
		 * Try the signature again after a step-up (REQ-DDSIR-003). A refusal
		 * that still needs a stronger identity opens the step-up dialog.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		async signNow() {
			const result = await this.signingStore.signDocument(
				this.id,
				this.returned.signerId,
			)
			if (result) {
				this.signed = true
				await this.reload()
			}
		},

		/**
		 * Withdraw the request after the confirmation. A refusal shows the
		 * server's message, which names the creator; success reloads the
		 * request so its status reads cancelled.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
		 */
		async withdraw() {
			this.withdrawError = ''
			const done = await this.signingStore.cancelRequest(this.id)
			this.confirmingWithdraw = false
			if (done === false) {
				this.withdrawError = String(this.signingStore.error || '')
				return
			}
			this.withdrawn = true
			await this.reload()
		},

		/**
		 * Read the request again after an action changed it, and let the page
		 * read its header, recipients and audit trail again.
		 *
		 * @return {Promise<void>}
		 *
		 * @spec openspec/specs/bulk-signing-field-builder/spec.md#requirement-batch-and-envelope-surfaces-are-first-class-ui-req-ddbsf-005
		 */
		async reload() {
			await this.signingStore.fetchSigningRequest(this.id)
			emit('cn:page:refresh', {})
		},

		/**
		 * Navigate to the restored SignatureVerification page for this
		 * request's document file id.
		 *
		 * @spec openspec/changes/archive/2026-07-23-orphaned-surface-restoration/specs/orphaned-surface-restoration/spec.md#requirement-signing-authoring-and-verify-are-reachable-with-trust-actions-gated-req-ddosr-004
		 */
		openVerify() {
			this.$router.push({
				name: 'SignatureVerification',
				params: {
					fileId: String(this.signingStore.signingRequest.documentFileId),
				},
			})
		},
	},
}
</script>

<style scoped>
.signing-request-actions {
	display: flex;
	flex-direction: column;
	align-items: flex-start;
	gap: 12px;
	padding: 0 20px 20px;
}
</style>
