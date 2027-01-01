/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A signer back from a failed step-up sees why on the signing folder.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */

import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/axios', () => ({ default: { post: vi.fn() } }))
vi.mock('@nextcloud/router', () => ({ generateUrl: (url) => url }))

const { installStepUpReturnNotice, stepUpFailedOn } = await import('../../src/services/stepUpReturnNotice.js')

describe('stepUpFailedOn', () => {
	it('holds on the signing folder reached back with stepUp=failed', () => {
		expect(stepUpFailedOn({ name: 'SigningFolder', query: { stepUp: 'failed' } })).toBe(true)
	})

	it('does not hold after a confirmed step-up, on another page, or without a route', () => {
		expect(stepUpFailedOn({ name: 'SigningFolder', query: { stepUp: 'done' } })).toBe(false)
		expect(stepUpFailedOn({ name: 'SigningFolder', query: {} })).toBe(false)
		expect(stepUpFailedOn({ name: 'SigningRequests', query: { stepUp: 'failed' } })).toBe(false)
		expect(stepUpFailedOn(null)).toBe(false)
	})
})

describe('installStepUpReturnNotice', () => {
	it('notifies once for a navigation that lands on a failed step-up, and not otherwise', () => {
		let hook = null
		const router = { afterEach: (fn) => { hook = fn } }
		const notify = vi.fn()
		installStepUpReturnNotice(router, notify)

		hook({ name: 'SigningFolder', query: {} })
		expect(notify).not.toHaveBeenCalled()
		hook({ name: 'SigningFolder', query: { stepUp: 'failed' } })
		expect(notify).toHaveBeenCalledTimes(1)
	})
})
