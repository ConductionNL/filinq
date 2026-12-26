<?php

/**
 * Document Generation Request Service
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The one place a generation request from OUTSIDE Filinq's own UI is carried
 * out: the `filinq.generate-document` flow node and the
 * DocumentGenerationRequestedEvent command listener both call generate(), so
 * the two published entry points cannot drift apart.
 *
 * It adds nothing to how a document is rendered. It resolves the template
 * (by id, by namespace + slug, or inline text), then hands it to
 * {@see DocumentService::generateFromTemplate()}, which is the same render,
 * store and audit path the `document#generate` endpoint uses. What it adds is
 * what a caller without a browser session needs: an object the document
 * belongs to, an optional write of the rendered text into one field of that
 * object, a metadata passthrough, and the DocumentGeneratedEvent that tells
 * the rest of the fleet the document exists.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Event\DocumentGeneratedEvent;
use OCA\Filinq\Kernel\Contracts\GenerationRequestServiceInterface;
use OCA\Filinq\Service\Support\TemplateLookup;
use OCA\Filinq\Service\Disclosure\DisclosureDecisionContextBuilder;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IUserSession;
use RuntimeException;
use UnexpectedValueException;

/**
 * Carries out a generation request from the flow node or the command event.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The one generation path the flow node, the
 * command event and the API share: the Woo decision context builder joins the template lookup,
 * the object writes and the event, and splitting it would split that single path.
 *
 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
 */
class DocumentGenerationRequestService implements GenerationRequestServiceInterface {

	/**
	 * The output formats and their mime types ({@see DocumentGenerationRequestRules::FORMATS}).
	 *
	 * @var array<string, string>
	 */
	public const FORMATS = DocumentGenerationRequestRules::FORMATS;

	/**
	 * The name recorded for a template given as inline text.
	 *
	 * @var string
	 */
	private const INLINE_TEMPLATE_NAME = 'Inline template';

	/**
	 * The namespace an inline template's default folder is filed under.
	 *
	 * @var string
	 */
	private const INLINE_NAMESPACE = 'flow';

	/**
	 * What a request must hold, and how its values read.
	 *
	 * @var DocumentGenerationRequestRules
	 */
	private readonly DocumentGenerationRequestRules $rules;

	/**
	 * Constructor.
	 *
	 * @param DocumentService               $documents       The render, store and audit path.
	 * @param TemplateLookup $lookup The template store and the slug resolver.
	 * @param TemplateRenderer              $renderer        Renders a templated filename.
	 * @param DocumentObjectServiceResolver $objectResolver  Reaches OpenRegister for the field write.
	 * @param IUserSession                  $userSession     The acting user, whose Files receive the document.
	 * @param IEventDispatcher              $eventDispatcher Announces the generated document.
	 * @param DisclosureDecisionContextBuilder|null $wooDecisions   Checks a `woo-decision` template's data.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentService $documents,
		private readonly TemplateLookup $lookup,
		private readonly TemplateRenderer $renderer,
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly IUserSession $userSession,
		private readonly IEventDispatcher $eventDispatcher,
		private readonly ?DisclosureDecisionContextBuilder $wooDecisions = null,
	) {
		$this->rules = new DocumentGenerationRequestRules();

	}//end __construct()

	/**
	 * Refuse a request that cannot be carried out.
	 *
	 * Shared by the flow node's validateConfig() (run when a flow is saved)
	 * and by generate() (run for every request, because a flow imported from
	 * a declaration reaches execution unvalidated, and an event carries
	 * whatever the dispatcher built).
	 *
	 * @param array<string, mixed> $request The request or the node's configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the request is unusable.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-a-configuration-that-cannot-run-is-refused-when-the-flow-is-saved
	 */
	public function validate(array $request): void {
		$this->rules->validate(request: $request);
	}//end validate()

