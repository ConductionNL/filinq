<?php

/**
 * Correspondence huisstijl loader
 *
 * Finds the house style a letter is rendered with: a named huisstijl object
 * in OpenRegister, or the managed house style of the user's token set.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\HuisstijlProfileSync;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Loads the huisstijl configuration for one letter.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 */
final class CorrespondenceHuisstijlLoader {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface            $container      Resolves the profile sync when thematiq is present
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService
	 * @param LoggerInterface               $logger         Logger for error reporting
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Load the huisstijl compose options name (or the managed default), for the requesting user when one is given.
	 *
	 * @param array<string, mixed> $options The compose options (huisstijlId, userId).
	 *
	 * @return array<string, mixed>|null The huisstijl, or null when none applies.
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 */
	public function loadFor(array $options): ?array {
		$requester = null;
		if (is_string($options['userId'] ?? null) === true) {
			$requester = $options['userId'];
		}

		return $this->load(huisstijlId: ($options['huisstijlId'] ?? null), uid: $requester);

	}//end loadFor()

	/**
	 * Load huisstijl configuration from OpenRegister
	 *
	 * Without an id the managed house style of the user's thematiq token set
	 * applies; a named id always wins.
	 *
	 * @param string|null $huisstijlId Optional specific huisstijl UUID
	 * @param string|null $uid         The requesting user; null for the signed-in user
	 *
	 * @return array|null The huisstijl configuration or null if not found
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	public function load(string|null $huisstijlId, string|null $uid = null): array|null {
		if ($huisstijlId === null || $huisstijlId === '') {
			return $this->managed(uid: $uid);
		}

		return (new HuisstijlReader(objectResolver: $this->objectResolver, logger: $this->logger))->byId(huisstijlId: $huisstijlId);

	}//end load()

	/**
	 * The managed house style of the user's token set, or null without thematiq.
	 *
	 * @param string|null $uid The requesting user; null for the signed-in user
	 *
	 * @return array|null The managed house style
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	private function managed(?string $uid): ?array {
		try {
			$sync = $this->container->get(HuisstijlProfileSync::class);
		} catch (\Throwable) {
			return null;
		}

		if (($sync instanceof HuisstijlProfileSync) === false) {
			return null;
		}

		return $sync->syncFor(uid: $uid);

	}//end managed()
}//end class
