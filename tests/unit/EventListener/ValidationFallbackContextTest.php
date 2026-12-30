<?php

/**
 * Unit tests for ValidationFallbackContext
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\EventListener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\EventListener;

use OCA\Filinq\EventListener\ValidationFallbackContext;
use OCA\Filinq\Kernel\Contracts\DocumentValidationServiceInterface;
use OCA\Filinq\Kernel\Contracts\MetadataServiceInterface;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The context exposes exactly what it was built with.
 */
#[CoversClass(ValidationFallbackContext::class)]
class ValidationFallbackContextTest extends TestCase {

	/**
	 * Every dependency is readable as given.
	 *
	 * @return void
	 */
	public function testTheContextExposesItsDependencies(): void {
		$validation = $this->createMock(DocumentValidationServiceInterface::class);
		$metadata = $this->createMock(MetadataServiceInterface::class);
		$root = $this->createMock(IRootFolder::class);
		$logger = $this->createMock(LoggerInterface::class);

		$context = new ValidationFallbackContext($validation, $metadata, $root, $logger, 'Filinq: validation');

		$this->assertSame(
			[$validation, $metadata, $root, $logger, 'Filinq: validation'],
			[$context->validationService, $context->metadataService, $context->rootFolder, $context->logger, $context->logContext]
		);
	}//end testTheContextExposesItsDependencies()
}//end class
