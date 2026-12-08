<?php

/**
 * OpenRegister's AppHost LeafRegistration::registerDeepLinkListener, as it
 * stands on openregister main (constructor takes the context and the app id).
 *
 * Loaded by DeepLinkListenerBindingTest only. The stub records every call so a
 * test can see filinq bound OpenRegister's deep link listener for its own app
 * id and listener namespace.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\AppHost
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost;

use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * One leaf app's registration steps (deep link listener only).
 */
final class LeafRegistration {

	/**
	 * Every registerDeepLinkListener() call: app id and listener namespace.
	 *
	 * @var array<int, array{appId: string, listenerNs: string}>
	 */
	public static array $deepLinkListeners = [];

	/**
	 * What registerDeepLinkListener() throws, for a test of an OpenRegister without the helper.
	 *
	 * @var \Throwable|null
	 */
	public static ?\Throwable $failWith = null;

	/**
	 * Hold the context and the app id.
	 *
	 * @param IRegistrationContext $context Leaf registration context.
	 * @param string               $appId   Leaf app id.
	 */
	public function __construct(
		private readonly IRegistrationContext $context,
		private readonly string $appId,
	) {
	}//end __construct()

	/**
	 * Record the deep link listener binding.
	 *
	 * @param string $listenerNs Leaf listener namespace.
	 *
	 * @return void
	 */
	public function registerDeepLinkListener(string $listenerNs): void {
		if (self::$failWith !== null) {
			throw self::$failWith;
		}

		self::$deepLinkListeners[] = ['appId' => $this->appId, 'listenerNs' => $listenerNs];
	}//end registerDeepLinkListener()
}//end class
