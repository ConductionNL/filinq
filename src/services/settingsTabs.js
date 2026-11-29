/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin settings page's tab strip (board FqInstellingen, hydra
 * admin-settings-tabs): the tabs and the tab the address fragment opens.
 */

import { translate as t } from '@nextcloud/l10n'

/**
 * The admin page's tabs, General first (board FqInstellingen).
 *
 * @return {Array<{id: string, label: string}>} The tabs.
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-groups-its-sections-in-tabs
 */
export function settingsTabs() {
	return [
		{ id: 'general', label: t('filinq', 'General') },
		{ id: 'detection', label: t('filinq', 'Detection and anonymisation') },
		{ id: 'documents', label: t('filinq', 'Documents') },
		{ id: 'signing', label: t('filinq', 'Signing') },
		{ id: 'archiving', label: t('filinq', 'Archiving') },
		{ id: 'mail', label: t('filinq', 'Mail') },
		{ id: 'privacy', label: t('filinq', 'Privacy') },
	]
}

/**
 * The tab the address names (`#<id>`), else General.
 *
 * @return {string} A tab id.
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-groups-its-sections-in-tabs
 */
export function initialTab() {
	const id = (typeof window === 'undefined' ? '' : window.location.hash || '').replace(/^#/, '')
	return settingsTabs().some((tab) => tab.id === id) ? id : 'general'
}
