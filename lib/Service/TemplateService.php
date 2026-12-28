<?php

/**
 * Template Service
 *
 * Service for managing reusable Twig/HTML templates stored as OpenRegister objects.
 * Templates are scoped per-app via a namespace field, enabling multiple apps
 * to maintain their own template collections.
 * Supports versioning, categories, tags, duplication, and optimistic locking.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/template-management/spec.md
 * @spec openspec/specs/template-management/spec.md
 * @spec openspec/specs/template-management/spec.md
 * @spec openspec/specs/template-management/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use DateTime;
use Exception;
use OCA\Filinq\Kernel\Contracts\TemplateServiceInterface;
use OCA\Filinq\Service\Support\OpenRegisterAccess;
use OCP\IAppConfig;
use OCP\IUserSession;
use RuntimeException;

/**
 * Service for CRUD operations on document templates via OpenRegister
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) listForObject() put the class at the threshold
 *   with a one-line delegate; the scope matching it delegates to lives in TemplateScope.
 */
class TemplateService implements TemplateServiceInterface {

	/**
	 * A template version that only its authors see.
	 *
	 * @var string
	 */
	public const STATUS_DRAFT = 'draft';

	/**
	 * A template version users may generate documents from.
	 *
	 * @var string
	 */
	public const STATUS_PUBLISHED = 'published';


	/**
	 * Lock timeout in minutes
	 *
	 * @var int
	 */
	private const LOCK_TIMEOUT_MINUTES = 15;

	/**
	 * The fields of an office template a duplicate carries over
	 * (office-template-authoring REQ-DDOTA-007).
	 */
	private const OFFICE_FIELDS = [
		'templateType',
		'sourceFileId',
		'contentHash',
		'boundRegister',
		'boundSchema',
		'mergeFields',
		'fieldMap',
		'tagReport',
	];

