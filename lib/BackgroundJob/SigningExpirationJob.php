<?php

/**
 * Signing Expiration Background Job
 *
 * Periodically checks all pending/in-progress signing requests for expired
 * deadlines and marks them as EXPIRED. Complies with SIGN-004 requirement
 * (deadline enforcement) from openspec/changes/document-signing/specs/document-signing/spec.md.
 *
 * @category BackgroundJob
 * @package  OCA\Filinq\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/document-signing/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\BackgroundJob;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningAuditServiceInterface;
use OCA\Filinq\Kernel\Contracts\SigningServiceInterface;
use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Service\Signing\SigningDocumentLock;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\Signing\SigningRecordReader;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * TimedJob to enforce signing request deadlines
 *
 * Runs hourly. For each PENDING or IN_PROGRESS signing request whose
 * deadline has passed, sets status to EXPIRED, unlocks the document,
 * and logs an audit entry.
 *
 * @category BackgroundJob
 * @package  OCA\Filinq\BackgroundJob
 * @author   Conduction Development Team <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/document-signing/tasks.md#task-1
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Three of its types are the
 * audit event's value objects (SigningAuditEvent, SigningAuditSubject,
 * SigningAuditActor): every expiry writes one audit entry.
 */
class SigningExpirationJob extends TimedJob {
	/**
	 * Constructor
	 *
	 * @param ITimeFactory $time Time factory
	 * @param SettingsServiceInterface $settingsService Settings service
	 * @param SigningAuditServiceInterface $auditService Audit service
	 * @param IAppConfig $config App config
	 * @param LoggerInterface $logger Logger
	 * @param SigningServiceInterface $signingService Signing service (emits the cross-app conclusion event)
	 * @param SigningDocumentLock|null $documentLock Releases the document lock of an expired request
	 *
	 * @return void
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly SettingsServiceInterface $settingsService,
		private readonly SigningAuditServiceInterface $auditService,
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
		private readonly SigningServiceInterface $signingService,
		private readonly ?SigningDocumentLock $documentLock = null,
	) {
		parent::__construct(time: $time);
		// Run every hour to enforce deadline expiry.
		$this->setInterval(seconds: 3600);

	}//end __construct()

	/**
	 * Execute the expiration check
	 *
	 * Fetches all active signing requests and marks those past their deadline
	 * as EXPIRED.
	 *
	 * @param mixed $argument Job arguments. The job is registered as a bare
	 *                        TimedJob and takes no arguments, so this is
	 *                        normally null; it is echoed into the start log so
	 *                        an unexpected payload is visible to operators.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/document-signing/tasks.md#task-1
	 */
	protected function run(mixed $argument): void {
		$this->logger->info('[SigningExpirationJob] Starting deadline enforcement check', ['argument' => $argument]);

		$sweep = $this->openSweep();
		if ($sweep === null) {
			return;
		}

		$expired = 0;
		foreach (['PENDING', 'IN_PROGRESS'] as $status) {
			$expired += $this->expireStatus(status: $status, sweep: $sweep);
		}

		$this->logger->info('[SigningExpirationJob] Done. Expired ' . $expired . ' request(s).');

	}//end run()

	/**
	 * The sweep to run (now, objectService, register, schema), or null when it cannot run.
	 *
	 * @return array<string, mixed>|null The sweep, or null when OpenRegister or the signing register is missing.
	 */
	private function openSweep(): ?array {
		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$this->logger->warning('[SigningExpirationJob] OpenRegister not available, skipping');
			return null;
		}

		$register = $this->config->getValueString('filinq', 'signingRequest_register', '');
		$schema = $this->config->getValueString('filinq', 'signingRequest_schema', '');
		if ($register === '' || $schema === '') {
			$this->logger->info('[SigningExpirationJob] Signing register/schema not configured, skipping');
			return null;
		}

