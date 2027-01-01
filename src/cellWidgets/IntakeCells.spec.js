/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Intake page's cell widgets: the acknowledgement badge with its detail,
 * the deadline with its countdown, and the duplicate badge.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */

jest.mock('@nextcloud/l10n', () => ({
	translate: (app, text, vars) => (vars ? text.replace(/\{(\w+)\}/g, (m, key) => vars[key]) : text),
	translatePlural: (app, one, many, count) => (count === 1 ? one : many).replace('%n', count),
}))
jest.mock('@conduction/nextcloud-vue', () => ({
	CnStatusBadge: require('../../tests/jest/renderGolden.js').stubComponent('CnStatusBadge', []),
}))
jest.mock('../services/intakeDeadline.js', () => ({
	countdownLabel: jest.fn(() => '10 days left'),
	countdownTone: jest.fn(() => 'success'),
	localToday: jest.fn(() => '2027-01-01'),
}))

const { renderStubbed } = require('../../tests/jest/renderGolden.js')
const { CELL_WIDGETS } = require('./index.js')

/**
 * The attributes the stubbed status badge received.
 *
 * @param {object} rendered The rendered cell.
 * @return {object|undefined} The badge's attributes.
 */
function badge(rendered) {
	return rendered.stubs.find((stub) => stub.name === 'CnStatusBadge')?.attrs
}

describe('intake cell widgets', () => {
	it('registers the three widgets the manifest names', () => {
		expect(Object.keys(CELL_WIDGETS).sort()).toEqual(['intakeAcknowledgement', 'intakeDeadline', 'intakeDuplicate'])
	})

	it('shows the acknowledgement status with the detail as title', async () => {
		const rendered = await renderStubbed(CELL_WIDGETS.intakeAcknowledgement, {
			props: { value: { status: 'refused', reason: 'The sender asked not to be contacted.' } },
		})
		expect(badge(rendered).label).toBe('Refused')
		expect(badge(rendered)['data-testid']).toBe('intake-acknowledgement')
	})

	it('shows nothing for a document without an acknowledgement', async () => {
		const rendered = await renderStubbed(CELL_WIDGETS.intakeAcknowledgement, { props: { value: null } })
		expect(badge(rendered)).toBeUndefined()
	})

	it('shows the deadline with its countdown, and a dash without one', async () => {
		const rendered = await renderStubbed(CELL_WIDGETS.intakeDeadline, {
			props: { value: '2027-01-15', row: { deadlineReason: 'Awb 4:13' } },
		})
		expect(badge(rendered)).toMatchObject({ label: '10 days left', colorMap: { '10 days left': 'success' } })
		expect(rendered.html()).toContain('title="Awb 4:13"')
		const empty = await renderStubbed(CELL_WIDGETS.intakeDeadline, { props: { value: '' } })
		expect(empty.html()).toBe('<span>-</span>')
	})

	it('marks a possible duplicate and names the earlier document', async () => {
		const rendered = await renderStubbed(CELL_WIDGETS.intakeDuplicate, {
			props: { value: 'first-uuid', row: { duplicateOfSubject: 'Aanvraag' } },
		})
		expect(badge(rendered)).toMatchObject({
			label: 'Possible duplicate',
			title: 'The same file arrived before as "Aanvraag"',
		})
	})
})
