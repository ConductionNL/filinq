/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * The dossiers list is manifest config over the endpoint source, not a
 * routed custom page.
 */

const fragment = require('./40-dossiers-contracts.json')

const page = fragment.pages.find((entry) => entry.id === 'Dossiers')

describe('Dossiers page', () => {
	it('is an index page over the aggregated endpoint, not a custom page', () => {
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/filinq/api/dossiers')
		expect(page.config.sourceConfig.rowsPath).toBe('results')
	})

	it('creates a dossier through the controller that also binds its home folder', () => {
		expect(page.config.saveEndpoint.create).toBe('/apps/filinq/api/dossiers')
		expect(page.config.saveEndpoint.fields).toEqual([
			'name',
			'description',
			'bases',
		])
	})

	it('offers the legal bases of the base register as a multiselect', () => {
		const bases = page.config.form.fields.find((field) => field.key === 'bases')
		expect(bases.type).toBe('array')
		expect(bases.optionsFrom).toMatchObject({
			register: 'filinq',
			schema: 'base',
			valueField: '@self.slug',
		})
	})

	it('shows the missing count and the legal bases as columns and opens the detail on a row click', () => {
		const keys = page.config.columns.map((column) => column.key)
		expect(keys).toEqual([
			'name',
			'status',
			'documentCount',
			'missingCount',
			'basesText',
			'checkedOn',
		])
		expect(page.config.rowRoute).toBe('DossierDetail')
		expect(fragment.pages.some((entry) => entry.id === 'DossierDetail')).toBe(
			true,
		)
	})
})

describe('ContractDetail page', () => {
	const detail = fragment.pages.find((entry) => entry.id === 'ContractDetail')
	const registry = require('fs').readFileSync(
		require('path').join(__dirname, '../registry.js'),
		'utf8',
	)

	it('is a detail page over the contract object, not a custom page', () => {
		expect(detail.type).toBe('detail')
		expect(detail.component).toBeUndefined()
		expect(detail.route).toBe('/contracts/:id')
		expect(detail.config).toMatchObject({
			register: 'filinq',
			schema: 'documentContract',
			titleField: 'title',
			indexRoute: 'Contracts',
		})
	})

	it('mounts the contract workspace section in the body, given the record id', () => {
		expect(detail.config.bodyWidgets).toEqual([
			{
				id: 'contract-workspace',
				component: 'ContractWorkspace',
				placement: 'before-body',
				props: { id: '@objectId' },
			},
		])
		expect(registry).toContain(
			"ContractWorkspace: { kind: 'section', component: ContractWorkspace }",
		)
	})
})
