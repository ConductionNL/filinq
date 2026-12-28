<?php

/**
 * Signing Request Validator Test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Signing\FieldPlacementCheck;
use OCA\Filinq\Service\Signing\FieldValueChecker;
use OCA\Filinq\Service\Signing\SigningProviderFactory;
use OCA\Filinq\Service\SigningRequestValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A signing request names its document, by id and by name.
 */
#[CoversClass(SigningRequestValidator::class)]
#[UsesClass(FieldPlacementCheck::class)]
#[UsesClass(FieldValueChecker::class)]
class SigningRequestValidatorTest extends TestCase {

	/**
	 * A request without a document name is a 400.
	 *
	 * @return void
	 */
	public function testADocumentNameIsRequired(): void {
		$validator = new SigningRequestValidator(providerFactory: $this->createMock(SigningProviderFactory::class));

		try {
			$validator->validateRequestData(['documentFileId' => 42, 'documentName' => '', 'signatureLevel' => 'SES', 'signingMode' => 'parallel']);
			self::fail('A request without a document name must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame('Document name is required', $e->getMessage());
			self::assertSame(400, $e->getCode());
		}
	}//end testADocumentNameIsRequired()
}//end class
