<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="dossier-detail">
		<template v-if="dossierStore.dossier">
			<header class="dossier-header">
				<!--
					Rename. The page header names the dossier; this edits it in
					place, blur saves. The save is a FULL-payload update
					server-side, so renaming cannot null the bases or the
					review date the way a name-only PUT would.
				-->
				<div class="dossier-title">
					<input
						v-if="renaming"
						ref="titleInput"
						v-model="draftName"
						class="dossier-title-input"
						:aria-label="t('filinq', 'Dossier name')"
						@blur="commitRename"
						@keyup.enter="commitRename"
						@keyup.esc="cancelRename" />
					<NcButton
						v-else
						variant="tertiary"
						:disabled="transferred"
						@click="startRename">
						{{ t('filinq', 'Rename dossier') }}
					</NcButton>
				</div>

				<p
					v-if="dossierStore.dossier.description"
					class="dossier-description">
					{{ dossierStore.dossier.description }}
				</p>

				<LegalHoldBadge
					:objectId="dossierId"
					@held="underLegalHold = $event" />
				<MdtoPanel
					:objectId="dossierId"
					objectType="dossier"
					@transferred="transferred = $event" />
				<NcNoteCard v-if="folderWarning" type="warning">
					{{ folderWarning }}
				</NcNoteCard>
				<NcNoteCard v-if="dossierStore.error" type="error">
					{{ dossierStore.error }}
				</NcNoteCard>

				<div class="dossier-actions">
					<!--
						Only the transitions the declared lifecycle allows from
						the current status. Offering all five and letting the
						operator discover the rule by being refused is the
						alternative this avoids; OpenRegister still guards the
						write regardless of what is offered here.
					-->
					<NcButton
						v-for="target in offeredTransitions"
						:key="target"
						variant="secondary"
						:disabled="dossierStore.saving || transferred"
						@click="transition(target)">
						{{ transitionLabel(target) }}
					</NcButton>

					<NcButton
						variant="secondary"
						:disabled="generatingPdf"
						@click="generateGrondslagenPdf">
						<template #icon>
							<FilePdfBox :size="20" />
						</template>
						{{ t('filinq', 'Generate legal-bases PDF') }}
					</NcButton>

					<NcButton
						v-if="leafSidebarAvailable"
						variant="tertiary"
						@click="toggleLeafSidebar">
						{{ t('filinq', 'Linked apps') }}
					</NcButton>

					<NcButton variant="secondary" @click="startBatch">
						<template #icon>
							<EyeOffOutline :size="20" />
						</template>
						{{ t('filinq', 'Anonymise this dossier') }}
					</NcButton>

					<WizardEntryActions
						register="filinq"
						schema="dossier"
						:objectId="dossierId" />
				</div>
			</header>

			<section class="dossier-section">
				<h3>{{ t('filinq', 'Legal bases') }}</h3>
				<p v-if="!dossierStore.dossier.bases.length" class="dossier-muted">
					{{ t('filinq', 'No legal bases set for this dossier yet.') }}
				</p>
				<CnStatusBadge
					v-for="base in dossierStore.dossier.bases"
					:key="base.slug"
					:label="base.label"
					:colorMap="{
						[base.label]: base.known ? 'primary' : 'warning',
					}" />
				<p v-if="hasUnknownBase" class="dossier-muted">
					{{
						t(
							'filinq',
							'A legal basis shown in orange is not in the vocabulary. It is kept and shown rather than dropped.',
						)
					}}
				</p>
			</section>

			<section class="dossier-section dossier-documents">
				<div class="dossier-section-head">
					<h3>{{ t('filinq', 'Documents') }}</h3>
					<NcButton
						variant="secondary"
						:disabled="transferred"
						@click="addDocument">
						<template #icon>
							<Plus :size="20" />
						</template>
						{{ t('filinq', 'Add document') }}
					</NcButton>
				</div>

				<p
					v-if="!dossierStore.dossier.documents.length"
					class="dossier-muted">
					{{ t('filinq', 'This dossier holds no documents yet.') }}
				</p>

				<div v-else class="dossier-documents-split">
					<ul class="dossier-document-list">
						<li
							v-for="doc in dossierStore.dossier.documents"
							:key="doc.id"
							:class="{
								'is-selected':
									doc.id === dossierStore.selectedDocumentId,
								'is-missing': doc.missing,
							}">
							<!--
								Selecting a document swaps the viewer via store
								state, NOT a route push — the requirement is
								explicitly that switching causes no reload.
							-->
							<button
								class="dossier-document-button"
								:disabled="doc.missing"
								@click="dossierStore.selectDocument(doc.id)">
								<span class="dossier-document-name">
									{{
										doc.missing
											? t('filinq', 'Missing document')
											: doc.name
									}}
								</span>
								<CnStatusBadge
									v-if="doc.missing"
									:label="t('filinq', 'Unavailable')"
									:colorMap="{
										[t('filinq', 'Unavailable')]: 'error',
									}" />
								<CnStatusBadge
									v-else-if="doc.referenced"
									:label="t('filinq', 'Linked')"
									:colorMap="{
										[t('filinq', 'Linked')]: 'default',
									}" />
							</button>

							<NcActions>
								<template #icon>
									<DotsHorizontal :size="20" />
								</template>
								<NcActionButton
									closeAfterClick
									:disabled="underLegalHold || transferred"
									:title="removeTitle()"
									@click="confirmRemove(doc)">
									<template #icon>
										<Delete :size="20" />
									</template>
									{{ t('filinq', 'Remove from dossier') }}
								</NcActionButton>
							</NcActions>
						</li>
					</ul>

					<div class="dossier-viewer">
						<iframe
							v-if="viewerSrc"
							:src="viewerSrc"
							:title="t('filinq', 'Document preview')"
							class="dossier-viewer-frame" />
						<p v-else class="dossier-muted">
							{{ t('filinq', 'Select a document to preview it.') }}
						</p>
						<!-- The selected document's own notes: its Nextcloud file comments (work-document-notes D3). -->
						<CnNotesCard
							v-if="notesFileId"
							:key="notesFileId"
							class="dossier-viewer-notes"
							:fileId="notesFileId"
							data-testid="dossier-document-notes" />
					</div>
				</div>
			</section>

			<section class="dossier-section">
				<h3>{{ t('filinq', 'Anonymisation runs') }}</h3>
				<p
					v-if="!dossierStore.dossier.batchRuns.length"
					class="dossier-muted">
					{{
						t('filinq', 'No anonymisation has run on this dossier yet.')
					}}
				</p>
				<ul v-else class="dossier-run-list">
					<li v-for="run in dossierStore.dossier.batchRuns" :key="run.id">
						<CnStatusBadge
							:label="run.status"
							:colorMap="{ [run.status]: 'primary' }" />
						{{ n('filinq', '%n file', '%n files', run.fileCount) }}
					</li>
				</ul>
			</section>

			<section class="dossier-section">
				<h3>{{ t('filinq', 'Publication') }}</h3>
				<!--
					Presence-gated: hidden, not broken. Without the publication
					pipeline the section says the capability is absent rather
					than offering a publish action that would fail.
				-->
				<p class="dossier-muted">
					{{
						dossierStore.dossier.capabilities.publicationPipeline
							? t('filinq', 'This dossier has not been published yet.')
							: t(
									'filinq',
									'Publishing is not available on this instance. The Woo publication pipeline is not installed.',
								)
					}}
				</p>
			</section>
		</template>

		<CnConfirmDialog
			v-if="removeTarget"
			:dialogTitle="t('filinq', 'Remove document')"
			:message="removeMessage"
			:confirmLabel="t('filinq', 'Delete')"
			variant="error"
			@confirm="executeRemove"
			@close="removeTarget = null" />
	</div>
