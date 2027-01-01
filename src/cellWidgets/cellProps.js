// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>

/**
 * The props every intake cell widget receives from the table: the cell's own
 * value and the whole row.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */
export const cellProps = {
	/** The cell's value. */
	value: {
		type: String,
		default: '',
	},

	/** The intake document of the row. */
	row: {
		type: Object,
		default: () => ({}),
	},
}
