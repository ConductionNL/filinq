<?php

/**
 * OpenRegister's review refusal and anonymisation request (redaction-release-safeguards, openregister #11505).
 *
 * Loaded by tests/stubs/OpenRegisterStubs.php.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Exception;

if (class_exists(ReviewRequiredException::class, false) === false) {
	/**
	 * Stub for ReviewRequiredException (mirrors lib/Exception/ReviewRequiredException.php on main).
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Exception
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 */
	class ReviewRequiredException extends \Exception {
		/**
		 * Constructor.
		 *
		 * @param string $reason    One of OpenRegister's reasons.
		 * @param int    $undecided How many detections have no decision.
		 * @param string $message   The message.
		 */
		public function __construct(
			private readonly string $reason,
			private readonly int $undecided,
			string $message,
		) {
			parent::__construct(message: $message);
		}//end __construct()

		/**
		 * The refusal body.
		 *
		 * @return array{error: string, reason: string, undecided: int, message: string}
		 */
		public function toRefusal(): array {
			return ['error' => 'review-required', 'reason' => $this->reason, 'undecided' => $this->undecided, 'message' => $this->getMessage()];
		}//end toRefusal()
	}//end class
}

namespace OCA\OpenRegister\Service\File;

if (class_exists(DocumentAnonymization::class, false) === false) {
	/**
	 * Stub for DocumentAnonymization (mirrors lib/Service/File/DocumentAnonymization.php on main).
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Service\File
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 */
	final class DocumentAnonymization {
		/**
		 * Constructor.
		 *
		 * @param array<int, array<string, mixed>> $entities          The entities.
		 * @param string                           $scope             The scope.
		 * @param string|null                      $fileKey           The dossier key.
		 * @param bool|null                        $preserveStructure Keep the tag structure.
		 * @param bool|null                        $fourEyes          Require four eyes on this run.
		 */
		public function __construct(
			public readonly array $entities,
			public readonly string $scope='document',
			public readonly ?string $fileKey=null,
			public readonly ?bool $preserveStructure=null,
			public readonly ?bool $fourEyes=null,
		) {
		}//end __construct()
	}//end class
}
