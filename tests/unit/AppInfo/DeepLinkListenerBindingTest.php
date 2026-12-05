<?php

/**
 * Filinq binds OpenRegister's deep link listener, so its manifest routes reach the registry.
 *
 * Without the binding the `deepLinks` in src/manifest.json never reach
 * OpenRegister: a unified-search hit on a filinq object, or on a word inside a
 * dossier's document, opened OpenRegister instead of filinq (measured live on
 * NC 34 with OpenRegister main, 5 Dec 2026).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppInfo
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-content-search/spec.md#requirement-unified-search-finds-document-content-through-openregister-req-wcs-004
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use OCA\Filinq\AppInfo\RegistrationBootstrap;
use OCA\OpenRegister\AppHost\LeafRegistration;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The deep link listener is bound for filinq's app id and listener namespace.
 */
class DeepLinkListenerBindingTest extends TestCase {

	/**
	 * Load the recording stub unless a real OpenRegister is on the autoloader.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (class_exists(LeafRegistration::class) === false) {
			require_once __DIR__ . '/../../stubs/openregister-apphost-leafregistration.stub.php';
		}

		if (property_exists(object_or_class: LeafRegistration::class, property: 'deepLinkListeners') === false) {
			$this->markTestSkipped(message: 'A real OpenRegister LeafRegistration is loaded; the recording stub is not.');
		}

		LeafRegistration::$deepLinkListeners = [];

	}//end setUp()

	/**
	 * The binding names filinq and its listener namespace, once.
	 *
	 * @return void
	 */
	public function testTheDeepLinkListenerIsBoundForFilinq(): void {
		$bind = new ReflectionMethod(objectOrMethod: RegistrationBootstrap::class, method: 'bindDeepLinks');
		$bind->invokeArgs(object: new RegistrationBootstrap(), args: [$this->createMock(originalClassName: IRegistrationContext::class)]);

		$this->assertSame(
			expected: [['appId' => 'filinq', 'listenerNs' => 'OCA\\Filinq\\Listener']],
			actual: LeafRegistration::$deepLinkListeners
		);

	}//end testTheDeepLinkListenerIsBoundForFilinq()
}//end class
