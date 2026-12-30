<!--
  - SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
  -->

<!--
	Where one detected entity occurs: the section the EntitySearchDetail page
	mounts under its header. It reads GET api/entity-search/{uuid}, which checks
	the entity-search gate and writes the processing log, and shows the readable
	documents as a table, the unreadable ones only as a count and the other
	occurrences (register objects, e-mails) per kind.
-->
<template>
	<section
		class="entity-occurrences"
		:aria-label="t('filinq', 'Where this value occurs')">
		<NcLoadingIcon v-if="loading" />
		<NcNoteCard v-else-if="error" type="error">
			{{ error }}
		</NcNoteCard>
		<template v-else-if="detail">
			<p>
				{{
					t('filinq', '{type}. Occurrences: {count}', {
						type: detail.type,
						count: detail.occurrenceCount,
					})
				}}
			</p>
			<CnDataTable
				v-if="documentRows.length > 0"
				:columns="documentColumns"
				:rows="documentRows"
				rowKey="fileId"
				:tableLabel="t('filinq', 'Documents')"
				data-testid="entity-search-documents" />
			<p v-if="detail.noAccess > 0" data-testid="entity-search-no-access">
				{{
					t('filinq', 'Documents you have no access to: {count}', {
						count: detail.noAccess,
					})
				}}
			</p>
			<ul v-if="detail.other.length > 0">
				<li v-for="item in detail.other" :key="item.kind">
					{{ otherLabel(item.kind, item.count) }}
				</li>
			</ul>
		</template>
	</section>
</template>

<script>
import { CnDataTable } from '@conduction/nextcloud-vue'
import { translate as t } from '@nextcloud/l10n'
import { NcLoadingIcon, NcNoteCard } from '@nextcloud/vue'
import {
	documentRowsOf,
	entityDetail,
	otherLabel,
} from '../../services/entitySearch.js'

/**
 * @spec openspec/changes/declarative-pages-own-gap/specs/entity-search/spec.md#requirement-entity-search-is-manifest-configuration
 */
export default {
	name: 'EntityOccurrences',

	components: { CnDataTable, NcLoadingIcon, NcNoteCard },

	props: {
		/** The entity's uuid, the detail page's `@objectId`. */
		objectId: { type: String, default: '' },
	},

	data() {
		return { detail: null, error: '', loading: false }
	},

	computed: {
		/**
		 * @return {Array<object>} The occurrence table columns.
		 */
		documentColumns() {
			return [
				{ key: 'name', label: t('filinq', 'Document') },
				{ key: 'dossierName', label: t('filinq', 'Dossier') },
				{ key: 'anonymisationLabel', label: t('filinq', 'Anonymisation') },
				{ key: 'riskLevel', label: t('filinq', 'Risk') },
				{ key: 'confidence', label: t('filinq', 'Confidence') },
			]
		},

		/**
		 * @return {Array<object>} The readable documents as table rows.
		 */
		documentRows() {
			if (!this.detail) {
				return []
			}
			return documentRowsOf(this.detail)
		},
	},

	watch: {
		objectId: {
			immediate: true,
			handler() {
				this.load()
			},
		},
	},

	methods: {
		t,
		otherLabel,

		/**
		 * Read where the entity occurs.
		 *
		 * @return {Promise<void>}
		 */
		async load() {
			if (!this.objectId) {
				this.detail = null
				return
			}
			this.loading = true
			this.error = ''
			const result = await entityDetail(this.objectId)
			this.loading = false
			if (!result.ok) {
				this.detail = null
				this.error = result.error
				return
			}
			this.detail = result.data
		},
	},
}
</script>

<style scoped>
.entity-occurrences {
	display: flex;
	flex-direction: column;
	gap: calc(var(--default-grid-baseline) * 3);
}
</style>