	/**
	 * Constructor for TemplateService
	 *
	 * @param OpenRegisterAccess $openRegister The app manager and container that reach OpenRegister.
	 * @param OpenRegisterResolver $registerResolver Resolver for register/schema config
	 * @param TemplateVersionService $versionService Service for template version management
	 * @param IUserSession $userSession User session for getting current user
	 * @param IAppConfig $config App-config reader for admin-tunable knobs
	 * @param TemplateSlugResolver|null $slugResolver Slug lookup + duplicate-slug guard,
	 *                                                extracted to its own class to keep this
	 *                                                one under the complexity threshold.
	 *                                                Nullable only so existing test doubles
	 *                                                built before this field existed keep
	 *                                                constructing without change.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OpenRegisterAccess $openRegister,
		private readonly OpenRegisterResolver $registerResolver,
		private readonly TemplateVersionService $versionService,
		private readonly IUserSession $userSession,
		private readonly IAppConfig $config,
		private readonly ?TemplateSlugResolver $slugResolver = null,
	) {

	}//end __construct()

	/**
	 * Get the ObjectService from OpenRegister
	 *
	 * @return \OCA\OpenRegister\Service\ObjectService The ObjectService instance
	 *
	 * @throws \RuntimeException If OpenRegister is not available
	 */
	private function getObjectService(): \OCA\OpenRegister\Service\ObjectService {
		if (in_array(
			needle: 'openregister',
			haystack: $this->openRegister->apps->getInstalledApps(),
			strict: true
		) === true
		) {
			return $this->openRegister->container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException(message: 'OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Get the current user ID from the session
	 *
	 * @return string The current user ID or 'system'
	 */
	private function getCurrentUserId(): string {
		$user = $this->userSession->getUser();
		if ($user !== null) {
			return $user->getUID();
		}

		return 'system';
	}//end getCurrentUserId()

	/**
	 * List templates with optional filters
	 *
	 * Supports namespace, category, and tags filter parameters.
	 *
	 * @param array $filters Optional filters (e.g. namespace, category, tags, _search)
	 * @param int $limit Maximum number of results (default: 20)
	 * @param int $offset Result offset for pagination (default: 0)
	 *
	 * @return array{results: array, total: int} Paginated template results
	 *
	 * @throws Exception If listing fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function getTemplates(array $filters = [], int $limit = 20, int $offset = 0): array {
		$objectService = $this->getObjectService();
		$config = $this->registerResolver->getRegisterAndSchema();

		$requestParams = $filters;
		$requestParams['_limit'] = $limit;
		$requestParams['_offset'] = $offset;

		$query = $objectService->buildSearchQuery(
			requestParams: $requestParams,
			register: $config['register'],
			schema: $config['schema']
		);

		return $objectService->searchObjectsPaginated(query: $query);
	}//end getTemplates()

	/**
	 * Get a single template by UUID
	 *
	 * @param string $id The template UUID
	 *
	 * @return array The template object
	 *
	 * @throws Exception If the template is not found
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function getTemplate(string $id): array {
		$result = $this->readTemplate(id: $id);

		if (empty($result) === true) {
			throw new Exception(message: 'Template not found', code: 404);
		}

		if (is_object($result) === true
			&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
		) {
			$result = $result->jsonSerialize();
		}

		return $this->withVersion(id: $id, template: $result);
	}//end getTemplate()

	/**
	 * Read one template through OpenRegister, under its rights.
	 *
	 * An unknown id and a refused read both answer 404 "Template not found", so the
	 * refusal does not reveal that the template exists.
	 *
	 * @param string $id The template UUID
	 *
	 * @return mixed What OpenRegister found
	 *
	 * @throws Exception 404 for an unknown or unreadable template, other errors as raised
	 *
	 * @spec openspec/specs/consumer-schema-authorization-audit/spec.md
	 */
	private function readTemplate(string $id) {
		$config = $this->registerResolver->getRegisterAndSchema();

		try {
			return $this->getObjectService()->find(
				id: $id,
				options: (new RegisterOptions())->find(register: $config['register'], schema: $config['schema'])
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw new Exception(message: 'Template not found', code: 404);
		} catch (Exception $e) {
			// OpenRegister's RBAC refuses a read with a 403.
			if ($e->getCode() === 403) {
				throw new Exception(message: 'Template not found', code: 404);
			}

			throw $e;
		}
	}//end readTemplate()

	/**
	 * Put the version the template is on at the top level of the template.
	 *
	 * 🔑 THE NUMBER IS FILINQ'S OWN VERSION CHAIN, NOT `@self.version`.
	 * OpenRegister's object version is a semver string that also moves on saves
	 * that make no template version (a restore's head write, a lock release),
	 * while a caller pins, and the audit record stores, the chain's integer:
	 * snapshots 1..N-1 plus the head as N. A chain that cannot be read leaves
	 * the key out, so "unversioned" never reads as version 1. `@self` is left
	 * as OpenRegister returned it.
	 *
	 * @param string $id       The template id the chain is keyed on
	 * @param array  $template The serialised template
	 *
	 * @return array The template with `version`, or without it when unknown
	 *
	 * @spec openspec/changes/archive/2026-11-20-generated-document-names-its-template-version/specs/template-version-provenance/spec.md#requirement-a-template-carries-the-version-it-is-on-req-ddtvp-001
	 */
	private function withVersion(string $id, array $template): array {
		unset($template['version']);
		try {
			$number = $this->versionService->getNextVersionNumber(templateId: $id);
		} catch (Exception $e) {
			return $template;
		}

		if ($number >= 1) {
			$template['version'] = $number;
		}

		return $template;
	}//end withVersion()

	/**
	 * Get a template as it was at one version, or the head when none is named.
	 *
	 * A pinned version renders the content stored in its snapshot. Nothing is
	 * restored: the head stays where it is. A version the chain does not hold
	 * is refused rather than answered with the head, because a document
	 * claiming a version it was not rendered from is worse than no document.
	 *
	 * @param string   $id      The template id
	 * @param int|null $version The version to read, or null for the head
	 *
	 * @return array The template, with `version` set to the version returned
	 *
	 * @throws Exception 404 naming the template and the version when it does not exist
	 *
	 * @spec openspec/changes/archive/2026-11-20-generated-document-names-its-template-version/specs/template-version-provenance/spec.md#requirement-a-caller-can-pin-the-template-version-to-render-req-ddtvp-003
	 */
	public function getTemplateAtVersion(string $id, ?int $version): array {
		$template = $this->getTemplate(id: $id);
		if ($version === null || $version === ($template['version'] ?? null)) {
			return $template;
		}

		$snapshot = null;
		if ($version >= 1) {
			$snapshot = $this->versionService->findVersionByNumber(templateId: $id, number: $version);
		}

		if ($snapshot === null) {
			throw new Exception(message: "Template {$id} has no version {$version}", code: 404);
		}

		// An office snapshot also names its own source file and checksum.
		$stored = array_intersect_key($snapshot, array_flip(['content', 'name', 'format', 'orientation', 'sourceFileId', 'contentHash']));
		return array_merge($template, $stored, ['version' => $version]);
	}//end getTemplateAtVersion()

	/**
	 * Create a new template
	 *
	 * @param array $data Template data (name, content, namespace required)
	 *
	 * @return array The created template object
	 *
	 * @throws Exception If creation fails or validation errors occur
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function createTemplate(array $data): array {
		if (empty($data['namespace']) === true) {
			throw new Exception(message: 'Namespace is required', code: 400);
		}

		$this->registerResolver->validateNamespace(namespace: $data['namespace']);

		$this->assertNameAndContent(data: $data);

		if (empty($data['slug']) === false && $this->slugResolver !== null) {
			$this->slugResolver->assertAvailable(
				namespace: $data['namespace'],
				slug: $data['slug'],
				tenantId: ($data['tenantId'] ?? null)
			);
		}

		// A new template starts as a draft; publishing is an explicit action
		// of the author (REQ-SCR-015).
		$data['status'] = self::STATUS_DRAFT;
		unset($data['publishedVersion']);

		return $this->saveTemplate(data: $data);
	}//end createTemplate()

	/**
	 * Store a template in the configured register and schema.
	 *
	 * @param array $data The template fields.
	 *
	 * @return array The stored template.
	 */
	private function saveTemplate(array $data): array {
		$objectService = $this->getObjectService();
		$config = $this->registerResolver->getRegisterAndSchema();

		$result = $objectService->saveObject(
			object: $data,
			options: (new RegisterOptions())->save(register: $config['register'], schema: $config['schema'])
		);

		if (is_object($result) === true
			&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
		) {
			return $result->jsonSerialize();
		}

		return $result;
	}//end saveTemplate()

	/**
	 * Refuse a template that has no name or no content.
	 *
	 * @param array $data Template data.
	 *
	 * @return void
	 *
	 * @throws Exception With code 400 when the name or the content is missing.
	 */
	private function assertNameAndContent(array $data): void {
		if (empty($data['name']) === true) {
			throw new Exception(message: 'Name is required', code: 400);
		}

		if (empty($data['content']) === true) {
			throw new Exception(message: 'Content is required', code: 400);
		}

	}//end assertNameAndContent()

	/**
	 * Update an existing template with version history
	 *
	 * The namespace field cannot be changed after creation. A save is refused
	 * while another user holds a live edit lock, and the previous state is kept
	 * as a version once the save has succeeded.
	 *
	 * @param string $id The template UUID
	 * @param array $data Updated template data
	 *
	 * @return array The updated template object
	 *
	 * @throws Exception If the template is not found or update fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function updateTemplate(string $id, array $data): array {
		$objectService = $this->getObjectService();
		$config = $this->registerResolver->getRegisterAndSchema();

		$existing = $this->getTemplate(id: $id);

		$editor = $this->getCurrentUserId();
		$changelog = $data['_changelog'] ?? null;
		unset($data['_changelog']);

		// The edit lock is enforced here, not only in the editor: a save by
		// anyone but the holder of a live lock is refused.
		if ($this->heldByAnother(template: $existing, userId: $editor) === true) {
			throw new Exception(message: 'Template is locked by another user', code: 409);
		}

		$merged = self::mergedDraft(existing: $existing, data: array_merge($data, ['id' => $id]));

		$result = $objectService->saveObject(
			object: $merged,
			options: (new RegisterOptions())->save(register: $config['register'], schema: $config['schema'])
		);

		// Snapshot the previous state only once the save has gone through, so
		// a refused save leaves no version row behind.
		$this->versionService->createVersion(templateId: $id, templateState: $existing, editor: $editor, changelog: $changelog);

		if (is_object($result) === true && method_exists(object_or_class: $result, method: 'jsonSerialize') === true) {
			return $result->jsonSerialize();
		}

		return $result;
	}//end updateTemplate()

	/**
	 * The edited template as it is saved: the changes over the stored one, as an unlocked draft.
	 *
	 * @param array $existing The stored template.
	 * @param array $data     The changes, with the template's `id`.
	 *
	 * @return array The template to save.
	 */
	private static function mergedDraft(array $existing, array $data): array {
		// Namespace is immutable after creation.
		unset($data['namespace']);
		// Only publishTemplate() moves the published version.
		unset($data['status'], $data['publishedVersion']);

		$merged = array_merge($existing, $data);
		// The version is read from the chain, never stored on the template.
		unset($merged['version']);
		// A changed version starts as a draft; users keep the last published one.
		$merged['status'] = self::STATUS_DRAFT;
		// A template users could generate from (published, or without a status
		// because it predates drafts) stays generatable at the version it was on.
		if (($existing['status'] ?? self::STATUS_PUBLISHED) !== self::STATUS_DRAFT && is_int($existing['version'] ?? null) === true) {
			$merged['publishedVersion'] = $existing['version'];
		}

		// Release lock after successful save.
		$merged['lockedBy'] = null;
		$merged['lockedAt'] = null;

		return $merged;

	}//end mergedDraft()

	/**
	 * Update a template without creating a version (used for restore operations)
	 *
	 * @param string $id The template UUID
	 * @param array $data Updated template data
	 *
	 * @return array The updated template object
	 *
	 * @throws Exception If the template is not found or update fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function updateTemplateWithoutVersion(string $id, array $data): array {
		$objectService = $this->getObjectService();
		$config = $this->registerResolver->getRegisterAndSchema();

		$existing = $this->getTemplate(id: $id);

		// Namespace is immutable after creation.
		unset($data['namespace']);

		$data['id'] = $id;
		$merged = array_merge($existing, $data);
		// The version is read from the chain, never stored on the template.
		unset($merged['version']);

		$result = $objectService->saveObject(
			object: $merged,
			options: (new RegisterOptions())->save(register: $config['register'], schema: $config['schema'])
		);

		if (is_object($result) === true
			&& method_exists(object_or_class: $result, method: 'jsonSerialize') === true
		) {
			return $result->jsonSerialize();
		}

		return $result;
	}//end updateTemplateWithoutVersion()

	/**
	 * Publish the version the template is on, so users may generate from it.
	 *
	 * Publishing is the author's explicit action: the head version becomes the
	 * one {@see getPublishedTemplate()} answers until the next publish. No new
	 * version is made; the save goes through OpenRegister's update check.
	 *
	 * @param string $id The template UUID
	 *
	 * @return array The template, now published
	 *
	 * @throws Exception 404 when the template does not exist, 409 while another user holds its lock
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/template-management/spec.md#requirement-a-template-is-tried-with-sample-data-before-users-get-it-req-scr-015
	 */
	public function publishTemplate(string $id): array {
		$existing = $this->getTemplate(id: $id);
		if ($this->heldByAnother(template: $existing, userId: $this->getCurrentUserId()) === true) {
			throw new Exception(message: 'Template is locked by another user', code: 409);
		}

		$data = ['status' => self::STATUS_PUBLISHED];
		if (is_int($existing['version'] ?? null) === true) {
			$data['publishedVersion'] = $existing['version'];
		}

		return $this->updateTemplateWithoutVersion(id: $id, data: $data);
	}//end publishTemplate()

	/**
	 * Get the template as users generate from it: its last published version.
	 *
	 * A template without a status predates drafts and counts as published. A
	 * draft answers the version it last published from the version chain; a
	 * draft that was never published is refused, so a user never renders a
	 * version its author has not released.
	 *
	 * @param string $id The template UUID
	 *
	 * @return array The template at its last published version
	 *
	 * @throws Exception 404 when the template does not exist, 409 when it has no published version
	 *
	 * @spec openspec/changes/archive/2026-11-24-specify-capability-rows/specs/template-management/spec.md#requirement-a-template-is-tried-with-sample-data-before-users-get-it-req-scr-015
	 */
	public function getPublishedTemplate(string $id): array {
		$template = $this->getTemplate(id: $id);
		if (($template['status'] ?? self::STATUS_PUBLISHED) !== self::STATUS_DRAFT) {
			return $template;
		}

		$published = $template['publishedVersion'] ?? null;
		if (is_int($published) === false || $published < 1) {
			throw new Exception(message: "Template {$id} has no published version", code: 409);
		}

		return $this->getTemplateAtVersion(id: $id, version: $published);
	}//end getPublishedTemplate()

	/**
	 * Delete a template
	 *
	 * Scoped to the template register and schema, so an id of any other
	 * object answers 404 instead of deleting it.
	 *
	 * @param string $id The template UUID
	 *
	 * @return bool True if deletion succeeded
	 *
	 * @throws Exception If the template is not found (404) or deletion fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function deleteTemplate(string $id): bool {
		$objectService = $this->getObjectService();
		$config = $this->registerResolver->getRegisterAndSchema();

		try {
			$objectService->deleteObject(
				(new RegisterOptions())->deletion(register: $config['register'], schema: $config['schema'], uuid: $id)
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			throw new Exception(message: 'Template not found', code: 404);
		}

		return true;
	}//end deleteTemplate()

	/**
	 * Get all templates for a specific app namespace
	 *
	 * @param string $namespace The app namespace (e.g. 'larpingapp')
	 *
	 * @return array Array of template objects
	 *
	 * @throws Exception If listing fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function getTemplatesByNamespace(string $namespace): array {
		$result = $this->getTemplates(
			filters: ['namespace' => $namespace],
			limit: 100,
			offset: 0
		);

		return $result['results'];
	}//end getTemplatesByNamespace()

	/**
	 * The templates that apply to an object of this register and schema.
	 *
	 * A template applies when its `scope` is empty, or holds the
	 * `{register, schema}` pair. Scope entries match on slugs, which each app
	 * keeps frozen, so a scope written today still matches tomorrow.
	 *
	 * @param string $register The host object's register slug.
	 * @param string $schema   The host object's schema slug.
	 * @param int    $limit    How many templates to consider at most.
	 *
	 * @return list<array<string, mixed>> The applicable templates, in listing order.
	 *
	 * @throws Exception If listing fails
	 *
	 * @spec openspec/changes/archive/2026-11-29-template-library-leaf/specs/template-management/spec.md#requirement-template-scope-per-register-and-schema-req-tmpl-13
	 */
	public function listForObject(string $register, string $schema, int $limit=100): array {
		return (new TemplateScope())->applicable(
			page: $this->getTemplates(filters: [], limit: $limit, offset: 0),
			register: $register,
			schema: $schema
		);
	}//end listForObject()

	/**
	 * Duplicate a template
	 *
	 * Creates a copy with name suffixed " (kopie)", a new UUID,
	 * and no version history. Preserves namespace, category, and tags.
	 *
	 * @param string $id The UUID of the template to duplicate
	 *
	 * @return array The duplicated template object
	 *
	 * @throws Exception If the template is not found or duplication fails
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function duplicateTemplate(string $id): array {
		$original = $this->getTemplate(id: $id);

		return $this->saveTemplate(data: self::copyOf(original: $original));

	}//end duplicateTemplate()

	/**
	 * The fields of a template's copy: its own fields under a "(kopie)" name, and its office source.
	 *
	 * @param array<string, mixed> $original The template copied.
	 *
	 * @return array<string, mixed> The copy's fields.
	 */
	private static function copyOf(array $original): array {
		$copy = [
			'name' => $original['name'] . ' (kopie)',
			'description' => $original['description'] ?? '',
			'content' => $original['content'] ?? '',
			'namespace' => $original['namespace'],
			'format' => $original['format'] ?? 'A4',
			'orientation' => $original['orientation'] ?? 'P',
			'category' => $original['category'] ?? '',
			'tags' => $original['tags'] ?? [],
		];

		return array_merge($copy, self::officeFieldsOf(original: $original));

	}//end copyOf()

	/**
	 * The office source fields a template's copy keeps, those the original has set.
	 *
	 * An office template's copy points at the same source file: sources are
	 * stored once per checksum and never change, so the copy and the original
	 * can each be edited without touching the other's file.
	 *
	 * @param array<string, mixed> $original The template copied.
	 *
	 * @return array<string, mixed> The office fields to copy.
	 */
	private static function officeFieldsOf(array $original): array {
		$fields = [];
		foreach (self::OFFICE_FIELDS as $officeField) {
			if (array_key_exists($officeField, $original) === true && $original[$officeField] !== null) {
				$fields[$officeField] = $original[$officeField];
			}
		}

		return $fields;

	}//end officeFieldsOf()

	/**
	 * Acquire an edit lock on a template
	 *
	 * Sets lockedBy and lockedAt if the template is not currently locked
	 * or if the existing lock has expired (older than 15 minutes).
	 *
	 * @param string $id The template UUID
	 * @param string $userId The Nextcloud user ID requesting the lock
	 *
	 * @return array The updated template object with lock information
	 *
	 * @throws Exception If the template is locked by another user (code 409)
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	public function acquireLock(string $id, string $userId): array {
		$template = $this->getTemplate(id: $id);

		if ($this->heldByAnother(template: $template, userId: $userId) === true) {
			throw new Exception(
				message: json_encode(
					[
						'error' => 'Template is locked by another user',
						'lockedBy' => $template['lockedBy'],
						'lockedAt' => $template['lockedAt'],
					]
				),
				code: 409
			);
		}

		// Acquire or refresh the lock.
		$now = (new DateTime())->format('c');

		return $this->updateTemplateWithoutVersion(
			id: $id,
			data: [
				'lockedBy' => $userId,
				'lockedAt' => $now,
			]
		);

	}//end acquireLock()

	/**
	 * Release an edit lock on a template
	 *
	 * Clears the lockedBy and lockedAt fields if the lock is held by the given user.
	 * A template without a lock is answered as it is, without a write: a save
	 * already releases the lock, and the editor's release after it must not
	 * write the template back from its own read, which would undo a publish
	 * that landed in between (status and publishedVersion reverted).
	 *
	 * @param string $id The template UUID
	 * @param string $userId The Nextcloud user ID releasing the lock
	 *
	 * @return array The updated template object with lock cleared
	 *
	 * @throws Exception If the template is not locked by this user
	 *
	 * @spec openspec/specs/template-management/spec.md
	 * @spec openspec/changes/archive/2026-11-26-woo-request-workflow/tasks.md
	 */
	public function releaseLock(string $id, string $userId): array {
		$template = $this->getTemplate(id: $id);

		if (empty($template['lockedBy']) === true && empty($template['lockedAt']) === true) {
			return $template;
		}

		// Only the lock holder can release (or if lock is expired).
		if ($this->heldByAnother(template: $template, userId: $userId) === true) {
			throw new Exception(
				message: 'Cannot release lock held by another user',
				code: 403
			);
		}

		return $this->updateTemplateWithoutVersion(
			id: $id,
			data: [
				'lockedBy' => null,
				'lockedAt' => null,
			]
		);

	}//end releaseLock()

	/**
	 * Whether another user holds a live edit lock on the template.
	 *
	 * @param array  $template The template data with lockedBy and lockedAt
	 * @param string $userId   The user asking
	 *
	 * @return bool True when someone else holds a lock that has not expired
	 *
	 * @spec openspec/specs/template-management/spec.md
	 */
	private function heldByAnother(array $template, string $userId): bool {
		if (empty($template['lockedBy']) === true || $template['lockedBy'] === $userId || empty($template['lockedAt']) === true) {
			return false;
		}

		try {
			$lockedAt = new DateTime($template['lockedAt']);
			$now = new DateTime();
			$diffMins = ($now->getTimestamp() - $lockedAt->getTimestamp()) / 60;

			$timeoutMinutes = (int)$this->config->getValueString(
				'filinq',
				'templates.lock_timeout_minutes',
				(string)self::LOCK_TIMEOUT_MINUTES
			);
			return $diffMins <= $timeoutMinutes;
		} catch (Exception $exception) {
			// A lock time that cannot be parsed counts as expired.
			return false;
		}

	}//end heldByAnother()
}//end class
