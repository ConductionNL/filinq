<?php
/**
 * Filinq SetupController.
 *
 * The ADR-042 first-time setup contract, in its smallest honest form:
 *
 *   GET  /api/setup/status            per-step state
 *   POST /api/setup/action/{actionId} run a privileged server-side action
 *
 * This app declares no configuration of its own yet, so the wizard orients and
 * offers the demo data the app ALREADY ships — a dataset generated from its own
 * schemas that no operator could previously reach. It deliberately does not
 * invent configuration steps: a wizard that asks questions the app does not act
 * on is worse than none.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Settings\FilinqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IAppConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use OCA\Filinq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Filinq\Kernel\Contracts\DomainFolderServiceInterface;
use OCA\Filinq\Kernel\Contracts\ExternalMountValidatorInterface;

/**
 * First-time setup wizard endpoints.
 *
 * @spec exclude First-time-setup action dispatch; ADR-042 contract, no per-app behavioural spec.
 */
class SetupController extends Controller {
	/**
	 * Setup contract version; matches manifest.setup.version.
	 *
	 * @var integer
	 */
	private const SETUP_VERSION = 1;

	/**
	 * App-config key recording that the demo-data step was DEALT WITH.
	 *
	 * Not "objects exist": an operator who declines has finished the step, and
	 * re-offering the import on every visit would make "no thanks" impossible to
	 * express. Since @conduction/nextcloud-vue 2.21 that also matters visually —
	 * an OUTSTANDING OPTIONAL step opens the wizard over every page
	 * (nextcloud-vue#806), so a step that can never be marked done is a dialog
	 * that never closes.
	 *
	 * @var string
	 */
	private const DEMO_DECIDED_KEY = 'demo_data_decided';

	/**
	 * App-config key holding the dataset the operator picked.
	 *
	 * The wizard's `choice` step writes it through `POST /api/setup/config`.
	 * Each card's Load button posts `{ dataset }` to the `load-demo-data`
	 * action, which stores the same key once the load succeeds, so both routes
	 * land in one place (`loadAction` on the step, wizard-dataset-card-load).
	 *
	 * @var string
	 */
	private const DATASET_KEY = 'demo_dataset';

