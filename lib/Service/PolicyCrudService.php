<?php

/**
 * Policy CRUD Service
 *
 * Service for CRUD operations on the two policy surfaces introduced by the
 * `entity-publication-policies` change:
 *
 *   - `publicationProhibition` records (the entity-level deny-list).
 *   - `publicationConsent` records with `scope: "entity"` (standing consents).
 *
 * The CRUD layer dispatches to OpenRegister's ObjectService and enforces the
 * spec-level scope-validation rules via `ConsentService::validatePublicationConsentData`.
 * Schema-level RBAC stays unchanged (task 7); this layer is the place to
 * enforce Filinq-specific service-level gates (e.g. the standing-consent
 * scope check called out in spec §RBAC).
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\AppFramework\Db\DoesNotExistException;
use OCA\Filinq\Exception\PolicyPermissionDeniedException;
use Exception;
use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\PolicyCrudServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * CRUD wrapper around the two policy surfaces.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class PolicyCrudService implements PolicyCrudServiceInterface {
	use PolicyRuleText;




	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Settings service providing ObjectService.
	 * @param ConsentService $consentService Consent service for scope-validation.
	 * @param IGroupManager $groupManager Group membership check.
	 * @param IUserSession $userSession Current-user lookup.
	 * @param LoggerInterface $logger Structured logger.
	 * @param PolicyMatchService|null $matcher The rule matcher whose cache a rule write drops.
	 * @param ContainerInterface|null $container Resolves OpenRegister's SchemaMapper for the schema check.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ConsentService $consentService,
		private readonly IGroupManager $groupManager,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
		private readonly ?PolicyMatchService $matcher = null,
		private readonly ?ContainerInterface $container = null,
	) {

	}//end __construct()

	/**
	 * List all publicationProhibition records.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Exception On query failure.
	 */
	public function listProhibitions(): array {
		return $this->listByRegisterSchema(
			register: self::REGISTER,
			schema: self::SCHEMA_PROHIBITION
		);

	}//end listProhibitions()

	/**
	 * List publicationConsent records with `scope: "entity"` (standing consents).
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Exception On query failure.
	 */
	public function listStandingConsents(): array {
		$rows = $this->listByRegisterSchema(
			register: self::REGISTER,
			schema: self::SCHEMA_CONSENT
		);

		return array_values(
			array_filter(
				$rows,
				static fn (array $r): bool => ($r['scope'] ?? 'document') === 'entity'
			)
		);

	}//end listStandingConsents()

	/**
	 * Get a single prohibition by UUID.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Exception On lookup failure.
	 */
	public function getProhibition(string $uuid): ?array {
		return $this->findOne(
			register: self::REGISTER,
			schema: self::SCHEMA_PROHIBITION,
			uuid: $uuid
		);

	}//end getProhibition()

	/**
	 * Get a single standing consent by UUID, asserting its scope.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Exception On lookup failure.
	 */
	public function getStandingConsent(string $uuid): ?array {
		$record = $this->findOne(
			register: self::REGISTER,
			schema: self::SCHEMA_CONSENT,
			uuid: $uuid
		);

		if ($record === null) {
			return null;
		}

		if (($record['scope'] ?? 'document') !== 'entity') {
			return null;
		}

		return $record;
	}//end getStandingConsent()

	/**
	 * Create a publicationProhibition record.
	 *
	 * @param array<string, mixed> $data Caller-supplied prohibition data.
	 *
	 * @return array<string, mixed> The created record.
	 *
	 * @throws Exception On write failure.
	 */
	public function createProhibition(array $data): array {
		$this->assertProhibitionPermission(action: 'create');

		$payload = self::withBases(data: $this->stripFrameworkParams(data: $data));

		// Defaults the spec requires the record to carry.
		$payload['active'] = ($payload['active'] ?? true);

		return $this->saveRule(
			schema: self::SCHEMA_PROHIBITION,
			data: $payload
		);

	}//end createProhibition()

	/**
	 * Update an existing prohibition record.
	 *
	 * @param string $uuid The record UUID.
	 * @param array<string, mixed> $data The updated data.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws Exception On write failure.
	 */
	public function updateProhibition(string $uuid, array $data): array {
		$this->assertProhibitionPermission(action: 'update');

		$payload = self::withBases(data: $this->stripFrameworkParams(data: $data));
		return $this->saveRule(
			schema: self::SCHEMA_PROHIBITION,
			data: $payload,
			uuid: $uuid
		);

	}//end updateProhibition()

	/**
	 * Delete a prohibition record.
	 *
	 * NOTE: this can never succeed while `publicationProhibition` declares
	 * `x-openregister-archival` (see `lib/Settings/filinq_register.json`).
	 * OpenRegister's `ObjectService::deleteObject()` refuses every user-driven
	 * delete on an archival schema and throws
	 * `OCA\OpenRegister\Exception\ArchivalImmutableException`; rows are removed
	 * only by `OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask` once their
	 * retention lapses. `PolicyController::deleteProhibition()` translates that
	 * refusal into HTTP 409 Conflict instead of letting it surface as a 500.
	 *
	 * In practice this method therefore always throws: an
	 * `ArchivalImmutableException` while the annotation is present, or another
	 * `Exception` on an unrelated failure. It is kept (rather than removed)
	 * because the annotation is a policy declaration that may be lifted, and
	 * because the endpoint must keep answering a specific, documented status.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return void
	 *
	 * @throws Exception On deletion failure, including OpenRegister's
	 *                   ArchivalImmutableException (not type-hinted here: the class is
	 *                   absent during static analysis, OpenRegister is a runtime sibling).
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function deleteProhibition(string $uuid): void {
		$this->assertProhibitionPermission(action: 'delete');

		$objectService = $this->settingsService->getObjectService();
		$objectService->deleteObject(
			new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA_PROHIBITION)
			)
		);
		$this->matcher?->invalidateCache();

	}//end deleteProhibition()

	/**
	 * Create a standing consent (scope=entity publicationConsent) record.
	 *
	 * Service-level scope validation rejects records without `matchRules` or
	 * `consentMethod`, or that include a `documentId`.
	 *
	 * @param array<string, mixed> $data Caller-supplied data.
	 *
	 * @return array<string, mixed> The created record.
	 *
	 * @throws Exception On write failure.
	 */
	public function createStandingConsent(array $data): array {
		$this->assertStandingConsentPermission(action: 'create');

		$payload = self::withBases(data: $this->stripFrameworkParams(data: $data));
		$payload['scope'] = 'entity';
		$payload['active'] = ($payload['active'] ?? true);

		$this->consentService->validatePublicationConsentData(data: $payload);

		return $this->saveRule(
			schema: self::SCHEMA_CONSENT,
			data: $payload
		);

	}//end createStandingConsent()

	/**
	 * Update an existing standing consent record.
	 *
	 * @param string $uuid The record UUID.
	 * @param array<string, mixed> $data The updated data.
	 *
	 * @return array<string, mixed> The updated record.
	 *
	 * @throws Exception On write failure.
	 */
	public function updateStandingConsent(string $uuid, array $data): array {
		$this->assertStandingConsentPermission(action: 'update');

		$existing = $this->getStandingConsent(uuid: $uuid);
		if ($existing === null) {
			throw new DoesNotExistException('Standing consent not found: ' . $uuid);
		}

		$payload = array_merge($existing, self::withBases(data: $this->stripFrameworkParams(data: $data)));
		$payload['scope'] = 'entity';

		$this->consentService->validatePublicationConsentData(data: $payload);

		return $this->saveRule(
			schema: self::SCHEMA_CONSENT,
			data: $payload,
			uuid: $uuid
		);

	}//end updateStandingConsent()

	/**
	 * Delete a standing consent.
	 *
	 * Unlike {@see deleteProhibition()} this really can succeed: the
	 * `publicationConsent` schema declares NO `x-openregister-archival` in
	 * `lib/Settings/filinq_register.json`, so OpenRegister's archival gate
	 * does not apply to it.
	 *
	 * @param string $uuid The record UUID.
	 *
	 * @return void
	 *
	 * @throws Exception On deletion failure.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	public function deleteStandingConsent(string $uuid): void {
		$this->assertStandingConsentPermission(action: 'delete');

		$existing = $this->getStandingConsent(uuid: $uuid);
		if ($existing === null) {
			throw new DoesNotExistException('Standing consent not found: ' . $uuid);
		}

		$objectService = $this->settingsService->getObjectService();
		$objectService->deleteObject(
			new ObjectDeletion(
				uuid: $uuid,
				target: new ObjectFindTarget(register: self::REGISTER, schema: self::SCHEMA_CONSENT)
			)
		);
		$this->matcher?->invalidateCache();

	}//end deleteStandingConsent()

	/**
	 * Public entry point to the per-surface permission gates — called by the
	 * PolicyController and the StandingConsentController.
	 *
	 * Delegates to the private gate for the requested surface so the controllers
	 * do not need to duplicate the permission logic. Throws RuntimeException
	 * (mapped to 403) when the current user is not authorised, and
	 * InvalidArgumentException — never a silent pass — for an unknown surface.
	 *
	 * @param string $surface The policy surface: self::SURFACE_PROHIBITION or self::SURFACE_STANDING_CONSENT.
	 * @param string $action The operation being authorised ('read', 'create', 'update', 'delete').
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the current user is not authorised.
	 * @throws InvalidArgumentException When $surface names no known policy surface.
	 *
	 * @spec openspec/changes/archive/2026-06-14-publication-prohibition-schema/tasks.md
	 * @spec openspec/changes/archive/2026-06-14-publication-consent-policy-fields/tasks.md
	 */
	public function requirePolicyPermission(string $surface, string $action): void {
		if ($surface === self::SURFACE_PROHIBITION) {
			$this->assertProhibitionPermission(action: $action);
			return;
		}

		if ($surface === self::SURFACE_STANDING_CONSENT) {
			$this->assertStandingConsentPermission(action: $action);
			return;
		}

		throw new InvalidArgumentException(
			message: 'Unknown policy surface: ' . $surface
		);

	}//end requirePolicyPermission()

	/**
	 * Enforce service-level standing-consent group membership.
	 *
	 * Spec §RBAC, scenario "Standing-consent write requires standing-consent
	 * permission". A consent-officer with normal `publicationConsent` write
	 * permission may write `scope: "document"` records, but writes to
	 * `scope: "entity"` require explicit membership in
	 * `filinq-standing-consent-admins`.
	 *
	 * Admin users bypass this gate (NC convention — they implicitly belong to
	 * every privileged group).
	 *
	 * @param string $action 'create', 'update', or 'delete' (used in error msg only).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the current user is not authorised. Mapped to 403 by the controller.
	 */
	private function assertStandingConsentPermission(string $action): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new PolicyPermissionDeniedException(
				message: 'Standing-consent ' . $action . ' requires an authenticated user.'
			);
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return;
		}

		if ($this->groupManager->isInGroup($user->getUID(), self::STANDING_CONSENT_GROUP) === true) {
			return;
		}

		throw new PolicyPermissionDeniedException(
			message: sprintf(
				'Standing-consent %s requires membership in the "%s" group.',
				$action,
				self::STANDING_CONSENT_GROUP
			)
		);

	}//end assertStandingConsentPermission()

	/**
	 * Assert the current user can create/update/delete a prohibition record.
	 *
	 * Prohibitions are tenant-wide blocking rules; write authorisation requires
	 * admin role or membership in `PROHIBITION_GROUP`. Throws otherwise.
	 *
	 * @param string $action The operator action being authorised (`create`, `update`, `delete`).
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the current user is not authorised. Mapped to 403 by the controller.
	 */
	private function assertProhibitionPermission(string $action): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new PolicyPermissionDeniedException(
				message: 'Prohibition ' . $action . ' requires an authenticated user.'
			);
		}

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			return;
		}

		if ($this->groupManager->isInGroup($user->getUID(), self::PROHIBITION_GROUP) === true) {
			return;
		}

		throw new PolicyPermissionDeniedException(
			message: sprintf(
				'Prohibition %s requires membership in the "%s" group.',
				$action,
				self::PROHIBITION_GROUP
			)
		);

	}//end assertProhibitionPermission()

	/**
	 * A rule payload with its `bases` as a list of grondslag slugs: trimmed,
	 * without blanks or repeats. A payload without `bases` is left as it is.
	 *
	 * @param array<string, mixed> $data The rule payload.
	 *
	 * @return array<string, mixed> The payload.
	 *
	 * @throws InvalidArgumentException When `bases` is not a list of strings.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.2
	 */
	public static function withBases(array $data): array {
		if (array_key_exists('bases', $data) === false) {
			return $data;
		}

		$bases = $data['bases'];
		if ($bases === null) {
			$bases = [];
		}

		if (is_array($bases) === false || array_is_list($bases) === false) {
			throw new InvalidArgumentException('bases must be a list of grondslag slugs');
		}

		$slugs = [];
		foreach ($bases as $base) {
			if (is_string($base) === false) {
				throw new InvalidArgumentException('bases must be a list of grondslag slugs');
			}

			$slug = trim($base);
			if ($slug !== '' && in_array($slug, $slugs, true) === false) {
				$slugs[] = $slug;
			}
		}

		$data['bases'] = $slugs;
		return $data;
	}//end withBases()

	/**
	 * Save a prohibition or standing consent and drop the matcher's cached
	 * rules, so the next match reads the rule as written.
	 *
	 * @param string               $schema Schema slug.
	 * @param array<string, mixed> $data   The rule payload.
	 * @param string|null          $uuid   The rule's uuid on an update.
	 *
	 * @return array<string, mixed> The saved rule.
	 *
	 * @throws Exception On write failure.
	 *
	 * @spec openspec/changes/archive/2026-11-28-anonymization-review-workbench/tasks.md#task-2.2
	 */
	private function saveRule(string $schema, array $data, ?string $uuid = null): array {
		$saved = $this->saveObject(register: self::REGISTER, schema: $schema, data: $data, uuid: $uuid);
		$this->matcher?->invalidateCache();

		return $saved;
	}//end saveRule()

	/**
	 * Strip framework-injected request params before persistence.
	 *
	 * @param array<string, mixed> $data Raw incoming data.
	 *
	 * @return array<string, mixed>
	 */
	private function stripFrameworkParams(array $data): array {
		unset($data['_route'], $data['_method'], $data['id'], $data['uuid']);
		return $data;
	}//end stripFrameworkParams()

	/**
	 * List records by register+schema slugs and serialise them to plain arrays.
	 *
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws Exception On query failure.
	 */
	private function listByRegisterSchema(string $register, string $schema): array {
		// Use the slug-aware variant — OR's standard searchObjects requires
		// numeric register/schema IDs and silently returns nothing otherwise.
		$results = $this->settingsService->slugSearch()->search(
			register: $register,
			schema: $schema
		);

		if (is_int($results) === true) {
			return [];
		}

		$rows = [];
		foreach ($results as $result) {
			if (is_object($result) === true && method_exists($result, 'jsonSerialize') === true) {
				$rows[] = self::withText(row: $result->jsonSerialize());
				continue;
			}

			if (is_array($result) === true) {
				$rows[] = self::withText(row: $result);
			}
		}

		return $rows;
	}//end listByRegisterSchema()

	/**
	 * Look up one record by UUID.
	 *
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 * @param string $uuid Record UUID.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws Exception On lookup failure.
	 */
	private function findOne(string $register, string $schema, string $uuid): ?array {
		$objectService = $this->settingsService->getObjectService();
		try {
			$object = $objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $register, schema: $schema)
			);
		} catch (DoesNotExistException) {
			// No record with this id: answer "not found", not a lookup failure.
			return null;
		}

		if ($object === null || $this->isOfSchema(object: $object, schema: $schema) === false) {
			return null;
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return self::withText(row: $object->jsonSerialize());
		}

		return self::withText(row: (array)$object);
	}//end findOne()

	/**
	 * Whether a found object belongs to the schema it was looked up under.
	 *
	 * OpenRegister finds an object by UUID in any schema, so without this
	 * check GET /api/policy/prohibitions/{id} answered a standing consent's
	 * id with that consent, and the consent page then showed a standing
	 * consent as a locked prohibition.
	 *
	 * @param mixed  $object The found object.
	 * @param string $schema The schema slug it must belong to.
	 *
	 * @return bool False only when both schemas are known and differ.
	 *
	 * @spec openspec/specs/entity-publication-policies/spec.md
	 */
	private function isOfSchema(mixed $object, string $schema): bool {
		if (is_object($object) === false || method_exists($object, 'getSchema') === false) {
			return true;
		}

		$found = (string) $object->getSchema();
		if ($found === '' || $found === $schema) {
			return true;
		}

		if ($this->container === null) {
			return true;
		}

		try {
			$wanted = $this->container->get('OCA\OpenRegister\Db\SchemaMapper')->find(id: $schema);
		} catch (\Throwable) {
			return true;
		}

		return in_array($found, [(string) $wanted->getId(), (string) $wanted->getUuid(), (string) $wanted->getSlug()], true);
	}//end isOfSchema()

	/**
	 * Persist a record via ObjectService::saveObject.
	 *
	 * @param string $register Register slug.
	 * @param string $schema Schema slug.
	 * @param array<string, mixed> $data The record payload.
	 * @param string|null $uuid Optional UUID for updates.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws Exception On write failure.
	 */
	private function saveObject(
		string $register,
		string $schema,
		array $data,
		?string $uuid = null,
	): array {
		try {
			$objectService = $this->settingsService->getObjectService();
			$saved = $objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $register, schema: $schema),
					uuid: $uuid
				)
			);
			return self::withText(row: $saved->getObject());
		} catch (Exception $e) {
			$this->logger->error(
				'PolicyCrudService: save failed',
				['schema' => $schema, 'uuid' => $uuid, 'error' => $e->getMessage()]
			);
			throw $e;
		}//end try

	}//end saveObject()
}//end class
