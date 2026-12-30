<?php

/**
 * Stubs for OpenRegister classes used in tests
 *
 * @category Tests
 * @package  OCA\Filinq\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Service;

/**
 * Stub for ObjectService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ObjectService {
	/**
	 * Find an object by id
	 *
	 * @param string $id Object UUID
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy bypass flag.
	 * @param bool $_render False returns the stored row: no writeOnly strip, no RBAC projection.
	 * @param bool $_audit False skips the read audit entry.
	 *
	 * @return mixed
	 */
	public function find(
		string $id = '',
		?\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions $options = null,
		bool $_rbac = true,
		bool $_multitenancy = true
	) {
		$register = $options?->register ?? '';
		$schema = $options?->schema ?? '';
		$_render = $options?->render ?? true;
		$_audit = $options?->audit ?? true;
		return null;
	}//end find()

	/**
	 * Save an object
	 *
	 * @param array $object Object data
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param string|null $uuid Optional UUID for updates.
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy bypass flag.
	 * @param bool $_unowned Stamp the system identity as owner on a create.
	 * @param string|null $_owner An explicit owner for a create.
	 *
	 * @return mixed
	 */
	public function saveObject(
		array $object = [],
		\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(),
		bool $_rbac = true,
		bool $_multitenancy = true
	) {
		$register = $options->target->register ?? '';
		$schema = $options->target->schema ?? '';
		$uuid = $options->uuid;
		$_unowned = $options->actor->unowned ?? false;
		$_owner = $options->actor->owner;
		return null;
	}//end saveObject()

	/**
	 * Merge partial data into a stored object and save it.
	 *
	 * Signature pinned to the real OpenRegister ObjectService::patchObject()
	 * on `development`, so a mock built from this stub refuses the named
	 * arguments the real class would refuse.
	 *
	 * @param string $objectId Object id, uuid or slug.
	 * @param array $data Partial object data to merge.
	 * @param mixed $register Optional register scope.
	 * @param mixed $schema Optional schema scope.
	 * @param bool $_rbac Whether to apply RBAC checks.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 * @param mixed $currentUser Explicit acting user.
	 *
	 * @return mixed
	 */
	public function patchObject(
		\OCA\OpenRegister\Kernel\Contracts\Value\ObjectPatch $patch,
		bool $_rbac = true,
		bool $_multitenancy = true
	) {
		$objectId = $patch->objectId;
		$data = $patch->data;
		$register = $patch->target->register;
		$schema = $patch->target->schema;
		$currentUser = $patch->currentUser;
		return null;
	}//end patchObject()

	/**
	 * Find all objects matching a set of filters
	 *
	 * Signature pinned to the real OpenRegister ObjectService::findAll() at
	 * HEAD (`array $config=[], bool $_rbac=true, bool $_multitenancy=true`) —
	 * a mock built from a drifted stub silently accepts named arguments the
	 * real class never declared, then errors at call time instead of at
	 * mock-setup time (test-fake drift; see
	 * `reference_or-objectservice-findall-signature-and-fake-drift`).
	 *
	 * @param array<string, mixed> $config Config with 'filters' key
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy bypass flag.
	 *
	 * @return array<mixed>
	 */
	public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array {
		return [];
	}//end findAll()

	/**
	 * Delete an object
	 *
	 * @param string $uuid Object UUID
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy bypass flag.
	 *
	 * @return bool
	 */
	public function deleteObject(
		\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion $deletion,
		bool $_rbac = true,
		bool $_multitenancy = true,
		bool $_retentionSweep = false
	) {
		$uuid = $deletion->uuid ?? '';
		$register = $deletion->target->register ?? '';
		$schema = $deletion->target->schema ?? '';
		return true;
	}//end deleteObject()

	/**
	 * Build a search query
	 *
	 * @param array $requestParams Search params
	 * @param string $register Register slug
	 * @param string $schema Schema slug
	 *
	 * @return array
	 */
	public function buildSearchQuery(array $requestParams = [], string $register = '', string $schema = '') {
		return [];
	}//end buildSearchQuery()

	/**
	 * Search objects (paginated)
	 *
	 * @param array $query Search query
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy bypass flag.
	 *
	 * @return array{results: array, total: int}
	 */
	public function searchObjectsPaginated(array $query = [], bool $_rbac = true, bool $_multitenancy = true) {
		return ['results' => [], 'total' => 0];
	}//end searchObjectsPaginated()

	/**
	 * Search objects
	 *
	 * @param array<string, mixed> $query Search query with optional @self scope and filters
	 *
	 * @return array
	 */
	public function searchObjects(array $query = []) {
		return [];
	}//end searchObjects()

	/**
	 * Search objects by register/schema slug.
	 *
	 * Signature mirrors the real OCA\OpenRegister\Service\ObjectService so
	 * PHPUnit-generated mocks accept the named arguments the merged callers use
	 * (PolicyMatchService, LegalBasisProposalService).
	 *
	 * @param string $registerSlug Register slug.
	 * @param string $schemaSlug Schema slug.
	 * @param array<string, mixed> $filters Optional filters.
	 * @param bool $_rbac RBAC bypass flag.
	 * @param bool $_multitenancy Multitenancy flag.
	 *
	 * @return array|int
	 */
	public function searchObjectsBySlug(
		string $registerSlug,
		string $schemaSlug,
		array $filters = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
	) {
		return [];
	}//end searchObjectsBySlug()

	/**
	 * Set the current register context.
	 *
	 * Loosely typed (vs. the real `Register|string|int`) so the stub does
	 * not need to know about OpenRegister's `Register` entity class.
	 *
	 * @param mixed $register Register slug/ID, or a Register-shaped object
	 *
	 * @return static
	 */
	public function setRegister($register) {
		return $this;
	}//end setRegister()

	/**
	 * Set the current schema context.
	 *
	 * Loosely typed (vs. the real `Schema|string|int`) so the stub does not
	 * need to know about OpenRegister's `Schema` entity class.
	 *
	 * @param mixed $schema Schema slug/ID, or a Schema-shaped object
	 *
	 * @return static
	 */
	public function setSchema($schema) {
		return $this;
	}//end setSchema()

	/**
	 * Get the Schema entity of the current schema context.
	 *
	 * Loosely typed (vs. the real `?Schema`) for the same reason as
	 * `setSchema()`: the stub does not know OpenRegister's entity classes.
	 * The intake gate reads the schema's `authorization.update` declaration
	 * off this entity, so a double that could not answer it would have no way
	 * to express "this schema is restricted".
	 *
	 * @return mixed The Schema entity, or null when no schema is set.
	 */
	public function getCurrentSchemaEntity() {
		return null;
	}//end getCurrentSchemaEntity()

	/**
	 * Get the current register context's resolved numeric ID.
	 *
	 * @return int|null
	 */
	public function getRegister() {
		return null;
	}//end getRegister()

	/**
	 * Get the current schema context's resolved numeric ID.
	 *
	 * @return int|null
	 */
	public function getSchema() {
		return null;
	}//end getSchema()
}//end class

/**
 * Stub for OrganisationService (custom-dictionary-recognition organisation gate).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class OrganisationService {
	/**
	 * Whether the current user has access to an organisation.
	 *
	 * @param string $organisationUuid The organisation UUID.
	 *
	 * @return bool
	 */
	public function hasAccessToOrganisation(string $organisationUuid): bool {
		return false;
	}//end hasAccessToOrganisation()
}//end class

/**
 * Stub for RegisterService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class RegisterService {
	/**
	 * Find all registers
	 *
	 * @return array
	 */
	public function findAll($limit = null, $offset = null, $filters = [], $searchConditions = [], $searchParams = [], $_extend = []) {
		return [];
	}//end findAll()
}//end class

/**
 * Stub for ViewService (saved views).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ViewService {
	/**
	 * Find one saved view.
	 *
	 * Loosely typed (vs. the real `View`) so the stub does not need to know
	 * OpenRegister's entity class beyond the getters filinq reads.
	 *
	 * @param int|string $id The view id or slug.
	 * @param string $owner The user asking.
	 *
	 * @return mixed The view.
	 */
	public function find($id, string $owner) {
		return null;
	}//end find()

	/**
	 * Every view one user can see.
	 *
	 * @param string $owner The user asking.
	 *
	 * @return array The views.
	 */
	public function findAll(string $owner): array {
		return [];
	}//end findAll()
}//end class

/**
 * Stub for ConfigurationService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ConfigurationService {
	/**
	 * Import from app
	 *
	 * @param string               $appId   The app id.
	 * @param array<string, mixed> $data    The configuration data.
	 * @param string               $version The configuration version.
	 * @param bool                 $force   Whether to import an older or equal version.
	 *
	 * @return array<string, mixed>
	 */
	public function importFromApp(string $appId, array $data, string $version, bool $force=false): array {
		return [];

	}//end importFromApp()
}//end class

namespace OCA\OpenRegister\Files\Service;

/**
 * Mirrors OpenRegister's FileExtractionOptions at main 332104db.
 */
final class FileExtractionOptions {
	/**
	 * Constructor.
	 *
	 * @param bool $forceReExtract Re-extract even when the chunks are up to date.
	 * @param array<int, string>|null $entityTypes Entity types to detect; null for all.
	 */
	public function __construct(
		public readonly bool $forceReExtract = false,
		public readonly ?array $entityTypes = null,
	) {
	}//end __construct()
}//end class

/**
 * Mirrors OpenRegister's ProvidedTextRequest at main 332104db.
 */
final class ProvidedTextRequest {
	/**
	 * Constructor.
	 *
	 * @param int $fileId The file id.
	 * @param string $text The provided text.
	 * @param array<int, string>|null $entityTypes Entity types to detect; null for all.
	 * @param string $method The extraction method.
	 */
	public function __construct(
		public readonly int $fileId,
		public readonly string $text,
		public readonly ?array $entityTypes = null,
		public readonly string $method = 'ocr',
	) {
	}//end __construct()
}//end class

