/*!
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The submit handler of the declared New Signing Request form page. It drafts
 * a signingRequest record only (POST signing#createRequest): it does not send
 * for signature, bind a provider or assert signer identity (design.md D4 of
 * orphaned-surface-restoration).
 */

import { showError, showSuccess } from '@nextcloud/dialogs'
import { translate as t } from '@nextcloud/l10n'
import { useSigningStore } from '../../store/modules/signing.js'
import { toRequestPlacements } from './fieldPlacement.js'
import { signersAreComplete, someoneSigns, toSigners } from './signerRows.js'

/**
 * The request fields the form may leave empty, with the value each takes then.
 *
 * @type {Record<string, string>}
 */
const REQUEST_DEFAULTS = {
	documentFileId: '',
	documentName: '',
	signatureLevel: 'SES',
	signingMode: 'sequential',
	requiredAssurance: 'low',
}

/**
 * The request body the form's answers make.
 *
 * @param {object} answers The form page payload.
 * @return {object} The body for createSigningRequest.
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
export function toSigningRequest(answers) {
	const fields = Object.fromEntries(
		Object.entries(REQUEST_DEFAULTS).map(([key, fallback]) => [key, answers[key] ?? fallback]),
	)
	return {
		...fields,
		signers: toSigners(answers.signers ?? []),
		...placementsPart(answers.fieldPlacements),
	}
}

/**
 * The field placements part of the request body; empty when none were placed.
 *
 * @param {unknown} placements The form's field placements.
 * @return {{fieldPlacements?: Array<object>}}
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
function placementsPart(placements) {
	if (!Array.isArray(placements) || placements.length === 0) {
		return {}
	}
	return { fieldPlacements: toRequestPlacements(placements) }
}

/**
 * Refuse a signer chain that reaches nobody or has an incomplete row.
 *
 * @param {Array<object>} rows The signer rows.
 * @return {void}
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
function assertSignersComplete(rows) {
	if (!someoneSigns(rows)) {
		throw new Error(t('filinq', 'A signing request needs at least one signer'))
	}
	if (!signersAreComplete(rows)) {
		throw new Error(
			t('filinq', 'Every signer needs an e-mail address or a Nextcloud user'),
		)
	}
}

/**
 * Check the signer chain, draft the request and go back to the list.
 *
 * Throws when the chain reaches nobody or the request fails, so the form
 * page keeps the answers and shows the message. The form page calls a submit
 * handler as `(payload, route, router)`; this one needs only the router.
 *
 * @param {object} answers The form page payload.
 * @param {...object} navigation The current route (unused) and the router, to return to the requests list.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
export async function createSigningRequest(answers, ...navigation) {
	const [, router] = navigation
	assertSignersComplete(answers.signers ?? [])
	const result = await useSigningStore().createSigningRequest(
		toSigningRequest(answers),
	)
	if (!result) {
		showError(t('filinq', 'Failed to create signing request'))
		throw new Error(t('filinq', 'Failed to create signing request'))
	}
	showSuccess(t('filinq', 'Signing request created'))
	router?.push({ name: 'SigningRequests' })
}
