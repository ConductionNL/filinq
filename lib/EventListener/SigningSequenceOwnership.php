<?php

/**
 * Filinq SigningSequenceOwnership
 *
 * Decides whether an OpenRegister task sequence belongs to one of Filinq's
 * signing requests, for SigningTaskListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  EventListener
 * @package   OCA\Filinq\EventListener
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Whether a task sequence's anchor object is a Filinq signing request.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
 */
final class SigningSequenceOwnership {

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Resolves the signingRequest binding and the object service.
	 * @param LoggerInterface          $logger          Logs a lookup that failed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Decide whether a sequence task (or a sequence) belongs to a filinq
	 * signing-request.
	 *
	 * It does iff BOTH hold: the task is part of a sequence (plain workflow
	 * tasks never reach the object lookup), and its anchor object resolves
	 * in the configured signingRequest register/schema. With the binding
	 * unconfigured every event is foreign — fail closed, exactly as the
	 * retired slug filter did.
	 *
	 * @param string $sequenceUuid The task's sequence uuid ('' when none).
	 * @param string $objectUuid   The anchor object uuid ('' when none).
	 *
	 * @return bool True when the event targets a filinq signing-request.
	 *
	 * @spec openspec/specs/signing-via-or-approval-with-provider-plugins/spec.md
	 */
	public function isFilinqSequenceTask(string $sequenceUuid, string $objectUuid): bool {
		if ($sequenceUuid === '' || $objectUuid === '') {
			return false;
		}

		$binding = $this->settingsService->resolveSigningRequestBinding();
		if ($binding === null) {
			return false;
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return false;
		}

		try {
			return $objectService->find(
				id: $objectUuid,
				options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
				_rbac: false
			) !== null;
		} catch (Throwable $e) {
			// A lookup failure cannot prove ownership: fail closed.
			$this->logger->warning(
				'SigningTaskListener: ownership lookup failed for object ' . $objectUuid . ': ' . $e->getMessage()
			);
			return false;
		}
	}//end isFilinqSequenceTask()
}//end class