/**
 * Stub for TextExtractionService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TextExtractionService {
	/**
	 * Mirrors OpenRegister's extractFile(int, FileExtractionOptions) at main 332104db.
	 *
	 * @param int $fileId The file id.
	 * @param FileExtractionOptions $options The options.
	 *
	 * @return void
	 */
	public function extractFile(int $fileId, FileExtractionOptions $options = new FileExtractionOptions()): void {
	}//end extractFile()

	/**
	 * Mirrors OpenRegister's extractFromProvidedText(ProvidedTextRequest) at main 332104db.
	 *
	 * @param ProvidedTextRequest $request The provided text.
	 *
	 * @return void
	 */
	public function extractFromProvidedText(ProvidedTextRequest $request): void {
	}//end extractFromProvidedText()

	/**
	 * Mirrors OpenRegister's getExtractedText(int $fileId): ?string at development 910471dc.
	 */
	public function getExtractedText(int $fileId): ?string {
		return null;
	}//end getExtractedText()

	/**
	 * Mirrors OpenRegister's parseEmlStructured(File $file): EmlStructure at development 8e001f4e.
	 *
	 * @param \OCP\Files\File $file The EML file.
	 *
	 * @return \OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure
	 *
	 * @throws \OCA\OpenRegister\Exception\EmlParseException On malformed input.
	 */
	public function parseEmlStructured(\OCP\Files\File $file): \OCA\OpenRegister\Files\Service\TextExtraction\EmlStructure {
		throw new \OCA\OpenRegister\Exception\EmlParseException('stub');
	}//end parseEmlStructured()
}//end class

namespace OCA\OpenRegister\Service;

/**
 * Stub for FileService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class FileService {
}//end class

namespace OCA\OpenRegister\Files\Service;

/**
 * Stub for RiskLevelService
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class RiskLevelService {
	/**
	 * Get risk level
	 *
	 * @param int $fileId File ID
	 *
	 * @return string
	 */
	public function getRiskLevel(int $fileId) {
		return 'none';
	}//end getRiskLevel()
}//end class

namespace OCA\OpenRegister\Service;

/**
 * Stub for LanguageService
 *
 * Mirrors the OR LanguageService API the filinq
 * LanguageNegotiationMiddleware consumes. Provides in-memory state so
 * tests can assert the middleware pushed the right values into it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class LanguageService {
	/**
	 * Preferred language code resolved from the request.
	 *
	 * @var string
	 */
	private string $preferredLanguage = 'nl';

	/**
	 * Full list of accepted languages in priority order.
	 *
	 * @var string[]
	 */
	private array $acceptedLanguages = [];

	/**
	 * Whether `_translations=all` was requested.
	 *
	 * @var boolean
	 */
	private bool $returnAllTranslations = false;

	/**
	 * Whether the resolved language is a fallback (not present in object).
	 *
	 * @var boolean
	 */
	private bool $fallbackUsed = false;

	/**
	 * Source identifier (default | query | header).
	 *
	 * @var string
	 */
	private string $requestedLanguageSource = 'default';

	/**
	 * Write-side target language from X-Translation-Target-Language.
	 *
	 * @var string|null
	 */
	private ?string $targetLanguage = null;

	public function setPreferredLanguage(string $language): void {
		$this->preferredLanguage = $language;
	}

	public function getPreferredLanguage(): string {
		return $this->preferredLanguage;
	}

	public function setAcceptedLanguages(array $languages): void {
		$this->acceptedLanguages = $languages;
	}

	public function getAcceptedLanguages(): array {
		return $this->acceptedLanguages;
	}

	public function setReturnAllTranslations(bool $returnAll): void {
		$this->returnAllTranslations = $returnAll;
	}

	public function shouldReturnAllTranslations(): bool {
		return $this->returnAllTranslations;
	}

	public function setFallbackUsed(bool $fallback): void {
		$this->fallbackUsed = $fallback;
	}

	public function isFallbackUsed(): bool {
		return $this->fallbackUsed;
	}

	public function setRequestedLanguageSource(string $source): void {
		$this->requestedLanguageSource = $source;
	}

	public function getRequestedLanguageSource(): string {
		return $this->requestedLanguageSource;
	}

	public function setTargetLanguage(?string $language): void {
		$this->targetLanguage = $language;
	}

	public function getTargetLanguage(): ?string {
		return $this->targetLanguage;
	}

	/**
	 * Parse an Accept-Language header into a priority-ordered list.
	 *
	 * Mirrors the OR LanguageService::parseAcceptLanguageHeader signature
	 * just closely enough that the middleware compiles + tests pass.
	 *
	 * @param string $headerValue The raw Accept-Language header value.
	 *
	 * @return string[]
	 */
	public static function parseAcceptLanguageHeader(string $headerValue): array {
		if (trim($headerValue) === '') {
			return [];
		}

		$entries = [];
		foreach (explode(',', $headerValue) as $part) {
			$part = trim($part);
			if ($part === '') {
				continue;
			}

			$segments = explode(';', $part);
			$tag = trim($segments[0]);
			if ($tag === '' || $tag === '*') {
				continue;
			}

			$quality = 1.0;
			for ($i = 1, $n = count($segments); $i < $n; $i++) {
				$seg = trim($segments[$i]);
				if (str_starts_with($seg, 'q=') === true) {
					$quality = (float)substr($seg, 2);
				}
			}

			$entries[] = ['tag' => $tag, 'q' => $quality];
		}

		usort($entries, static fn (array $a, array $b): int => $b['q'] <=> $a['q']);

		return array_map(static fn (array $e): string => $e['tag'], $entries);
	}
}//end class

namespace OCA\OpenRegister\Db;

/**
 * Stub for Register entity
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class Register {
	/**
	 * Get slug
	 *
	 * @return string
	 */
	public function getSlug(): string {
		return '';
	}//end getSlug()

	/**
	 * Get title
	 *
	 * @return string
	 */
	public function getTitle(): string {
		return '';
	}//end getTitle()

	/**
	 * Get ID
	 *
	 * @return int
	 */
	public function getId(): int {
		return 0;
	}//end getId()

	/**
	 * Serialize to array
	 *
	 * @return array
	 */
	public function jsonSerialize(): array {
		return [];
	}//end jsonSerialize()
}//end class

/**
 * Stub for Schema entity
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class Schema {
	/**
	 * Get the archive block.
	 *
	 * @return array
	 */
	public function getArchive(): array {
		return [];
	}//end getArchive()

	/**
	 * Get the configuration.
	 *
	 * @return array|null
	 */
	public function getConfiguration(): ?array {
		return null;
	}//end getConfiguration()

	/**
	 * Get title
	 *
	 * @return string
	 */
	public function getTitle(): string {
		return '';
	}//end getTitle()

	/**
	 * Get ID
	 *
	 * @return int
	 */
	public function getId(): int {
		return 0;
	}//end getId()

	/**
	 * Get the declared properties, keyed by name
	 *
	 * @return array
	 */
	public function getProperties(): array {
		return [];
	}//end getProperties()

	/**
	 * Serialize to array
	 *
	 * @return array
	 */
	public function jsonSerialize(): array {
		return [];
	}//end jsonSerialize()
}//end class

/**
 * Stub for the View entity.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class View {
	/**
	 * The stored query: registers, schemas and filters.
	 *
	 * @return array The query.
	 */
	public function getQuery(): array {
		return [];
	}//end getQuery()

	/**
	 * The view's name.
	 *
	 * @return string The name.
	 */
	public function getName(): string {
		return '';
	}//end getName()

	/**
	 * The view's id.
	 *
	 * @return int|null The id.
	 */
	public function getId() {
		return null;
	}//end getId()
}//end class

