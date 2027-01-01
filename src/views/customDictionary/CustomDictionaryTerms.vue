<!--
	SPDX-License-Identifier: EUPL-1.2
	SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

	Term management for one custom dictionary (custom-dictionary-recognition,
	REQ-DDCDR-006), the section the CustomDictionaryDetail manifest page mounts:
	dictionary metadata (edited via the shared form dialog), a term table with
	add/remove, and CSV/newline import. The page draws the header, the back
	link and the not-found state.
-->
<template>
	<div class="custom-dictionary-terms">
		<div
			v-if="customDictionaryStore.canMaintain"
			class="custom-dictionary-terms__header-actions">
			<NcButton variant="secondary" @click="openEditDialog">
				{{ t('filinq', 'Edit') }}
			</NcButton>
		</div>

		<NcLoadingIcon
			v-if="customDictionaryStore.loading && !dictionary.label"
			:size="32" />

		<template v-else>
			<div class="custom-dictionary-terms__meta">
				<p
					v-if="dictionary.description"
					class="custom-dictionary-terms__description">
					{{ displayValue(dictionary.description) }}
				</p>
				<div class="custom-dictionary-terms__badges">
					<span
						class="custom-dictionary-terms__swatch"
						:style="{
							backgroundColor: dictionary.colour || '#0082C9',
						}" />
					<CnStatusBadge
						:label="matchModeLabel(dictionary.matchMode)"
						:colorMap="matchModeColorMap" />
					<CnStatusBadge
						:label="activeLabel(dictionary)"
						:colorMap="activeColorMap" />
					<span class="custom-dictionary-terms__term-count">
						{{
							n(
								'filinq',
								'{count} term',
								'{count} terms',
								terms.length,
								{ count: terms.length },
							)
						}}
					</span>
				</div>
			</div>

			<div class="custom-dictionary-terms__terms-panel">
				<div class="custom-dictionary-terms__terms-header">
					<h3>{{ t('filinq', 'Terms') }}</h3>
					<div
						v-if="customDictionaryStore.canMaintain"
						class="custom-dictionary-terms__terms-actions">
						<NcButton
							variant="secondary"
							@click="importDialogOpen = true">
							{{ t('filinq', 'Import…') }}
						</NcButton>
					</div>
				</div>

				<div
					v-if="customDictionaryStore.canMaintain"
					class="custom-dictionary-terms__add-term">
					<NcTextField
						v-model="newTermValue"
						:label="t('filinq', 'New term value')"
						:placeholder="t('filinq', 'e.g. Operatie Zilverreiger')"
						@keyup.enter="addTerm" />
					<NcTextField
						v-model="newTermLabel"
						:label="t('filinq', 'Display label (optional)')" />
					<NcButton
						variant="primary"
						:disabled="!newTermValue.trim() || addingTerm"
						@click="addTerm">
						{{ t('filinq', 'Add term') }}
					</NcButton>
				</div>

				<NcLoadingIcon
					v-if="customDictionaryStore.termsLoading"
					:size="24" />
				<NcEmptyContent
					v-else-if="!terms.length"
					:name="t('filinq', 'No terms yet')"
					:description="
						t(
							'filinq',
							'Add a term above, or import a CSV / newline list.',
						)
					" />
				<table v-else class="custom-dictionary-terms__terms-table">
					<thead>
						<tr>
							<th scope="col">{{ t('filinq', 'Value') }}</th>
							<th scope="col">{{ t('filinq', 'Label') }}</th>
							<th v-if="customDictionaryStore.canMaintain" scope="col">
								{{ t('filinq', 'Actions') }}
							</th>
						</tr>
					</thead>
					<tbody>
						<tr
							v-for="term in terms"
							:key="term['@self']?.id || term.id">
							<td>{{ term.value }}</td>
							<td>{{ displayValue(term.label, '-') }}</td>
							<td v-if="customDictionaryStore.canMaintain">
								<NcButton
									variant="tertiary"
									@click="removeTerm(term)">
									<template #icon>
										<Delete :size="20" />
									</template>
									{{ t('filinq', 'Remove') }}
								</NcButton>
							</td>
						</tr>
					</tbody>
				</table>
			</div>
		</template>

		<CustomDictionaryFormDialog
			v-if="editDialogOpen"
			:editingRecord="dictionary"
			:saving="savingMeta"
			:formError="metaError"
			@submit="onEditSubmit"
			@cancel="editDialogOpen = false" />

		<CustomDictionaryImportDialog
			v-if="importDialogOpen"
			:importing="importing"
			:importError="importError"
			:result="importResult"
			@submit="onImportSubmit"
			@cancel="closeImportDialog" />

		<!--
			Removal confirmation. Replaces window.confirm(): the removal below
			runs only from @confirm, so an explicit confirmation is still
			required before a term disappears.
		-->
		<CnConfirmDialog
			v-if="removeTarget"
			ref="confirmDialog"
			:dialogTitle="t('filinq', 'Remove term')"
			:message="removeMessage"
			:confirmLabel="t('filinq', 'Remove')"
			variant="error"
			@confirm="executeRemoveTerm($refs.confirmDialog)"
			@close="cancelRemoveTerm" />
	</div>
