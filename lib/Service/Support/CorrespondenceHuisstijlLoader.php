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

use Exception;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\HuisstijlProfileSync;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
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
	public function load(?string $huisstijlId, ?string $uid = null): ?array {
		if ($huisstijlId === null || $huisstijlId === '') {
			return $this->managed(uid: $uid);
		}

		try {
			$result = $this->objectResolver->resolve()->find(
				id: $huisstijlId,
				options: new ObjectFindOptions(register: 'filinq', schema: 'huisstijl')
			);

			if (empty($result) === true) {
				return null;
			}

			if (is_object($result) === true
				&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
			) {
				return $result->jsonSerialize();
			}

			return $result;
		} catch (Exception $e) {
			$this->logger->warning(
				message: 'Failed to load huisstijl: ' . $e->getMessage(),
				context: ['huisstijlId' => $huisstijlId]
			);
			return null;
		}//end try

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