/**
 * Stub for ObjectEntity
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ObjectEntity {

	/** @var string|null */
	protected ?string $uuid = null;

	/** @var string|null */
	protected ?string $register = null;

	/** @var string|null */
	protected ?string $schema = null;

	/** @var array<string, mixed> */
	protected array $object = [];

	/**
	 * Set UUID.
	 *
	 * @param string|null $uuid UUID.
	 *
	 * @return void
	 */
	public function setUuid(?string $uuid): void {
		$this->uuid = $uuid;

	}//end setUuid()

	/**
	 * Get UUID.
	 *
	 * @return string|null
	 */
	public function getUuid(): ?string {
		return $this->uuid;
	}//end getUuid()

	/**
	 * Set register.
	 *
	 * @param string|null $register Register identifier.
	 *
	 * @return void
	 */
	public function setRegister(?string $register): void {
		$this->register = $register;

	}//end setRegister()

	/**
	 * Get register.
	 *
	 * @return string|null
	 */
	public function getRegister(): ?string {
		return $this->register;
	}//end getRegister()

	/**
	 * Set schema.
	 *
	 * @param string|null $schema Schema identifier.
	 *
	 * @return void
	 */
	public function setSchema(?string $schema): void {
		$this->schema = $schema;

	}//end setSchema()

	/**
	 * Get schema.
	 *
	 * @return string|null
	 */
	public function getSchema(): ?string {
		return $this->schema;
	}//end getSchema()

	/**
	 * Set the object payload.
	 *
	 * @param array<string, mixed> $object The object payload.
	 *
	 * @return void
	 */
	public function setObject(array $object): void {
		$this->object = $object;

	}//end setObject()

	/**
	 * Get the object payload.
	 *
	 * @return array<string, mixed>
	 */
	public function getObject(): array {
		return $this->object;
	}//end getObject()

	/**
	 * Get integer ID.
	 *
	 * @return int|null
	 */
	public function getId(): ?int {
		return null;
	}//end getId()

	/**
	 * Serialize to array.
	 *
	 * @return array
	 */
	/** @var array<string, mixed>|null The retention block (legal hold lives here). */
	protected ?array $retention = null;

	/** @var string|null The owning user. */
	protected ?string $owner = null;

	/** @var int|string|null The object's folder id. */
	protected int|string|null $folder = null;

	/**
	 * The retention block, as the real entity's magic getter returns it.
	 *
	 * @return array<string, mixed>|null
	 */
	public function getRetention(): ?array {
		return $this->retention;
	}//end getRetention()

	/**
	 * Set the retention block.
	 *
	 * @param array<string, mixed>|null $retention The block.
	 *
	 * @return void
	 */
	public function setRetention(?array $retention): void {
		$this->retention = $retention;
	}//end setRetention()

	/**
	 * Mirrors ObjectEntity::hasActiveLegalHold().
	 *
	 * @return bool
	 */
	public function hasActiveLegalHold(): bool {
		return (((($this->getRetention() ?? [])['legalHold'] ?? [])['active'] ?? false) === true);
	}//end hasActiveLegalHold()

	/**
	 * The owner.
	 *
	 * @return string|null
	 */
	public function getOwner(): ?string {
		return $this->owner;
	}//end getOwner()

	/**
	 * Set the owner.
	 *
	 * @param string|null $owner The owner.
	 *
	 * @return void
	 */
	public function setOwner(?string $owner): void {
		$this->owner = $owner;
	}//end setOwner()

	/**
	 * The folder id.
	 *
	 * @return int|string|null
	 */
	public function getFolder(): int|string|null {
		return $this->folder;
	}//end getFolder()

	/**
	 * Set the folder id.
	 *
	 * @param int|string|null $folder The folder.
	 *
	 * @return void
	 */
	public function setFolder(int|string|null $folder): void {
		$this->folder = $folder;
	}//end setFolder()

	public function jsonSerialize() {
		return [];
	}//end jsonSerialize()
}//end class

/**
 * Stub for AuditTrail entity.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class AuditTrail {

	/** @var string|null */
	protected ?string $objectUuid = null;

	/** @var string|null */
	protected ?string $action = null;

	/** @var array<string, mixed> */
	protected array $changed = [];

	/** @var \DateTime|null */
	protected ?\DateTime $created = null;

	/**
	 * Set objectUuid.
	 *
	 * @param string|null $objectUuid UUID.
	 *
	 * @return void
	 */
	public function setObjectUuid(?string $objectUuid): void {
		$this->objectUuid = $objectUuid;

	}//end setObjectUuid()

	/**
	 * Get objectUuid.
	 *
	 * @return string|null
	 */
	public function getObjectUuid(): ?string {
		return $this->objectUuid;
	}//end getObjectUuid()

	/**
	 * Set action.
	 *
	 * @param string|null $action Action type.
	 *
	 * @return void
	 */
	public function setAction(?string $action): void {
		$this->action = $action;

	}//end setAction()

	/**
	 * Get action.
	 *
	 * @return string|null
	 */
	public function getAction(): ?string {
		return $this->action;
	}//end getAction()

	/**
	 * Set changed.
	 *
	 * @param array<string, mixed> $changed Changed data.
	 *
	 * @return void
	 */
	public function setChanged(array $changed): void {
		$this->changed = $changed;

	}//end setChanged()

	/**
	 * Get changed.
	 *
	 * @return array<string, mixed>
	 */
	public function getChanged(): array {
		return $this->changed;
	}//end getChanged()

	/**
	 * Set created timestamp.
	 *
	 * @param \DateTime|null $created Created at.
	 *
	 * @return void
	 */
	public function setCreated(?\DateTime $created): void {
		$this->created = $created;

	}//end setCreated()

	/**
	 * Get created timestamp.
	 *
	 * @return \DateTime|null
	 */
	public function getCreated(): ?\DateTime {
		return $this->created;
	}//end getCreated()

	/**
	 * Serialize to array.
	 *
	 * @return array<string, mixed>
	 */
	public function jsonSerialize(): array {
		return [
			'objectUuid' => $this->objectUuid,
			'action' => $this->action,
			'changed' => $this->changed,
			'created' => $this->created !== null ? $this->created->format(\DateTimeInterface::ATOM) : null,
		];

	}//end jsonSerialize()
}//end class

/**
 * Stub for AuditTrailMapper.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class AuditTrailMapper {

	/**
	 * Find all audit trail entries with optional filters.
	 *
	 * @param int|null $limit Limit.
	 * @param int|null $offset Offset.
	 * @param array|null $filters Filters.
	 * @param array|null $sort Sort order.
	 * @param string|null $search Search term.
	 *
	 * @return AuditTrail[]
	 */
	public function findAll(
		?int $limit = null,
		?int $offset = null,
		?array $filters = [],
		?array $sort = ['created' => 'DESC'],
		?string $search = null,
	): array {
		return [];
	}//end findAll()

	/**
	 * Record a non-CRUD action on one object, with an explicit actor when one is named.
	 *
	 * @param \OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent $event The object, action, context and options.
	 *
	 * @return AuditTrail
	 */
	public function recordObjectEvent(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent $event): AuditTrail {
		$trail = new AuditTrail();
		$trail->setObjectUuid($event->object->getUuid());
		$trail->setAction($event->action);
		$trail->setChanged($event->context);
		$trail->setCreated(new \DateTime());
		return $trail;
	}//end recordObjectEvent()
}//end class

/**
 * Stub for SchemaMapper.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class SchemaMapper {

	/**
	 * Find a schema by its identifier.
	 *
	 * @param int|string $id Schema id or slug.
	 * @param array $extend Relations to extend.
	 * @param bool|null $published Published filter.
	 * @param bool $rbac Whether RBAC scoping applies.
	 * @param bool $multitenancy Whether tenant scoping applies.
	 *
	 * @return mixed
	 */
	public function find(
		$id,
		array $extend = [],
		?bool $published = null,
		bool $rbac = true,
		bool $multitenancy = true,
	) {
		return null;
	}//end find()

	/**
	 * Find all schemas with optional filters.
	 *
	 * @param int|null $limit Limit.
	 * @param int|null $offset Offset.
	 * @param array|null $filters Filters.
	 *
	 * @return array
	 */
	public function findAll(
		?int $limit = null,
		?int $offset = null,
		?array $filters = [],
	): array {
		return [];
	}//end findAll()
}//end class

/**
 * Stub for EntityRelationMapper.
 *
 * Backs the NER entity-relation lookups consumed by FileEntityStatsService,
 * FileListingService and AnonymizationService.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class EntityRelationMapper {

	/**
	 * Find all entity relations detected within a given file.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array
	 */
	public function findEntitiesForFile(int $fileId): array {
		return [];
	}//end findEntitiesForFile()

	/**
	 * Find entity relations by file id.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array
	 */
	public function findByFileId(int $fileId): array {
		return [];
	}//end findByFileId()

	/**
	 * One page of the ids of the files that hold detected entities, ascending.
	 *
	 * @param int $afterFileId Only files with an id above this one.
	 * @param int $limit       The page size.
	 *
	 * @return int[]
	 */
	public function findFileIdsWithEntities(int $afterFileId=0, int $limit=500): array {
		return [];
	}//end findFileIdsWithEntities()

	/**
	 * Find a single relation by id.
	 *
	 * @param int $id Relation id.
	 *
	 * @return mixed
	 */
	public function find(int $id) {
		return new EntityRelation();
	}//end find()

	/**
	 * Update decision metadata (bases / skipAnonymization) on a relation.
	 *
	 * @param mixed $relation Relation row.
	 * @param array $fields Whitelisted fields to update.
	 * @param mixed $actingUser Optional acting user.
	 *
	 * @return mixed
	 */
	public function updateDecisionMetadata($relation, array $fields, $actingUser = null) {
		return $relation;
	}//end updateDecisionMetadata()

	/**
	 * The detections of a file as the review gate reads them.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function findDetectionsForReview(int $fileId): array {
		return [];
	}//end findDetectionsForReview()

	/**
	 * Find the entity relations for a file that are marked for anonymisation
	 * (i.e. not skipped). Used by the absolute-prohibition backstop.
	 *
	 * @param int $fileId The Nextcloud file id.
	 *
	 * @return array
	 */
	public function findEntitiesForAnonymization(int $fileId): array {
		return [];
	}//end findEntitiesForAnonymization()

	/**
	 * Insert multiple relation rows in one pass (custom-dictionary-recognition).
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to insert.
	 *
	 * @return EntityRelation[]
	 */
	public function insertBatch(array $rows = []): array {
		return [];
	}//end insertBatch()

	/**
	 * Delete a relation row (custom-dictionary-recognition idempotent re-run).
	 *
	 * @param EntityRelation $entity The relation to delete.
	 *
	 * @return EntityRelation
	 */
	public function delete($entity) {
		return $entity;
	}//end delete()
}//end class

