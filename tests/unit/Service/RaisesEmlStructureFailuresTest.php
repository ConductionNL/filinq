<?php

/**
 * Tests for the RaisesEmlStructureFailures trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\RaisesEmlStructureFailures;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;

/**
 * The EML anonymisation failures name the eml backend as the attempt that failed, and why.
 */
class RaisesEmlStructureFailuresTest extends TestCase {

	/**
	 * A thrown EML API call becomes a conversion failure that keeps the cause.
	 *
	 * @return void
	 */
	public function testAFailedApiCallKeepsTheCause(): void {
		$cause   = new RuntimeException(message: 'parser crashed');
		$failure = (new RaisesEmlStructureFailuresHost())->apiFailed(error: $cause);

		$this->assertSame(expected: 'OpenRegister anonymise-EML API failed: parser crashed', actual: $failure->getMessage());
		$this->assertSame(expected: $cause, actual: $failure->getPrevious());
		$this->assertSame(
			expected: [['name' => 'eml', 'available' => true, 'supports' => true, 'reason' => 'anonymizeEmlStructured threw: parser crashed']],
			actual: $failure->getAttempts()
		);
	}//end testAFailedApiCallKeepsTheCause()

	/**
	 * A structure that is an object passes; anything else is refused as no structure.
	 *
	 * @return void
	 */
	public function testOnlyAnObjectIsAStructure(): void {
		$host      = new RaisesEmlStructureFailuresHost();
		$structure = new stdClass();

		$this->assertSame(expected: $structure, actual: $host->structure(structure: $structure));

		foreach ([null, [], 'eml'] as $notAStructure) {
			try {
				$host->structure(structure: $notAStructure);
				$this->fail(message: 'Expected a refusal');
			} catch (ConversionFailedException $e) {
				$this->assertSame(expected: 'OpenRegister anonymise-EML API returned no structure.', actual: $e->getMessage());
				$this->assertSame(expected: 'anonymizeEmlStructured returned non-object', actual: $e->getAttempts()[0]['reason']);
			}
		}
	}//end testOnlyAnObjectIsAStructure()
}//end class

/**
 * A host for the trait.
 */
class RaisesEmlStructureFailuresHost {
	use RaisesEmlStructureFailures;

	/**
	 * The failure for a thrown API call.
	 *
	 * @param \Throwable $error The cause.
	 *
	 * @return ConversionFailedException
	 */
	public function apiFailed(\Throwable $error): ConversionFailedException {
		return $this->emlApiFailed(error: $error);
	}

	/**
	 * The structure, or the refusal.
	 *
	 * @param mixed $structure What the API answered.
	 *
	 * @return object
	 */
	public function structure(mixed $structure): object {
		return $this->requireEmlStructure(structure: $structure);
	}
}//end class
