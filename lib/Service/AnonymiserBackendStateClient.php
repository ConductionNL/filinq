<?php

/**
 * Anonymiser Backend State Client
 *
 * Reads OpenRegister's AnonymisationBackendService, which owns the choice of
 * entity-detection backend, its probes and their availability (ADR-017).
 * Filinq never asks IAppManager or AppAPI itself.
 *
 * When OpenRegister cannot answer, the client says the state is unknown. It
 * used to say `regex`, which is a real backend that finds real BSNs, so an
 * instance with no detector at all read as one with a weak detector, and an
 * anonymisation run had no way to tell (anonymisation-fails-closed-without-a-detector).
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use JsonSerializable;
use OCA\Filinq\Exception\DetectionUnavailableException;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCA\Filinq\Kernel\Contracts\AnonymiserBackendStateClientInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Wraps the OpenRegister AnonymisationBackendService::getState() call.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-1
 */
class AnonymiserBackendStateClient implements AnonymiserBackendStateClientInterface {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container DI container used for lazy service resolution.
	 * @param LoggerInterface $logger Logger for debug/warning output.
	 * @param OpenRegisterAvailabilityService|null $engine Whether OpenRegister verifies the copies it writes.
	 *                                                     The container always supplies it; null only where
	 *                                                     a test builds the client without it.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly ?OpenRegisterAvailabilityService $engine = null,
	) {
	}//end __construct()

	/**
	 * Retrieve the current anonymisation backend state.
	 *
	 * Keys: `known` (bool, false when OpenRegister could not be read),
	 * `entityRecognitionEnabled` (bool|null), `activeMethod` and
	 * `effectiveMethod` (string|null, OpenRegister's own values),
	 * `effectiveAvailable` (bool, the probe of the effective backend) and
	 * `backends` (array, OpenRegister's per-backend records).
	 *
	 * @return array{known: bool, entityRecognitionEnabled: bool|null, activeMethod: string|null,
	 *               effectiveMethod: string|null, effectiveAvailable: bool, backends: array<string, mixed>}
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-1
	 */
	public function getState(): array {
		try {
			$service = $this->container->get(self::OR_SERVICE);
			$raw = $service->getState();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'OpenRegister AnonymisationBackendService could not be read; the detection state is unknown',
				['exception' => $e->getMessage()]
			);
			return $this->unknownState();
		}

		if ($raw instanceof JsonSerializable === true) {
			$raw = $raw->jsonSerialize();
		}

		if (is_array($raw) === false || isset($raw['effectiveMethod']) === false) {
			$this->logger->warning('OpenRegister AnonymisationBackendService answered in a shape filinq does not know');
			return $this->unknownState();
		}

		return self::knownState(raw: $raw);

	}//end getState()

	/**
	 * The state OpenRegister answered, in filinq's shape.
	 *
	 * @param array<string, mixed> $raw OpenRegister's state, with an effectiveMethod.
	 *
	 * @return array<string, mixed> The known state.
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-1
	 */
	private static function knownState(array $raw): array {
		$backends = (array)($raw['backends'] ?? []);
		$effective = (string)$raw['effectiveMethod'];

		return [
			'known' => true,
			'entityRecognitionEnabled' => (bool)($raw['entityRecognitionEnabled'] ?? false),
			'activeMethod' => (string)($raw['activeMethod'] ?? $effective),
			'effectiveMethod' => $effective,
			'effectiveAvailable' => (($backends[$effective]['available'] ?? false) === true),
			'backends' => $backends,
		];

	}//end knownState()

	/**
	 * Why an anonymisation run must be refused under this state, or null when a
	 * detector is live.
	 *
	 * @param array<string, mixed> $state A state from {@see getState()}.
	 *
	 * @return string|null One of the REFUSE_* reasons, or null.
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-2
	 */
	public function refusalReason(array $state): ?string {
		if (($state['known'] ?? false) !== true) {
			return self::REFUSE_UNKNOWN;
		}

		if (($state['entityRecognitionEnabled'] ?? false) !== true) {
			return self::REFUSE_DISABLED;
		}

		if (($state['effectiveAvailable'] ?? false) !== true) {
			return self::REFUSE_UNAVAILABLE;
		}

		return null;

	}//end refusalReason()

	/**
	 * Which admin warning this state calls for, or null when a real detector is live.
	 *
	 * `unknown`, `disabled` and `unavailable` mean anonymisation is refused;
	 * `regex` means it runs with pattern matching only, which finds numbers and
	 * addresses of a known shape but no names.
	 *
	 * @param array<string, mixed> $state A state from {@see getState()}.
	 *
	 * @return string|null One of unknown, disabled, unavailable, regex, or null.
	 *
	 * @spec openspec/changes/archive/2026-09-29-anonymisation-fails-closed-without-a-detector/tasks.md#task-4
	 */
	public function warningFor(array $state): ?string {
		$kinds = [
			self::REFUSE_UNKNOWN => 'unknown',
			self::REFUSE_DISABLED => 'disabled',
			self::REFUSE_UNAVAILABLE => 'unavailable',
		];
		$reason = $this->refusalReason(state: $state);
		if ($reason !== null) {
			return $kinds[$reason];
		}

		if ($state['effectiveMethod'] === 'regex') {
			return 'regex';
		}

		return null;

	}//end warningFor()

	/**
	 * The state when OpenRegister could not be read.
	 *
	 * @return array{known: false, entityRecognitionEnabled: null, activeMethod: null,
	 *               effectiveMethod: null, effectiveAvailable: false, backends: array<string, mixed>}
	 */
	private function unknownState(): array {
		return [
			'known' => false,
			'entityRecognitionEnabled' => null,
			'activeMethod' => null,
			'effectiveMethod' => null,
			'effectiveAvailable' => false,
			'backends' => [],
		];

	}//end unknownState()
	/**
	 * Refuse a run when the installed OpenRegister does not verify the copy it writes.
	 *
	 * @return void
	 *
	 * @throws EngineVerificationMissingException When OpenRegister returns no `verification`.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-1
	 */
	public function assertEngineVerifies(): void {
		$this->engine?->assertEngineVerifies();
	}//end assertEngineVerifies()
}//end class
