// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>

/**
 * The props every intake cell widget takes: the cell value, and the intake
 * document of the row it sits in.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */
export const cellProps = {
	value: {
		type: String,
		default: '',
	},
	row: {
		type: Object,
		default: () => ({}),
	},
}
