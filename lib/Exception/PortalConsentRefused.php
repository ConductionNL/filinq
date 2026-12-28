<?php

/**
 * PortalConsentRefused
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Exception
 * @package   OCA\Filinq\Exception
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Exception;

use RuntimeException;

/**
 * A data subject's consent or objection the portal receiver refused, carrying its HTTP status as the code.
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */
class PortalConsentRefused extends RuntimeException {
}//end class
