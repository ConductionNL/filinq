<?php

/**
 * Detection Mode
 *
 * Whether a detection run keeps a file's earlier LLM relations or re-analyses it.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Detection
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-llm-entity-detection-provider/specs/llm-entity-detection-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Detection;

/**
 * Keep the LLM relations a file already has, or re-analyse it and replace them.
 *
 * @spec openspec/changes/archive/2026-11-24-llm-entity-detection-provider/tasks.md#task-3.1
 */
enum DetectionMode {
	case Keep;
	case Reanalyse;
}//end enum
