<?php

/**
 * filinq's Woo profile, held as a named redaction profile in OpenRegister.
 *
 * The Woo profile lives in the engine (REQ-RWB-10): the repair step creates it
 * once as a `redactionProfile` of OpenRegister's redaction-policy register and
 * remembers its uuid here; `WooProfileService` then reads it from there, and a
 * save in filinq's settings writes it there too, so the profile filinq shows
 * and the profile the engine applies are one object.
 *
 * Profiles are a policy, not data a user reads: the profile is read and
 * written as the system, through filinq's one logged seam.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\AppInfo\Application;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads and writes filinq's Woo profile in OpenRegister.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class EngineRedactionProfile {

	/**
	 * The app config key holding the uuid of the profile in OpenRegister.
	 */
	public const UUID_KEY = 'filinq.engine.woo_profile';

	/**
	 * The profile's name in OpenRegister; a run names it with `policyContext.profile`.
	 */
	public const NAME = 'Woo (filinq)';

	/**
	 * OpenRegister's profile schema.
	 */
	public const SCHEMA = 'redactionProfile';

	/**
	 * The profile read in this request, so a run that asks per entity asks OpenRegister once.
	 *
	 * @var array{anonymize: array<string>, keep: array<string>}|null
	 */
	private ?array $readProfile = null;

	/**
	 * Whether OpenRegister was asked in this request.
	 *
	 * @var bool
	 */
	private bool $wasRead = false;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig                 $appConfig Holds the profile's uuid.
	 * @param OpenRegisterServiceLocator $locator   Resolves OpenRegister's object service when it is installed.
	 * @param LoggerInterface            $logger    Logs a failed read or write.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The uuid of the profile in OpenRegister, '' before the repair step created it.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function uuid(): string {
		return $this->appConfig->getValueString(Application::APP_ID, self::UUID_KEY, '');

	}//end uuid()

	/**
	 * The profile as OpenRegister holds it, or null when it has none (yet) or cannot be asked.
	 *
	 * @return array{anonymize: array<string>, keep: array<string>}|null The profile.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function read(): ?array {
		if ($this->wasRead === false) {
			$this->readProfile = $this->readFromTheEngine();
			$this->wasRead = true;
		}

		return $this->readProfile;

	}//end read()

	/**
	 * The profile as OpenRegister holds it, asked now.
	 *
	 * @return array{anonymize: array<string>, keep: array<string>}|null The profile.
	 */
	private function readFromTheEngine(): ?array {
		$uuid = $this->uuid();
		$objects = $this->objects();
		if ($uuid === '' || $objects === null) {
			return null;
		}

		try {
			$row = $this->findProfile(objects: $objects, uuid: $uuid);
		} catch (Throwable $e) {
			$this->logger->warning('EngineRedactionProfile: the profile could not be read', ['error' => $e->getMessage()]);
			return null;
		}

		return self::profileOf(row: self::rowOf(object: $row));

	}//end readFromTheEngine()

	/**
	 * Find the profile object as the system user.
	 *
	 * @param ObjectServiceInterface $objects OpenRegister's object service.
	 * @param string $uuid The profile's uuid.
	 *
	 * @return mixed The stored object.
	 */
	private function findProfile(ObjectServiceInterface $objects, string $uuid): mixed {
		return $this->asSystem(
			objects: $objects,
			reason: 'filinq reads its Woo profile from the redaction policy',
			operation: static fn (): mixed => $objects->find(
				id: $uuid,
				options: new ObjectFindOptions(register: EngineTermRules::REGISTER, schema: self::SCHEMA)
			)
		);
	}//end findProfile()

	/**
	 * Create the profile in OpenRegister, or update the one it holds; remembers its uuid.
	 *
	 * @param array{anonymize: array<string>, keep: array<string>} $profile The profile.
	 *
	 * @return bool True when OpenRegister holds the profile afterwards.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function write(array $profile): bool {
		$objects = $this->objects();
		if ($objects === null) {
			return false;
		}

		$data = self::dataOf(profile: $profile);
		$savedUuid = $this->save(objects: $objects, data: $data, uuid: $this->uuid());
		if ($savedUuid === '') {
			return false;
		}

		$this->appConfig->setValueString(Application::APP_ID, self::UUID_KEY, $savedUuid);
		$this->readProfile = ['anonymize' => $data['redact'], 'keep' => $data['keep']];
		$this->wasRead = true;
		return true;

	}//end write()

	/**
	 * The save options for the profile, addressing an existing object when it has a uuid.
	 *
	 * @param string $uuid The uuid it has in OpenRegister, '' for a new one.
	 *
	 * @return ObjectSaveOptions The options.
	 */
	private function saveOptions(string $uuid): ObjectSaveOptions {
		$target = new ObjectFindTarget(register: EngineTermRules::REGISTER, schema: self::SCHEMA);
		if ($uuid !== '') {
			return new ObjectSaveOptions(target: $target, uuid: $uuid);
		}

		return new ObjectSaveOptions(target: $target);

	}//end saveOptions()

	/**
	 * Save the profile as the system.
	 *
	 * @param ObjectServiceInterface $objects The object service.
	 * @param array<string, mixed>   $data    The profile object.
	 * @param string                 $uuid    The uuid it has in OpenRegister, '' for a new one.
	 *
	 * @return string The uuid OpenRegister holds it under, '' when the save failed.
	 */
	private function save(ObjectServiceInterface $objects, array $data, string $uuid): string {
		$options = $this->saveOptions(uuid: $uuid);

		try {
			$saved = $this->asSystem(
				objects: $objects,
				reason: 'filinq keeps its Woo profile in the redaction policy',
				operation: static fn (): mixed => $objects->saveObject(object: $data, options: $options)
			);
		} catch (Throwable $e) {
			$this->logger->warning('EngineRedactionProfile: the profile could not be written', ['error' => $e->getMessage()]);
			return '';
		}

		return $this->savedUuid(saved: $saved, fallback: $uuid);

	}//end save()

	/**
	 * The uuid OpenRegister holds a saved profile under, or the fallback when it does not say.
	 *
	 * @param mixed  $saved    What the save returned.
	 * @param string $fallback The uuid the profile had before the save.
	 *
	 * @return string The uuid.
	 */
	private function savedUuid(mixed $saved, string $fallback): string {
		if (is_object($saved) === true && method_exists($saved, 'getUuid') === true) {
			return (string)($saved->getUuid() ?? $fallback);
		}

		return $fallback;

	}//end savedUuid()

	/**
	 * The `redactionProfile` object a filinq profile becomes.
	 *
	 * @param array{anonymize: array<string>, keep: array<string>} $profile The profile.
	 *
	 * @return array{name: string, redact: array<int, string>, keep: array<int, string>, method: string, active: bool, layer: string}
	 */
	private static function dataOf(array $profile): array {
		return [
			'name' => self::NAME,
			'redact' => array_values($profile['anonymize']),
			'keep' => array_values($profile['keep']),
			'method' => 'placeholder',
			'active' => true,
			'layer' => 'local',
		];

	}//end dataOf()

	/**
	 * OpenRegister's object service, or null when OpenRegister is not there.
	 *
	 * @return ObjectServiceInterface|null The service.
	 */
	private function objects(): ?ObjectServiceInterface {
		try {
			$objects = $this->locator->get(className: ObjectServiceInterface::class);
		} catch (Throwable) {
			return null;
		}

		if ($objects instanceof ObjectServiceInterface) {
			return $objects;
		}

		return null;

	}//end objects()

	/**
	 * Run an operation on the profile as the system.
	 *
	 * @param ObjectServiceInterface $objects   The object service.
	 * @param string                 $reason    Why, for the log.
	 * @param callable               $operation The operation.
	 *
	 * @return mixed What the operation returned.
	 */
	private function asSystem(ObjectServiceInterface $objects, string $reason, callable $operation): mixed {
		return (new SystemContextSeam(logger: $this->logger))->run(
			objectService: $objects,
			reason: $reason,
			operation: $operation
		);

	}//end asSystem()

	/**
	 * An OpenRegister object's data as an array.
	 *
	 * @param mixed $object What OpenRegister returned.
	 *
	 * @return array<string, mixed> The data; [] for nothing.
	 */
	private static function rowOf(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			$object = $object->getObject();
		}

		if (is_array($object) === false) {
			return [];
		}

		return $object;

	}//end rowOf()

	/**
	 * The filinq profile a stored profile is, or null when it is not one or is off.
	 *
	 * @param array<string, mixed> $row The stored profile.
	 *
	 * @return array{anonymize: array<string>, keep: array<string>}|null The profile.
	 */
	private static function profileOf(array $row): ?array {
		if (self::isLiveProfile(row: $row) === false) {
			return null;
		}

		return [
			'anonymize' => array_values(array_map(static fn (mixed $type): string => (string)$type, $row['redact'])),
			'keep' => array_values(array_map(static fn (mixed $type): string => (string)$type, $row['keep'])),
		];

	}//end profileOf()

	/**
	 * Whether a stored profile is switched on and carries both lists.
	 *
	 * @param array<string, mixed> $row The stored profile.
	 *
	 * @return bool True for a usable profile.
	 */
	private static function isLiveProfile(array $row): bool {
		return ($row['active'] ?? true) !== false && is_array($row['redact'] ?? null) === true && is_array($row['keep'] ?? null) === true;

	}//end isLiveProfile()
}//end class
