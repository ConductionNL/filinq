<?php

/**
 * The one place outside the service layer asks to move filinq's term lists and Woo profile into OpenRegister.
 *
 * The repair step moves them once (REQ-RWB-10); the object listener keeps the
 * lists in step afterwards. Both go through this class, so the engine adapters
 * behind it stay inside the service layer.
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

use OCA\Filinq\Kernel\Contracts\EnginePolicyMoveInterface;
use OCA\Filinq\Service\WooProfileService;

/**
 * Moves filinq's term lists and Woo profile into OpenRegister, and keeps the lists in step.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
 */
class EnginePolicyMove implements EnginePolicyMoveInterface {

	/**
	 * The profile was created in OpenRegister by this call.
	 */
	public const PROFILE_CREATED = 'created';

	/**
	 * OpenRegister already held the profile; nothing was written.
	 */
	public const PROFILE_HELD = 'held';

	/**
	 * The profile could not be created; filinq keeps applying its own.
	 */
	public const PROFILE_FAILED = 'failed';

	/**
	 * Constructor.
	 *
	 * @param EngineTermSync         $terms       OpenRegister's always and never lists.
	 * @param EngineRedactionProfile $profile     The Woo profile in OpenRegister.
	 * @param WooProfileService      $wooProfiles The Woo profile filinq stores.
	 */
	public function __construct(
		private readonly EngineTermSync $terms,
		private readonly EngineRedactionProfile $profile,
		private readonly WooProfileService $wooProfiles,
	) {

	}//end __construct()

	/**
	 * Import filinq's lists into OpenRegister's.
	 *
	 * @return array{created: int, updated: int, unchanged: int, skipped: array<int, string>}|null
	 *     The counts and the rules that stay in filinq; null when OpenRegister has no lists.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function moveTerms(): ?array {
		return $this->terms->import();

	}//end moveTerms()

	/**
	 * Create the Woo profile in OpenRegister from the one filinq stores, once.
	 *
	 * Once created, the profile is OpenRegister's to keep: an administrator who
	 * changes or switches it off there is not overruled by an upgrade.
	 *
	 * @return string One of the PROFILE_* constants.
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function moveProfile(): string {
		if ($this->profile->uuid() !== '') {
			return self::PROFILE_HELD;
		}

		if ($this->profile->write(profile: $this->wooProfiles->storedProfile()) === false) {
			return self::PROFILE_FAILED;
		}

		return self::PROFILE_CREATED;

	}//end moveProfile()

	/**
	 * Bring a rule just written in filinq into OpenRegister's lists; never throws.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function ruleWritten(): void {
		$this->terms->afterSave();

	}//end ruleWritten()

	/**
	 * Switch off OpenRegister's copy of a rule deleted in filinq; never throws.
	 *
	 * @param string $uuid The filinq rule's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-4
	 */
	public function ruleDeleted(string $uuid): void {
		$this->terms->retire(uuid: $uuid);

	}//end ruleDeleted()
}//end class