/**
 * Stub for GdprEntity (custom-dictionary-recognition catalogue entries).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class GdprEntity {
	/** @var int|null */
	private $id = null;

	/** @var string|null */
	private $uuid = null;

	/** @var string|null */
	private $value = null;

	/** @var string|null */
	private $type = null;

	/** @var string|null */
	private $category = null;

	/** @var \DateTime|null */
	private $detectedAt = null;

	/** @var \DateTime|null */
	private $updatedAt = null;

	/**
	 * Get the entity id.
	 *
	 * @return int|null
	 */
	public function getId() {
		return $this->id;
	}//end getId()

	/**
	 * Set the entity id (test helper — real OR sets this on insert).
	 *
	 * @param int|null $id Entity id.
	 *
	 * @return void
	 */
	public function setId($id) {
		$this->id = $id;

	}//end setId()

	/**
	 * Set the UUID.
	 *
	 * @param string|null $uuid UUID.
	 *
	 * @return void
	 */
	public function setUuid($uuid) {
		$this->uuid = $uuid;

	}//end setUuid()

	/**
	 * Get the UUID.
	 *
	 * @return string|null
	 */
	public function getUuid() {
		return $this->uuid;
	}//end getUuid()

	/**
	 * Set the value.
	 *
	 * @param string $value Entity value.
	 *
	 * @return void
	 */
	public function setValue($value) {
		$this->value = $value;

	}//end setValue()

	/**
	 * Get the value.
	 *
	 * @return string|null
	 */
	public function getValue() {
		return $this->value;
	}//end getValue()

	/**
	 * Set the type.
	 *
	 * @param string $type Entity type.
	 *
	 * @return void
	 */
	public function setType($type) {
		$this->type = $type;

	}//end setType()

	/**
	 * Get the type.
	 *
	 * @return string|null
	 */
	public function getType() {
		return $this->type;
	}//end getType()

	/**
	 * Set the category.
	 *
	 * @param string $category Entity category.
	 *
	 * @return void
	 */
	public function setCategory($category) {
		$this->category = $category;

	}//end setCategory()

	/**
	 * Get the category.
	 *
	 * @return string|null
	 */
	public function getCategory() {
		return $this->category;
	}//end getCategory()

	/**
	 * Set detectedAt.
	 *
	 * @param \DateTime $detectedAt Detected-at timestamp.
	 *
	 * @return void
	 */
	public function setDetectedAt($detectedAt) {
		$this->detectedAt = $detectedAt;

	}//end setDetectedAt()

	/**
	 * Set updatedAt.
	 *
	 * @param \DateTime $updatedAt Updated-at timestamp.
	 *
	 * @return void
	 */
	public function setUpdatedAt($updatedAt) {
		$this->updatedAt = $updatedAt;

	}//end setUpdatedAt()
}//end class

/**
 * Stub for GdprEntityMapper (custom-dictionary-recognition catalogue lookups).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class GdprEntityMapper {
	/**
	 * Look up a catalogue entry by (value, type).
	 *
	 * @param string $value Entity value.
	 * @param string $type Entity type.
	 *
	 * @return GdprEntity|null
	 */
	public function findOneByValueAndType(string $value, string $type) {
		return null;
	}//end findOneByValueAndType()

	/**
	 * Insert a catalogue entry.
	 *
	 * @param GdprEntity $entity Entity to insert.
	 *
	 * @return GdprEntity
	 */
	public function insert($entity) {
		return $entity;
	}//end insert()
}//end class

namespace OCA\OpenRegister\Files\Db;

/**
 * Stub for Chunk (custom-dictionary-recognition text-chunk matching).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class Chunk {
	/** @var int|null */
	private $id = null;

	/** @var string */
	private $textContent = '';

	/** @var int */
	private $startOffset = 0;

	/** @var int */
	private $chunkIndex = 0;

	/**
	 * Get the chunk id.
	 *
	 * @return int|null
	 */
	public function getId() {
		return $this->id;
	}//end getId()

	/**
	 * Set the chunk id (test helper).
	 *
	 * @param int|null $id Chunk id.
	 *
	 * @return void
	 */
	public function setId($id) {
		$this->id = $id;

	}//end setId()

	/**
	 * Get the chunk's text content.
	 *
	 * @return string
	 */
	public function getTextContent(): string {
		return $this->textContent;
	}//end getTextContent()

	/**
	 * Set the chunk's text content (test helper).
	 *
	 * @param string $textContent Text content.
	 *
	 * @return void
	 */
	public function setTextContent(string $textContent): void {
		$this->textContent = $textContent;

	}//end setTextContent()

	/**
	 * Get the chunk's absolute start offset within the source document.
	 *
	 * @return int
	 */
	public function getStartOffset(): int {
		return $this->startOffset;
	}//end getStartOffset()

	/**
	 * Set the chunk's absolute start offset (test helper).
	 *
	 * @param int $startOffset Start offset.
	 *
	 * @return void
	 */
	public function setStartOffset(int $startOffset): void {
		$this->startOffset = $startOffset;

	}//end setStartOffset()

	/**
	 * Get the chunk index.
	 *
	 * @return int
	 */
	public function getChunkIndex(): int {
		return $this->chunkIndex;
	}//end getChunkIndex()

	/**
	 * Set the chunk index (test helper).
	 *
	 * @param int $chunkIndex Chunk index.
	 *
	 * @return void
	 */
	public function setChunkIndex(int $chunkIndex): void {
		$this->chunkIndex = $chunkIndex;

	}//end setChunkIndex()
}//end class

/**
 * Stub for ChunkMapper (custom-dictionary-recognition text-chunk lookups).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ChunkMapper {
	/**
	 * Find chunks by source reference.
	 *
	 * @param string $sourceType Source type (e.g. `file`).
	 * @param int $sourceId Source id.
	 *
	 * @return Chunk[]
	 */
	public function findBySource(string $sourceType, int $sourceId): array {
		return [];
	}//end findBySource()
}//end class

namespace OCA\OpenRegister\Db;

/**
 * Stub for EntityRelation entity.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class EntityRelation {

	/**
	 * Relation row id.
	 *
	 * @var int|null
	 */
	private $id = null;

	/**
	 * Legal bases (grondslagen) assigned to the relation.
	 *
	 * @var array|null
	 */
	private $bases = null;

	/**
	 * The Nextcloud file id this relation belongs to.
	 *
	 * @var int|null
	 */
	private $fileId = null;

	/**
	 * Detection method tag (e.g. `presidio`, `manual`, `custom_dictionary`).
	 *
	 * @var string|null
	 */
	private $detectionMethod = null;

	/**
	 * Get the relation id.
	 *
	 * @return int|null
	 */
	public function getId() {
		return $this->id;
	}//end getId()

	/**
	 * Get the detection method.
	 *
	 * @return string|null
	 */
	public function getDetectionMethod() {
		return $this->detectionMethod;
	}//end getDetectionMethod()

	/**
	 * Set the detection method.
	 *
	 * @param string|null $detectionMethod Detection method tag.
	 *
	 * @return void
	 */
	public function setDetectionMethod($detectionMethod) {
		$this->detectionMethod = $detectionMethod;

	}//end setDetectionMethod()

	/**
	 * Get the file id.
	 *
	 * Mirrors the real EntityRelation magic getter used by the merged
	 * AnonymizationService prohibition-skip guard (evaluateProhibitionSkip).
	 *
	 * @return int|null
	 */
	public function getFileId() {
		return $this->fileId;
	}//end getFileId()

	/**
	 * Set the file id.
	 *
	 * @param int|null $fileId The Nextcloud file id.
	 *
	 * @return void
	 */
	public function setFileId($fileId) {
		$this->fileId = $fileId;

	}//end setFileId()

	/**
	 * Set the relation id.
	 *
	 * @param int|null $id Relation id.
	 *
	 * @return void
	 */
	public function setId($id) {
		$this->id = $id;

	}//end setId()

	/**
	 * Get the assigned bases.
	 *
	 * @return array|null
	 */
	public function getBases() {
		return $this->bases;
	}//end getBases()

	/**
	 * Set the assigned bases.
	 *
	 * @param array|null $bases Bases to assign.
	 *
	 * @return void
	 */
	public function setBases($bases) {
		$this->bases = $bases;

	}//end setBases()

}//end class

// OCP\IRequest and OCP\IL10N are defined in NextcloudStubs.php (loaded first).

namespace OC\Hooks;

/**
 * Stub for OC\Hooks\Emitter interface
 *
 * @category Tests
 * @package  OC\Hooks
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface Emitter {
}//end interface

namespace OCP;

/**
 * Stub for OCP\IUserSession
 *
 * @category Tests
 * @package  OCP
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface IUserSession {
	/**
	 * Get the currently logged in user
	 *
	 * @return \OCP\IUser|null
	 */
	public function getUser(): ?\OCP\IUser;

	/**
	 * Set the active user for this process only (real OCP signature, NC 29+)
	 *
	 * @param \OCP\IUser|null $user The user, or null to clear
	 *
	 * @return void
	 */
	public function setVolatileActiveUser(?\OCP\IUser $user): void;
}//end interface

// OCP\AppFramework\Http\JSONResponse, DataDownloadResponse, and OCP\AppFramework\Controller
// are defined in NextcloudStubs.php (loaded first).

namespace Psr\Log;

/**
 * Stub for Psr\Log\LoggerInterface
 *
 * @category Tests
 * @package  Psr\Log
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface LoggerInterface {
	public function emergency(string|\Stringable $message, array $context = []): void;

	public function alert(string|\Stringable $message, array $context = []): void;

	public function critical(string|\Stringable $message, array $context = []): void;

	public function error(string|\Stringable $message, array $context = []): void;

	public function warning(string|\Stringable $message, array $context = []): void;

	public function notice(string|\Stringable $message, array $context = []): void;

	public function info(string|\Stringable $message, array $context = []): void;

	public function debug(string|\Stringable $message, array $context = []): void;

	public function log(mixed $level, string|\Stringable $message, array $context = []): void;
}//end interface

namespace OCP;

/**
 * Stub for OCP\IUser
 *
 * @category Tests
 * @package  OCP
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface IUser {
	public function getUID(): string;

	public function getDisplayName(): string;

	public function getEMailAddress(): ?string;

	public function isEnabled(): bool;
}//end interface

/**
 * Stub for OCP\IGroupManager
 *
 * @category Tests
 * @package  OCP
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface IGroupManager {
	public function isAdmin(string $userId): bool;

	/**
	 * Signature pinned to OCP\IGroupManager::isInGroup($userId, $group) at
	 * HEAD. A stub that omits a method the real interface has cannot be
	 * configured on a mock, so the test fails at setup rather than reporting
	 * a guard that was never exercised.
	 *
	 * @param string $userId The user id.
	 * @param string $group The group id.
	 *
	 * @return bool Whether the user is in the group.
	 */
	public function isInGroup(string $userId, string $group): bool;

	/**
	 * Signature pinned to OCP\IGroupManager::get($gid) at HEAD.
	 *
	 * @param string $gid The group id.
	 *
	 * @return IGroup|null The group, or null when it does not exist.
	 */
	public function get($gid);

	/**
	 * Create a group. Signature pinned to OCP\IGroupManager::createGroup($gid).
	 *
	 * @param string $gid The group id.
	 *
	 * @return IGroup|null
	 */
	public function createGroup($gid);
}//end interface

