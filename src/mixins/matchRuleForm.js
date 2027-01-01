/*!
 * Mixin for the entity-policy form modal (publish always, publish never):
 * an NcDialog form whose record carries a list of match rules.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The modal gives its empty form as the method `blankForm`, returning a
 * fresh object with a `matchRules` array. The form is
 * reset from `editingRecord` each time `open` turns true.
 */

import { translate as t } from '@nextcloud/l10n'

export const matchRuleForm = {
	props: {
		open: { type: Boolean, required: true },
		editingRecord: { type: Object, default: null },
		saving: { type: Boolean, default: false },
		formError: { type: String, default: '' },
	},

	data() {
		return {
			form: this.blankForm(),
			matchTypeOptions: ['exact', 'normalized', 'bsn', 'kvk'],
		}
	},

	computed: {
		editing() {
			return this.editingRecord !== null
		},

		/**
		 * The props and listeners of the dialog's buttons (CnDialogActions).
		 *
		 * @return {{saving: boolean, canSubmit: boolean, confirmLabel: string, onCancel: () => void, onSubmit: () => void}} The button state and handlers.
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		formActions() {
			return {
				saving: this.saving,
				canSubmit: this.canSubmit,
				confirmLabel: this.editing
					? t('filinq', 'Save')
					: t('filinq', 'Create'),
				onCancel: this.onCancel,
				onSubmit: this.submit,
			}
		},

		/**
		 * Whether the form has at least one match rule and every rule has a
		 * type and a value.
		 *
		 * @return {boolean}
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		matchRulesComplete() {
			return (
				this.form.matchRules.length > 0
				&& this.form.matchRules.every((r) => r.type && r.value !== '')
			)
		},
	},

	watch: {
		open(now) {
			if (now) {
				this.resetForm()
			}
		},
	},

	methods: {
		/**
		 * Fill the form from `editingRecord`, copying its match rules, or
		 * empty it for a create. A modal may define `normaliseForm(form, blank)` to
		 * correct a stored value the form no longer offers.
		 *
		 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-three-separate-admin-surfaces-must-exist
		 */
		resetForm() {
			const blank = this.blankForm()
			if (this.editingRecord) {
				this.form = {
					...blank,
					...this.editingRecord,
					matchRules: Array.isArray(this.editingRecord.matchRules)
						? this.editingRecord.matchRules.map((r) => ({ ...r }))
						: [],
				}
			} else {
				this.form = blank
			}
			if (typeof this.normaliseForm === 'function') {
				this.form = this.normaliseForm(this.form, blank)
			}
		},

		addRule() {
			this.form.matchRules.push({ type: 'exact', value: '' })
		},

		removeRule(idx) {
			this.form.matchRules.splice(idx, 1)
		},

		submit() {
			this.$emit('submit', {
				...this.form,
				matchRules: this.form.matchRules.map((r) => ({ ...r })),
			})
		},

		onCancel() {
			this.$emit('update:open', false)
			this.$emit('cancel')
		},
	},
}