</template>

<script>
import {
	CnConfirmDialog,
	CnNotesCard,
	CnStatusBadge,
} from '@conduction/nextcloud-vue'
import axios from '@nextcloud/axios'
import { translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import {
	NcActionButton,
	NcActions,
	NcButton,
	NcNoteCard,
} from '@nextcloud/vue'
import Delete from 'vue-material-design-icons/Delete.vue'
import DotsHorizontal from 'vue-material-design-icons/DotsHorizontal.vue'
import EyeOffOutline from 'vue-material-design-icons/EyeOffOutline.vue'
import FilePdfBox from 'vue-material-design-icons/FilePdfBox.vue'
import Plus from 'vue-material-design-icons/Plus.vue'
import LegalHoldBadge from '../../components/LegalHoldBadge.vue'
import MdtoPanel from '../../components/MdtoPanel.vue'
import WizardEntryActions from '../../components/WizardEntryActions.vue'
import { recordLeafSidebarMixin } from '../../sidebars/recordSidebar.js'
import { dossierStore } from '../../store/store.js'
import { pointCompanionAt, releaseCompanion } from '../../utils/companionContext.js'

/**
 * Dossier workspace: the body of the Dossier detail page.
 *
 * The page (manifest `DossierDetail`, a detail page over
 * `GET api/dossiers/{id}`) draws the header, the status pill and the
 * not-found state; this section mounts in its body. It aggregates what the server already knows about one dossier — its documents
 * (home folder ∪ explicit references), legal bases, anonymisation runs and
 * publication state — and wires the dossier-level actions to the capabilities
 * that already exist. Nothing here reimplements batch, report or publication
 * logic; each action calls the endpoint that owns it.
 */
export default {
	name: 'DossierDetail',
	components: {
		CnNotesCard,
		CnStatusBadge,
		CnConfirmDialog,
		Delete,
		DotsHorizontal,
		EyeOffOutline,
		FilePdfBox,
		LegalHoldBadge,
		MdtoPanel,
		NcActionButton,
		NcActions,
		NcButton,
		NcNoteCard,
		Plus,
		WizardEntryActions,
	},

	// leaf-integrations: the registry's leaves (Files, Deck) for this dossier.
	mixins: [
		recordLeafSidebarMixin({
			schema: 'dossier',
			record: (vm) => vm.dossierStore.dossier,
			title: (dossier) => dossier.name,
		}),
	],

	inject: {
		cnAiContext: { from: 'cnAiContext', default: null },
		cnSectionContext: { from: 'cnSectionContext', default: null },
	},

	props: {
		/** The dossier the page shows: the route's id, passed in by the page (`@objectId`). */
		objectId: {
			type: String,
			default: '',
		},
	},

	data() {
		return {
			dossierStore,
			renaming: false,
			draftName: '',
			folderWarning: '',
			generatingPdf: false,
			removeTarget: null,
			removeMode: 'unlink',
			// e-discovery-legal-hold: set by LegalHoldBadge; removing (which can
			// trash a file) is switched off while the dossier is held.
			underLegalHold: false,
			// archiefwet-retention-engine: set by MdtoPanel; a dossier
			// transferred to the e-depot is read only, and OpenRegister
			// refuses every write to it with 409 OBJECT_TRANSFERRED.
			transferred: false,
		}
	},

	computed: {
		/**
		 * The dossier the workspace shows: the id the page passes in, else the route's.
		 *
		 * @return {string} The dossier id.
		 * @spec openspec/changes/declarative-pages-g1-2/specs/dossier-management-ui/spec.md#requirement-the-dossier-detail-is-a-declared-page-over-the-dossier-endpoint
		 */
		dossierId() {
			return this.objectId || this.$route.params.id
		},

		hasUnknownBase() {
			return (this.dossierStore.dossier?.bases || []).some((b) => !b.known)
		},

		/**
		 * The lifecycle transitions this instance can actually carry out.
		 *
		 * `published` is dropped when the Woo publication pipeline is absent.
		 * The section below already says publishing is unavailable here, and
		 * the button offered it anyway: pressing it moved the dossier to
		 * `published` without publishing anything, leaving a record that says
		 * a Woo request was answered when nothing left the instance. That is
		 * worse than a missing button, because the next reader has no way to
		 * tell the two apart.
		 *
		 * The server still guards every write. This only stops the UI
		 * offering one it knows means nothing here.
		 *
		 * @return {Array<string>} The targets to render a button for.
		 *
		 * @spec openspec/changes/archive/2026-11-25-dossier-management-ui/specs/dossier-management-ui/spec.md
		 */
		offeredTransitions() {
			const targets = this.dossierStore.dossier?.availableTransitions || []
			if (this.dossierStore.dossier?.capabilities?.publicationPipeline) {
				return targets
			}
			return targets.filter((target) => target !== 'published')
		},

		/**
		 * The file whose notes show under the viewer: the selected document.
		 *
		 * @return {string|null} The file id, or null when nothing is open.
		 * @spec openspec/changes/archive/2026-11-25-work-document-notes/specs/document-notes/spec.md#requirement-notes-sit-beside-the-document-on-filinqs-screens-req-wdn-002
		 */
		/**
		 * The dossier's home folder, which the AI companion scopes a question to.
		 *
		 * @return {number|null} The folder id, or null while none is known.
		 * @spec openspec/specs/companion-page-context/spec.md#requirement-the-companion-knows-the-document-or-folder-a-page-shows-req-ckod-001
		 */
		companionFolderId() {
			const dossier = this.dossierStore.dossier
			return dossier && dossier.folderId ? dossier.folderId : null
		},

		notesFileId() {
			const doc = this.dossierStore.selectedDocument
			if (!doc || doc.missing || !doc.id) {
				return null
			}
			return String(doc.id)
		},

		/**
		 * The preview URL for the open document.
		 *
		 * Nextcloud's canonical `/f/{fileId}` route, not a Filinq endpoint:
		 * this app ships no per-file preview route, and inventing a URL for one
		 * would give a viewer that 404s on every document while looking
		 * perfectly wired. `/f/` resolves under the caller's own ACLs, so a
		 * file the operator cannot read does not render here either.
		 *
		 * @return {string} The URL, or '' when nothing is open.
		 */
		viewerSrc() {
			const doc = this.dossierStore.selectedDocument
			if (!doc || doc.missing) {
				return ''
			}
			return generateUrl(`/f/${doc.id}`)
		},

		/**
		 * The removal confirmation, naming the actual consequence.
		 *
		 * Trashing a file and dropping a link are different operations behind
		 * one verb. A confirmation that reads the same for both is how an
		 * operator deletes a file they meant to unlink.
		 *
		 * @return {string} The message.
		 */
		removeMessage() {
			if (!this.removeTarget) {
				return ''
			}

			return this.removeMode === 'trash'
				? t(
						'filinq',
						'"{name}" lives in this dossier and no other dossier uses it. It will be moved to the trash, where you can still restore it.',
						{ name: this.removeTarget.name },
					)
				: t(
						'filinq',
						'"{name}" will be removed from this dossier only. The file itself is left untouched.',
						{ name: this.removeTarget.name },
					)
		},
	},

	watch: {
		/**
		 * Show the refreshed dossier in the page header (name, status pill)
		 * after a rename, a transition or a re-read, without a second fetch.
		 *
		 * @param {object|null} dossier The dossier the store now holds.
		 * @return {void}
		 * @spec openspec/changes/declarative-pages-g1-2/specs/dossier-management-ui/spec.md#requirement-the-dossier-detail-is-a-declared-page-over-the-dossier-endpoint
		 */
		'dossierStore.dossier': function(dossier) {
			if (dossier) {
				this.cnSectionContext?.setObject?.(dossier)
			}
		},

		companionFolderId: {
			immediate: true,
			/**
			 * Point the AI companion at this dossier's folder.
			 *
			 * @param {number|null} folderId The folder id.
			 * @return {void}
			 * @spec openspec/specs/companion-page-context/spec.md#requirement-the-companion-knows-the-document-or-folder-a-page-shows-req-ckod-001
			 */
			handler(folderId) {
				pointCompanionAt(this.cnAiContext, 'folder', folderId)
			},
		},
	},

	mounted() {
		this.dossierStore.fetchDossier(this.dossierId)
	},

	beforeUnmount() {
		releaseCompanion(this.cnAiContext)
	},

	methods: {
		t,
		n,


		transitionLabel(target) {
			const labels = {
				open: t('filinq', 'Reopen'),
				'in-review': t('filinq', 'Start review'),
				processed: t('filinq', 'Complete review'),
				published: t('filinq', 'Publish'),
				closed: t('filinq', 'Close'),
			}
			return labels[target] || target
		},

		/**
		 * Start renaming, unless the dossier was transferred to the e-depot.
		 *
		 * @return {void}
		 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-transfer-to-archive-state-for-permanent-records-req-ddare-006
		 */
		startRename() {
			if (this.transferred) {
				return
			}
			this.draftName = this.dossierStore.dossier.name
			this.renaming = true
			this.$nextTick(() => this.$refs.titleInput?.focus())
		},

		/**
		 * Why removing a document is switched off, or empty when it is not.
		 *
		 * @return {string} The reason, shown as the action's title.
		 * @spec openspec/changes/archive/2026-11-29-archiefwet-retention-engine/specs/archiefwet-retention-engine/spec.md#requirement-transfer-to-archive-state-for-permanent-records-req-ddare-006
		 */
		removeTitle() {
			if (this.transferred) {
				return t(
					'filinq',
					'This dossier was transferred to the e-depot and is read only.',
				)
			}
			if (this.underLegalHold) {
				return t('filinq', 'This dossier is under a legal hold.')
			}
			return ''
		},

		cancelRename() {
			this.renaming = false
		},

		async commitRename() {
			if (!this.renaming) {
				return
			}
			this.renaming = false

			const name = this.draftName.trim()
			if (name === '' || name === this.dossierStore.dossier.name) {
				return
			}

			const updated = await this.dossierStore.renameDossier(
				this.dossierId,
				name,
			)
			// The object rename always stands; the bound folder is best-effort
			// and reports rather than blocks, so the warning is surfaced here.
			this.folderWarning = updated?.folderWarning || ''
		},

		async transition(target) {
			await this.dossierStore.transitionDossier(this.dossierId, target)
		},

		async generateGrondslagenPdf() {
			this.generatingPdf = true
			try {
				await axios.post(
					generateUrl(
						`/apps/filinq/api/anonymization/dossier/${this.dossierId}/grondslagen-pdf`,
					),
				)
				await this.dossierStore.fetchDossier(this.dossierId)
			} finally {
				this.generatingPdf = false
			}
		},

		startBatch() {
			this.$router.push({ name: 'FolderAnonymization' })
		},

		addDocument() {
			// The picker lives on the folder-analysis surface, which already
			// owns upload and folder selection. Sending the operator there
			// rather than growing a second uploader here.
			this.$router.push({ name: 'FolderAnonymization' })
		},

		async confirmRemove(doc) {
			this.removeMode = await this.dossierStore.removalMode(
				this.dossierId,
				doc.id,
			)
			this.removeTarget = doc
		},

		async executeRemove() {
			const doc = this.removeTarget
			this.removeTarget = null
			await this.dossierStore.removeDocument(this.dossierId, doc.id)
		},
	},
}
</script>

<style scoped>
.dossier-detail {
	padding: 1rem;
}

.dossier-header {
	display: flex;
	flex-direction: column;
	gap: 0.5rem;
	margin-block-end: 1.5rem;
}

.dossier-title {
	display: flex;
	align-items: center;
	gap: 0.75rem;
}

.dossier-title h2 {
	margin: 0;
	cursor: text;
}

.dossier-title-input {
	font-size: 1.5rem;
	font-weight: bold;
	width: 100%;
	max-width: 32rem;
}

.dossier-description {
	color: var(--color-text-maxcontrast);
	margin: 0;
}

.dossier-actions {
	display: flex;
	flex-wrap: wrap;
	gap: 0.5rem;
	margin-block-start: 0.5rem;
}

.dossier-section {
	margin-block-end: 2rem;
}

.dossier-section-head {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 1rem;
}

.dossier-section h3 {
	margin-block: 0 0.5rem;
}

.dossier-documents-split {
	display: grid;
	grid-template-columns: minmax(14rem, 20rem) 1fr;
	gap: 1rem;
	align-items: start;
}

@media (max-width: 720px) {
	.dossier-documents-split {
		grid-template-columns: 1fr;
	}
}

.dossier-document-list,
.dossier-run-list {
	list-style: none;
	margin: 0;
	padding: 0;
	display: flex;
	flex-direction: column;
	gap: 0.25rem;
}

.dossier-document-list li {
	display: flex;
	align-items: center;
	gap: 0.25rem;
	border-radius: var(--border-radius);
}

.dossier-document-list li.is-selected {
	background-color: var(--color-primary-element-light);
}

.dossier-document-list li.is-missing {
	opacity: 0.7;
}

.dossier-document-button {
	flex: 1;
	display: flex;
	align-items: center;
	gap: 0.5rem;
	background: none;
	border: none;
	text-align: start;
	padding: 0.5rem;
	cursor: pointer;
	min-width: 0;
}

.dossier-document-button:disabled {
	cursor: not-allowed;
}

.dossier-document-name {
	overflow: hidden;
	text-overflow: ellipsis;
	white-space: nowrap;
}

.dossier-viewer {
	min-height: 24rem;
	border: 1px solid var(--color-border);
	border-radius: var(--border-radius);
	display: flex;
	flex-direction: column;
	align-items: center;
	justify-content: center;
}

.dossier-viewer-notes {
	align-self: stretch;
	border-top: 1px solid var(--color-border);
}

.dossier-viewer-frame {
	inline-size: 100%;
	block-size: 100%;
	min-height: 24rem;
	border: 0;
}

.dossier-muted {
	color: var(--color-text-maxcontrast);
}
</style>
