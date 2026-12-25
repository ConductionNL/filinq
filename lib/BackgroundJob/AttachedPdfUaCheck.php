<?php

/**
 * Filinq AttachedPdfUaCheck
 *
 * The PDF/UA-1 check the attach job runs, as the system. The job runs from
 * cron with no user, so OpenRegister refused its report write as
 * 'Anonymous' (seen live, 29 Nov 2026) and every attached PDF read
 * `pdfua-niet-gecontroleerd`. The check therefore runs through the logged
 * SystemContextSeam with a literal reason; it checks the one file the
 * attach listener queued and writes only that file's report. The manual
 * check from the controller stays under OpenRegister's cascade.
 *
 * @category  BackgroundJob
 * @package   OCA\Filinq\BackgroundJob
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\BackgroundJob;

use OCA\Filinq\Kernel\Contracts\DocumentObjectServiceResolverInterface;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCP\Files\File;

/**
 * Checks one attached PDF as the system, with a logged reason.
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
 */
class AttachedPdfUaCheck {

	/**
	 * Constructor.
	 *
	 * @param AccessibilityConformanceService $conformance The PDF/UA-1 check.
	 * @param DocumentObjectServiceResolverInterface   $objects     Reaches the logged SystemContextSeam.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AccessibilityConformanceService $conformance,
		private readonly DocumentObjectServiceResolverInterface $objects,
	) {

	}//end __construct()

	/**
	 * Whether veraPDF can give a verdict; nothing runs as the system when it cannot.
	 *
	 * @return bool True when veraPDF is switched on and answers.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function isAvailable(): bool {
		return $this->conformance->isAvailable();

	}//end isAvailable()

	/**
	 * Check the attached PDF and store its report, through the seam.
	 *
	 * @param File $file The PDF.
	 *
	 * @return array<string, mixed> The stored report.
	 *
	 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-every-pdf-attached-to-an-openregister-object-is-checked-for-pdfua-req-ddpum-006
	 */
	public function check(File $file): array {
		return $this->objects->acrossOrganisations(
			reason: 'PDF/UA check of one attached file, queued by the attach listener, run from cron with no user',
			operation: fn (): array => $this->conformance->checkFile(file: $file, trigger: AccessibilityConformanceService::TRIGGER_ATTACH)
		);

	}//end check()
}//end class
