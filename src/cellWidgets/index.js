/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The cell widgets filinq's manifest columns name with `widget`, handed to
 * CnAppRoot as its `cellWidgets`.
 *
 * @spec openspec/changes/declarative-pages-mixed/specs/declarative-pages/spec.md#requirement-the-intake-page-is-manifest-config
 */

import IntakeAcknowledgementCell from './IntakeAcknowledgementCell.vue'
import IntakeDeadlineCell from './IntakeDeadlineCell.vue'
import IntakeDuplicateCell from './IntakeDuplicateCell.vue'

export const CELL_WIDGETS = {
	intakeAcknowledgement: IntakeAcknowledgementCell,
	intakeDeadline: IntakeDeadlineCell,
	intakeDuplicate: IntakeDuplicateCell,
}
