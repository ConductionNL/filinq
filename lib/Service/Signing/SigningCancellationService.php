<?php

/**
 * Filinq SigningCancellationService
 *
 * Withdraws a signing request: authorise, call the provider, record the outcome.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Exception\SigningCancellationNotSupportedException;
use OCA\Filinq\Exception\SigningCancellationRefusedException;
use OCA\Filinq\Kernel\Contracts\SigningCancellationServiceInterface;
use OCA\Filinq\Service\SigningService;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The one place a signing request is withdrawn.
 *
 * ## Only the creator, decided 2026-08-16
 *
 * Not an app administrator. Not a holder of write access to the document.
 *
 * Write permission on a file is not authority to withdraw a legal process from
 * every signatory. The two coincide often, which is exactly what makes the
 * conflation easy and wrong. An administrator administers an application; they are
 * not a party to an agreement between a requester and its signatories.
 *
 * **The accepted consequence:** a creator who has left the organisation
 * permanently blocks cancellation of their requests. There is no in-app override,
 * deliberately. The refusal names the creator so a blocked user knows who to ask
 * rather than concluding the feature is broken. An "absent creator" escape hatch is
 * a separate change with its own authorisation argument — adding one here on
 * operational grounds is how the administrator path returns through the back door.
 *
 * ## Order of checks is load-bearing
 *
 * Authorisation runs before the provider is contacted (so no partial cancellation)
 * AND before the request id is resolved — otherwise an unauthorised caller could
 * distinguish "no such request" from "not allowed" and enumerate valid ids from the
 * error text.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 *
 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
 */
class SigningCancellationService implements SigningCancellationServiceInterface {

	/**
	 * The provider that signs against the request itself, without a provider session.
	 *
	 * @var string
	 */
	private const NATIVE_PROVIDER = 'native';

	/**
	 * Constructor.
	 *
	 * @param SigningProviderFactory $providers Resolves the configured provider.
	 * @param SigningService $requests Signing request lookup.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SigningProviderFactory $providers,
		private readonly SigningService $requests,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Withdraw a signing request.
	 *
	 * @param string $uid The acting user id.
	 * @param string $requestId The signing request id.
	 *
	 * @return array{requestId: string, status: string, alreadyCancelled: bool}
	 *
	 * @throws RuntimeException When the actor is not the creator, or the withdrawal fails.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 *
	 * The order is fixed: authorise, then the state check, then the provider,
	 * then the request's own transition. Nothing reaches the provider for an
	 * actor who may not cancel or for a request that can no longer be withdrawn,
	 * and the request is only marked CANCELLED once the provider has withdrawn it.
	 */
	public function cancel(string $uid, string $requestId): array {
		$request = $this->creatorsRequest(uid: $uid, requestId: $requestId);

		$status = strtoupper((string)($request['status'] ?? ''));
		if ($status === 'CANCELLED') {
			// A double-click, not an error: nothing is asked of the provider again.
			$this->recordAttempt(uid: $uid, requestId: $requestId, outcome: 'already-cancelled', detail: '');
			return ['requestId' => $requestId, 'status' => NativeSigningProvider::STATUS_CANCELLED, 'alreadyCancelled' => true];
		}

		if ($this->requests->isValidTransition(currentStatus: $status, newStatus: 'CANCELLED') === false) {
			$this->refuseFinalState(attempt: ['uid' => $uid, 'requestId' => $requestId], status: $status);
		}

		$this->withdrawAtProvider(uid: $uid, requestId: $requestId, request: $request);

		$this->markCancelled(uid: $uid, requestId: $requestId);

		$this->recordAttempt(uid: $uid, requestId: $requestId, outcome: 'cancelled', detail: '');

		return [
			'requestId' => $requestId,
			'status' => NativeSigningProvider::STATUS_CANCELLED,
			'alreadyCancelled' => false,
		];
	}//end cancel()

