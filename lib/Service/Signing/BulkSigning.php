<?php

/**
 * Signs several signing requests as the current user, one outcome per request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use Exception;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Service\SigningActorResolver;

/**
 * Signs several signing requests as the current user, one outcome per request.
 *
 * A request the user cannot read, one without a pending signer record for the
 * user, and one whose signing throws each become a failed outcome, so one bad
 * request never stops the rest.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class BulkSigning {

	/**
	 * @param SigningServiceInterface $signing The signing service that reads and signs one request
	 * @param SigningActorResolver    $actors  Resolves the current user and their signer record
	 */
	public function __construct(
		private readonly SigningServiceInterface $signing,
		private readonly SigningActorResolver $actors,
	) {
	}//end __construct()

	/**
	 * Sign every request as the current user.
	 *
	 * The user is '' when there is no session, so each request reports a failure instead of throwing.
	 *
	 * @param array<string> $requestIds The request IDs to sign
	 *
	 * @return array<string, array<string, mixed>> The outcome per request ID
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function run(array $requestIds): array {
		$userId  = $this->actors->currentUserId();
		$results = [];

		foreach ($requestIds as $requestId) {
			$results[$requestId] = $this->outcome(requestId: $requestId, userId: $userId);
		}

		return $results;
	}//end run()

	/**
	 * One request's outcome; a thrown failure becomes its message.
	 *
	 * @param string $requestId The request ID
	 * @param string $userId    The current user ID
	 *
	 * @return array<string, mixed> The outcome
	 */
	private function outcome(string $requestId, string $userId): array {
		try {
			return $this->attempt(requestId: $requestId, userId: $userId);
		} catch (Exception $e) {
			return $this->failure(message: $e->getMessage());
		}
	}//end outcome()

	/**
	 * Sign one request for the user, or say why it cannot be.
	 *
	 * @param string $requestId The request ID
	 * @param string $userId    The current user ID
	 *
	 * @return array<string, mixed> The outcome
	 */
	private function attempt(string $requestId, string $userId): array {
		$request = $this->signing->getRequest(requestId: $requestId, callerUserId: $userId);
		if ($request === null) {
			// Not found and not readable look the same: no existence leak.
			return $this->failure(message: 'Request not accessible');
		}

		$signerId = $this->actors->findSignerForUser(signerIds: ($request['signerIds'] ?? []), userId: $userId);
		if ($signerId === null) {
			return $this->failure(message: 'No pending signer record found for current user');
		}

		return [
			'success' => true,
			'signer'  => $this->signing->sign(requestId: $requestId, signerId: $signerId),
		];
	}//end attempt()

	/**
	 * A failed outcome.
	 *
	 * @param string $message The reason
	 *
	 * @return array<string, mixed> The outcome
	 */
	private function failure(string $message): array {
		return [
			'success' => false,
			'error'   => $message,
		];
	}//end failure()
}//end class
