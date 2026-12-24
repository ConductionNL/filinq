/**
 * Pins the region overlays of the image-origin entity rows: which boxes are
 * placed, how they are clipped to the page, and which decision each mirrors.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-11-image-redaction/tasks.md#task-4.1
 */

import { describe, expect, it, vi } from 'vitest'
vi.mock('@nextcloud/axios', () => ({ default: {} }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))
vi.mock('@nextcloud/l10n', () => ({
	translate: (app, text) => text,
	translatePlural: (app, one, many, count) => (count === 1 ? one : many),
}))
import { regionOverlays } from '../../src/services/imageRedaction.js'

function image(boxes, extra = {}) {
	return {
		origin: 'image',
		type: 'FACE',
		boxes,
		...extra,
	}
}

describe('regionOverlays', () => {
	it('returns nothing for a list that is not an array', () => {
		expect(regionOverlays(null)).toEqual([])
	})

	it('places one overlay per box with the row index, type and decision', () => {
		const entities = [
			{ origin: 'text', boxes: [{ page: 1, x: 0, y: 0, w: 0.1, h: 0.1 }] },
			image([{ page: 2, x: 0.1, y: 0.2, w: 0.3, h: 0.4 }]),
			image([{ page: 1, x: 0, y: 0, w: 0.5, h: 0.5 }], {
				_decisionSkip: true,
			}),
		]
		expect(regionOverlays(entities)).toEqual([
			{
				index: 1,
				page: 2,
				x: 0.1,
				y: 0.2,
				w: 0.3,
				h: 0.4,
				type: 'FACE',
				state: 'redact',
			},
			{
				index: 2,
				page: 1,
				x: 0,
				y: 0,
				w: 0.5,
				h: 0.5,
				type: 'FACE',
				state: 'keep',
			},
		])
	})

	it('clips a box to the page and drops one with nothing left', () => {
		const overlays = regionOverlays([
			image([
				{ page: 1, x: 0.8, y: 0.9, w: 0.5, h: 0.5 },
				{ page: 1, x: 1, y: 0.5, w: 0.2, h: 0.2 },
			]),
		])
		expect(overlays).toHaveLength(1)
		expect(overlays[0].w).toBeCloseTo(0.2)
		expect(overlays[0].h).toBeCloseTo(0.1)
	})

	it('drops boxes without a valid page or coordinates', () => {
		expect(
			regionOverlays([
				image([
					null,
					'box',
					{ page: 0, x: 0, y: 0, w: 0.1, h: 0.1 },
					{ page: 1.5, x: 0, y: 0, w: 0.1, h: 0.1 },
					{ page: 1, x: '', y: 0, w: 0.1, h: 0.1 },
					{ page: 1, x: 0, y: 0, w: 'wide', h: 0.1 },
				]),
				{ origin: 'image', boxes: 'none' },
			]),
		).toEqual([])
	})
})