	/**
	 * Record and refuse a withdrawal of a request whose state no longer allows it.
	 *
	 * @param array{uid: string, requestId: string} $attempt The acting user id and the signing request id.
	 * @param string                                $status  The request's status, upper case.
	 *
	 * @return never
	 *
	 * @throws SigningCancellationRefusedException Always, with code FINAL_STATE.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 */
	private function refuseFinalState(array $attempt, string $status): never {
		$this->recordAttempt(uid: $attempt['uid'], requestId: $attempt['requestId'], outcome: 'refused-final-state', detail: $status);
		$state = 'is ' . strtolower($status);
		if ($status === '') {
			$state = 'has no status';
		}

		throw new SigningCancellationRefusedException(
			message: 'This signing request ' . $state . ' and can no longer be withdrawn.',
			code: SigningCancellationRefusedException::FINAL_STATE
		);

	}//end refuseFinalState()

	/**
	 * The request, when the actor created it; otherwise the one refusal, recorded.
	 *
	 * @param string $uid The acting user id.
	 * @param string $requestId The signing request id.
	 *
	 * @return array<string, mixed> The request.
	 *
	 * @throws RuntimeException When the request does not exist or the actor did not create it.
	 */
	private function creatorsRequest(string $uid, string $requestId): array {
		// Scoped lookup: getRequest() already collapses access-denied to null and
		// throws an id-free message for a genuine miss, so neither shape leaks
		// which request ids exist.
		$request = null;
		try {
			$request = $this->requests->getRequest(requestId: $requestId, callerUserId: $uid);
		} catch (Throwable $e) {
			$request = null;
		}

		// ONE refusal for "not yours" and "does not exist". Distinguishing them
		// would let an unauthorised caller enumerate valid request ids from the
		// error text, so the two cases must be indistinguishable from outside.
		// A SIGNER reaches this point too — getRequest() admits signers — and is
		// refused here, because signing a document is not authority to withdraw it.
		if ($request === null || $this->isCreator(uid: $uid, request: $request) === false) {
			$this->recordAttempt(
				uid: $uid,
				requestId: $requestId,
				outcome: 'refused-not-creator',
				detail: 'actor is not the creator, or the request does not exist'
			);

			throw new SigningCancellationRefusedException(
				message: $this->refusalMessage(request: $request),
				code: SigningCancellationRefusedException::NOT_CREATOR
			);
		}

		return $request;
	}//end creatorsRequest()

	/**
	 * Move the request to CANCELLED, recording a failed transition.
	 *
	 * @param string $uid       The acting user id.
	 * @param string $requestId The signing request id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the transition fails after the provider withdrew the request.
	 */
	private function markCancelled(string $uid, string $requestId): void {
		try {
			// The request's own transition: status, the cross-app conclusion
			// event and the CANCELLED audit entry, as on every other path.
			$this->requests->cancelRequest(requestId: $requestId);
		} catch (Throwable $e) {
			$this->recordAttempt(uid: $uid, requestId: $requestId, outcome: 'failed-transition', detail: $e->getMessage());
			throw new RuntimeException(
				'The provider withdrew the signing request, but its status could not be recorded: ' . $e->getMessage(),
				0,
				$e
			);
		}

	}//end markCancelled()

	/**
	 * Withdraw the request at its provider, when the provider holds one.
	 *
	 * A native request is signed against the request itself and never opens a
	 * provider session, so it carries no provider reference: its own transition
	 * to CANCELLED is the withdrawal. Every other request must name the
	 * provider's reference.
	 *
	 * @param string               $uid       The acting user id.
	 * @param string               $requestId The signing request id.
	 * @param array<string, mixed> $request   The request.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the provider refuses or cannot be reached.
	 *
	 * @spec openspec/changes/archive/2026-11-17-signing-cancellation/specs/signing-cancellation/spec.md
	 */
	private function withdrawAtProvider(string $uid, string $requestId, array $request): void {
		if ((string)($request['externalId'] ?? '') === '' && ($request['provider'] ?? '') === self::NATIVE_PROVIDER) {
			return;
		}

		$externalId = $this->providerReference(request: $request);

		try {
			$this->providerFor(request: $request)->cancelSigning($externalId);
		} catch (SigningCancellationNotSupportedException $e) {
			// The provider CANNOT cancel. The request is still live, and the caller
			// is told so rather than being shown a success they cannot rely on.
			$this->recordAttempt(
				uid: $uid,
				requestId: $requestId,
				outcome: 'failed-unsupported',
				detail: $e->getMessage()
			);
			throw $e;
		} catch (Throwable $e) {
			throw $this->failedWithdrawal(attempt: ['uid' => $uid, 'requestId' => $requestId], cause: $e);
		}//end try

	}//end withdrawAtProvider()

