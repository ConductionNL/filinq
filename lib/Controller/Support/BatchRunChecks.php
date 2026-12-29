<?php

/**
 * Batch run checks
 *
 * The checks a batch anonymisation request passes in order, with the first
 * refusal as a ready response, or the validated request with its choices.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller\Support;

use OCA\Filinq\Kernel\Contracts\BatchRequestServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Checks a batch anonymisation request: body, choices, unredacted entries, engine.
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */
final class BatchRunChecks {

	/**
	 * Constructor.
	 *
	 * @param BatchRequestServiceInterface $batchRequest Request validation and scope for the batch endpoints.
	 * @param IAppConfig                   $appConfig    Tenant configuration (default output format and sanitize flag).
	 * @param IL10N                        $l10n         Translator for the refusal.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly BatchRequestServiceInterface $batchRequest,
		private readonly IAppConfig $appConfig,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Check the batch request in order and return the first refusal, or the validated request with its choices.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> refusal (JSONResponse or null), validated, outputFormat and sanitize.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
	 */
	public function check(array $params): array {
		$validated = $this->batchRequest->validateBody(params: $params);
		if ($validated['error'] !== null) {
			return $this->refusalOf(error: $validated['error']);
		}

		$choices = (new BatchRunChoices(appConfig: $this->appConfig, l10n: $this->l10n))->resolve(params: $params);
		if ($choices['refusal'] !== null) {
			return $choices;
		}

		$later = $this->laterRefusal(validated: $validated);
		if ($later !== null) {
			return $later;
		}

		return ['refusal' => null, 'validated' => $validated, 'scope' => $this->batchRequest->resolveScope(params: $params)] + $choices;

	}//end check()

	/**
	 * The refusal of the checks that need a valid body: unredacted entries, then the engine.
	 *
	 * @param array<string, mixed> $validated The validated body.
	 *
	 * @return array<string, mixed>|null The refusal, or null when both pass.
	 */
	private function laterRefusal(array $validated): ?array {
		$error = $this->batchRequest->validateUnredactedEntries(entries: $validated['request']['unredactedEntities']);
		$error ??= ($this->batchRequest->engineRefusal()['refusal'] ?? null);

		if ($error === null) {
			return null;
		}

		return $this->refusalOf(error: $error);

	}//end laterRefusal()

	/**
	 * A refusal as the ready response.
	 *
	 * @param array<string, mixed> $error The refusal's body and status.
	 *
	 * @return array<string, mixed> The refusal entry.
	 */
	private function refusalOf(array $error): array {
		return ['refusal' => new JSONResponse($error['body'], $error['status'])];

	}//end refusalOf()
}//end class