		return ['now' => new DateTimeImmutable(), 'objectService' => $objectService, 'register' => $register, 'schema' => $schema];
	}//end openSweep()

	/**
	 * Expire the overdue requests of one status.
	 *
	 * @param string               $status The request status to sweep.
	 * @param array<string, mixed> $sweep  The sweep: now, objectService, register, schema.
	 *
	 * @return int How many requests expired, also when the sweep of this status failed part-way.
	 */
	private function expireStatus(string $status, array $sweep): int {
		$expired = 0;
		try {
			foreach ($this->requestsWithStatus(status: $status, sweep: $sweep) as $result) {
				if ($this->maybeExpire(request: $this->normaliseResult(result: $result), sweep: $sweep) === true) {
					$expired++;
				}
			}
		} catch (Exception $e) {
			$this->logSweepFailure(status: $status, error: $e);
		}

		return $expired;
	}//end expireStatus()

	/**
	 * Every signing request that has the given status.
	 *
	 * @param string               $status The request status.
	 * @param array<string, mixed> $sweep  The sweep: objectService, register, schema.
	 *
	 * @return iterable<mixed> The rows OpenRegister returned.
	 */
	private function requestsWithStatus(string $status, array $sweep): iterable {
		$filters = ['register' => $sweep['register'], 'schema' => $sweep['schema'], 'status' => $status];
		return $sweep['objectService']->findAll(['filters' => $filters], _rbac: false);
	}//end requestsWithStatus()

	/**
	 * Log that the sweep of one status failed.
	 *
	 * @param string    $status The request status being swept.
	 * @param Exception $error  What failed.
	 *
	 * @return void
	 */
	private function logSweepFailure(string $status, Exception $error): void {
		$this->logger->error(
			'[SigningExpirationJob] Failed to process status ' . $status . ': ' . $error->getMessage(),
			['exception' => $error]
		);
	}//end logSweepFailure()

	/**
	 * Normalise one findAll() result row into a plain associative array
	 *
	 * OpenRegister returns ObjectEntity instances, but a raw array is also
	 * accepted so the job keeps working against simplified test doubles.
	 *
	 * @param mixed $result A single row returned by ObjectService::findAll()
	 *
	 * @return array<string, mixed> The request data as a plain array
	 */
	private function normaliseResult(mixed $result): array {
		if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
			return $result->jsonSerialize();
		}

		return (array)$result;
	}//end normaliseResult()

	/**
	 * Expire a single request if its deadline has passed
	 *
	 * @param array<string, mixed> $request The signing request data
	 * @param array<string, mixed> $sweep   The sweep: now, objectService, register, schema.
	 *
	 * @return bool True when the request expired.
	 */
	private function maybeExpire(array $request, array $sweep): bool {
		$requestId = (string)($request['id'] ?? $request['uuid'] ?? '');
		if ($this->isOverdue(request: $request, now: $sweep['now']) === false || $requestId === '') {
			return false;
		}

		$request = $this->markExpired(request: $request, sweep: $sweep);

		// Cross-app delegated-signing contract (filinq-signing-events): an
		// expired request is terminal — emit SigningConcludedEvent
		// (status=expired) for a delegated (provenance-carrying) request.
		// Internal requests emit nothing. Fail-soft inside the service.
		$this->signingService->emitExpiredConclusion(request: $request);

		$this->auditExpiry(request: $request, sweep: $sweep);

		$this->logger->info('[SigningExpirationJob] Expired signing request ' . $requestId);
		return true;

	}//end maybeExpire()

	/**
	 * Whether the request has a deadline and it has passed.
	 *
	 * Deadlines are persisted as ISO-8601/ATOM strings, which the
	 * DateTimeImmutable constructor parses natively; it also accepts the
	 * looser formats older records may carry, so it covers both the strict
	 * and the lenient path in one step. An unparseable value throws, and
	 * the caller's try/catch turns that into a logged, non-fatal skip.
	 *
	 * @param array<string, mixed> $request The signing request data.
	 * @param DateTimeImmutable    $now     The moment of the sweep.
	 *
	 * @return bool True when the deadline is set and not after now.
	 */
	private function isOverdue(array $request, DateTimeImmutable $now): bool {
		$deadline = $request['deadline'] ?? '';
		if ($deadline === '') {
			return false;
		}

		return new DateTimeImmutable($deadline) <= $now;
	}//end isOverdue()

	/**
	 * Save the request as EXPIRED and take its still-PENDING signers with it.
	 *
	 * @param array<string, mixed> $request The overdue request.
	 * @param array<string, mixed> $sweep   The sweep: objectService, register, schema.
	 *
	 * @return array<string, mixed> The request, now EXPIRED.
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-signing-request-expires
	 */
	private function markExpired(array $request, array $sweep): array {
		$request['status'] = 'EXPIRED';
		$sweep['objectService']->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $sweep['register'], schema: $sweep['schema'])),
			_rbac: false
		);
		$this->documentLock?->release(request: $request);
		$this->expirePendingSigners(request: $request);

		return $request;

	}//end markExpired()

	/**
	 * Mark every still-PENDING signer record of an expired request EXPIRED.
	 *
	 * The signerRecord schema's daily signingDeadline rule reminds every PENDING
	 * signer, so a signer left PENDING on an expired request would be reminded
	 * of it forever. A record that cannot be read or saved is skipped: the
	 * request has expired and that is not undone.
	 *
	 * @param array<string, mixed> $request The expired request, with its signerIds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-signing-request-expires
	 */
	private function expirePendingSigners(array $request): void {
		$reader = new SigningRecordReader(settingsService: $this->settingsService);
		foreach (($request['signerIds'] ?? []) as $signerId) {
			try {
				$reader->settleIfPending(signerId: (string)$signerId, status: 'EXPIRED');
			} catch (\Throwable $e) {
				$this->logger->warning('[SigningExpirationJob] Signer record ' . $signerId . ' not expired: ' . $e->getMessage());
			}
		}

	}//end expirePendingSigners()

	/**
	 * Write the audit event of an expired request; a failed write is logged, not thrown.
	 *
	 * @param array<string, mixed> $request The expired request.
	 * @param array<string, mixed> $sweep   The sweep, for its moment.
	 *
	 * @return void
	 */
	private function auditExpiry(array $request, array $sweep): void {
		$requestId = (string)($request['id'] ?? $request['uuid'] ?? '');
		try {
			$this->auditService->logEvent(event: $this->expiredEvent(request: $request, sweep: $sweep));
		} catch (Exception $e) {
			$this->logger->error(
				'[SigningExpirationJob] Failed to log audit event for ' . $requestId . ': ' . $e->getMessage()
			);
		}

	}//end auditExpiry()

	/**
	 * The audit event of an expired request.
	 *
	 * @param array<string, mixed> $request The expired request.
	 * @param array<string, mixed> $sweep   The sweep, for its moment (`now`).
	 *
	 * @return SigningAuditEvent The event.
	 */
	private function expiredEvent(array $request, array $sweep): SigningAuditEvent {
		$now     = $sweep['now'];
		$subject = new SigningAuditSubject(
			id: (string)($request['id'] ?? $request['uuid'] ?? ''),
			signatureLevel: (string)($request['signatureLevel'] ?? ''),
			provider: (string)($request['provider'] ?? '')
		);
		return new SigningAuditEvent(
			request: $subject,
			action: 'EXPIRED',
			actor: new SigningAuditActor(userId: 'system', displayName: 'System', ipAddress: '127.0.0.1'),
			metadata: ['deadline' => $request['deadline'], 'expiredAt' => $now->format(DateTimeInterface::ATOM)]
		);
	}//end expiredEvent()
}//end class
