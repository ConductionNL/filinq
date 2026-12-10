<?php

/**
 * Signing Sequence Provisioner
 *
 * Provisions an OpenRegister task sequence for one signing request: one
 * position per signer, in signing order, with only the first enabled. The
 * template declares `approvingOutcomes: ["approved"]`, so a signer who only
 * ticks a task `done` has not signed and the next signer is not asked.
 *
 * OR's sequence service is resolved by FQN string at call time, so this class
 * loads with OpenRegister absent.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-10-migrate-signing-to-or-tasks/tasks.md#5-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use InvalidArgumentException;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Builds the signing template and hands it to OR's task sequence service.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-10-migrate-signing-to-or-tasks/tasks.md#5-1
 */
class SigningSequenceProvisioner {

	/**
	 * OR's task sequence service, resolved by name so no OR type is imported.
	 *
	 * @var string
	 */
	public const SEQUENCE_SERVICE_CLASS = 'OCA\OpenRegister\Service\Task\TaskSequenceServiceInterface';

	/**
	 * The only outcome that counts as a signature. `done` is deliberately absent.
	 *
	 * @var array<int, string>
	 */
	public const APPROVING_OUTCOMES = ['approved'];

	/**
	 * The chain key every signing sequence carries.
	 *
	 * @var string
	 */
	public const CHAIN_KEY = 'signing';

	/**
	 * Namespace for the deterministic template id.
	 *
	 * @var string
	 */
	private const TEMPLATE_ID_NS = 'filinq-signing-template';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OR's task sequence service.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {

	}//end __construct()

	/**
	 * The template a signing sequence is provisioned from.
	 *
	 * @param array<int, string> $signerRoles The group each signing position is offered to, in signing order.
	 *
	 * @return array<string, mixed> The template: identity, approving outcomes and one position per signer.
	 *
	 * @throws InvalidArgumentException When no signer role is given or a role is blank.
	 *
	 * @spec openspec/changes/archive/2026-12-10-migrate-signing-to-or-tasks/tasks.md#5-1
	 */
	public function template(array $signerRoles): array {
		$positions = [];
		foreach (array_values($signerRoles) as $index => $role) {
			$role = trim((string) $role);
			if ($role === '') {
				throw new InvalidArgumentException('A signing position needs a signer role.');
			}

			$positions[] = [
				'order' => ($index + 1),
				'role'  => $role,
			];
		}

		if ($positions === []) {
			throw new InvalidArgumentException('A signing sequence needs at least one signer.');
		}

		return [
			'templateId'        => self::templateId(),
			'templateVersion'   => 1,
			'name'              => self::CHAIN_KEY,
			'approvingOutcomes' => self::APPROVING_OUTCOMES,
			'positions'         => $positions,
		];
	}//end template()

	/**
	 * Provision the sequence for one signing request.
	 *
	 * @param string             $requestUuid The signingRequest object the sequence is anchored on.
	 * @param array<int, string> $signerRoles The group each signing position is offered to, in signing order.
	 * @param string|null        $requesterId Who sent the document for signing.
	 * @param int|null           $registerId  The signingRequest register.
	 *
	 * @return object The provisioned, running OR task sequence.
	 *
	 * @throws InvalidArgumentException When the request uuid or a signer role is blank.
	 * @throws RuntimeException         When OpenRegister's sequence service is unavailable.
	 *
	 * @spec openspec/changes/archive/2026-12-10-migrate-signing-to-or-tasks/tasks.md#5-1
	 */
	public function provision(string $requestUuid, array $signerRoles, ?string $requesterId=null, ?int $registerId=null): object {
		if (trim($requestUuid) === '') {
			throw new InvalidArgumentException('A signing sequence needs the signing request it is about.');
		}

		$template = $this->template(signerRoles: $signerRoles);

		try {
			$service = $this->container->get(self::SEQUENCE_SERVICE_CLASS);
		} catch (Throwable $e) {
			throw new RuntimeException('OpenRegister task sequences are not available.', 0, $e);
		}

		return $service->provision(
			$service->chain($template),
			$service->anchorOf($requestUuid, $requesterId, $registerId)
		);
	}//end provision()

	/**
	 * The deterministic, uuid-shaped template id of the signing chain.
	 *
	 * @return string The template id.
	 */
	private static function templateId(): string {
		// NOSEMGREP: php.lang.security.weak-crypto.weak-crypto -- The hash only derives a stable identifier.
		$hash = md5(self::TEMPLATE_ID_NS . ':' . self::CHAIN_KEY);

		return sprintf(
			'%s-%s-%s-%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 12, 4),
			substr($hash, 16, 4),
			substr($hash, 20, 12)
		);
	}//end templateId()
}//end class
