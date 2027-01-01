/*!
 * Print jobs: the Correspondence selection becomes one batch request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/print-preview/spec.md
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
	buildPrintRequest,
	canDownload,
	printJobStatusLabel,
} from '../../src/services/printJobs.js'
import { effectiveManifest } from './support/effectiveManifest.js'

describe('buildPrintRequest', () => {
	it('turns three selected recipients into one request with three letters', () => {
		const body = buildPrintRequest({
			templateId: 'tmpl-1',
			batchMode: true,
			dataRefs: [],
			register: 'brp',
			schema: 'persoon',
			recipientIds: ['a', 'b', 'c'],
			caseReference: 'Z/1',
		})

		expect(body.templateId).toBe('tmpl-1')
		expect(body.items).toHaveLength(3)
		expect(body.items[1]).toEqual({
			dataRefs: [{ register: 'brp', schema: 'persoon', id: 'b' }],
			filename: 'brief-Z/1-2.pdf',
		})
	})

	it('sends a single letter with all its references', () => {
		const body = buildPrintRequest({
			templateId: 'tmpl-1',
			batchMode: false,
			dataRefs: [
				{ register: 'zaken', schema: 'zaak', id: 'z1', extra: 'x' },
				{ register: 'brp', schema: 'persoon', id: 'p1' },
			],
			register: '',
			schema: '',
			recipientIds: [],
			caseReference: '',
		})

		expect(body.items).toEqual([
			{
				dataRefs: [
					{ register: 'zaken', schema: 'zaak', id: 'z1' },
					{ register: 'brp', schema: 'persoon', id: 'p1' },
				],
				filename: 'brief-correspondentie.pdf',
			},
		])
	})
})

describe('the print jobs page', () => {
	it('labels every status and downloads only a rendered job', () => {
		for (const status of ['rendering', 'queued', 'sent', 'printed', 'failed']) {
			expect(printJobStatusLabel(status)).not.toBe(status)
		}
		expect(canDownload({ status: 'rendering', rendered: 0 })).toBe(false)
		expect(canDownload({ status: 'queued', rendered: 3 })).toBe(true)
	})

	it('is an index page over the jobs endpoint with a download row action and a menu entry', () => {
		const manifest = effectiveManifest()
		const page = manifest.pages.find((p) => p.id === 'PrintJobs')
		expect(page.type).toBe('index')
		expect(page.component).toBeUndefined()
		expect(page.config.entitySource).toBe('endpoint')
		expect(page.config.sourceConfig.url).toBe('/apps/filinq/api/print/jobs')
		expect(page.config.sourceConfig.rowsPath).toBe('results')
		expect(page.config.columns.map((c) => c.key)).toEqual([
			'requestedAt',
			'filename',
			'rendered',
			'total',
			'status',
			'statusChangedAt',
			'statusDetails',
		])
		const statusMap = page.config.columns.find((c) => c.key === 'status')
			.formatterOptions.map
		expect(Object.keys(statusMap)).toEqual([
			'rendering',
			'queued',
			'sent',
			'printed',
			'failed',
		])
		const download = page.config.actions.find((a) => a.id === 'download')
		expect(download).toMatchObject({
			type: 'api-call',
			method: 'GET',
			url: '/apps/filinq/api/print/jobs/{objectId}/download',
			download: true,
			visibleWhen: { field: 'rendered', op: 'gt', value: 0 },
		})
		expect(manifest.menu.some((m) => m.route === 'PrintJobs')).toBe(true)
		const registry = readFileSync(
			new URL('../../src/registry.js', import.meta.url),
			'utf8',
		)
		expect(registry).not.toMatch(/PrintJobs/)
		const correspondence = readFileSync(
			new URL(
				'../../src/views/correspondence/CorrespondenceIndex.vue',
				import.meta.url,
			),
			'utf8',
		)
		expect(correspondence).toContain('buildPrintRequest')
		expect(correspondence).toContain('/apps/filinq/api/print/batch')
	})
})
