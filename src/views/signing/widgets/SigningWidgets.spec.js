/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The widget fields of the declared New Signing Request form page
 * (filinq#3508): they read the form's live answers and write their value.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */

import { createApp, h, nextTick, reactive } from 'vue'

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) =>
		vars ? text + ' ' + JSON.stringify(vars) : text,
}))
jest.mock('@nextcloud/vue', () => {
	const { h: render } = require('vue')
	return {
		NcSelect: {
			props: ['modelValue', 'options', 'disabled'],
			render() {
				return render('select', {
					class: 'nc-select',
					'data-options': this.options.map((o) => o.id).join(','),
					'data-value': this.modelValue,
				})
			},
		},
		NcCheckboxRadioSwitch: {
			props: ['modelValue', 'disabled'],
			emits: ['update:modelValue'],
			render() {
				return render('input', {
					class: 'nc-switch',
					type: 'checkbox',
					disabled: this.disabled,
					onClick: () => this.$emit('update:modelValue', !this.modelValue),
				})
			},
		},
		NcButton: {
			props: ['disabled'],
			emits: ['click'],
			render() {
				return render('button', { class: 'nc-button', disabled: this.disabled, onClick: () => this.$emit('click') }, this.$slots.default?.())
			},
		},
	}
})
jest.mock('../FieldPlacementEditor.vue', () => ({
	props: ['modelValue', 'fileId', 'signers'],
	render() {
		return require('vue').h('div', { class: 'placement-editor', 'data-signers': this.signers.join(',') })
	},
}))
jest.mock('../../../modals/BulkSendModal.vue', () => ({ render: () => null }))
jest.mock('../../../modals/SigningEnvelopeModal.vue', () => ({ render: () => null }))

const SigningAssuranceField = require('./SigningAssuranceField.vue').default
const SigningFieldPlacementField = require('./SigningFieldPlacementField.vue').default
const SigningSendActions = require('./SigningSendActions.vue').default

/**
 * Mount a widget with reactive props and record its emitted values.
 *
 * @param {object} component The widget.
 * @param {object} initial The initial props.
 * @return {{el: HTMLElement, props: object, emitted: Array}}
 */
function mountWidget(component, initial) {
	const props = reactive({ ...initial })
	const emitted = []
	const el = document.createElement('div')
	createApp({
		render: () => h(component, { ...props, 'onUpdate:modelValue': (v) => emitted.push(v) }),
	}).mount(el)
	return { el, props, emitted }
}

describe('SigningAssuranceField', () => {
	it('offers only the levels the signature level allows, and raises a value below its floor', async () => {
		const w = mountWidget(SigningAssuranceField, { value: 'low', answers: { signatureLevel: 'SES' } })
		expect(w.el.querySelector('.nc-select').dataset.options).toBe('low,substantial,high')
		expect(w.emitted).toEqual([])
		w.props.answers = { signatureLevel: 'QES' }
		await nextTick()
		expect(w.el.querySelector('.nc-select').dataset.options).toBe('high')
		expect(w.emitted).toEqual(['high'])
	})
})

describe('SigningFieldPlacementField', () => {
	const signers = [{ displayName: 'Bea' }, { email: 'carl@example.org' }]

	it('shows the editor once placing is switched on, and sends nothing when switched off', async () => {
		const w = mountWidget(SigningFieldPlacementField, { value: [], answers: { documentFileId: '42', signers } })
		expect(w.el.querySelector('.placement-editor')).toBeNull()
		w.el.querySelector('.nc-switch').click()
		await nextTick()
		expect(w.el.querySelector('.placement-editor').dataset.signers).toBe('Bea,carl@example.org')
		w.el.querySelector('.nc-switch').click()
		await nextTick()
		expect(w.emitted).toEqual([[]])
	})

	it('cannot be switched on without a document', () => {
		const w = mountWidget(SigningFieldPlacementField, { value: [], answers: { signers } })
		expect(w.el.querySelector('.nc-switch').disabled).toBe(true)
	})

	it('drops the placements of a removed signer', async () => {
		const value = [{ signerIndex: 0, page: 1 }, { signerIndex: 1, page: 2 }]
		const w = mountWidget(SigningFieldPlacementField, { value, answers: { documentFileId: '42', signers } })
		w.props.answers = { documentFileId: '42', signers: [signers[1]] }
		await nextTick()
		expect(w.emitted).toEqual([[{ signerIndex: 0, page: 2 }]])
	})
})

describe('SigningSendActions', () => {
	it('enables each way to send only when the answers allow it', async () => {
		const w = mountWidget(SigningSendActions, { answers: {} })
		const buttons = () => w.el.querySelectorAll('.nc-button')
		expect(buttons()[0].disabled).toBe(true)
		expect(buttons()[1].disabled).toBe(true)
		w.props.answers = { documentFileId: '42', documentName: 'Contract', signers: [{ email: 'bea@example.org', role: 'sign' }] }
		await nextTick()
		expect(buttons()[0].disabled).toBe(false)
		expect(buttons()[1].disabled).toBe(false)
	})
})