	/**
	 * Generate one document and announce it.
	 *
	 * Throws on every failure. The flow node lets it reach the engine, whose
	 * `onError` policy decides what happens next; the command listener turns
	 * it into the event's error slot. Nothing here catches and carries on,
	 * because a generation that reports success without a document is the
	 * failure the dossiq nodes this replaces were deleted for.
	 *
	 * @param array<string, mixed> $request       The request: a template (templateId, templateSlug +
	 *                                            templateNamespace [+ templateTenantId], or template
	 *                                            text [+ templateName]); data (the render context);
	 *                                            object ({register, schema, id}); format; storeFile;
	 *                                            targetField; targetPath; filename; huisstijlId;
	 *                                            metadata; userId.
	 * @param string               $requestingApp The app asking, echoed on DocumentGeneratedEvent.
	 *
	 * @return array<string, mixed> fileId, path, name, mime, size, format, template, object,
	 *                              targetField, metadata, requestingApp, warnings; plus `text`
	 *                              (the rendered template) when targetField was written.
	 *
	 * @throws UnexpectedValueException When the request is unusable.
	 * @throws RuntimeException When no user can own the file, or the field has no object to go to.
	 * @throws \Exception When the template cannot be found or rendering, storing or writing fails.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	public function generate(array $request, string $requestingApp): array {
		$this->validate(request: $request);

		$job = $this->jobFor(request: $request, requestingApp: $requestingApp);
		$job['generated'] = $this->documents->generateFromTemplate(
			templateId: $job['resolved']['id'],
			template: $job['resolved']['template'],
			dataRefs: array_filter([$job['object']]),
			options: $this->generationOptions(job: $job)
		);

		$document = $this->documentResult(job: $job);
		if ($job['targetField'] !== '' && $job['object'] !== null) {
			$document = $this->withTargetField(job: $job, document: $document);
		}

		$this->eventDispatcher->dispatchTyped(
			new DocumentGeneratedEvent(document: $document, requestingApp: $requestingApp)
		);

		return $document;
	}//end generate()

	/**
	 * The generation job of a request: its target field, object, resolved template and render data.
	 *
	 * @param array<string, mixed> $request       The validated request.
	 * @param string               $requestingApp The app asking.
	 *
	 * @return array<string, mixed> request, resolved, object, targetField, adHocData, requestingApp.
	 *
	 * @throws RuntimeException When the field has no object to go to.
	 * @throws \Exception When the template cannot be found.
	 */
	private function jobFor(array $request, string $requestingApp): array {
		$targetField = $this->rules->text(value: ($request['targetField'] ?? null));
		$object = $this->rules->objectRef(value: ($request['object'] ?? null));
		$this->assertFieldHasObject(targetField: $targetField, object: $object);

		$resolved = $this->resolveTemplate(request: $request);
		$data = $this->withContract(template: $resolved['template'], data: (array)($request['data'] ?? []), request: $request);

		// The item's own fields at the top level, so `{{ title }}` works; the
		// whole item under `item` as well, so a template can reach a field
		// whose name a top-level helper shadows. A resolved object reference
		// is ALSO passed as a dataRef: that puts the stored object under its
		// schema key and, more to the point, names it in the audit record.
		return [
			'request' => $request,
			'resolved' => $resolved,
			'object' => $object,
			'targetField' => $targetField,
			'adHocData' => array_merge($data, ['item' => $data]),
			'requestingApp' => $requestingApp,
		];

	}//end jobFor()

	/**
	 * Refuse a target field when the request names no object to write it to.
	 *
	 * @param string     $targetField The field to write the result to, or ''.
	 * @param array|null $object      The object reference, or null.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the field has no object to go to.
	 */
	private function assertFieldHasObject(string $targetField, ?array $object): void {
		if ($targetField !== '' && $object === null) {
			throw new RuntimeException(
				'"targetField" is set but the request names no object (register, schema and id) to write it to.'
			);
		}

	}//end assertFieldHasObject()

