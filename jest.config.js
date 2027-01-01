/*!
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

module.exports = {
	transform: {
		'^.+\\.vue$': '@vue/vue3-jest',
		// Also matches the ESM-only packages let through by
		// transformIgnorePatterns below. Their files sit outside this
		// app's .babelrc scope, so the preset is passed here explicitly.
		'^.+\\.m?js$': ['babel-jest', { presets: ['@babel/preset-env'] }],
		'^.+\\.ts$': 'ts-jest',
		'.+\\.(css|styl|less|sass|scss|png|jpg|ttf|woff|woff2)$':
			'jest-transform-stub',
	},
	// pinia 4 ships as ESM only (dist/pinia.js), and so do several of its
	// dependencies (nostics, perfect-debounce, … as .mjs). Jest's CJS runtime
	// needs those transformed like the app's own sources, so node_modules
	// stays untransformed only for its .js/.cjs files outside pinia.
	// @nextcloud/initial-state 3 is ESM in a .js file too; the settings
	// store imports it to adopt the settings the page was rendered with.
	transformIgnorePatterns: [
		'/node_modules/(?!pinia/|@nextcloud/initial-state/).+\\.c?js$',
	],
	moduleFileExtensions: ['js', 'json', 'vue', 'ts'],
	testEnvironment: 'jest-environment-jsdom',
	setupFiles: ['<rootDir>/tests/jest/setup.js'],
	// Playwright e2e specs have their own runner (npm run test:e2e).
	// tests/unit/reachability.spec.js has its own runner too (npm run
	// test:unit / vitest.config.js) — it's a pure Node fs/path static
	// analysis suite with no DOM/`.vue` dependency, and imports from
	// 'vitest' rather than using Jest's globals.
	// tests/vitest/** belongs to the vitest runner (see vitest.config.js
	// `include`). Jest was picking those specs up too and failing on them —
	// they import from 'vitest', which cannot be required from a CommonJS
	// module. Ignore the whole directory rather than listing files one by one.
	testPathIgnorePatterns: [
		'/node_modules/',
		// Composer dependencies, not this app's tests. conduction/hydra-gates
		// ships Playwright fixture specs under
		// vendor/conduction/hydra-gates/**/scripts/test-fixtures/, and jest
		// collects them the moment `composer install` has run — 7 suites that
		// fail on `import { test } from '@playwright/test'` and have nothing to
		// do with this app. Pre-existing; it only stays hidden while vendor/ is
		// absent, which is never the case in CI.
		'/vendor/',
		'<rootDir>/tests/e2e/',
		'<rootDir>/tests/vitest/',
		'<rootDir>/tests/unit/reachability.spec.js',
	],
	moduleNameMapper: {
		'^@/(.*)$': '<rootDir>/src/$1',
		// `@nextcloud/axios` is type:module and declares only an `import`
		// export condition, so Jest's CJS resolver cannot load it. Specs mock
		// it, but jest.mock still needs the path to resolve — redirect it to a
		// local stub so resolution succeeds and the spec's factory takes over.
		'^@nextcloud/axios$': '<rootDir>/tests/__mocks__/nextcloud-axios.js',
		// The same holds for the bare `@nextcloud/vue` import and for
		// `@nextcloud/dialogs`.
		'^@nextcloud/vue$': '<rootDir>/tests/__mocks__/nextcloud-vue.js',
		'^@nextcloud/dialogs$': '<rootDir>/tests/__mocks__/nextcloud-dialogs.js',
		// `@nextcloud/l10n` 4 is pure ESM with an `import` export condition only.
		'^@nextcloud/l10n$': '<rootDir>/tests/__mocks__/nextcloud-l10n.js',
	},
	coveragePathIgnorePatterns: ['index.js', 'index.ts'],
	coverageDirectory: '<rootDir>/coverage-frontend/',
}
