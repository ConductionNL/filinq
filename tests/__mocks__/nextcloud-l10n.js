/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Jest stub for `@nextcloud/l10n`.
 *
 * Version 4 is pure ESM and declares only an `import` export condition, so
 * Jest's CommonJS resolver cannot find it. moduleNameMapper points the import
 * here, so a spec that does not mock the package still loads, and
 * `jest.mock('@nextcloud/l10n', factory)` resolves; the spec's own factory then
 * replaces this stub. It returns the English source text, as the real package
 * does when no catalogue is loaded.
 */

function translate (app, text, vars) {
  return vars && typeof vars === 'object'
		? text.replace(/\{(\w+)\}/g, (match, key) => (key in vars ? String(vars[key]) : match))
		: text
}

function translatePlural (app, singular, plural, count, vars) {
  return translate(app, count === 1 ? singular : plural, vars)
}

module.exports = {
	__esModule: true,
	translate,
	translatePlural,
	loadTranslations: () => Promise.resolve(),
	getLanguage: () => 'en',
	getLocale: () => 'en',
}
