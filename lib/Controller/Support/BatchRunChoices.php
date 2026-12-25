<?php

/**
 * Batch run choices
 *
 * The per-batch output format and sanitize choices of a batch anonymisation
 * run, or the 400 refusal for an invalid one.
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

use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IL10N;

/**
 * Resolves the output format and sanitize choices of a batch anonymisation run.
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
 */
final class BatchRunChoices {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Tenant configuration (default output format and sanitize flag).
	 * @param IL10N      $l10n      Translator for the refusal.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * Resolve the per-batch output format and sanitize choices, or the refusal for an invalid one.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return array<string, mixed> refusal (JSONResponse or null), outputFormat and sanitize.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
	 */
	public function resolve(array $params): array {
		// Anonymise-output-as-pdf-by-default: per-batch outputFormat.
		// Per-call value overrides tenant default; missing/invalid
		// values mirror AnonymizationController semantics.
		$outputFormat = $this->resolveOutputFormat(params: $params);
		if ($outputFormat === null) {
			return ['refusal' => $this->invalidOutputFormatResponse()];
		}

		// Optional `sanitize`: per-batch value overrides the tenant default (false).
		$sanitize = (new SanitizeChoice(appConfig: $this->appConfig))->resolve(params: $params);
		if ($sanitize === null) {
			return ['refusal' => new JSONResponse(['error' => $this->l10n->t('Invalid sanitize: must be a boolean')], 400)];
		}

		return ['refusal' => null, 'outputFormat' => $outputFormat, 'sanitize' => $sanitize];

	}//end resolve()

	/**
	 * The 400 answer for an output format outside the valid set.
	 *
	 * @return JSONResponse The refusal naming the valid formats.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
	 */
	private function invalidOutputFormatResponse(): JSONResponse {
		return new JSONResponse(
			[
				'error' => sprintf(
					'Invalid outputFormat: must be one of %s',
					implode(', ', OutputFormatChoice::VALID_OUTPUT_FORMATS)
				),
			],
			400
		);

	}//end invalidOutputFormatResponse()

	/**
	 * Resolve the effective `outputFormat` for this batch call.
	 *
	 * Per-batch value overrides tenant default; tenant default defaults
	 * to `"pdf-only"`. Returns null when an invalid per-call value was
	 * supplied; the caller maps that to HTTP 400.
	 *
	 * @param array<string,mixed> $params Request params.
	 *
	 * @return string|null Resolved outputFormat or null on invalid input.
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-anonymization
	 */
	private function resolveOutputFormat(array $params): ?string {
		return (new OutputFormatChoice(appConfig: $this->appConfig))->resolve(params: $params);

	}//end resolveOutputFormat()
}//end class