	/**
	 * Constructor.
	 *
	 * @param IRequest        $request         The request.
	 * @param IAppConfig      $appConfig       Records the demo-data decision.
	 * @param LoggerInterface $logger          Records a failed import.
	 * @param DemoDataServiceInterface $demoDataService Imports the shipped demo dataset.
	 * @param ExternalMountValidatorInterface $mountValidator Names what the domain store cannot keep.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
		private readonly DemoDataServiceInterface $demoDataService,
		private readonly ExternalMountValidatorInterface $mountValidator,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * Report per-step setup status for the wizard.
	 *
	 * `completed` is deliberately TRUE: this app declares no REQUIRED step, so
	 * setup must never gate the app. The demo-data step is reported so the wizard
	 * can stop asking once it has an answer.
	 *
	 * @return JSONResponse The status document.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function status(): JSONResponse {
		$demoDecided = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, '') !== '';
		$picked      = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DATASET_KEY, '');

		return new JSONResponse(
			data: [
				'version'   => self::SETUP_VERSION,
				'completed' => true,
				// The choice step reads its options from here: it declares
				// `optionsSource: datasets` and no options of its own, so a
				// dataset missing from this list is a dataset nobody can pick.
				'datasets'  => $this->demoDataService->listChoices(),
				// Every id of `manifest.setup.steps`, asserted by the status
				// contract test: a step the server never reports stays open,
				// and an open step reopens the wizard on every page.
				'steps'     => [
					'welcome' => ['done' => true],
					// Answered once a card was picked ("None" included) or a load
					// ran. A pick without a load still counts: a wizard that
					// predates `loadAction` can only record the pick.
					'demo-data' => ['done' => ($demoDecided === true || $picked !== '')],
					// 🔴 REQ-CDF-06 SAYS "BEFORE ANY DOCUMENT IS STORED", AND THIS
					// IS THAT MOMENT. The wizard's status document is read before
					// an administrator has put anything in the domain folders, so
					// a store that cannot keep what reconciliation and the upload
					// policy need is named here rather than discovered the first
					// night the reconciler reports a refusal it cannot explain.
					'domain-store' => $this->domainStoreStep(),
					'done' => ['done' => true],
				],
			]
		);

	}//end status()

	/**
	 * What the store behind the domain folders can and cannot keep.
	 *
	 * 🔑 IT NEVER BLOCKS SETUP. `done` is true whatever the findings say: an
	 * administrator may legitimately run filinq on a store whose permissions are
	 * managed outside Nextcloud, and an outstanding optional step opens the
	 * wizard over every page. What they may not do is decide that without the
	 * consequence in front of them, so the findings travel with the step.
	 *
	 * 🔴 A VALIDATOR THAT THROWS MUST NOT TAKE THE WIZARD DOWN. This runs on the
	 * first screen an administrator sees; a storage backend that raises here
	 * would make setup unreachable, which is a worse failure than the one the
	 * check exists to report.
	 *
	 * @return array<string, mixed> The step.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function domainStoreStep(): array {
		try {
			$result = $this->mountValidator->validate(path: DomainFolderServiceInterface::ROOT);

			return [
				'done' => true,
				'ok' => $result['ok'],
				'findings' => $result['findings'],
			];
		} catch (\Throwable $e) {
			$this->logger->warning(
				'filinq.setup.domain-store-check-failed',
				['error' => $e->getMessage()]
			);

			// Reported as a finding of its own rather than as a pass. "The check
			// did not run" and "the store is fine" must not look the same.
			return self::unknownStoreStep(message: $e->getMessage());
		}//end try

	}//end domainStoreStep()

	/**
	 * The setup step for a store check that could not run: a finding of its own, never a pass.
	 *
	 * @param string $message Why the check could not run.
	 *
	 * @return array{done: bool, ok: bool, findings: array<int, array<string, string>>} The step.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private static function unknownStoreStep(string $message): array {
		return [
			'done' => true,
			'ok' => false,
			'findings' => [
				[
					'requirement' => 'check the store behind the domain folders',
					'verdict' => ExternalMountValidatorInterface::UNKNOWN,
					'message' => 'The store behind the domain folders could not be checked: ' . $message,
				],
			],
		];

	}//end unknownStoreStep()

	/**
	 * Persist the wizard's `choice` answer.
	 *
	 * @return JSONResponse `{ success, config }`.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function saveConfig(): JSONResponse {
		// 🔴 ONE NAMED KEY, NEVER A CALLER-SUPPLIED ONE. The body arrives from
		// the browser and this app's own settings share the appconfig namespace,
		// so looping over the posted keys would let this endpoint write any of
		// them. The key is written in the source; only its value comes from the
		// request.
		$value = $this->request->getParam(self::DATASET_KEY);
		if ($value === null) {
			return new JSONResponse(data: ['success' => true, 'config' => []]);
		}

		// The step is not `multiple`, but the wizard's contract allows a list, so
		// both shapes are read rather than one of them reaching `(string)`.
		$submitted = $value;
		if (is_array($value) === true) {
			$submitted = ($value[0] ?? null);
		}

		$refusal = $this->refuseDataset(value: $submitted);
		if ($refusal !== null) {
			return $refusal;
		}

		$datasetId = (string)$submitted;
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, $datasetId);

		return new JSONResponse(data: ['success' => true, 'config' => [self::DATASET_KEY => $datasetId]]);

	}//end saveConfig()

	/**
	 * Run a privileged server-side setup action.
	 *
	 * Admin-only by Nextcloud's default for an un-attributed method.
	 *
	 * @param string $actionId One of `install-demo-data` | `skip-demo-data`.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec exclude Setup action dispatch; ADR-042 contract, no per-app behavioural spec.
	 */
	#[AuthorizedAdminSetting(FilinqAdmin::class)]
	public function runAction(string $actionId): JSONResponse {
		// `install-demo-data` is the id the step used before it asked WHICH
		// dataset, and it still means "import the one this app ships". Kept so
		// an older manifest, a runbook or a script that posts it keeps working.
		if ($actionId === 'load-demo-data' || $actionId === 'install-demo-data') {
			return $this->loadDataset(actionId: $actionId);
		}

		// DECLINING IS AN ANSWER — see DEMO_DECIDED_KEY.
		//
		// 🔴 AND IT ANSWERS *BOTH* STEPS. The wizard now has a choice step and a
		// run-action step; closing only the second leaves the first outstanding,
		// and CnAppRoot opens the wizard while ANY optional step is outstanding.
		if ($actionId === 'skip-demo-data') {
			return $this->declineDataset();
		}

		return new JSONResponse(
			data: ['success' => false, 'message' => 'Unknown setup action: ' . $actionId],
			statusCode: Http::STATUS_NOT_FOUND,
		);

	}//end runAction()

