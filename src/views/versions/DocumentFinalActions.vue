<!--
SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
SPDX-License-Identifier: EUPL-1.2

@spec openspec/specs/document-versions/spec.md

The final-document notes and controls of the Versions page: finalise,
issue a correction and unfreeze, each behind a reason dialog. Mounted as
the page's actionsComponent, beside the manifest-declared version list.
-->

<template>
	<div class="document-final-actions">
		<NcNoteCard
			v-if="finalState.final"
			type="warning"
			data-testid="document-final">
			{{ finalSentence }}
		</NcNoteCard>

		<NcNoteCard
			v-if="unfrozenSentence"
			type="error"
			data-testid="document-unfrozen">
			{{ unfrozenSentence }}
		</NcNoteCard>

		<NcNoteCard
			v-if="checksumWarning"
			type="error"
			data-testid="document-checksum-mismatch">
			{{ checksumWarning }}
		</NcNoteCard>

		<div class="document-final-actions__buttons">
			<NcButton
				v-if="fileId > 0 && !finalState.final"
				variant="secondary"
				data-testid="document-finalise"
				@click="prompt = 'finalise'">
				{{ t('filinq', 'Make final') }}
			</NcButton>
			<NcButton
				v-if="finalState.final"
				variant="primary"
				data-testid="document-correct"
				@click="prompt = 'correct'">
				{{ t('filinq', 'Issue a correction') }}
			</NcButton>
			<NcButton
				v-if="finalState.final && finalState.mayUnfreeze"
				variant="tertiary"
				data-testid="document-unfreeze"
				@click="prompt = 'unfreeze'">
				{{ t('filinq', 'Unfreeze') }}
			</NcButton>
		</div>

		<NcNoteCard v-if="error" type="error">
			{{ error }}
		</NcNoteCard>

		<FinalDocumentReasonDialog
			v-if="prompt"
			:name="promptCopy.name"
			:explanation="promptCopy.explanation"
			:placeholder="promptCopy.placeholder"
			:confirmLabel="promptCopy.confirmLabel"
			@confirm="submitPrompt"
			@cancel="prompt = ''" />
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcButton, NcNoteCard } from '@nextcloud/vue'
import FinalDocumentReasonDialog from '../../dialogs/FinalDocumentReasonDialog.vue'
import {
	correctDocument,
	finaliseDocument,
	readFinalState,
	unfreezeDocument,
} from '../../services/finalDocumentService.js'

/**
 * The reason dialog's copy when it issues a correction.
 *
 * @return {object} The dialog's title, explanation, placeholder and button label.
 */
function correctionCopy() {
	return {
		name: t('filinq', 'Issue a correction'),
		explanation: t(
			'filinq',
			'The final version stays readable and stays final. The correction is a new document that says which version it supersedes.',
		),

		placeholder: t('filinq', 'What does this correction change?'),
		confirmLabel: t('filinq', 'Issue a correction'),
	}
}

/**
 * The reason dialog's copy when it unfreezes the document.
 *
 * @return {object} The dialog's title, explanation, placeholder and button label.
 */
function unfreezeCopy() {
	return {
		name: t('filinq', 'Unfreeze this document'),
		explanation: t(
			'filinq',
			'The document becomes editable again, and it carries a permanent mark that it was unfrozen. Your name, the moment and this reason stay on the record.',
		),

		placeholder: t('filinq', 'Why are you unfreezing this document?'),

		confirmLabel: t('filinq', 'Unfreeze'),
	}
}

/**
 * The reason dialog's copy when it makes the document final, the default.
 *
 * @return {object} The dialog's title, explanation, placeholder and button label.
 */
function finaliseCopy() {
	return {
		name: t('filinq', 'Make this document final'),
		explanation: t(
			'filinq',
			'A final document refuses every edit, and there is no way back. Correct it later by issuing a correction.',
		),

		placeholder: t('filinq', 'What makes this document final?'),
		confirmLabel: t('filinq', 'Make final'),
	}
}

/**
 * The reason dialog's copy per dialog; any other dialog shows the finalise copy.
 */
const PROMPT_COPY = new Map([
	['correct', correctionCopy],
	['unfreeze', unfreezeCopy],
])

/**
 * Make the panel's document final.
 *
 * @param {object} vm The versions panel.
 * @param {string} reason Why, as the user wrote it.
 * @return {Promise<void>}
 */
async function finaliseFrom(vm, reason) {
	await finaliseDocument(vm.fileId, reason)
}

/**
 * Issue a correction of the panel's document and announce it.
 *
 * @param {object} vm The versions panel.
 * @param {string} reason What the correction changes, as the user wrote it.
 * @return {Promise<void>}
 */
async function correctFrom(vm, reason) {
	const correction = await correctDocument(vm.fileId, reason)
	vm.$emit('corrected', correction)
}

/**
 * Unfreeze the panel's document.
 *
 * @param {object} vm The versions panel.
 * @param {string} reason Why, as the user wrote it.
 * @return {Promise<void>}
 */