	/**
	 * Record a failed withdrawal and build the exception that tells the caller.
	 *
	 * A failed cancellation is recorded AS FAILED. "Attempted, provider refused,
	 * request still live" is the record that stops someone later concluding the
	 * document was withdrawn when it was not.
	 *
	 * @param array{uid: string, requestId: string} $attempt The acting user id and the request record id.
	 * @param Throwable                             $cause   What the provider raised.
	 *
	 * @return RuntimeException The exception to throw.
	 */
	private function failedWithdrawal(array $attempt, Throwable $cause): RuntimeException {
		$this->recordAttempt(uid: $attempt['uid'], requestId: $attempt['requestId'], outcome: 'failed', detail: $cause->getMessage());

		return new RuntimeException(
			'The signing request could not be withdrawn: ' . $cause->getMessage()
			. ' It is still live and its signatories can still sign.',
			0,
			$cause
		);

	}//end failedWithdrawal()

	/**
	 * The provider's reference for the request.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return string The external id.
	 *
	 * @throws RuntimeException When the request carries none.
	 */
	private function providerReference(array $request): string {
		$externalId = (string)($request['externalId'] ?? '');
		if ($externalId === '') {
			throw new RuntimeException(
				'This signing request has no provider reference, so it cannot be withdrawn at the provider.'
			);
		}

		return $externalId;
	}//end providerReference()

	/**
	 * Whether the actor created this request.
	 *
	 * The ONLY authorisation predicate. Kept as one method so a second caller
	 * cannot introduce a second, laxer rule — and so that widening it is a visible
	 * edit to a named thing rather than a condition drifting at a call site.
	 *
	 * @param string $uid The acting user id.
	 * @param array $request The signing request.
	 *
	 * @return bool True when the actor is the creator.
	 */
	private function isCreator(string $uid, array $request): bool {
		$creator = (string)($request['initiatorUserId'] ?? '');

		return ($creator !== '' && $creator === $uid);
	}//end isCreator()

	/**
	 * Build the refusal.
	 *
	 * Names the creator when there is one. A bare "not permitted" leaves the user
	 * concluding the feature is broken, when what they need is to know who to ask —
	 * which matters more here than usual, because an absent creator blocks
	 * cancellation permanently and by design.
	 *
	 * @param array|null $request The request, or null when it does not exist.
	 *
	 * @return string The refusal message.
	 */
	private function refusalMessage(?array $request): string {
		$creator = '';
		if ($request !== null) {
			$creator = (string)($request['initiatorUserId'] ?? '');
		}

		if ($creator !== '') {
			return sprintf(
				'Only the person who created this signing request can withdraw it: %s. '
				. 'Administrators cannot withdraw it on their behalf.',
				$creator
			);
		}

		return 'Only the person who created this signing request can withdraw it.';
	}//end refusalMessage()

	/**
	 * Record an attempt and its outcome.
	 *
	 * Every attempt, not only the successes. A withdrawn signing process is exactly
	 * the event someone will later need to reconstruct.
	 *
	 * @param string $uid The acting user id.
	 * @param string $requestId The signing request id.
	 * @param string $outcome What happened.
	 * @param string $detail Why, when it failed.
	 *
	 * @return void
	 */
	private function recordAttempt(string $uid, string $requestId, string $outcome, string $detail): void {
		$this->logger->warning(
			sprintf('[Filinq] signing cancellation %s', $outcome),
			[
				'app' => 'filinq',
				'actor' => $uid,
				'requestId' => $requestId,
				'outcome' => $outcome,
				'detail' => $detail,
			]
		);
	}//end recordAttempt()
	/**
	 * The provider that holds this request: the one it names, else the active one.
	 *
	 * A request made while LibreSign was the provider stays at LibreSign after
	 * the admin picks another, so the withdrawal must go there.
	 *
	 * @param array<string, mixed> $request The request
	 *
	 * @return SigningProviderInterface The provider.
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 */
	private function providerFor(array $request): SigningProviderInterface {
		$named = (string)($request['provider'] ?? '');
		if ($named !== '') {
			return $this->providers->getProvider(identifier: $named);
		}

		return $this->providers->getActiveProvider();

	}//end providerFor()
}//end class
