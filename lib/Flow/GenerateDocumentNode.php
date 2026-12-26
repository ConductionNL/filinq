<?php

/**
 * Filinq Generate Document Flow Node
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `filinq.generate-document`: renders a Filinq template over each flow item
 * and files the result against the item's object. Filinq owns document
 * generation for the fleet (hydra ADR-075), and OpenRegister owns the flow
 * engine (ADR-065), so this is how a flow makes a document: by asking the app
 * that owns documents, through the node catalogue, in-process. It replaces
 * the private `{{...}}` renderers dossiq's createDocument and mergeTemplate
 * nodes carried.
 *
 * The node is a thin adapter. Every decision about a request is made in
 * DocumentGenerationRequestService, which the DocumentGenerationRequestedEvent
 * listener calls too, so the two entry points behave identically.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
 */

declare(strict_types=1);

namespace OCA\Filinq\Flow;

use OCA\Filinq\Kernel\Contracts\GenerationRequestServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\ICallFlowNode;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigForm;
use OCA\OpenRegister\Service\Flow\IFlowNodeConfigKeys;
use OCA\OpenRegister\Service\Flow\IFlowNodeTaxonomy;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Generates one document per flow item.
 *
 * @category Flow
 * @package  OCA\Filinq\Flow
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
 */
class GenerateDocumentNode implements ICallFlowNode, IFlowNodeConfigKeys, IFlowNodeConfigForm, IFlowNodeTaxonomy {

	/**
	 * The node type identifier.
	 *
	 * @var string
	 */
	public const NODE_ID = 'filinq.generate-document';

	/**
	 * The item field the document lands on when `output` is not set.
	 *
	 * @var string
	 */
	public const DEFAULT_OUTPUT = 'document';

	/**
	 * The requesting app recorded when the step does not name one.
	 *
	 * @var string
	 */
	public const DEFAULT_REQUESTING_APP = 'flow';

	/**
	 * The trigger OpenRegister records on a run that invokes ONE node directly
	 * against one subject (`FlowRunService::TRIGGER_DIRECT_NODE`, or-flow-run-node).
	 * Spelled here rather than read from OpenRegister so this class still loads
	 * on an OpenRegister that predates direct invocation.
	 *
	 * @var string
	 */
	public const DIRECT_TRIGGER = 'direct-node';

	/**
	 * Every configuration key this node reads.
	 *
	 * @var array<int, string>
	 */
	public const CONFIG_KEYS = [
		'templateId',
		'templateSlug',
		'templateNamespace',
		'templateTenantId',
		'template',
		'templateName',
		'format',
		'storeFile',
		'targetField',
		'targetPath',
		'filename',
		'huisstijlId',
		'register',
		'schema',
		'objectId',
		'metadata',
		'requestingApp',
		'output',
	];

