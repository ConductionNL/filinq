<?php

/**
 * Tests for AgentSigningRequestReader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\AgentSigningRequestReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An agent's signing request is read as the tool describes it.
 */
#[CoversClass(AgentSigningRequestReader::class)]
class AgentSigningRequestReaderTest extends TestCase {

	/**
	 * A request without a signer list, wrapped in a one-element list, comes back unwrapped and otherwise unchanged.
	 *
	 * @return void
	 */
	public function testARequestWithoutSignersIsOnlyUnwrapped(): void {
		$request = ['documentName' => 'besluit.pdf', 'signers' => 'alice'];

		$this->assertSame($request, (new AgentSigningRequestReader(files: null))->read(data: [$request]));

	}//end testARequestWithoutSignersIsOnlyUnwrapped()

	/**
	 * A named signer without a display name gets its name as display name.
	 *
	 * @return void
	 */
	public function testASignerNameBecomesItsDisplayName(): void {
		$read = (new AgentSigningRequestReader(files: null))->read(data: ['signers' => [['name' => 'Jan'], ['name' => 'Piet', 'displayName' => 'P.']]]);

		$this->assertSame([['name' => 'Jan', 'displayName' => 'Jan'], ['name' => 'Piet', 'displayName' => 'P.']], $read['signers']);

	}//end testASignerNameBecomesItsDisplayName()
}//end class
