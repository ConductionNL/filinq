<!--
  - SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
  - SPDX-License-Identifier: EUPL-1.2
-->
<template>
	<div class="signing-assurance-field">
		<NcSelect
			:modelValue="value || allowed[0]"
			:inputLabel="t('filinq', 'Identity check for signers')"
			:options="options"
			:clearable="false"
			:disabled="disabled"
			label="label"
			:reduce="(option) => option.id"
			@update:modelValue="(next) => $emit('update:modelValue', next)" />
		<p class="signing-assurance-field__hint">
			{{ hint }}
		</p>
	</div>
</template>

<script>
import { translate as t } from '@nextcloud/l10n'
import { NcSelect } from '@nextcloud/vue'
import {
	assuranceFloor,
	assuranceLevelsFrom,
} from '../../../services/signerStepUp.js'

/**
 * The identity level signers must reach, on the declared New Signing Request
 * form page: only the levels the chosen signature level allows, raised to the
 * floor when a stronger signature level is picked.
 *
 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
 */
export default {
	name: 'SigningAssuranceField',
	components: { NcSelect },
	props: {
		/** The chosen identity level. */
		value: { type: String, default: '' },
		/** The form's live answers; `signatureLevel` sets the floor. */
		answers: { type: Object, default: () => ({}) },
		/** True while the form submits. */
		disabled: { type: Boolean, default: false },
	},

	emits: ['update:modelValue'],
	computed: {
		/**
		 * The chosen signature level, SES when none is chosen yet.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		level() {
			return this.answers.signatureLevel || 'SES'
		},

		/**
		 * The identity levels this signature level allows, lowest first.
		 *
		 * @return {string[]}
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		allowed() {
			return assuranceLevelsFrom(this.level)
		},

		/**
		 * The allowed identity levels as select options with their labels.
		 *
		 * @return {Array<{id: string, label: string}>}
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		options() {
			const labels = {
				low: t('filinq', 'Low: a Nextcloud login is enough'),
				substantial: t(
					'filinq',
					'Substantial: DigiD Midden, eHerkenning EH3 or iDIN',
				),

				high: t('filinq', 'High: DigiD Hoog or eHerkenning EH4'),
			}
			return this.allowed.map((id) => ({ id, label: labels[id] }))
		},

		/**
		 * The line under the select naming the floor this signature level needs.
		 *
		 * @return {string}
		 *
		 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
		 */
		hint() {
			return t(
				'filinq',
				'{level} needs at least {floor}. Signers below it confirm their identity before they sign.',
				{ level: this.level, floor: t('filinq', assuranceFloor(this.level)) },
			)
		},
	},

	watch: {
		allowed: {
			immediate: true,
			/**
			 * Move the choice to the lowest allowed level when the current one no longer is.
			 *
			 * @param {string[]} allowed The levels now allowed.
			 *
			 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
			 */
			handler(allowed) {
				if (!allowed.includes(this.value)) {
					this.$emit('update:modelValue', allowed[0])
				}
			},
		},
	},

	methods: { t },
}
</script>

<style scoped>
.signing-assurance-field__hint {
	color: var(--color-text-maxcontrast);
	margin-block-start: 4px;
}
</style>
