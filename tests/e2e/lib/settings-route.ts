/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

import type { Page } from '@playwright/test'

type SettingsTransform = (
	settings: Record<string, unknown>,
) => Record<string, unknown>

const INITIAL_STATE = /(id="initial-state-filinq-settings" value=")([^"]*)(")/

/**
 * Show a page the settings the test wants, wherever the page reads them.
 *
 * The app shell carries the settings as initial state (`initial-state-filinq-settings`,
 * DashboardController) and only falls back to `GET api/settings` when that is
 * absent; the admin page still fetches them. Routing `api/settings` alone
 * therefore no longer reaches an app page. This applies the same transform to
 * both: the JSON answer, and the base64 JSON in the page's hidden input.
 *
 * @param page      The page
 * @param transform Returns the settings the page should see
 */
export async function routeSettings(
	page: Page,
	transform: SettingsTransform,
): Promise<void> {
	// A path predicate: a glob would miss `api/settings?include=registers`.
	await page.route(
		(url) => url.pathname.endsWith('/apps/filinq/api/settings'),
		async (route) => {
			if (route.request().method() !== 'GET') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			await route.fulfill({ response, json: transform(await response.json()) })
		},
	)

	await page.route(
		(url) => url.pathname.includes('/apps/filinq'),
		async (route) => {
			if (route.request().resourceType() !== 'document') {
				await route.fallback()
				return
			}
			const response = await route.fetch()
			const html = await response.text()
			const body = html.replace(
				INITIAL_STATE,
				(_match, open: string, value: string, close: string) => {
					const settings = JSON.parse(
						Buffer.from(value, 'base64').toString('utf8'),
					)
					const changed = Buffer.from(
						JSON.stringify(transform(settings)),
						'utf8',
					).toString('base64')
					return `${open}${changed}${close}`
				},
			)
			await route.fulfill({ response, body })
		},
	)
}
