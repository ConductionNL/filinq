/*!
 * SPDX-FileCopyrightText: 2026 Filinq Contributors
 * SPDX-License-Identifier: EUPL-1.2
 *
 * entity-publication-policies, "UI toggle behavior MUST be derived from
 * policyMatch referent type": the "Anonymise this entity in the published
 * document" switch on the consent detail page.
 *
 * - A record whose policyMatch is a prohibition: the switch is ON, disabled,
 *   and the page says the entity is on the prohibition list and the decision
 *   is locked.
 * - A record whose policyMatch is a standing consent: the switch is OFF and
 *   works; flipping it stores publicationDecision anonymize while consentStatus
 *   stays consent_given and policyMatch is kept, and OpenRegister's audit trail
 *   records the update.
 *
 * Fixtures are permanent (prohibitions answer 409 on DELETE, consents have no
 * DELETE route), so every name carries POLICY_PREFIX.
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, test } from '@playwright/test'
import {
	createProhibition,
	getConsent,
	harvestToken,
	seedPolicyMatchedConsent,
} from '../workflows/_fixtures.ts'
import { go } from './_helpers.ts'

const OR_OBJECTS = '/index.php/apps/openregister/api/objects'

let token = ''
let req: APIRequestContext

/**
 * The audit-trail entries OpenRegister holds for one consent object.
 *
 * @param record The consent record (carries @self.register / @self.schema).
 * @return The entries.
 */
async function auditTrail(
	record: Record<string, unknown>,
): Promise<Array<Record<string, unknown>>> {
	const self = record['@self'] as Record<string, string>
	const res = await req.get(
		`${OR_OBJECTS}/${self.register}/${self.schema}/${record.id}/audit-trails?_limit=100`,
	)
	expect(res.status(), 'audit trail read').toBe(200)
	const body = await res.json()
	return (body.results ?? body) as Array<Record<string, unknown>>
}

test.describe('entity-publication-policies: the anonymise toggle follows the policy match', () => {
	test.setTimeout(180_000)

	test.beforeAll(async ({ browser }) => {
		const ctx = await browser.newContext()
		token = await harvestToken(await ctx.newPage())
		req = ctx.request
	})

	test('toggle is locked when policyMatch references a prohibition', async ({
		page,
	}) => {
		// @e2e entity-publication-policies::toggle-is-locked-when-policymatch-references-a-prohibition
		// A record in flight, then a prohibition on its entity: the record is
		// force-resolved and its policyMatch points at that prohibition.
		const f = await seedPolicyMatchedConsent(
			req,
			token,
			'none',
			`tgl-lock-${Date.now() % 1e6}`,
		)
		expect(f.consentStatusCode).toBe(201)
		const ruleId = await createProhibition(req, token, f.entityText)
		await expect
			.poll(
				async () => (await getConsent(req, token, f.consentId)).policyMatch,
			)
			.toBe(ruleId)

		await go(page, `consent/${f.consentId}`)
		const toggle = page.getByRole('switch', {
			name: 'Anonymise this entity in the published document',
		})
		await expect(toggle).toBeVisible()
		await expect(toggle, 'the toggle is ON').toBeChecked()
		await expect(toggle, 'and cannot be changed').toBeDisabled()
		await expect(page.locator('.toggle-note-locked')).toHaveText(
			'This entity is on the publication prohibition list. The decision is locked.',
		)

		const stored = await getConsent(req, token, f.consentId)
		expect(stored.publicationDecision).toBe('anonymize')
	})

	test('toggle is overridable when policyMatch references a standing consent', async ({
		page,
	}) => {
		// @e2e entity-publication-policies::toggle-is-overridable-when-policymatch-references-a-standing-consent
		const f = await seedPolicyMatchedConsent(
			req,
			token,
			'standing_consent',
			`tgl-ovr-${Date.now() % 1e6}`,
		)
		expect(f.consentStatusCode).toBe(201)
		const before = await getConsent(req, token, f.consentId)
		expect(before.consentStatus).toBe('consent_given')
		expect(before.policyMatch).toBe(f.ruleId)
		const auditBefore = (await auditTrail(before)).filter(
			(e) => e.action === 'update',
		).length

		await go(page, `consent/${f.consentId}`)
		await expect(
			page.getByText('A standing publication consent applies.', {
				exact: false,
			}),
		).toBeVisible()
		const toggle = page.getByRole('switch', {
			name: 'Anonymise this entity in the published document',
		})
		await expect(toggle, 'the toggle is OFF').not.toBeChecked()
		await expect(toggle, 'and can be changed').toBeEnabled()

		// The user flips it ON to anonymise anyway.
		await page
			.locator('.anonymisation-toggle .checkbox-radio-switch__content')
			.first()
			.click()
		await expect(toggle).toBeChecked()

		// THEN the override is stored, consent_given and policyMatch are kept.
		await expect
			.poll(
				async () =>
					(await getConsent(req, token, f.consentId)).publicationDecision,
			)
			.toBe('anonymize')
		const after = await getConsent(req, token, f.consentId)
		expect(after.consentStatus).toBe('consent_given')
		expect(after.policyMatch).toBe(f.ruleId)

		// AND the override is in the record's audit history.
		const updates = (await auditTrail(after)).filter(
			(e) => e.action === 'update',
		)
		expect(
			updates.length,
			'the override adds an update entry to the audit trail',
		).toBeGreaterThan(auditBefore)
	})
})