	/**
	 * Constructor.
	 *
	 * @param GenerationRequestServiceInterface $generator The shared generation service.
	 * @param IURLGenerator                    $urls      Builds the palette icon URL.
	 * @param IL10N                            $l10n      Translates what the editor shows.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly GenerationRequestServiceInterface $generator,
		private readonly IURLGenerator $urls,
		private readonly IL10N $l10n,
	) {

	}//end __construct()

	/**
	 * The type identifier.
	 *
	 * @return string The type identifier.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getId(): string {
		return self::NODE_ID;
	}//end getId()

	/**
	 * Name shown in the flow builder's palette.
	 *
	 * @return string The display name.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getDisplayName(): string {
		return $this->l10n->t('Generate document');
	}//end getDisplayName()

	/**
	 * What the step does, in the builder.
	 *
	 * @return string The description.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getDescription(): string {
		return $this->l10n->t('Render a Filinq template for each item and file the document with its object.');
	}//end getDescription()

	/**
	 * The palette icon.
	 *
	 * @return string The icon URL.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getIcon(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath('filinq', 'app.svg'));
	}//end getIcon()

	/**
	 * Available in every scope: the document is filed as the acting user.
	 *
	 * @param int $scope The scope constant.
	 *
	 * @return bool Whether it is available.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function isAvailableForScope(int $scope): bool {
		unset($scope);

		return true;
	}//end isAvailableForScope()

	/**
	 * BPMN kind: the step calls a service.
	 *
	 * @return string The kind.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getKind(): string {
		return IFlowNodeTaxonomy::KIND_SERVICE_TASK;
	}//end getKind()

	/**
	 * Palette category: it produces something for a registered object.
	 *
	 * @return string The category.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function getCategory(): string {
		return IFlowNodeTaxonomy::CATEGORY_OBJECTS;
	}//end getCategory()

	/**
	 * The configuration keys this node reads.
	 *
	 * @return array<int, string> The accepted keys.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function configKeys(): array {
		return self::CONFIG_KEYS;
	}//end configKeys()

	/**
	 * The fields the editor shows. The rest stay editable as raw JSON.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function configForm(): array {
		$form = [];
		foreach (array_merge($this->templateFields(), $this->outputFields()) as $key => [$type, $label, $help]) {
			$form[] = ['key' => $key, 'label' => $label, 'type' => $type, 'help' => $help];
		}

		return $form;
	}//end configForm()

	/**
	 * The form fields that pick the template, as key => [type, label, help].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The fields.
	 */
	private function templateFields(): array {
		$l10n = $this->l10n;

		return [
			'templateId' => ['text', $l10n->t('Template'), $l10n->t('The id of a Filinq template. Leave empty when you use a slug or inline text.')],
			'templateSlug' => ['text', $l10n->t('Template slug'),
				$l10n->t('Find the template by its slug instead of its id. Needs the template namespace.')
			],
			'templateNamespace' => ['text', $l10n->t('Template namespace'), $l10n->t('The app the template belongs to, for example dossiq.')],
			'template' => ['textarea', $l10n->t('Inline template'),
				$l10n->t('Template text to render instead of a stored template. Fields of the item are available by name.')
			],
		];
	}//end templateFields()

	/**
	 * The form fields that shape the output, as key => [type, label, help].
	 *
	 * @return array<string, array{0: string, 1: string, 2: string}> The fields.
	 */
	private function outputFields(): array {
		$l10n = $this->l10n;

		return [
			'format' => ['text', $l10n->t('Format'), $l10n->t('pdf, odf or html. Defaults to pdf.')],
			'filename' => ['text', $l10n->t('File name'), $l10n->t('Without extension. May use item fields, for example {{ identifier }}.')],
			'storeFile' => ['boolean', $l10n->t('Store as a file'), $l10n->t('Turn off to only write the rendered text into a field.')],
			'targetField' => ['text', $l10n->t('Write text to field'),
				$l10n->t('Also write the rendered text into this field of the object. Only that field changes.')
			],
			'output' => ['text', $l10n->t('Output field'), $l10n->t('The item field that receives the document details. Defaults to document.')],
		];
	}//end outputFields()

	/**
	 * Refuse a configuration this node cannot act on.
	 *
	 * @param array<string, mixed> $config The step's authored configuration.
	 *
	 * @return void
	 *
	 * @throws \UnexpectedValueException When the configuration is unusable.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-configuration-that-cannot-run-is-refused-when-the-flow-is-saved
	 */
	public function validateConfig(array $config): void {
		$this->generator->validate(request: $config);
	}//end validateConfig()

	/**
	 * Generate one document per item.
	 *
	 * Each item leaves with the document's details under the output key and,
	 * when `targetField` is set, the rendered text under that field too, so
	 * the next step sees what this step just stored. Throws on the first
	 * failure: the engine's `onError` policy decides what happens next.
	 *
	 * @param FlowNodeCall $call The incoming items, the step configuration and
	 *                           the run context; `triggeredBy` tells a direct run.
	 *
	 * @return array<int, array<string, mixed>> The items, each carrying its document.
	 *
	 * @throws \Exception When a document cannot be generated.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-flow-step-generates-a-document-per-item
	 */
	public function execute(FlowNodeCall $call): array {
		$step = $this->stepOf(call: $call);

		$out = [];
		foreach ($call->items as $item) {
			$out[] = $this->withDocument(item: $item, step: $step);
		}

		return $out;
	}//end execute()

