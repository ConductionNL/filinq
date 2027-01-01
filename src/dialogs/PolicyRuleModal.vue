<!--
  SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
  SPDX-License-Identifier: EUPL-1.2

  The create and edit dialog of a policy surface as a registry modal
  (kind "modal"): the manifest index pages of publish never and publish
  always open it for Add (createModal) and for a row's Edit action
  (type "open-modal", which passes the row as `object`). It saves through the
  surface's store, so the policy controller keeps its rights check, then asks
  the page to read its rows again and closes.
-->
<template>
	<PolicyRuleFormModal
		:surface="surface"
		:open="open"
		:editingRecord="editingRecord"
		:saving="saving"
		:formError="formError"
		@update:open="onOpenChange"
		@submit="onSubmit"
		@cancel="close" />
</template>

<script>
import { emit } from '@nextcloud/event-bus'
import PolicyRuleFormModal from './PolicyRuleFormModal.vue'
import { policyRuleEditingRecord } from '../constants/policyRuleForms.js'
import { recordId, saveErrorMessage } from '../mixins/recordIndexPage.js'
import { prohibitionStore, standingConsentStore } from '../store/store.js'

/**
 * The store and its create and update actions, per surface.
 *
 * @type {Record<string, object>}
 */
const SAVES = {
	prohibition: {
		store: prohibitionStore,
		create: 'createProhibition',
		update: 'updateProhibition',
	},
	standingConsent: {
		store: standingConsentStore,
		create: 'createStandingConsent',
		update: 'updateStandingConsent',
	},
}

export default {
	name: 'PolicyRuleModal',
	components: { PolicyRuleFormModal },

	props: {
		/** The policy surface this dialog edits: `prohibition` or `standingConsent`. */
		surface: {
			type: String,
			required: true,
			validator: (value) => value in SAVES,
		},

		/** The row to edit, as the index page passes it; none for a create. */
		object: {
			type: Object,
			default: null,
		},
	},

	emits: ['close'],

	data() {
		return {
			// Opened after mount, so the form fills itself from the record.
			open: false,
			saving: false,
			formError: '',
		}
	},

	computed: {
		/**
		 * The form values the dialog starts from, or null for a create.
		 *
		 * @return {object|null}
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		editingRecord() {
			return this.object ? policyRuleEditingRecord(this.surface, this.object) : null
		},
	},

	mounted() {
		this.open = true
	},

	methods: {
		/**
		 * Create or update the rule, then refresh the page and close; a
		 * refusal stays in the dialog as its error.
		 *
		 * @param {object} formData The submitted form.
		 * @return {Promise<void>}
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-rbac-must-govern-writes-to-both-policy-surfaces
		 */
		async onSubmit(formData) {
			this.saving = true
			this.formError = ''
			try {
				await this.save(formData)
				emit('cn:page:refresh', {})
				this.close()
			} catch (err) {
				this.formError = saveErrorMessage(err)
			} finally {
				this.saving = false
			}
		},

		/**
		 * Update the row the dialog was opened for, or create a rule.
		 *
		 * @param {object} formData The submitted form.
		 * @return {Promise<object>} The saved rule.
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-rbac-must-govern-writes-to-both-policy-surfaces
		 */
		save(formData) {
			const save = SAVES[this.surface]
			return this.object
				? save.store[save.update](recordId(this.object), formData)
				: save.store[save.create](formData)
		},

		/**
		 * Close when the form dialog closes itself.
		 *
		 * @param {boolean} now Whether it is open.
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		onOpenChange(now) {
			if (!now) {
				this.close()
			}
		},

		/**
		 * Close the dialog.
		 *
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		close() {
			this.open = false
			this.$emit('close')
		},
	},
}
</script>