	/**
	 * Import the dataset a card's Load button posted as `dataset`, or the
	 * stored pick when nothing is posted.
	 *
	 * Reports the FAILURE rather than a quiet success: an operator who asked for
	 * example data and got none must be told, which is why
	 * DemoDataService::install() throws instead of returning an empty result.
	 *
	 * @param string $actionId The action that asked, which decides whether an
	 *                         unanswered choice is refused or means the shipped set.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function loadDataset(string $actionId): JSONResponse {
		$picked = $this->pickedDataset(actionId: $actionId);
		if ($picked instanceof JSONResponse) {
			return $picked;
		}

		if ($picked === DemoDataServiceInterface::NONE_DATASET) {
			return $this->declineDataset();
		}

		return $this->importDataset(dataset: $picked);
	}//end loadDataset()

	/**
	 * The dataset to load: the posted one, else the stored pick, else the
	 * shipped set for the legacy action.
	 *
	 * @param string $actionId The action that asked.
	 *
	 * @return string|JSONResponse The dataset id, or a 400 refusal.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function pickedDataset(string $actionId): string|JSONResponse {
		$picked = $this->appConfig->getValueString(AppIdentity::APP_ID, self::DATASET_KEY, '');

		// The card's Load button names its dataset in the body. An older wizard
		// posts nothing and relies on the choice stored a step earlier. Nothing
		// is stored before the load succeeds: a failed load must leave the step
		// open for an operator who asked for data and got none.
		$posted = $this->request->getParam('dataset');
		if ($posted !== null) {
			$refusal = $this->refuseDataset(value: $posted);
			if ($refusal !== null) {
				return $refusal;
			}

			$picked = (string)$posted;
		}

		// The legacy id carries no answer, so it means the shipped dataset. A
		// caller that posts it has said which one by posting it.
		if ($actionId === 'install-demo-data' && $picked === '') {
			$picked = DemoDataServiceInterface::DEMO_DATASET;
		}

		// 🔴 NO SILENT DEFAULT. Importing here because the operator clicked Run
		// one step early would plant example objects nobody asked for, which is
		// the failure this whole step exists to avoid.
		if ($picked === '') {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'Pick a dataset first.'],
				statusCode: Http::STATUS_BAD_REQUEST,
			);
		}

		return $picked;
	}//end pickedDataset()

	/**
	 * Record that no example data is wanted, which answers both setup steps.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function declineDataset(): JSONResponse {
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, DemoDataServiceInterface::NONE_DATASET);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'skipped');

		return new JSONResponse(data: ['success' => true, 'message' => 'No example data was loaded.']);
	}//end declineDataset()

	/**
	 * Import a dataset and record it as the choice; a failure stores nothing.
	 *
	 * @param string $dataset The dataset id.
	 *
	 * @return JSONResponse `{ success, message }`.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function importDataset(string $dataset): JSONResponse {
		try {
			$imported = $this->demoDataService->install();
		} catch (\Throwable $e) {
			$this->logger->error(
				'Setup install-demo-data failed: ' . $e->getMessage(),
				['app' => AppIdentity::APP_ID, 'exception' => $e]
			);

			return new JSONResponse(
				data: ['success' => false, 'message' => 'Could not import the demo data: ' . $e->getMessage()],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR,
			);
		}

		// Loading IS choosing the set, so the pick is recorded too.
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DATASET_KEY, $dataset);
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::DEMO_DECIDED_KEY, 'installed');

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Imported ' . $imported['objects'] . ' demo object(s).',
			]
		);

	}//end importDataset()

	/**
	 * Refuse a dataset id no dataset answers to.
	 *
	 * Shared by the choice step's config write and the card's Load button, so
	 * both refuse the same values with the same message.
	 *
	 * @param mixed $value The posted value.
	 *
	 * @return JSONResponse|null The refusal, or null when the dataset is known.
	 *
	 * @spec openspec/changes/archive/2026-10-07-wizard-dataset-card-load/specs/first-time-setup/spec.md
	 */
	private function refuseDataset(mixed $value): ?JSONResponse {
		if (is_scalar($value) === false) {
			return new JSONResponse(
				data: ['success' => false, 'message' => 'A dataset is named by a string.'],
				statusCode: Http::STATUS_BAD_REQUEST,
			);
		}

		$known = array_column($this->demoDataService->listChoices(), 'id');
		if (in_array((string)$value, $known, true) === true) {
			return null;
		}

		return new JSONResponse(
			data: ['success' => false, 'message' => 'No dataset is called "' . (string)$value . '".'],
			statusCode: Http::STATUS_BAD_REQUEST,
		);

	}//end refuseDataset()
}//end class
