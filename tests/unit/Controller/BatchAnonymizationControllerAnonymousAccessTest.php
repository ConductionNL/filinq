<?php

/**
 * Anonymous-access posture tests for BatchAnonymizationController.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\BatchAnonymizationController;
use OCP\AppFramework\Http\Attribute\PublicPage;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pins that no batch endpoint is reachable without a session.
 *
 * Nextcloud answers an anonymous request with HTTP 401 for every controller
 * method that is not public, so the refusal is the framework's; what this
 * controller must guarantee is that it never opts a batch endpoint out of it.
 */
class BatchAnonymizationControllerAnonymousAccessTest extends TestCase {

	/**
	 * The upload endpoint must not be a public page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-batch-upload-requires-authentication
	 */
	public function testBatchUploadIsNotAPublicPage(): void {
		$method = new ReflectionMethod(BatchAnonymizationController::class, 'batchUpload');

		$this->assertCount(expectedCount: 0, haystack: $method->getAttributes(PublicPage::class));
		$this->assertStringNotContainsString(needle: '@PublicPage', haystack: (string) $method->getDocComment());

	}//end testBatchUploadIsNotAPublicPage()

	/**
	 * No public method of the controller, and not the class, may opt out of authentication.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-batch-upload-requires-authentication
	 */
	public function testNoBatchEndpointIsAPublicPage(): void {
		$class = new ReflectionClass(BatchAnonymizationController::class);
		$this->assertCount(expectedCount: 0, haystack: $class->getAttributes(PublicPage::class));

		foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() !== BatchAnonymizationController::class) {
				continue;
			}

			$this->assertCount(
				expectedCount: 0,
				haystack: $method->getAttributes(PublicPage::class),
				message: $method->getName() . '() must not be #[PublicPage]'
			);
			$this->assertStringNotContainsString(
				needle: '@PublicPage',
				haystack: (string) $method->getDocComment(),
				message: $method->getName() . '() must not be @PublicPage'
			);
		}

	}//end testNoBatchEndpointIsAPublicPage()
}//end class
