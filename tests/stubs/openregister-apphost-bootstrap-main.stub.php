<?php

/**
 * Static-analysis stub: OpenRegister's AppHost Bootstrap and LeafAdoption as
 * they stand on openregister main (Bootstrap::aliasStoreController takes a
 * LeafAdoption, or the older appId + controllerNs pair).
 *
 * ANALYSIS-ONLY. Referenced from psalm.xml `<stubs>`; nothing autoloads it.
 * It replaces the shared hydra-gates stub, which still declares the pre-#9078
 * signature (appId and controllerNs required, no adoption) and so reports the
 * correct main call in RegistrationBootstrap::bindStoreController() as
 * TooFewArguments / InvalidNamedArgument.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Stub
 * @package  OCA\OpenRegister\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * One leaf app's adoption of the AppHost: its id and its overrides.
 */
final class LeafAdoption {
	/**
	 * Hold the app id and the overrides.
	 *
	 * @param string               $appId   Leaf app id.
	 * @param array<string, mixed> $options The overrides.
	 */
	public function __construct(
		public readonly string $appId,
		private readonly array $options = [],
	) {
	}//end __construct()
}//end class

/**
 * The AppHost composition-root entry point.
 */
class Bootstrap {
	/**
	 * Register the leaf app on the AppHost.
	 *
	 * @param IRegistrationContext     $context  Leaf registration context.
	 * @param string|LeafAdoption|null $appId    Leaf app id, or its adoption.
	 * @param array<string, mixed>     $options  The overrides.
	 * @param LeafAdoption|null        $adoption The adoption.
	 *
	 * @return void
	 */
	public static function register(
		IRegistrationContext $context,
		string|LeafAdoption|null $appId=null,
		array $options=[],
		?LeafAdoption $adoption=null,
	): void {
	}//end register()

	/**
	 * Alias the generic store controller under the leaf's controller namespace.
	 *
	 * @param IRegistrationContext     $context      Leaf registration context.
	 * @param string|LeafAdoption|null $appId        Leaf app id, or its adoption.
	 * @param string|null              $controllerNs The leaf's controller namespace.
	 * @param LeafAdoption|null        $adoption     The adoption.
	 *
	 * @return void
	 */
	public static function aliasStoreController(
		IRegistrationContext $context,
		string|LeafAdoption|null $appId=null,
		?string $controllerNs=null,
		?LeafAdoption $adoption=null,
	): void {
	}//end aliasStoreController()
}//end class