/**
 * Stub for OCP\IGroup
 *
 * @category Tests
 * @package  OCP
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface IGroup {
	public function getGID(): string;

	/**
	 * Signature pinned to OCP\IGroup::count() at HEAD.
	 *
	 * @param string $search Optional search.
	 *
	 * @return int|bool The member count, or false when the backend cannot count.
	 */
	public function count(string $search = ''): int|bool;

	/**
	 * The members. Pinned to OCP\IGroup::getUsers().
	 *
	 * @return array<int, IUser>
	 */
	public function getUsers(): array;

	/**
	 * Whether a user is a member. Pinned to OCP\IGroup::inGroup().
	 *
	 * @param IUser $user The user.
	 *
	 * @return bool
	 */
	public function inGroup(IUser $user): bool;

	/**
	 * Add a member. Pinned to OCP\IGroup::addUser().
	 *
	 * @param IUser $user The user.
	 *
	 * @return void
	 */
	public function addUser(IUser $user): void;

	/**
	 * Remove a member. Pinned to OCP\IGroup::removeUser().
	 *
	 * @param IUser $user The user.
	 *
	 * @return void
	 */
	public function removeUser(IUser $user): void;

	/**
	 * Delete the group. Pinned to OCP\IGroup::delete().
	 *
	 * @return bool
	 */
	public function delete(): bool;
}//end interface

namespace OCP\Files;

/**
 * Stub for OCP\Files\Folder
 *
 * @category Tests
 * @package  OCP\Files
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface Folder extends Node {
	/**
	 * Get nodes by file ID
	 *
	 * @param int $id The file ID
	 *
	 * @return array<\OCP\Files\Node>
	 */
	public function getById(int $id): array;

	public function get(string $path): \OCP\Files\Node;

	public function getDirectoryListing(): array;

	public function getRelativePath(string $path): ?string;

	public function nodeExists(string $path): bool;

	public function newFolder(string $path): \OCP\Files\Folder;

	public function newFile(string $path, mixed $content = null): \OCP\Files\File;

	public function search(string $query): array;

	public function searchByMime(string $mimetype): array;

	/**
	 * Add a suffix to the name in case the file exists, mirroring
	 * OCP\Files\Folder::getNonExistingName() (added for
	 * document-output-destinations-and-bulk-retention's
	 * DocumentStorageService, which dedupes filenames via this platform
	 * helper).
	 *
	 * @param string $name The desired filename
	 *
	 * @return string A non-colliding filename
	 */
	public function getNonExistingName(string $name): string;

	/**
	 * The first node with this id the folder can reach, or null.
	 *
	 * Resolving through the USER folder is the IDOR boundary for the agent
	 * document tools: an id the user cannot reach returns null rather than a
	 * node they were never entitled to.
	 *
	 * @param int $id The file id.
	 *
	 * @return \OCP\Files\Node|null
	 */
	public function getFirstNodeById(int $id): ?\OCP\Files\Node;
}//end interface

/**
 * Stub for OCP\Files\FileInfo
 *
 * Only the two type constants, which are what `Node::getType()` answers with.
 *
 * @category Tests
 * @package  OCP\Files
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface FileInfo {
	public const TYPE_FILE = 'file';

	public const TYPE_FOLDER = 'dir';
}//end interface

/**
 * Stub for OCP\Files\Node
 *
 * @category Tests
 * @package  OCP\Files
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface Node {
	public function getName(): string;

	/**
	 * `FileInfo::TYPE_FILE` or `FileInfo::TYPE_FOLDER`.
	 *
	 * Declared here rather than only on File because the real OCP declares it
	 * here, and DossierFileService::enumerateFolder() asks a Folder's
	 * DIRECTORY LISTING for it: the listing is Nodes, and telling a file from
	 * a subfolder is the whole point of that filter. A stub that narrows the
	 * real interface makes such a test unwritable, which is how the method
	 * stayed untested.
	 *
	 * @return string
	 */
	public function getType(): string;

	/**
	 * The node's parent folder.
	 *
	 * @return \OCP\Files\Folder
	 */
	public function getParent(): \OCP\Files\Folder;

	/**
	 * Move this node to a new absolute path.
	 *
	 * @param string $targetPath The absolute target path.
	 *
	 * @return \OCP\Files\Node The moved node.
	 */
	public function move(string $targetPath): \OCP\Files\Node;

	/**
	 * Copy the node to a path; the real OCP declares it here. BridgeDossierPickUp copies a staged file with it.
	 *
	 * @param string $targetPath The full target path.
	 *
	 * @return \OCP\Files\Node The copy.
	 */
	public function copy(string $targetPath): \OCP\Files\Node;

	/**
	 * Remove this node, through the trashbin when one is enabled.
	 *
	 * @return void
	 */
	public function delete(): void;

	public function getPath(): string;

	public function getId(): int;

	public function getPermissions(): int;

	public function getMimeType(): string;

	public function getMTime(): int;

	public function getSize();

	public function getOwner(): ?\OCP\IUser;

	/**
	 * The node's entity tag, which changes whenever its content does.
	 *
	 * Untyped, mirroring OCP — a stub that narrows the real signature is green
	 * locally and red only in CI.
	 *
	 * @return string
	 */
	public function getEtag();

	/**
	 * Whether the acting user may write to this node.
	 *
	 * @return bool
	 */
	public function isUpdateable();

	/**
	 * Whether the acting user may create a new node inside this one.
	 *
	 * Declared here because the REAL `OCP\Files\Folder` declares it
	 * (`vendor/nextcloud/ocp/OCP/Files/Folder.php`) and this stub shadows that
	 * interface. A stub that is missing a method the real class has makes a
	 * double refuse to answer a call production makes every day, which is the
	 * mirror of a double inventing one.
	 *
	 * @return bool
	 */
	public function isCreatable();

	/**
	 * Whether the acting user may read this node.
	 *
	 * Declared because the REAL `OCP\Files\Node` declares it, untyped, and
	 * TemplateImageResolver asks it before reading an image for a template.
	 *
	 * @return bool
	 */
	public function isReadable();

	/**
	 * Whether the acting user may share this node.
	 *
	 * Declared because the REAL `OCP\Files\Node` declares it, untyped, and
	 * NextcloudLinkShareGateway::mayShare() asks it before offering a link.
	 *
	 * @return bool
	 */
	public function isShareable();
}//end interface

/**
 * Stub for OCP\Files\File
 *
 * @category Tests
 * @package  OCP\Files
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface File extends Node {
	public function getContent(): string;

	/**
	 * Write content to the file (creates a new file version).
	 *
	 * @param string $data The bytes to write.
	 *
	 * @return void
	 */
	public function putContent($data): void;

	/**
	 * Open the file as a stream (mirrors OCP\Files\File::fopen()).
	 *
	 * @param string $mode The fopen mode.
	 *
	 * @return resource|false The stream.
	 */
	public function fopen($mode);

	public function getParent(): \OCP\Files\Folder;

	public function delete(): void;

	/**
	 * Move this node to a new absolute path.
	 *
	 * @param string $targetPath The absolute target path.
	 *
	 * @return \OCP\Files\Node The moved node.
	 */
	public function move(string $targetPath): \OCP\Files\Node;

	/**
	 * The file's extension without the leading dot.
	 *
	 * @return string
	 */
	public function getExtension(): string;
}//end interface

/**
 * Stub for OCP\Files\IRootFolder
 *
 * @category Tests
 * @package  OCP\Files
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
interface IRootFolder {
	/**
	 * Get a user's home folder
	 *
	 * @param string $userId The user ID
	 *
	 * @return \OCP\Files\Folder
	 */
	public function getUserFolder(string $userId): \OCP\Files\Folder;

	/**
	 * The first node with this id anywhere (the real IRootFolder has it through Folder).
	 *
	 * @param int $id The file id
	 *
	 * @return \OCP\Files\Node|null
	 */
	public function getFirstNodeById(int $id): ?\OCP\Files\Node;

	/**
	 * A node by its path (the real IRootFolder has it through Folder).
	 *
	 * @param string $path The path
	 *
	 * @return \OCP\Files\Node
	 */
	public function get($path);

	/**
	 * Make a folder (the real IRootFolder has it through Folder).
	 *
	 * @param string $path The path
	 *
	 * @return \OCP\Files\Folder
	 */
	public function newFolder($path);

	/**
	 * The name of the instance's app data directory.
	 *
	 * @return string
	 */
	public function getAppDataDirectoryName(): string;
}//end interface

// ICache and ICacheFactory are defined in NextcloudStubs.php — no duplicate here.

namespace OCA\OpenRegister\Db;

