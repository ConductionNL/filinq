<?php

/**
 * LibreSign completion
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Kernel\Contracts\LibreSignCompletionInterface;
use OCA\Filinq\Kernel\SigningAuditActor;
use OCA\Filinq\Kernel\SigningAuditEvent;
use OCA\Filinq\Kernel\SigningAuditSubject;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Concludes a LibreSign request when LibreSign has.
 *
 * LibreSign runs the signer flow, so nothing in Filinq sees the last
 * signature. This reads every open LibreSign request back from LibreSign:
 * signed means the signed PDF becomes a new version of the document through
 * the same path an in-app signature takes, the request completes and the
 * audit trail records it; withdrawn in LibreSign means cancelled here. A
 * request LibreSign has not finished is left alone.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/libresign-signing-provider/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Three of its types are the
 * audit event's value objects (SigningAuditEvent, SigningAuditSubject,
 * SigningAuditActor): the completion writes one audit entry per concluded request.
 */
class LibreSignCompletion implements LibreSignCompletionInterface {

	/**
	 * Constructor
	 *
	 * @param SettingsService          $settings  The register binding and object service
	 * @param SigningProviderFactory   $providers Resolves the LibreSign provider
	 * @param SignedArtifactProducer   $producer  Stores the signed file as a new version
	 * @param SigningAuditService      $audit     The hash-chained audit trail
	 * @param SigningConclusionEmitter $emitter   Tells a waiting consumer app
	 * @param LoggerInterface          $logger    Logger
	 * @param SigningDocumentLock|null $documentLock Releases the signing lock of a concluded request; null releases nothing
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settings,
		private readonly SigningProviderFactory $providers,
		private readonly SignedArtifactProducer $producer,
		private readonly SigningAuditService $audit,
		private readonly SigningConclusionEmitter $emitter,
		private readonly LoggerInterface $logger,
		private readonly ?SigningDocumentLock $documentLock = null,
	) {

	}//end __construct()

	/**
	 * Read every open LibreSign request back from LibreSign.
	 *
	 * @return int How many requests concluded (completed or cancelled).
	 *
	 * @spec openspec/changes/archive/2026-09-29-libresign-signing-provider/tasks.md#task-3.1
	 */
	public function syncAll(): int {
		$objects = $this->settings->getObjectService();
		$binding = $this->settings->resolveSigningRequestBinding();
		if ($objects === null || $binding === null) {
			return 0;
		}

		try {
			$provider = $this->providers->getProvider(identifier: LibreSignProvider::IDENTIFIER);
		} catch (Throwable) {
			// LibreSign is not enabled: nothing can conclude there.
			return 0;
		}

		$concluded = 0;
		foreach (['PENDING', 'IN_PROGRESS'] as $status) {
			foreach ($this->requestsWith(store: ['objects' => $objects, 'binding' => $binding], status: $status) as $result) {
				$concluded += $this->syncOne(
					request: $this->toArray(result: $result),
					run: ['provider' => $provider, 'objects' => $objects, 'binding' => $binding]
				);
			}
		}

		return $concluded;

	}//end syncAll()

	/**
	 * The signing requests in one status.
	 *
	 * @param array{objects: object, binding: array<string, mixed>} $store  The OpenRegister object service and the register and schema of the
	 *                                                                      signing requests.
	 * @param string                                                $status The status to read.
	 *
	 * @return iterable<mixed>
	 */
	private function requestsWith(array $store, string $status): iterable {
		return $store['objects']->findAll(
			['filters' => ['register' => $store['binding']['register'], 'schema' => $store['binding']['schema'], 'status' => $status]],
			_rbac: false
		);
	}//end requestsWith()

	/**
	 * Read one request back from LibreSign; a request of another provider, or not yet sent, is left alone.
	 *
	 * A failure is logged and counts as not concluded, so one broken request does not stop the sweep.
	 *
	 * @param array<string, mixed> $request The signing request.
	 * @param array<string, mixed> $run     provider, objects (OR's ObjectService) and binding.
	 *
	 * @return int 1 when the request concluded, else 0.
	 */
	private function syncOne(array $request, array $run): int {
		if (($request['provider'] ?? '') !== LibreSignProvider::IDENTIFIER || (string)($request['externalId'] ?? '') === '') {
			return 0;
		}

		try {
			return $this->sync(request: $request, run: $run);
		} catch (Throwable $e) {
			$this->logger->error(
				'LibreSign request ' . (string)($request['id'] ?? '') . ' could not be concluded: ' . $e->getMessage(),
				['exception' => $e]
			);
		}

		return 0;

	}//end syncOne()

