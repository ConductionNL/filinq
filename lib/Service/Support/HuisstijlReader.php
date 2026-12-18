<?php

/**
 * Huisstijl reader
 *
 * Reads one named huisstijl object from OpenRegister, for both the document
 * render pipeline and the correspondence loader.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;

/**
 * Reads one huisstijl object by its id.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 */
final class HuisstijlReader {

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService
	 * @param LoggerInterface               $logger         Logs a huisstijl that could not be read
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The huisstijl with this id, or null when it is missing or cannot be read.
	 *
	 * @param string $huisstijlId The huisstijl UUID
	 *
	 * @return array|null The huisstijl configuration
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 */
	public function byId(string $huisstijlId): ?array {
		try {
			return $this->rowOf(
				result: $this->objectResolver->resolve()->find(
					id: $huisstijlId,
					options: new ObjectFindOptions(register: 'filinq', schema: 'huisstijl')
				)
			);
		} catch (Exception $e) {
			$this->logger->warning(
				message: 'Failed to load huisstijl: ' . $e->getMessage(),
				context: ['huisstijlId' => $huisstijlId]
			);
			return null;
		}

	}//end byId()

	/**
	 * A find() result as an array, or null when it is empty.
	 *
	 * @param mixed $result The object entity or array find() returned
	 *
	 * @return array|null The huisstijl configuration
	 */
	private function rowOf(mixed $result): ?array {
		if (empty($result) === true) {
			return null;
		}

		if (is_object($result) === true && method_exists(object_or_class: $result, method: 'jsonSerialize') === true) {
			return $result->jsonSerialize();
		}

		return $result;

	}//end rowOf()
}//end class
