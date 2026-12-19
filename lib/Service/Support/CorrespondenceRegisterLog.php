<?php

/**
 * Correspondence register log
 *
 * Writes one entry to the correspondence register for each generated letter.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-register-logging
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use Exception;
use OCA\Filinq\Service\CorrespondenceRequest;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Logs generated correspondence to the correspondence register.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-register-logging
 */
final class CorrespondenceRegisterLog {

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService
	 * @param LoggerInterface               $logger         Logger for error reporting
	 * @param string                        $defaultFormat  The format used when the request names none
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
		private readonly string $defaultFormat='',
	) {

	}//end __construct()

	/**
	 * Log a generated letter to the correspondence register.
	 *
	 * @param CorrespondenceRequest $request The template and generation options
	 * @param array                 $outcome templateName, dataRefs, status (generated|failed), errorMessage
	 *
	 * @return array The created correspondence register entry
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-correspondence-register-logging
	 */
	public function record(CorrespondenceRequest $request, array $outcome): array {
		try {
			$entry = $this->entry(request: $request, outcome: $outcome);
			$entry['format'] ??= $this->defaultFormat;

			$target = new ObjectFindTarget(register: 'filinq', schema: 'correspondence');
			return $this->asArray(result: $this->objectResolver->resolve()->saveObject(object: $entry, options: new ObjectSaveOptions(target: $target)));
		} catch (Exception $e) {
			$this->logger->error(
				message: 'Failed to log correspondence: ' . $e->getMessage(),
				context: ['templateId' => $request->templateId, 'status' => $outcome['status']]
			);
			return [];
		}//end try

	}//end record()

	/**
	 * A saved object as an array.
	 *
	 * @param mixed $result The ObjectEntity or array saveObject() returned.
	 *
	 * @return array The saved entry.
	 */
	private function asArray(mixed $result): array {
		if (is_object($result) === true && method_exists(object_or_class: $result, method: 'jsonSerialize') === true) {
			return $result->jsonSerialize();
		}

		return $result;
	}//end asArray()

	/**
	 * The correspondence log entry for one generated document.
	 *
	 * The recipient is the first data reference's id, when it has one.
	 *
	 * @param CorrespondenceRequest $request The generation request.
	 * @param array<string, mixed>  $outcome The template name, data refs, status and error of the generation.
	 *
	 * @return array<string, mixed> The entry; its format is null when the request names none.
	 */
	private function entry(CorrespondenceRequest $request, array $outcome): array {
		$options = $request->options;

		return [
			'templateId' => $request->templateId,
			'templateName' => $outcome['templateName'],
			'recipientId' => ($outcome['dataRefs'][0]['id'] ?? ''),
			'recipientType' => $options['recipientType'] ?? '',
			'caseReference' => $options['caseReference'] ?? '',
			'generatedAt' => date('c'),
			'format' => ($options['format'] ?? null),
			'status' => $outcome['status'],
			'generatedBy' => $options['userId'] ?? '',
			'errorMessage' => $outcome['errorMessage'],
		] + ($outcome['extra'] ?? []);
	}//end entry()
}//end class