	/**
	 * Conclude one request if LibreSign has.
	 *
	 * @param array<string, mixed> $request The open request
	 * @param array<string, mixed> $run     provider (the LibreSign provider), objects (OpenRegister's object service) and binding (where requests
	 *                                      are kept).
	 *
	 * @return int 1 when the request concluded, 0 when LibreSign is not done.
	 */
	private function sync(array $request, array $run): int {
		$state = $run['provider']->checkStatus(externalId: (string)$request['externalId']);
		$metadata = ['externalId' => $request['externalId'], 'libresignSigners' => $state['signers']];

		if ($state['status'] === 'CANCELLED') {
			$this->cancel(request: $request, run: ($run + ['metadata' => $metadata]));
			return 1;
		}

		if ($state['status'] !== 'COMPLETED') {
			return 0;
		}

		// The declared lifecycle only reaches COMPLETED from IN_PROGRESS.
		if ($request['status'] === 'PENDING') {
			$request['status'] = 'IN_PROGRESS';
			$request = $this->persist(request: $request, store: $run);
		}

		$reference = $this->produceUnlocked(request: $request);
		$request['status'] = 'COMPLETED';
		$request['signedDocumentRef'] = $reference;
		$this->persist(request: $request, store: $run);
		$this->record(request: $request, action: 'COMPLETED', metadata: $metadata);
		$this->emitter->emitIfDelegated(request: $request, status: 'signed', signedDocumentRef: $reference);

		return 1;

	}//end sync()

	/**
	 * Produce the signed artifact with the signing lock released, and take the lock again when that fails.
	 *
	 * The signed file is written over the document, so the lock goes first.
	 *
	 * @param array<string, mixed> $request The request whose document is locked.
	 *
	 * @return mixed The reference of the signed artifact.
	 */
	private function produceUnlocked(array $request): mixed {
		$this->documentLock?->release(request: $request);
		$produced = false;
		try {
			$reference = $this->producer->produce(request: $request);
			$produced = true;
			return $reference;
		} finally {
			if ($produced === false) {
				$this->documentLock?->lock(request: $request);
			}
		}

	}//end produceUnlocked()

	/**
	 * Save a request to its register and schema.
	 *
	 * @param array<string, mixed> $request The request to save
	 * @param array<string, mixed> $store   objects (OpenRegister's object service) and binding (where requests are kept, register and schema).
	 *
	 * @return array<string, mixed> The saved request.
	 */
	private function persist(array $request, array $store): array {
		return $this->toArray(
			result: $store['objects']->saveObject(
				object: $request,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $store['binding']['register'], schema: $store['binding']['schema'])),
				_rbac: false
			)
		);

	}//end persist()

	/**
	 * Mark a request LibreSign cancelled as CANCELLED, record it and tell its delegate.
	 *
	 * @param array<string, mixed> $request The open request
	 * @param array<string, mixed> $run     objects (OpenRegister's object service), binding (where requests are kept) and metadata (the audit metadata).
	 *
	 * @return void
	 */
	private function cancel(array $request, array $run): void {
		$request['status'] = 'CANCELLED';
		$this->documentLock?->release(request: $request);
		$run['objects']->saveObject(
			object: $request,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $run['binding']['register'], schema: $run['binding']['schema'])),
			_rbac: false
		);
		$this->record(request: $request, action: 'CANCELLED', metadata: $run['metadata']);
		$this->emitter->emitIfDelegated(request: $request, status: 'cancelled');

	}//end cancel()

	/**
	 * Write the audit entry for a conclusion.
	 *
	 * @param array<string, mixed> $request  The request
	 * @param string               $action   COMPLETED or CANCELLED
	 * @param array<string, mixed> $metadata The LibreSign details
	 *
	 * @return void
	 */
	private function record(array $request, string $action, array $metadata): void {
		$this->audit->logEvent(
			event: new SigningAuditEvent(
				request: new SigningAuditSubject(
					id: (string)($request['id'] ?? $request['uuid'] ?? ''),
					signatureLevel: (string)($request['signatureLevel'] ?? ''),
					provider: LibreSignProvider::IDENTIFIER
				),
				action: $action,
				actor: new SigningAuditActor(userId: 'system', displayName: 'LibreSign', ipAddress: '127.0.0.1'),
				metadata: $metadata
			)
		);

	}//end record()

	/**
	 * An object as an array.
	 *
	 * @param mixed $result What OpenRegister returned
	 *
	 * @return array<string, mixed>
	 */
	private function toArray(mixed $result): array {
		if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
			return $result->jsonSerialize();
		}

		return (array)$result;

	}//end toArray()
}//end class