	/**
	 * The per-run settings every item shares.
	 *
	 * A direct run was authorized against its SUBJECT only (the caller's
	 * update right on that object), so the document may land nowhere else:
	 * a configured register/schema/objectId is not honoured there.
	 *
	 * @param FlowNodeCall $call The incoming call.
	 *
	 * @return array<string, mixed> The step: config, objectConfig, outputKey, requestingApp.
	 */
	private function stepOf(FlowNodeCall $call): array {
		$config = $call->config;
		$objectConfig = $config;
		if (($call->context['triggeredBy'] ?? '') === self::DIRECT_TRIGGER) {
			$objectConfig = [];
		}

		return [
			'config' => $config,
			'objectConfig' => $objectConfig,
			'outputKey' => self::orDefault(value: (string)($config['output'] ?? ''), default: self::DEFAULT_OUTPUT),
			'requestingApp' => self::orDefault(value: (string)($config['requestingApp'] ?? ''), default: self::DEFAULT_REQUESTING_APP),
		];
	}//end stepOf()

	/**
	 * One item with the document generated for it under the output key, and the rendered text under targetField.
	 *
	 * @param array<string, mixed> $item The incoming item.
	 * @param array<string, mixed> $step config, objectConfig, outputKey, requestingApp.
	 *
	 * @return array<string, mixed> The item carrying its document.
	 *
	 * @throws \Exception When the document cannot be generated.
	 */
	private function withDocument(array $item, array $step): array {
		$json = (array)($item['json'] ?? []);

		$request = $step['config'];
		$request['data'] = $json;
		$request['object'] = $this->objectOf(json: $json, config: $step['objectConfig']);

		$document = $this->generator->generate(request: $request, requestingApp: $step['requestingApp']);

		$targetField = (string)($document['targetField'] ?? '');
		if ($targetField !== '') {
			$json[$targetField] = ($document['text'] ?? '');
		}

		unset($document['text']);
		$json[$step['outputKey']] = $document;
		$item['json'] = $json;

		return $item;

	}//end withDocument()

	/**
	 * A trimmed configured value, or the default when it is empty.
	 *
	 * @param string $value   The configured value.
	 * @param string $default The default.
	 *
	 * @return string The value to use.
	 */
	private static function orDefault(string $value, string $default): string {
		$value = trim($value);
		if ($value === '') {
			return $default;
		}

		return $value;

	}//end orDefault()

	/**
	 * The object an item stands for: configuration first, then the item.
	 *
	 * An OpenRegister object on a flow item carries its identity under
	 * `@self`; a bare record may carry `id` or `uuid` at the top level.
	 *
	 * A direct run passes no configuration here: the item is the subject the
	 * caller was authorized against.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration, or [] on a direct run.
	 *
	 * @return array{register: string, schema: string, id: string} The reference, parts possibly empty.
	 */
	private function objectOf(array $json, array $config): array {
		$self = (array)($json['@self'] ?? []);

		return [
			'register' => $this->first(values: [$config['register'] ?? null, $self['register'] ?? null]),
			'schema' => $this->first(values: [$config['schema'] ?? null, $self['schema'] ?? null]),
			'id' => $this->first(values: self::idCandidates(json: $json, config: $config)),
		];
	}//end objectOf()

	/**
	 * The places an item's object id can come from, in the order they win.
	 *
	 * @param array<string, mixed> $json   The item's record.
	 * @param array<string, mixed> $config The step configuration, or [] on a direct run.
	 *
	 * @return array<int, mixed> The candidates.
	 */
	private static function idCandidates(array $json, array $config): array {
		$self = (array) ($json['@self'] ?? []);

		return [
			$config['objectId'] ?? null,
			$self['id'] ?? null,
			$self['uuid'] ?? null,
			$json['id'] ?? null,
			$json['uuid'] ?? null,
		];

	}//end idCandidates()

	/**
	 * The first non-empty scalar, as text.
	 *
	 * @param array<int, mixed> $values The candidates, in order.
	 *
	 * @return string The value, or ''.
	 */
	private function first(array $values): string {
		foreach ($values as $value) {
			if (is_scalar($value) === true && trim((string)$value) !== '') {
				return trim((string)$value);
			}
		}

		return '';
	}//end first()
}//end class
