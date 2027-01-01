/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import {
	POLICY_RULE_BLANK_FORMS,
	PROHIBITION_SEVERITIES,
} from '../../src/constants/policyRuleForms.js'

const register = JSON.parse(
	readFileSync(new URL('../../lib/Settings/filinq_register.json', import.meta.url), 'utf8'),
)
const severity = register.components.schemas.publicationProhibition.properties.severity

describe('publish-never severity', () => {
	it('offers exactly the values of the register enum', () => {
		expect(PROHIBITION_SEVERITIES).toEqual(severity.enum)
	})

	it('starts a new rule from the register default', () => {
		expect(POLICY_RULE_BLANK_FORMS.prohibition().severity).toBe(severity.default)
	})
})