	/**
	 * The render data, checked against the template's declared data contract.
	 *
	 * Only a template that declares `dataContract: woo-decision` is checked;
	 * every other template renders whatever data it is given, as before. A
	 * declared contract that cannot be checked refuses rather than rendering
	 * unchecked.
	 *
	 * @param array<string, mixed> $template The resolved template.
	 * @param array<string, mixed> $data     The request's data.
	 * @param array<string, mixed> $request  The request.
	 *
	 * @return array<string, mixed> The data to render.
	 *
	 * @throws \OCA\Filinq\Exception\DisclosureDecisionContractException When the data does not meet the contract.
	 * @throws RuntimeException When the contract cannot be checked.
	 *
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/specs/woo-request-workflow/spec.md#requirement-the-woo-decision-data-contract-is-checked-before-anything-is-rendered-req-ddwrw-010
	 */
	private function withContract(array $template, array $data, array $request): array {
		if ((string)($template['dataContract'] ?? '') !== DisclosureDecisionContextBuilder::CONTRACT) {
			return $data;
		}

		if ($this->wooDecisions === null) {
			throw new RuntimeException('This template declares the woo-decision data contract, which cannot be checked here.');
		}

		$data['wooDecision'] = $this->wooDecisions->build(
			wooDecision: ($data['wooDecision'] ?? null),
			allowRetiredGrounds: (($request['allowRetiredGrounds'] ?? false) === true)
		);

		return $data;
	}//end withContract()

	/**
	 * The format to render in. A field-only request files nothing, so it has
	 * no use for a PDF: the source format (html) is what is written.
	 *
	 * @param array<string, mixed> $request The validated request.
	 *
	 * @return string The format.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	private function outputFormat(array $request): string {
		if ($this->rules->storesFile(request: $request) === true) {
			return $this->rules->text(value: ($request['format'] ?? 'pdf'));
		}

		return 'html';

	}//end outputFormat()

	/**
	 * The options for the template engine. A request that stores a file gets
	 * an owner and a target path; one that does not keeps the result off disk.
	 *
	 * @param array<string, mixed> $job The generation job: request, resolved template (id, template, summary),
	 *                                  object reference (or null) and render context (adHocData).
	 *
	 * @return array<string, mixed> The options.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	private function generationOptions(array $job): array {
		$request = $job['request'];
		$options = [
			'format' => $this->outputFormat(request: $request),
			'adHocData' => $job['adHocData'],
			'huisstijlId' => $this->rules->orNull(value: $this->rules->text(value: ($request['huisstijlId'] ?? null))),
			'filename' => $this->filename(job: $job),
			'output' => ['mode' => 'return'],
		];

		if ($this->rules->storesFile(request: $request) === true) {
			return array_replace($options, $this->fileOutput(job: $job, request: $request));
		}

		return $options;

	}//end generationOptions()

	/**
	 * The options of a generation that stores its result as a file.
	 *
	 * @param array<string, mixed> $job     The generation job.
	 * @param array<string, mixed> $request The job's request.
	 *
	 * @return array<string, mixed> The files output with its target path, and the owner.
	 */
	private function fileOutput(array $job, array $request): array {
		$userId = $this->userId(request: $request);

		return [
			'output' => ['mode' => 'files', 'targetPath' => $this->targetPath(job: $job)],
			'userId' => $userId,
		];

	}//end fileOutput()