</template>

<script>
import { CnConfirmDialog, CnStatusBadge } from '@conduction/nextcloud-vue'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { NcButton, NcEmptyContent, NcLoadingIcon, NcTextField } from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import CustomDictionaryFormDialog from '../../dialogs/CustomDictionaryFormDialog.vue'
import CustomDictionaryImportDialog from '../../dialogs/CustomDictionaryImportDialog.vue'
import { customDictionaryBadges } from '../../mixins/customDictionaryBadges.js'
import { customDictionaryStore } from '../../store/store.js'
import { resolveI18nValue } from '../../utils/registerI18n.js'

export default {
	name: 'CustomDictionaryTerms',
	components: {
		NcButton,
		NcEmptyContent,
		NcLoadingIcon,
		NcTextField,
		CnStatusBadge,
		Delete,
		CustomDictionaryFormDialog,
		CustomDictionaryImportDialog,
		CnConfirmDialog,
	},

	mixins: [customDictionaryBadges],

	props: {
		/** The dictionary the page shows: the route's id, passed in by the page (`@objectId`). */
		objectId: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			customDictionaryStore,
			editDialogOpen: false,
			savingMeta: false,
			metaError: '',
			newTermValue: '',
			newTermLabel: '',
			addingTerm: false,
			importDialogOpen: false,
			importing: false,
			importError: '',
			removeTarget: null, // term awaiting removal confirmation, or null
		}
	},

	computed: {
		/**
		 * The dictionary this section manages: the page's `@objectId`, else the route's id.
		 *
		 * @return {string} The dictionary id.
		 * @spec openspec/changes/declarative-pages-g1-1/specs/custom-dictionary-recognition/spec.md
		 */
		dictionaryId() {
			return this.objectId || this.$route.params.id
		},

		dictionary() {
			return customDictionaryStore.dictionaryItem || {}
		},

		terms() {
			return customDictionaryStore.terms
		},

		/**
		 * Body text of the term-removal confirmation dialog.
		 *
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md
		 */
		removeMessage() {
			return t('filinq', 'Remove "{value}"?', {
				value: this.removeTarget?.value || '',
			})
		},

		importResult() {
			return customDictionaryStore.importResult
		},
	},

	async mounted() {
		customDictionaryStore.fetchCapabilities()
		await customDictionaryStore.fetchDictionary(this.dictionaryId)
		await customDictionaryStore.fetchTerms(this.dictionaryId)
	},

	beforeUnmount() {
		customDictionaryStore.clearDictionaryItem()
	},

	methods: {
		t,
		n,
		/**
		 * Resolve a register-i18n field (label/description) for display.
		 *
		 * @param {string|object|null} value    The raw field value.
		 * @param {string}             fallback Shown when nothing resolves.
		 * @return {string} The displayable string.
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md
		 */
		displayValue(value, fallback = '') {
			return resolveI18nValue(value, fallback)
		},

		openEditDialog() {
			this.metaError = ''
			this.editDialogOpen = true
		},

		/**
		 * Persist edited dictionary metadata through the organisation-gated
		 * management API.
		 *
		 * @param {object} formData Dialog form payload.
		 * @return {Promise<void>}
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md#requirement-organisation-gated-dictionary-and-term-management-api-req-ddcdr-004
		 */
		async onEditSubmit(formData) {
			this.savingMeta = true
			this.metaError = ''
			try {
				await customDictionaryStore.updateDictionary(
					this.dictionaryId,
					formData,
				)
				this.editDialogOpen = false
			} catch (err) {
				this.metaError =
					err.response?.data?.error
					|| err.message
					|| t('filinq', 'Save failed')
			} finally {
				this.savingMeta = false
			}
		},

		async addTerm() {
			const value = this.newTermValue.trim()
			if (!value) return
			this.addingTerm = true
			try {
				await customDictionaryStore.createTerm(this.dictionaryId, {
					value,
					label: this.newTermLabel.trim() || null,
				})
				this.newTermValue = ''
				this.newTermLabel = ''
			} catch (err) {
				console.error('Failed to add term:', err)
			} finally {
				this.addingTerm = false
			}
		},

		/**
		 * Ask for confirmation before removing a term.
		 *
		 * Opens the confirm dialog; nothing is removed here.
		 *
		 * @param {object} term - The term to remove.
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md
		 */
		removeTerm(term) {
			this.removeTarget = term
		},

		/**
		 * Dismiss the removal confirmation without removing anything.
		 *
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md
		 */
		cancelRemoveTerm() {
			this.removeTarget = null
		},

		/**
		 * Remove the confirmed term. Reachable only from the dialog's
		 *
		 * @confirm, so a term is never removed without an explicit
		 * confirmation. A failed removal puts the dialog back in its confirm
		 * state.
		 *
		 * @param {object} [dialog] The confirm dialog that asked.
		 * @return {Promise<void>}
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md
		 */
		async executeRemoveTerm(dialog) {
			const term = this.removeTarget
			if (!term) {
				return
			}
			const id = term['@self']?.id || term.id
			try {
				await customDictionaryStore.deleteTerm(this.dictionaryId, id)
				this.removeTarget = null
			} catch (err) {
				console.error('Failed to remove term:', err)
				dialog?.setResult(null)
			}
		},

		closeImportDialog() {
			this.importDialogOpen = false
			this.importError = ''
		},

		/**
		 * Import terms into this dictionary from a CSV upload or newline-
		 * separated list.
		 *
		 * @param {object} payload Import dialog payload.
		 * @return {Promise<void>}
		 * @spec openspec/specs/custom-dictionary-recognition/spec.md#requirement-csv-and-newline-term-import-req-ddcdr-005
		 */
		async onImportSubmit(payload) {
			this.importing = true
			this.importError = ''
			try {
				await customDictionaryStore.importTerms(this.dictionaryId, payload)
			} catch (err) {
				this.importError =
					err.response?.data?.error
					|| err.message
					|| t('filinq', 'Import failed')
			} finally {
				this.importing = false
			}
		},
	},
}
</script>

