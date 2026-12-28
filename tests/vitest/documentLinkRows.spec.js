// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import { describe, expect, it, vi } from 'vitest'
import { documentLinkRows } from '../../src/integrations/documentLinkRows.js'
import { leafSummary } from '../../src/integrations/leafReport.js'

vi.mock('@nextcloud/router', () => ({
	generateUrl: (path, params = {}) =>
		path.replace(/\{(\w+)\}/g, (_m, key) => params[key]),
}))
vi.mock('@nextcloud/l10n', () => ({
	translatePlural: (app, one, many, count, vars) =>
		(count === 1 ? one : many)
			.replace('%n', String(count))
			.replace(/\{(\w+)\}/g, (_m, key) => vars[key]),
}))

/**
 * The documents leaf names the dossier a case's files sit in, as board DqCase
 * "Gekoppeld" draws it, and lists a file in no dossier on its own.
 *
 * @spec openspec/specs/leaves-library-card/spec.md#requirement-the-documents-leaf-reports-to-the-library-card-and-the-linked-card
 */
describe('documentLinkRows', () => {
	const lindelaan = { id: 'd-1', name: 'Fietspad Lindelaan' }

	it('draws one row per dossier with its count, then the loose files', () => {
		const rows = documentLinkRows([
			{ fileId: 1, name: 'advies.pdf', dossier: lindelaan },
			{ fileId: 2, name: 'los.pdf', dossier: null },
			{ fileId: 3, name: 'raadsvoorstel.pdf', dossier: lindelaan },
			{ fileId: 4, name: 'klachten.csv', dossier: lindelaan },
		])
		expect(rows).toEqual([
			{
				label: 'Dossier "Fietspad Lindelaan" (3 documents)',
				href: '/apps/filinq/dossiers/d-1',
				icon: 'FolderOutline',
			},
			{ label: 'los.pdf', href: '/f/2', icon: 'FileDocumentOutline' },
		])
	})

	it('lists every file on its own when none is in a dossier', () => {
		expect(
			documentLinkRows([{ fileId: 7, name: 'a.pdf' }]).map((row) => row.label),
		).toEqual(['a.pdf'])
		expect(documentLinkRows(undefined)).toEqual([])
	})

	it('reports a case with three documents as count 3 and three rows linking to the files', () => {
		const documents = [
			{ fileId: 11, name: 'a.pdf' },
			{ fileId: 12, name: 'b.pdf' },
			{ fileId: 13, name: 'c.pdf' },
		]
		const summary = leafSummary({
			loading: false,
			error: '',
			count: documents.length,
			noun: 'documents',
			rows: documentLinkRows(documents),
		})
		expect(summary.count).toBe(3)
		expect(summary.rows.map((row) => row.href)).toEqual(['/f/11', '/f/12', '/f/13'])
		expect(summary.rows.map((row) => row.label)).toEqual(['a.pdf', 'b.pdf', 'c.pdf'])
	})
})
