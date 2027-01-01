/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * When the identity broker sends a signer back to the signing folder without a
 * confirmed identity (`?stepUp=failed`), say so. The old folder view showed
 * this as a note; the declared page shows it as an error toast on arrival.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */

import { stepUpReturn } from './signerStepUp.js'

/**
 * Whether a route is the signing folder reached back from a failed step-up.
 *
 * @param {object|null} route The route navigated to.
 * @return {boolean} True when the notice belongs on it.
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
export function stepUpFailedOn(route) {
	return route?.name === 'SigningFolder' && stepUpReturn(route?.query).status === 'failed'
}

/**
 * Show the failed step-up notice after every navigation that lands on it.
 *
 * @param {object} router The app's vue-router.
 * @param {() => void} notify Shows the notice (the app passes a translated error toast).
 * @return {void}
 *
 * @spec openspec/changes/declarative-pages-g1-3/specs/document-signing/spec.md
 */
export function installStepUpReturnNotice(router, notify) {
	router.afterEach((to) => {
		if (stepUpFailedOn(to)) {
			notify()
		}
	})
}
