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
 * The request body the form's answers make.
 *
 * @param {object} answers The form page payload.
 * @return {object} The body for createSigningRequest.
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
export function toSigningRequest(answers) {
	const placements = Array.isArray(answers.fieldPlacements)
		? answers.fieldPlacements
		: []
	return {
		documentFileId: answers.documentFileId ?? '',
		documentName: answers.documentName ?? '',
		signatureLevel: answers.signatureLevel ?? 'SES',
		signingMode: answers.signingMode ?? 'sequential',
		requiredAssurance: answers.requiredAssurance ?? 'low',
		signers: toSigners(answers.signers ?? []),
		...(placements.length
			? { fieldPlacements: toRequestPlacements(placements) }
			: {}),
	}
}

/**
 * Check the signer chain, draft the request and go back to the list.
 *
 * Throws when the chain reaches nobody or the request fails, so the form
 * page keeps the answers and shows the message.
 *
 * @param {object} answers The form page payload.
 * @param {object} _route The current route (unused).
 * @param {object} router The router, to return to the requests list.
 * @return {Promise<void>}
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md
 */
export async function createSigningRequest(answers, _route, router) {
	const rows = answers.signers ?? []
	if (!someoneSigns(rows)) {
		throw new Error(t('filinq', 'A signing request needs at least one signer'))
	}
	if (!signersAreComplete(rows)) {
		throw new Error(
			t('filinq', 'Every signer needs an e-mail address or a Nextcloud user'),
		)
	}
	const result = await useSigningStore().createSigningRequest(
		toSigningRequest(answers),
	)
	if (!result) {
		showError(t('filinq', 'Failed to create signing request'))
		throw new Error(t('filinq', 'Failed to create signing request'))
	}
	showSuccess(t('filinq', 'Signing request created'))
	if (router) {
		router.push({ name: 'SigningRequests' })
	}
}
