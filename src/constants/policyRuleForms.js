/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The blank form of each policy surface: its fields in form order, each with
 * the value an empty field starts from.
 */

/** The severities the register accepts, in the order the form offers them. */
export const PROHIBITION_SEVERITIES = ['critical', 'high', 'normal']

export const POLICY_RULE_BLANK_FORMS = {
	prohibition: () => ({
		primaryName: '',
		entityType: 'PERSON',
		reason: '',
		legalAuthority: '',
		caseReference: '',
		severity: 'normal', // the publicationProhibition.severity default in filinq_register.json
		jurisdiction: '',
		validUntil: '',
		active: true,
		matchRules: [],
		bases: [],
	}),
	standingConsent: () => ({
		entityText: '',
		entityType: 'PERSON',
		consentMethod: '',
		consentDocument: '',
		consentScope: '',
		legalBasis: '',
		validFrom: '',
		validUntil: '',
		active: true,
		matchRules: [],
		consentStatus: 'consent_given',
		publicationDecision: 'publish_with_consent',
		notificationStatus: 'skipped',
		bases: [],
	}),
}

/**
 * The form fields read differently from a plain `row.field || blank`.
 *
 * @type {Record<string, function(object): (boolean|object[])>}
 */
const COMPUTED_FIELDS = {
	active: (row) => row.active !== false,
	matchRules: (row) =>
		Array.isArray(row.matchRules)
			? row.matchRules.map((r) => ({ type: r.type, value: r.value }))
			: [],
}

/**
 * The form values a surface's modal starts from for a row: every field of the
 * blank form, in its order, with the row's value, or the blank value where the
 * row's is empty.
 *
 * @param {string} surface `prohibition` or `standingConsent`.
 * @param {object} row The policy rule.
 * @return {object} The form values.
 * @spec openspec/specs/entity-publication-policies/spec.md#requirement-rbac-must-govern-writes-to-both-policy-surfaces
 */
export function policyRuleEditingRecord(surface, row) {
	return Object.fromEntries(
		Object.entries(POLICY_RULE_BLANK_FORMS[surface]()).map(([key, value]) => [
			key,
			key in COMPUTED_FIELDS ? COMPUTED_FIELDS[key](row) : row[key] || value,
		]),
	)
}