	/**
	 * The document a generation answers with and announces.
	 *
	 * @param array<string, mixed> $job The generation job: request, resolved template, requesting app
	 *                                  and the template engine's result (generated).
	 *
	 * @return array<string, mixed> The document.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	private function documentResult(array $job): array {
		$request   = $job['request'];
		$generated = $job['generated'];
		$format    = $this->outputFormat(request: $request);

		return [
			'fileId' => ($generated['output']['fileId'] ?? null),
			'path' => ($generated['output']['path'] ?? null),
			'name' => ($generated['output']['name'] ?? null),
			'mime' => DocumentGenerationRequestRules::FORMATS[$format],
			'size' => ($generated['output']['size'] ?? null),
			'format' => $format,
			'template' => $job['resolved']['summary'],
			'object' => $this->rules->objectRef(value: ($request['object'] ?? null)),
			'targetField' => null,
			'metadata' => (array)($request['metadata'] ?? []),
			'requestingApp' => $job['requestingApp'],
			'warnings' => (array)($generated['warnings'] ?? []),
		];

	}//end documentResult()

	/**
	 * Write the rendered text into the object's field and note it on the document.
	 *
	 * The patch merges into the STORED object, so a flow item that is a
	 * stale snapshot cannot overwrite what other writers stored since.
	 *
	 * @param array<string, mixed> $job      The generation job: object reference, targetField and the engine's result.
	 * @param array<string, mixed> $document The document so far.
	 *
	 * @return array<string, mixed> The document with `targetField` and `text`.
	 *
	 * @throws \Exception When OpenRegister is absent or refuses the write.
	 *
	 * @spec openspec/changes/archive/2026-10-07-flow-generate-document-node/specs/flow-document-generation/spec.md#requirement-one-generation-path-for-the-flow-node-the-command-event-and-the-api
	 */
	private function withTargetField(array $job, array $document): array {
		$generated = $job['generated'];
		$object    = $job['object'];
		$text      = (string)($generated['html'] ?? $generated['content'] ?? '');
		$this->objectResolver->resolve()->patchObject(
			new ObjectPatch(
				objectId: $object['id'],
				data: [$job['targetField'] => $text],
				target: new ObjectFindTarget(register: $object['register'], schema: $object['schema'])
			)
		);
		$document['targetField'] = $job['targetField'];
		$document['text'] = $text;

		return $document;

	}//end withTargetField()

	/**
	 * Find the template the request names.
	 *
	 * @param array<string, mixed> $request The validated request.
	 *
	 * @return array{id: string, template: array<string, mixed>, summary: array<string, mixed>}
	 *
	 * @throws \Exception When a named template does not exist.
	 */
	private function resolveTemplate(array $request): array {
		$templateId = $this->rules->text(value: ($request['templateId'] ?? null));
		if ($templateId !== '') {
			$template = $this->lookup->templates->getTemplate(id: $templateId);

			return [
				'id' => $templateId,
				'template' => $template,
				'summary' => $this->summary(id: $templateId, template: $template, source: 'id'),
			];
		}

		$slug = $this->rules->text(value: ($request['templateSlug'] ?? null));
		if ($slug !== '') {
			return $this->templateBySlug(request: $request, slug: $slug);
		}

		return $this->inlineTemplate(request: $request);
	}//end resolveTemplate()

	/**
	 * Resolve a template named by namespace, slug and tenant.
	 *
	 * @param array<string, mixed> $request The generation request.
	 * @param string               $slug    The template slug.
	 *
	 * @return array{id: string, template: array<string, mixed>, summary: array<string, mixed>}
	 */
	private function templateBySlug(array $request, string $slug): array {
		$tenant = $this->rules->text(value: ($request['templateTenantId'] ?? null));
		$template = $this->lookup->slugs->resolve(
			namespace: $this->rules->text(value: ($request['templateNamespace'] ?? null)),
			slug: $slug,
			tenantId: $this->rules->orNull(value: $tenant)
		);
		$id = (string)($template['id'] ?? ($template['uuid'] ?? $slug));

		return [
			'id' => $id,
			'template' => $template,
			'summary' => $this->summary(id: $id, template: $template, source: 'slug'),
		];

	}//end templateBySlug()

	/**
	 * The template written out in the request itself.
	 *
	 * @param array<string, mixed> $request The validated request (template, templateName, templateNamespace).
	 *
	 * @return array{id: string, template: array<string, mixed>, summary: array<string, mixed>}
	 */
	private function inlineTemplate(array $request): array {
		$template = $this->inlineTemplateBody(request: $request);

		return [
			'id' => 'inline',
			'template' => $template,
			'summary' => $this->summary(id: 'inline', template: $template, source: 'inline'),
		];
	}//end inlineTemplate()