async function unfreezeFrom(vm, reason) {
	await unfreezeDocument(vm.fileId, reason)
}

/**
 * What submitting each reason dialog carries out on the panel's document.
 */
const PROMPT_ACTIONS = new Map([
	['finalise', finaliseFrom],
	['correct', correctFrom],
	['unfreeze', unfreezeFrom],
])

export default {
	name: 'DocumentFinalActions',
	components: {
		NcButton,
		NcNoteCard,
		FinalDocumentReasonDialog,
	},

	props: {
		// Optional preselected document (else read from ?fileId=).
		initialFileId: { type: [String, Number], default: '' },
	},

	emits: ['corrected'],

	data() {
		return {
			fileId: Number(
				this.initialFileId || (this.$route && this.$route.query.fileId) || 0,
			),

			error: '',

			finalState: {
				final: false,
				version: null,
				checksum: null,
				mayUnfreeze: false,
			},

			prompt: '',
		}
	},

	computed: {
		/**
		 * The sentence shown on a final document, naming who made it final and when.
		 *
		 * @return {string} The sentence, or an empty string when the document is not final.
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		finalSentence() {
			const version = this.finalState.version
			if (!this.finalState.final || !version) {
				return ''
			}

			const who =
				version.finalisedByName
				|| version.finalisedBy
				|| t('filinq', 'someone whose name was not recorded')
			const when = this.formatMoment(version.finalisedAt)
			const opening = t(
				'filinq',
				'This document is final. {who} made it final on {when}.',
				{ who, when },
			)

			if (version.finalReason) {
				return `${opening} ${t('filinq', 'Reason: {reason}', { reason: version.finalReason })}`
			}

			return opening
		},

		/**
		 * The mark left by an unfreeze, which stays on the document for good.
		 *
		 * @return {string} The sentence, or an empty string when it was never unfrozen.
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		unfrozenSentence() {
			const version = this.finalState.version
			if (!version || !version.unfrozen) {
				return ''
			}

			return t(
				'filinq',
				'This document was unfrozen by {who} on {when}. Reason: {reason}',
				{
					who: version.unfrozenBy || t('filinq', 'an administrator'),
					when: this.formatMoment(version.unfrozenAt),
					reason: version.unfrozenReason || t('filinq', 'none recorded'),
				},
			)
		},

		/**
		 * The warning shown when a final document's file changed on the storage.
		 *
		 * @return {string} The warning, or an empty string when the bytes still match.
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		checksumWarning() {
			const checksum = this.finalState.checksum
			if (!checksum || checksum.matches !== false) {
				return ''
			}

			return (
				checksum.message
				|| t(
					'filinq',
					'The file behind this final version has changed on the storage.',
				)
			)
		},

		/**
		 * The copy for whichever reason dialog is open.
		 *
		 * @return {object} The dialog's title, explanation, placeholder and button label.
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		promptCopy() {
			return (PROMPT_COPY.get(this.prompt) ?? finaliseCopy)()
		},
	},

	mounted() {
		if (this.fileId > 0) {
			this.loadFinalState()
		}
	},

	methods: {
		t,
		/**
		 * Read the final state of the current document.
		 *
		 * A document that was never finalised has no record, which is not an
		 * error: the panel simply offers to make it final.
		 *
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		async loadFinalState() {
			try {
				this.finalState = await readFinalState(this.fileId)
			} catch {
				// A document nobody ever finalised has no record, and that is
				// not an error: the panel simply offers to make it final.
				this.finalState = {
					final: false,
					version: null,
					checksum: null,
					mayUnfreeze: false,
				}
			}
		},

		/**
		 * Carry out whichever reason dialog was confirmed.
		 *
		 * @param {string} reason The reason the user typed.
		 * @return {Promise<void>}
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		async submitPrompt(reason) {
			const action = this.prompt
			this.prompt = ''
			this.error = ''

			try {
				await PROMPT_ACTIONS.get(action)?.(this, reason)
				await this.loadFinalState()
			} catch (e) {
				this.error =
					e?.response?.data?.error
					|| t('filinq', 'Could not carry that out')
			}
		},

		/**
		 * Format a stored ISO 8601 moment for display.
		 *
		 * @param {string} value The stored moment.
		 * @return {string} The formatted moment, or an empty string.
		 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
		 */
		formatMoment(value) {
			if (!value) {
				return t('filinq', 'a moment that was not recorded')
			}

			const parsed = new Date(value)
			if (Number.isNaN(parsed.getTime())) {
				return value
			}

			return parsed.toLocaleString()
		},

	},
}
</script>

<style scoped>
.document-final-actions {
	padding: var(--default-grid-baseline, 16px);
}

.document-final-actions__buttons {
	display: flex;
	flex-wrap: wrap;
	gap: var(--default-grid-baseline, 8px);
	margin-block: var(--default-grid-baseline, 8px);
}
</style>
