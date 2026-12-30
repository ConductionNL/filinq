<?php

/**
 * Batch anonymise checks
 *
 * The checks on a batch anonymisation request, in order: the body, the run
 * choices, the unredacted entries and the engine gate. The first refusal wins.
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
 * Checks a batch anonymisation request and returns the first refusal or the validated request.
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */
final class BatchAnonymizeChecks {

	/**
	 * Constructor.
	 *
	 * @param BatchRequestServiceInterface $batchRequest Validates the request and asks the engine gate.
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
	public function run(array $params): array {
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

	}//end run()

	/**
	 * The refusal of the unredacted entries or of the engine gate, or null when both pass.
	 *
	 * The engine gate (REQ-RWB-01): without OpenRegister's verdict no copy is
	 * written, so the whole batch is refused before it starts. Whether each
	 * document was checked is the engine's question too (REQ-RWB-02): its
	 * refusal is shown per document and the batch goes on with the next one.
	 *
	 * @param array<string, mixed> $validated The validated request.
	 *
	 * @return array<string, JSONResponse>|null The refusal, or null.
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
	 * Wrap a refusal (body and status) in the shape run() returns.
	 *
	 * @param array<string, mixed> $error The refusal with its body and status.
	 *
	 * @return array<string, JSONResponse> The refusal as a response.
	 */
	private function refusalOf(array $error): array {
		return ['refusal' => new JSONResponse($error['body'], $error['status'])];

	}//end refusalOf()
}//end class
