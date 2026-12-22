<?php

/**
 * Filinq Run Validation Checks Flow Operation
 *
 * Runs the document validation checks of a document-type profile on a file
 * and records the findings and the verdict. A blocking finding fails the run,
 * so the owner is told; warnings leave it succeeded with the findings.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow\Operation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Flow\Operation;

use OCA\Filinq\Kernel\Contracts\DocumentValidationServiceInterface;
use OCA\Filinq\Flow\FlowOperationOutcome;
use OCA\Filinq\Flow\FlowOperationTrigger;
use OCA\Filinq\Kernel\Contracts\ValidationProfileResolverInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\IL10N;
use OCP\IURLGenerator;
use Throwable;
use UnexpectedValueException;

/**
 * The Run validation checks operation.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow\Operation
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.5
 */
class RunValidationOperation extends AbstractFileOperation {

	/**
	 * Reason: a blocking finding.
	 */
	public const REASON_FAILED = 'validation_failed';

	/**
	 * Reason: the checks could not run.
	 */
	public const REASON_ERROR = 'validation_error';

	/**
	 * Constructor.
	 *
	 * @param IL10N                $l10n         Translates the name and description.
	 * @param IURLGenerator        $urlGenerator Builds the icon URL.
	 * @param FlowOperationTrigger $trigger      Queues the run.
	 * @param DocumentValidationServiceInterface $validation Runs the checks.
	 * @param ValidationProfileResolverInterface          $profiles   Knows the configured profiles.
	 *
	 * @return void
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urlGenerator,
		FlowOperationTrigger $trigger,
		private readonly DocumentValidationServiceInterface $validation,
		private readonly ValidationProfileResolverInterface $profiles,
	) {
		parent::__construct(l10n: $l10n, urlGenerator: $urlGenerator, trigger: $trigger);

	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The key.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.2
	 */
	public function key(): string {
		return 'validate';

	}//end key()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The translated name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.2
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Run validation checks');

	}//end getDisplayName()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The translated description.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.2
	 */
	public function getDescription(): string {
		return $this->l10n->t('Check a document against the validation profile of a document type and record what is wrong with it');

	}//end getDescription()

	/**
	 * Only `documentType` is accepted, and only a configured profile key.
	 *
	 * @param array<string, mixed> $config The decoded options.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException For an unknown option or document type.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.2
	 */
	protected function validateConfig(array $config): void {
		if (array_diff(array_keys($config), ['documentType']) !== []) {
			throw new UnexpectedValueException($this->l10n->t('Only a document type can be set for this operation'));
		}

		$type = $config['documentType'] ?? '';
		if (is_string($type) === false) {
			throw new UnexpectedValueException($this->l10n->t('The document type must be text'));
		}

		if ($type !== '' && in_array($type, $this->profiles->documentTypes(), true) === false) {
			throw new UnexpectedValueException($this->l10n->t('No validation profile exists for document type "%s"', [$type]));
		}

	}//end validateConfig()

	/**
	 * {@inheritDoc}
	 *
	 * @param File                 $file      The file.
	 * @param array<string, mixed> $config    `documentType`, optional.
	 * @param Folder               $ownerHome Unused.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-29-flow-operations/tasks.md#task-2.5
	 */
	public function execute(File $file, array $config, Folder $ownerHome): FlowOperationOutcome {
		$documentType = $this->documentType(config: $config);
		$result = $this->runValidation(file: $file, documentType: $documentType);
		if ($result === null) {
			return $this->couldNotRun();
		}

		$summary = $this->summary(result: $result, profile: ($documentType ?? 'default'));
		if ($summary['verdict'] === DocumentValidationServiceInterface::STATUS_FAILED) {
			return $this->checksFailed(summary: $summary);
		}

		return FlowOperationOutcome::succeeded(summary: $summary);
	}//end execute()

	/**
	 * The document type the flow configures, or null for the default profile.
	 *
	 * @param array<string, mixed> $config The operation config.
	 *
	 * @return string|null The document type.
	 */
	private function documentType(array $config): ?string {
		$type = (string) ($config['documentType'] ?? '');
		if ($type === '') {
			return null;
		}

		return $type;
	}//end documentType()

	/**
	 * Run the validation checks; null when they could not run.
	 *
	 * @param File        $file         The file.
	 * @param string|null $documentType The document type, or null for the default profile.
	 *
	 * @return array<string, mixed>|null The validation result.
	 */
	private function runValidation(File $file, ?string $documentType): ?array {
		try {
			return $this->validation->validate(file: $file, record: [], documentType: $documentType);
		} catch (Throwable) {
			return null;
		}
	}//end runValidation()

	/**
	 * The summary the flow records: profile, verdict and findings.
	 *
	 * @param array<string, mixed> $result  The validation result.
	 * @param string               $profile The profile the checks ran under.
	 *
	 * @return array<string, mixed> The summary.
	 */
	private function summary(array $result, string $profile): array {
		$findings = array_values((array) ($result['validationFindings'] ?? []));

		return [
			'documentType' => $profile,
			'verdict' => (string) ($result['validationStatus'] ?? ''),
			'findingCount' => count($findings),
			'findings' => $findings,
		];
	}//end summary()

	/**
	 * The outcome when the checks could not run.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 */
	private function couldNotRun(): FlowOperationOutcome {
		return FlowOperationOutcome::failed(
			reason: self::REASON_ERROR,
			message: $this->l10n->t('The validation checks could not run on this document')
		);
	}//end couldNotRun()

	/**
	 * The outcome when the document does not pass the checks.
	 *
	 * @param array<string, mixed> $summary The summary.
	 *
	 * @return FlowOperationOutcome The outcome.
	 *	 * @SuppressWarnings(PHPMD.StaticAccess) FlowOperationOutcome is a stateless helper or named
	 * constructor; an instance would add nothing.
	 */
	private function checksFailed(array $summary): FlowOperationOutcome {
		return FlowOperationOutcome::failed(
			reason: self::REASON_FAILED,
			message: $this->l10n->t('The document does not pass the validation checks'),
			summary: $summary
		);
	}//end checksFailed()
}//end class