/**
 * Stub for the Task entity (flow-task-entity).
 *
 * The real class is an NC Entity whose getters are served by
 * `Entity::__call` from `@method` docblocks; the stub declares the ones the
 * signing bridge reads explicitly, with the same nullable shapes.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class Task {
	/**
	 * @param array<int, string>|null $candidateGroups
	 */
	public function __construct(
		private readonly ?string $uuid = null,
		private readonly ?string $state = null,
		private readonly ?string $outcome = null,
		private readonly ?array $candidateGroups = null,
		private readonly ?string $objectUuid = null,
		private readonly ?string $sequenceUuid = null,
		private readonly ?int $sequencePosition = null,
		private readonly ?string $completedBy = null,
		private readonly ?string $comment = null,
	) {
	}

	public function getUuid(): ?string {
		return $this->uuid;
	}

	public function getState(): ?string {
		return $this->state;
	}

	public function getOutcome(): ?string {
		return $this->outcome;
	}

	/**
	 * @return array<int, string>|null
	 */
	public function getCandidateGroups(): ?array {
		return $this->candidateGroups;
	}

	public function getObjectUuid(): ?string {
		return $this->objectUuid;
	}

	public function getSequenceUuid(): ?string {
		return $this->sequenceUuid;
	}

	public function getSequencePosition(): ?int {
		return $this->sequencePosition;
	}

	public function getCompletedBy(): ?string {
		return $this->completedBy;
	}

	public function getComment(): ?string {
		return $this->comment;
	}
}//end class

/**
 * Stub for the TaskSequence entity (flow-approval-consolidation).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Db
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TaskSequence {
	public function __construct(
		private readonly ?string $uuid = null,
		private readonly ?string $anchorObjectUuid = null,
		private readonly ?string $outcome = null,
		private readonly ?string $chainKey = null,
		private readonly ?array $templateSnapshot = null,
		private readonly ?array $resolvedTier = null,
	) {
	}

	public function getUuid(): ?string {
		return $this->uuid;
	}

	public function getTemplateSnapshot(): ?array {
		return $this->templateSnapshot;
	}

	public function getResolvedTier(): ?array {
		return $this->resolvedTier;
	}

	public function getAnchorObjectUuid(): ?string {
		return $this->anchorObjectUuid;
	}

	public function getOutcome(): ?string {
		return $this->outcome;
	}

	public function getChainKey(): ?string {
		return $this->chainKey;
	}
}//end class

namespace OCA\OpenRegister\Exception;

/**
 * Stub for NotAuthorizedException.
 *
 * Mirrors openregister/lib/Exception/NotAuthorizedException.php: OpenRegister's
 * `ObjectService::find()` throws it (HTTP 403) when RBAC refuses a read.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class NotAuthorizedException extends \Exception {
	/**
	 * The message when the thrower names none.
	 *
	 * @var string
	 */
	protected $message = 'You are not authorized to perform this action';

	/**
	 * HTTP 403 Forbidden unless the thrower names another code.
	 *
	 * @var integer
	 */
	protected $code = 403;
}//end class

/**
 * Stub for ArchivalImmutableException.
 *
 * Mirrors the real class in `openregister/lib/Exception/`: OpenRegister's
 * `ObjectService::deleteObject()` throws it for every user-driven delete on a
 * schema that declares `x-openregister-archival`. Filinq's
 * `publicationProhibition` schema does, so `PolicyController` must translate
 * this into an honest client status rather than a 500.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ArchivalImmutableException extends \Exception {
	/**
	 * The schema slug that triggered the refusal.
	 *
	 * @var string
	 */
	private string $schemaIdentifier;

	/**
	 * Construct the stub exception with the real class's signature.
	 *
	 * @param string $schemaIdentifier The schema slug, UUID or ID.
	 * @param string $operation The blocked operation name.
	 * @param \Throwable|null $previous Previous exception.
	 */
	public function __construct(
		string $schemaIdentifier,
		string $operation = 'delete',
		?\Throwable $previous = null,
	) {
		$this->schemaIdentifier = $schemaIdentifier;

		parent::__construct(
			sprintf(
				'SCHEMA_ARCHIVAL_IMMUTABLE: Schema "%s" declares x-openregister-archival; '
				. 'user-driven %s operations are not permitted. Rows expire automatically '
				. 'via the ArchivalRetentionTask cron.',
				$schemaIdentifier,
				$operation
			),
			403,
			$previous
		);
	}//end __construct()

	/**
	 * Get the schema identifier that triggered this exception.
	 *
	 * @return string
	 */
	public function getSchemaIdentifier(): string {
		return $this->schemaIdentifier;
	}//end getSchemaIdentifier()
}//end class

/**
 * Stub for HookStoppedException.
 *
 * Mirrors openregister/lib/Exception/HookStoppedException.php on main
 * (2026-11-17): the same constructor, code always 0, and `getErrors()`.
 * OpenRegister throws it when a pre-save listener of the target app stops the
 * write, as OpenCatalogi's DiWoo listener does for a document type outside
 * the national list.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Exception
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class HookStoppedException extends \Exception {
	/**
	 * The hook's validation errors.
	 *
	 * @var array<string, mixed>
	 */
	private array $errors;

	/**
	 * Construct the stub exception with the real class's signature.
	 *
	 * @param string               $message Error message.
	 * @param array<string, mixed> $errors  Hook validation errors.
	 */
	public function __construct(
		string $message = 'Operation blocked by schema hook',
		array $errors = [],
	) {
		$this->errors = $errors;
		parent::__construct($message, 0);
	}//end __construct()

	/**
	 * Get the hook validation errors.
	 *
	 * @return array<string, mixed>
	 */
	public function getErrors(): array {
		return $this->errors;
	}//end getErrors()
}//end class


// Stub for ValidationException: OpenRegister refuses a record against its
// schema (an enum value outside the list, a missing required field).
if (class_exists(\OCA\OpenRegister\Exception\ValidationException::class, false) === false) {
	class ValidationException extends \Exception {
	}
}

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use OCP\EventDispatcher\Event;

/**
 * Stub for TaskTransitionedEvent.
 *
 * Mirrors openregister lib/Event/TaskTransitionedEvent.php on the
 * flow-approval-consolidation branch: a committed task lifecycle
 * transition, carrying the task, its previous holder/state and the actor.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TaskTransitionedEvent extends Event {
	public function __construct(
		private readonly Task $task,
		private readonly ?string $previousAssignee = null,
		private readonly ?string $previousState = null,
		private readonly ?string $actor = null,
	) {
		parent::__construct();
	}

	public function getTask(): Task {
		return $this->task;
	}

	public function getPreviousAssignee(): ?string {
		return $this->previousAssignee;
	}

	public function getPreviousState(): ?string {
		return $this->previousState;
	}

	public function getActor(): ?string {
		return $this->actor;
	}
}//end class

/**
 * Stub for TaskTerminalEvent.
 *
 * Mirrors openregister lib/Event/TaskTerminalEvent.php: a task persisted in
 * a terminal state, with `committed` telling the after-commit dispatch
 * (TaskService) apart from the in-transaction one (TaskMapper).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TaskTerminalEvent extends Event {
	public function __construct(
		private readonly Task $task,
		private readonly bool $committed = true,
	) {
		parent::__construct();
	}

	public function getTask(): Task {
		return $this->task;
	}

	public function isCommitted(): bool {
		return $this->committed;
	}

	public function getTaskUuid(): string {
		return (string) $this->task->getUuid();
	}

	public function getState(): string {
		return (string) $this->task->getState();
	}

	public function getOutcome(): ?string {
		return $this->task->getOutcome();
	}
}//end class

/**
 * Stub for TaskSequenceCompletedEvent.
 *
 * Mirrors openregister lib/Event/TaskSequenceCompletedEvent.php
 * (flow-approval-consolidation): the final position completed with an
 * approving outcome; carries the sequence, the final task, the decider and
 * the resolved approving status.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TaskSequenceCompletedEvent extends Event {
	public function __construct(
		private readonly TaskSequence $sequence,
		private readonly Task $finalTask,
		private readonly ?string $decider,
		private readonly string $statusOnApprove,
	) {
		parent::__construct();
	}

	public function getSequence(): TaskSequence {
		return $this->sequence;
	}

	public function getFinalTask(): Task {
		return $this->finalTask;
	}

	public function getDecider(): ?string {
		return $this->decider;
	}

	public function getStatusOnApprove(): string {
		return $this->statusOnApprove;
	}
}//end class

/**
 * Stub for ObjectCreatedEvent.
 *
 * OpenRegister dispatches this after an object is persisted for the first
 * time. Filinq subscribes to it in ObjectEventRegistrar and routes it through
 * FilinqEventListener -> FilinqEventHandler::handleObjectCreated().
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ObjectCreatedEvent extends Event {
	public function __construct(
		private readonly ?ObjectEntity $object = null,
	) {
		parent::__construct();
	}

	public function getObject(): ?ObjectEntity {
		return $this->object;
	}
}//end class

/**
 * Stub for ObjectUpdatedEvent.
 *
 * Carries both the pre- and post-update object state so listeners can diff
 * them. Filinq uses the pair to decide whether content actually changed.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
/**
 * Stub for OCA\OpenRegister\Event\ObjectUpdatingEvent.
 *
 * The PRE-write event. Mirrors the real class, verified against
 * openregister/lib/Event/ObjectUpdatingEvent.php on 2026-09-18: the same
 * constructor, `getNewObject()`, `getOldObject()`, `setErrors()`,
 * `stopPropagation()` and `isPropagationStopped()`.
 *
 * 🔑 THE REFUSAL IS REAL, NOT DECORATIVE, and that was checked rather than
 * assumed: `MagicMapper` dispatches this event before an update and throws
 * `HookStoppedException` carrying the listener's own errors when propagation
 * was stopped. A stub that merely recorded the call would let a guard pass its
 * tests while refusing nothing in production.
 */
class ObjectUpdatingEvent extends Event {
	private array $errors = [];

	private bool $stopped = false;