<style scoped>
.custom-dictionary-terms {
	padding: 16px;
}

.custom-dictionary-terms__header-actions {
	display: flex;
	justify-content: flex-end;
	gap: 8px;
	margin-bottom: 8px;
}

.custom-dictionary-terms__swatch {
	display: inline-block;
	width: 16px;
	height: 16px;
	border-radius: 50%;
	border: 1px solid var(--color-border);
}

.custom-dictionary-terms__meta {
	margin-bottom: 24px;
}

.custom-dictionary-terms__description {
	color: var(--color-text-maxcontrast);
	margin: 0 0 8px 0;
}

.custom-dictionary-terms__badges {
	display: flex;
	align-items: center;
	gap: 12px;
	flex-wrap: wrap;
}

.custom-dictionary-terms__term-count {
	color: var(--color-text-maxcontrast);
	font-size: 13px;
}

.custom-dictionary-terms__terms-header {
	display: flex;
	align-items: center;
	justify-content: space-between;
	margin-bottom: 12px;
}

.custom-dictionary-terms__add-term {
	display: flex;
	align-items: flex-end;
	gap: 8px;
	margin-bottom: 16px;
	flex-wrap: wrap;
}

.custom-dictionary-terms__terms-table {
	width: 100%;
	border-collapse: collapse;
}

.custom-dictionary-terms__terms-table th,
.custom-dictionary-terms__terms-table td {
	text-align: start;
	padding: 8px 12px;
	border-bottom: 1px solid var(--color-border);
}
</style>