	/**
	 * The inline template's name, content and namespace, with the defaults filled in.
	 *
	 * @param array<string, mixed> $request The validated request (template, templateName, templateNamespace).
	 *
	 * @return array{name: string, content: string, namespace: string} The template.
	 */
	private function inlineTemplateBody(array $request): array {
		return [
			'name' => $this->rules->orDefault(
				value: $this->rules->text(value: ($request['templateName'] ?? null)),
				default: self::INLINE_TEMPLATE_NAME
			),
			'content' => (string)$request['template'],
			'namespace' => $this->rules->orDefault(
				value: $this->rules->text(value: ($request['templateNamespace'] ?? null)),
				default: self::INLINE_NAMESPACE
			),
		];
	}//end inlineTemplateBody()

	/**
	 * What the result and the event say about the template used.
	 *
	 * @param string               $id       The template identifier.
	 * @param array<string, mixed> $template The template.
	 * @param string               $source   How it was named: id, slug or inline.
	 *
	 * @return array<string, mixed> id, slug, name, version, source.
	 */
	private function summary(string $id, array $template, string $source): array {
		return [
			'id' => $id,
			'slug' => ($template['slug'] ?? null),
			'name' => (string)($template['name'] ?? ''),
			'version' => ($template['version'] ?? null),
			'source' => $source,
		];
	}//end summary()

	/**
	 * The user whose Files receive the document.
	 *
	 * On the flow path OpenRegister runs a contributed node inside the run's
	 * acting identity, so the session user IS that identity.
	 *
	 * @param array<string, mixed> $request The request.
	 *
	 * @return string The user id.
	 *
	 * @throws RuntimeException When there is no user to own the file.
	 */
	private function userId(array $request): string {
		$explicit = $this->rules->text(value: ($request['userId'] ?? null));
		if ($explicit !== '') {
			return $explicit;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new RuntimeException(
				'There is no acting user to store the document for. Run the flow as a user, or pass "userId".'
			);
		}

		return $user->getUID();
	}//end userId()

	/**
	 * Where the document is filed.
	 *
	 * An explicit targetPath wins. Otherwise Filinq's own default folder for
	 * the template's namespace, with a folder per object under it, so every
	 * document generated for one object sits together.
	 *
	 * @param array<string, mixed> $job The generation job: request, resolved template (id, template) and object (or null).
	 *
	 * @return string The folder path.
	 */
	private function targetPath(array $job): string {
		$explicit = $this->rules->text(value: ($job['request']['targetPath'] ?? null));
		if ($explicit !== '') {
			return $explicit;
		}

		$base = $this->documents->buildOutputTargetPath(
			templateId: $job['resolved']['id'],
			explicitTargetPath: null,
			template: $job['resolved']['template']
		);

		if ($job['object'] === null) {
			return $base;
		}

		return $base . '/' . $job['object']['id'];
	}//end targetPath()

	/**
	 * The file name, rendered when it holds placeholders.
	 *
	 * @param array<string, mixed> $job The generation job: request, resolved template and render context (adHocData).
	 *
	 * @return string The file name, without extension.
	 */
	private function filename(array $job): string {
		$name = $this->rules->text(value: ($job['request']['filename'] ?? null));
		if ($name === '') {
			$name = $this->rules->orDefault(value: $this->rules->text(value: ($job['resolved']['template']['name'] ?? null)), default: 'document');
		}

		if (str_contains($name, '{{') === true) {
			$name = html_entity_decode(
				trim(strip_tags($this->renderer->renderTemplate(templateContent: $name, data: $job['adHocData']))),
				ENT_QUOTES
			);
		}

		// A slash would turn the name into a path under the target folder.
		$name = trim(str_replace(['/', '\\'], '-', $name));

		return $this->rules->orDefault(value: $name, default: 'document');
	}//end filename()


}//end class