	public function __construct(
		private readonly ?ObjectEntity $newObject = null,
		private readonly ?ObjectEntity $oldObject = null,
	) {
		parent::__construct();
	}//end __construct()

	public function getNewObject(): ?ObjectEntity {
		return $this->newObject;
	}//end getNewObject()

	public function getOldObject(): ?ObjectEntity {
		return $this->oldObject;
	}//end getOldObject()

	public function setErrors(array $errors): void {
		$this->errors = $errors;
	}//end setErrors()

	public function getErrors(): array {
		return $this->errors;
	}//end getErrors()

	public function stopPropagation(): void {
		$this->stopped = true;
	}//end stopPropagation()

	public function isPropagationStopped(): bool {
		return $this->stopped;
	}//end isPropagationStopped()

	/** Mirrors OR: MagicMapper merges this over the object before the update. */
	public function setModifiedData(array $data): void {
		$this->modifiedData = $data;
	}//end setModifiedData()

	public function getModifiedData(): array {
		return $this->modifiedData;
	}//end getModifiedData()

	private array $modifiedData = [];
}//end class

/**
 * Mirrors openregister/lib/Event/ObjectCreatingEvent.php (development,
 * 2026-09-30): `getObject()`, `setModifiedData()` / `getModifiedData()`,
 * which MagicMapper merges over the object before the insert.
 */
class ObjectCreatingEvent extends Event {
	private array $modifiedData = [];

	public function __construct(
		private readonly ObjectEntity $object,
	) {
		parent::__construct();
	}//end __construct()

	public function getObject(): ObjectEntity {
		return $this->object;
	}//end getObject()

	public function setModifiedData(array $data): void {
		$this->modifiedData = $data;
	}//end setModifiedData()

	public function getModifiedData(): array {
		return $this->modifiedData;
	}//end getModifiedData()
}//end class

class ObjectUpdatedEvent extends Event {
	public function __construct(
		private readonly ?ObjectEntity $newObject = null,
		private readonly ?ObjectEntity $oldObject = null,
	) {
		parent::__construct();
	}

	public function getNewObject(): ?ObjectEntity {
		return $this->newObject;
	}

	public function getOldObject(): ?ObjectEntity {
		return $this->oldObject;
	}
}//end class

/**
 * Stub for ObjectDeletedEvent.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class ObjectDeletedEvent extends Event {
	public function __construct(
		private readonly ?ObjectEntity $object = null,
	) {
		parent::__construct();
	}

	public function getObject(): ?ObjectEntity {
		return $this->object;
	}
}//end class

namespace OCA\OpenRegister\AppHost;

/**
 * Stub for AppHost Routes — canonical route table builder.
 *
 * @category Tests
 * @package  OCA\OpenRegister\AppHost
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class Routes {
	/**
	 * Return the canonical route array, merging app-specific $extra routes.
	 *
	 * @param array<int, array<string, mixed>> $extra App-specific routes.
	 *
	 * @return array{routes: array<int, array<string, mixed>>}
	 */
	public static function standard(array $extra = []): array {
		$canonical = [
			['name' => 'dashboard#page',             'url' => '/',                         'verb' => 'GET'],
			['name' => 'settings#index',             'url' => '/api/settings',             'verb' => 'GET'],
			['name' => 'settings#create',            'url' => '/api/settings',             'verb' => 'POST'],
			['name' => 'settings#load',              'url' => '/api/settings/load',        'verb' => 'POST'],
			['name' => 'preferences#getPreference',  'url' => '/api/preferences/{key}',    'verb' => 'GET'],
			['name' => 'preferences#setPreference',  'url' => '/api/preferences/{key}',    'verb' => 'PUT'],
			['name' => 'metrics#index',              'url' => '/api/metrics',              'verb' => 'GET'],
			['name' => 'health#index',               'url' => '/api/health',               'verb' => 'GET'],
		];

		$extraNames = [];
		foreach ($extra as $route) {
			if (isset($route['name']) === true) {
				$extraNames[(string)$route['name']] = true;
			}
		}

		$merged = [];
		foreach ($canonical as $route) {
			if (isset($extraNames[$route['name']]) === false) {
				$merged[] = $route;
			}
		}

		foreach ($extra as $route) {
			$merged[] = $route;
		}

		$merged[] = [
			'name' => 'dashboard#catchAll',
			'url' => '/{path}',
			'verb' => 'GET',
			'requirements' => ['path' => '.+'],
			'defaults' => ['path' => ''],
		];

		return ['routes' => $merged];
	}//end standard()
}//end class

namespace OCA\OpenRegister\Mcp;

if (interface_exists(IMcpScannableServices::class) === false) {
	/**
	 * Stub for IMcpScannableServices (ADR-063 chain 3/3).
	 *
	 * Mirrors openregister's real interface so FilinqScannableServices can be
	 * loaded and asserted on in a standalone unit run where the openregister app
	 * is not installed. Filinq has no composer dependency on openregister.
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Mcp
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 */
	interface IMcpScannableServices {
		/**
		 * The app's own service classes eligible for `#[McpTool]` reflection.
		 *
		 * @return list<class-string> Fully-qualified service class names owned by this app.
		 */
		public function getScannableServiceClasses(): array;
	}//end interface
}//end if

namespace OCA\OpenRegister\Mcp\Attribute;

if (class_exists(McpTool::class) === false) {
	/**
	 * Stub for the #[McpTool] attribute (ADR-063 chain 3/3).
	 *
	 * The constructor signature MUST mirror the real attribute's: an attribute is
	 * only ever resolved by reflection, so a drift here is invisible until
	 * `ReflectionMethod::getAttributes()->newInstance()` throws in a test that
	 * asserts on the declared tool surface.
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Mcp\Attribute
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 */
	#[\Attribute(\Attribute::TARGET_METHOD)]
	final class McpTool {
		/**
		 * Constructor.
		 *
		 * @param string|null $name Local tool name; defaults to the method name.
		 * @param string|null $description LLM-facing description.
		 * @param bool|null $readOnlyHint MCP annotation hint.
		 * @param bool|null $destructiveHint MCP annotation hint.
		 * @param bool|null $idempotentHint MCP annotation hint.
		 * @param string|null $scope Advisory scope.
		 * @param string|null $subject The thing the tool acts on (grant-matrix taxonomy).
		 * @param string|null $action The verb it performs on that subject.
		 */
		public function __construct(
			public readonly ?string $name = null,
			public readonly ?string $description = null,
			public readonly ?bool $readOnlyHint = null,
			public readonly ?bool $destructiveHint = null,
			public readonly ?bool $idempotentHint = null,
			public readonly ?string $scope = null,
			public readonly ?string $subject = null,
			public readonly ?string $action = null,
			public readonly ?string $reach = null,
			public readonly array $annotations = [],
		) {
		}//end __construct()
	}//end class
}//end if

namespace OCA\OpenRegister\Contract;

if (interface_exists(ObjectEntityInterface::class) === false) {
	/**
	 * Stub for OpenRegister's published ObjectEntityInterface (ADR-084).
	 *
	 * Mirrors openregister/lib/Contract/ObjectEntityInterface.php verbatim. Keep
	 * the two in sync: PHPUnit's createMock() binds to the METHOD SURFACE, so a
	 * stub that has drifted from the real interface is green here and red only
	 * in an environment that loads the real one.
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Contract
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 */
	interface ObjectEntityInterface {
		/**
		 * The object's UUID.
		 *
		 * @return string|null
		 */
		public function getUuid(): ?string;

		/**
		 * The object's data payload.
		 *
		 * @return array<string, mixed>
		 */
		public function getObject(): array;

		/**
		 * The owning register.
		 *
		 * @return string|null
		 */
		public function getRegister(): ?string;

		/**
		 * The owning schema.
		 *
		 * @return string|null
		 */
		public function getSchema(): ?string;

		/**
		 * The owning organisation.
		 *
		 * @return string|null
		 */
		public function getOrganisation(): ?string;

		/**
		 * The owning user.
		 *
		 * @return string|null
		 */
		public function getOwner(): ?string;
	}//end interface
}//end if

