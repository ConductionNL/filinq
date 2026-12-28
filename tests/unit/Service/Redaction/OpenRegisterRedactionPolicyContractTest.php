<?php

/**
 * The consumer side of OpenRegister's redaction policy contract
 * (openregister redaction-policy-as-data 5.2): what filinq writes and names
 * in the engine. OpenRegister pins its own side in
 * tests/Unit/Contract/RedactionPolicyContractTest.php; when either side moves,
 * one of the two goes red.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\Redaction\EngineRedactionProfile;
use OCA\Filinq\Service\Redaction\EngineTermRules;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(EngineRedactionProfile::class)]
class OpenRegisterRedactionPolicyContractTest extends TestCase {

	/**
	 * The keys OpenRegister reads from a policyContext
	 * (RedactionProfileApplierInterface::POLICY_CONTEXT_KEYS).
	 */
	private const POLICY_CONTEXT_KEYS = ['profile', 'documentType', 'requestRef'];

	public function testTheRegisterAndSchemasFilinqWritesTo(): void {
		$this->assertSame('redaction-policy', EngineTermRules::REGISTER);
		$this->assertSame('termRule', EngineTermRules::SCHEMA);
		$this->assertSame('redactionProfile', EngineRedactionProfile::SCHEMA);
	}

	public function testTheProfileObjectHasTheFieldsOpenRegisterReads(): void {
		$dataOf = new ReflectionMethod(EngineRedactionProfile::class, 'dataOf');
		$data   = $dataOf->invoke(null, ['anonymize' => ['PERSON', 'IBAN'], 'keep' => ['ORGANIZATION']]);

		$this->assertSame(['name', 'redact', 'keep', 'method', 'active', 'layer'], array_keys($data));
		$this->assertSame(['PERSON', 'IBAN'], $data['redact']);
		$this->assertSame(['ORGANIZATION'], $data['keep']);
		$this->assertContains($data['method'], ['placeholder', 'mask'], 'a method OpenRegister\'s schema accepts');
		$this->assertSame('local', $data['layer'], 'an update of OpenRegister never writes a local profile');
	}

	public function testARunNamesTheProfileUnderTheProfileKey(): void {
		$this->assertContains('profile', self::POLICY_CONTEXT_KEYS);
		$policyContext = ['profile' => EngineRedactionProfile::NAME];

		$this->assertSame([], array_diff(array_keys($policyContext), self::POLICY_CONTEXT_KEYS));
		$this->assertSame('Woo (filinq)', $policyContext['profile']);
	}
}