if (interface_exists(ObjectServiceInterface::class) === false) {
	/**
	 * Stub for OpenRegister's published ObjectServiceInterface (ADR-084).
	 *
	 * Mirrors openregister/lib/Contract/ObjectServiceInterface.php verbatim,
	 * including every optional parameter and its default. Filinq services
	 * type-hint this interface rather than OR's concrete class, and the binding
	 * is stated in RegistrationBootstrap — but the interface lives in
	 * openregister, which this app has no composer dependency on. Without this
	 * stub, `createMock(ObjectServiceInterface::class)` raises UnknownTypeException
	 * and every test touching PolicyMatchService / PolicyRetroactiveService /
	 * MetadataService errors out.
	 *
	 * The signatures are transcribed rather than approximated on purpose: a mock
	 * of a narrower signature accepts calls the real service would reject.
	 *
	 * @category Tests
	 * @package  OCA\OpenRegister\Contract
	 * @author   Conduction B.V. <info@conduction.nl>
	 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
	 * @link     https://www.filinq.app
	 *
	 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
	 */
	interface ObjectServiceInterface {
		public function saveObject(array $object, \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface;

		public function setRegister(string|int $register): static;

		public function find(int|string $id, ?\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ?ObjectEntityInterface;

		public function findAll(array $config = [], bool $_rbac = true, bool $_multitenancy = true): array;

		public function setSchema(string|int $schema): static;

		public function searchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null, ?string $uses = null, ?array $views = null): array|int;

		public function deleteObject(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion $deletion, bool $_rbac = true, bool $_multitenancy = true, bool $_retentionSweep = false): bool;

		public function searchObjectsPaginated(array $query = [], bool $_rbac = true, bool $_multitenancy = true, bool $deleted = false, ?array $ids = null, ?string $uses = null, ?array $views = null): array;

		public function searchObjectsBySlug(string $registerSlug, string $schemaSlug, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array|int;

		public function clearCurrents(): void;

		public function buildSearchQuery(array $requestParams, int|string|array|null $register = null, int|string|array|null $schema = null, ?array $ids = null): array;

		public function saveObjects(array $objects, \OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions $options = new \OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions(), bool $_rbac = true, bool $_multitenancy = true): array;

		public function runAsSystem(callable $operation);

		public function count(array $config = []): int;

		public function unlockObject(\OCA\OpenRegister\Kernel\Contracts\Value\UnlockRequest $request): bool;

		public function lockObject(\OCA\OpenRegister\Kernel\Contracts\Value\LockRequest $request, bool $advisory = false): array;

		public function deleteObjects(array $uuids = [], bool $_rbac = true, bool $_multitenancy = true): array;

		public function getLogs(string $uuid, array $filters = [], bool $_rbac = true, bool $_multitenancy = true): array;

		public function updateObject(string $objectId, array $data, bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface;

		public function getObjectUses(string $objectId, array $query = [], bool $_rbac = true, bool $_multitenancy = true): array;

		public function getObjectUsedBy(string $objectId, array $query = [], bool $_rbac = true, bool $_multitenancy = true): array;

		public function findByRelations(string $search, bool $partialMatch = true): array;

		public function findSilent(string $id, ?\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions $options = null, bool $_rbac = true, bool $_multitenancy = true): ObjectEntityInterface;

		public function countSearchObjects(array $query = [], bool $_rbac = true, bool $_multitenancy = true, ?array $ids = null, ?string $uses = null): int;

		public function getObject(): ?ObjectEntityInterface;
	}//end interface
}//end if

namespace OCA\OpenRegister\Service\Task;

/**
 * Stub for TaskState (flow-task-entity): the published outcome vocabulary.
 *
 * Mirrors `TaskState::REJECTING_OUTCOMES` and `isRejectingOutcome()` on the
 * flow-approval-consolidation branch.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service\Task
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class TaskState {
	public const REJECTING_OUTCOMES = ['rejected', 'returned', 'declined', 'denied'];

	public static function isRejectingOutcome(?string $outcome): bool {
		if ($outcome === null) {
			return false;
		}

		return in_array(strtolower(trim($outcome)), self::REJECTING_OUTCOMES, true);
	}
}//end class

namespace OCA\OpenRegister\Service\Integration;

/**
 * Stub for LeafDescriptor (ADR-066): the immutable value object a sibling app
 * hands OpenRegister to declare one leaf.
 *
 * Mirrors the real constructor's parameter list, order and defaults, and the
 * accessors the tests read. A stub that accepted a different shape would let a
 * listener pass here and throw on a live instance.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service\Integration
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class LeafDescriptor {
	public const KIND_RENDER_SURFACE = 'render-surface';

	public const KIND_DATA_PROVIDER = 'data-provider';

	public const KIND_AGENT_RUNNER = 'agent-runner';

	public const VALID_KINDS = [
		self::KIND_RENDER_SURFACE,
		self::KIND_DATA_PROVIDER,
		self::KIND_AGENT_RUNNER,
	];

	public const VALID_SURFACES = [
		'user-dashboard',
		'app-dashboard',
		'detail-page',
		'single-entity',
	];

	public const RENDER_MODE_COMPONENT = 'component';

	public const RENDER_MODE_MOUNT = 'mount';

	public const VALID_RENDER_MODES = [
		self::RENDER_MODE_COMPONENT,
		self::RENDER_MODE_MOUNT,
	];

	private string $id;

	private string $label;

	private string $icon;

	private ?string $requiredApp;

	private ?string $group;

	private array $surfaces;

	private ?string $referenceType;

	private ?string $requiresPermission;

	private string $renderMode;

	public function __construct(
		LeafIdentity $identity,
		private array $kinds,
		?LeafAvailability $availability = null,
		?LeafRendering $rendering = null,
	) {
		$availability = $availability ?? new LeafAvailability();
		$rendering = $rendering ?? new LeafRendering();
		$this->id = $identity->id;
		$this->label = $identity->label;
		$this->icon = $identity->icon;
		$this->requiredApp = $availability->requiredApp;
		$this->group = $identity->group;
		$this->surfaces = $rendering->surfaces;
		$this->referenceType = $rendering->referenceType;
		$this->requiresPermission = $availability->requiresPermission;
		$this->renderMode = $rendering->renderMode;

		if ($kinds === []) {
			throw new \InvalidArgumentException('A leaf must declare at least one kind');
		}

		foreach ($kinds as $kind) {
			if (in_array($kind, self::VALID_KINDS, true) === false) {
				throw new \InvalidArgumentException('Unknown leaf kind: ' . (string)$kind);
			}
		}

		foreach ($this->surfaces as $surface) {
			if (in_array($surface, self::VALID_SURFACES, true) === false) {
				throw new \InvalidArgumentException('Unknown leaf surface: ' . (string)$surface);
			}
		}

		if (in_array($this->renderMode, self::VALID_RENDER_MODES, true) === false) {
			throw new \InvalidArgumentException('Unknown render mode: ' . $this->renderMode);
		}
	}

	public function getId(): string {
		return $this->id;
	}

	public function getLabel(): string {
		return $this->label;
	}

	public function getIcon(): string {
		return $this->icon;
	}

	public function getKinds(): array {
		return $this->kinds;
	}

	public function getRequiredApp(): ?string {
		return $this->requiredApp;
	}

	public function getGroup(): ?string {
		return $this->group;
	}

	public function getSurfaces(): array {
		return $this->surfaces;
	}

	public function getReferenceType(): ?string {
		return $this->referenceType;
	}

	public function getRequiresPermission(): ?string {
		return $this->requiresPermission;
	}

	public function getRenderMode(): string {
		return $this->renderMode;
	}
}//end class

final class LeafIdentity {
	public function __construct(
		public readonly string $id,
		public readonly string $label,
		public readonly string $icon,
		public readonly ?string $group = null,
	) {
	}
}

final class LeafAvailability {
	public function __construct(
		public readonly ?string $requiredApp = null,
		public readonly ?string $requiresPermission = null,
	) {
	}
}

final class LeafRendering {
	/**
	 * @param array<int, string> $surfaces Surfaces.
	 */
	public function __construct(
		public readonly array $surfaces = [],
		public readonly ?string $referenceType = null,
		public readonly string $renderMode = 'component',
		public readonly ?string $loadStrategy = null,
	) {
	}
}

/**
 * OpenRegister's integration provider contract, verbatim in shape: the data
 * half of a data-provider leaf (template-library-leaf REQ-TMPL-14).
 */
interface IntegrationProvider {
	public function getId(): string;

	public function getLabel(): string;

	public function getIcon(): string;

	public function getGroup(): ?string;

	public function getRequiredApp(): ?string;

	public function getStorageStrategy(): string;

	public function getOpenConnectorSource(): ?string;

	public function isEnabled(): bool;

	public function requiresPermission(): ?string;

	public function authRequirements(): array;

	public function health(): array;
}

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCP\EventDispatcher\Event;

/**
 * Stub for RegisterLeafProvidersEvent: the collector a sibling app registers
 * its leaves on.
 *
 * A real collector rather than a mock, so a test reads back the descriptor the
 * listener actually built instead of asserting that some method was called.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class RegisterLeafProvidersEvent extends Event {
	private array $leaves = [];

	public function registerLeaf(LeafDescriptor $descriptor, ?object $provider = null): void {
		$this->leaves[] = ['descriptor' => $descriptor, 'provider' => $provider];
	}

	public function getLeaves(): array {
		return $this->leaves;
	}
}//end class

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * Stub for BackendInfo: one detection backend's probe record.
 *
 * Mirrors the real constructor (name, available, configured, lastProbedAt,
 * latencyMs) and jsonSerialize() in OpenRegister
 * lib/Service/Anonymisation/BackendInfo.php at development 910471dc.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service\Anonymisation
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
final class BackendInfo implements \JsonSerializable {
	public function __construct(
		public readonly string $name,
		public readonly bool $available,
		public readonly bool $configured,
		public readonly ?string $lastProbedAt,
		public readonly ?int $latencyMs,
	) {
	}

	public function jsonSerialize(): array {
		return [
			'name' => $this->name,
			'available' => $this->available,
			'configured' => $this->configured,
			'lastProbedAt' => $this->lastProbedAt,
			'latencyMs' => $this->latencyMs,
		];
	}
}//end class

/**
 * Stub for BackendState: what AnonymisationBackendService::getState() returns.
 *
 * Mirrors the real constructor and jsonSerialize() in OpenRegister
 * lib/Service/Anonymisation/BackendState.php at development 910471dc.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Service\Anonymisation
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
final class BackendState implements \JsonSerializable {
	public function __construct(
		public readonly bool $entityRecognitionEnabled,
		public readonly string $activeMethod,
		public readonly string $effectiveMethod,
		public readonly array $backends,
	) {
	}

	public function jsonSerialize(): array {
		$backends = [];
		foreach ($this->backends as $name => $info) {
			$backends[$name] = $info->jsonSerialize();
		}

		return [
			'entityRecognitionEnabled' => $this->entityRecognitionEnabled,
			'activeMethod' => $this->activeMethod,
			'effectiveMethod' => $this->effectiveMethod,
			'backends' => $backends,
		];
	}
}//end class

// Stubs for the OpenRegister call shapes of the 2026-11 adaptations, one file
// per openregister change, so the adaptations can land in any order.
foreach (glob(__DIR__ . '/openregister-surface/*.php') as $surfaceStub) {
	require_once $surfaceStub;
}
