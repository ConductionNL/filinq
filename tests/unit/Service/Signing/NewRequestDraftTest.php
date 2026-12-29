<?php

/**
 * Unit tests for NewRequestDraft
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use InvalidArgumentException;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SignerAuth\SigningAssuranceGate;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\Signing\NewRequestDraft;
use OCA\Filinq\Service\Signing\NewRequestParts;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for NewRequestDraft::draft().
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class NewRequestDraftTest extends TestCase {

	private SigningRequestValidator&MockObject $validator;

	private GuardianConsentGuard&MockObject $consent;

	private SigningAssuranceGate&MockObject $gate;

	private SettingsService&MockObject $settings;

	private NewRequestDraft $draft;

	/**
	 * Build the draft with its collaborators mocked.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->validator = $this->createMock(SigningRequestValidator::class);
		$this->consent   = $this->createMock(GuardianConsentGuard::class);
		$this->gate      = $this->createMock(SigningAssuranceGate::class);
		$this->settings  = $this->createMock(SettingsService::class);
		$this->settings->method('getFeatureToggles')->willReturn(
			['signing_request_expiry_days' => '30', 'signing_default_level' => 'SES', 'signing_provider' => 'native']
		);
		$this->consent->method('appliedAge')->willReturn(16);
		$this->gate->method('applyToRequest')->willReturnCallback(
			static fn (array $request, array $data): array => $request
		);

		$this->draft = new NewRequestDraft(
			settingsService: $this->settings,
			guards: new SigningGuards(validator: $this->validator, consentGuard: $this->consent, assuranceGate: $this->gate),
			outputs: new SigningOutputs(
				auditService: $this->createMock(SigningAuditService::class),
				artifactProducer: $this->createMock(SignedArtifactProducer::class),
				emitter: $this->createMock(SigningConclusionEmitter::class),
			),
			parts: $this->createMock(NewRequestParts::class),
		);

	}//end setUp()

	/**
	 * Fields the caller left out come from the app defaults.
	 *
	 * @return void
	 */
	public function testMissingFieldsTakeTheAppDefaults(): void {
		$request = $this->draft->draft(data: ['documentFileId' => '42', 'documentName' => 'Lease.pdf'], initiatorUserId: 'alice');

		$this->assertSame('42', $request['documentFileId']);
		$this->assertSame('alice', $request['initiatorUserId']);
		$this->assertSame('SES', $request['signatureLevel']);
		$this->assertSame('native', $request['provider']);
		$this->assertSame('sequential', $request['signingMode']);
		$this->assertSame('PENDING', $request['status']);
		$this->assertSame([], $request['signerIds']);
		$this->assertSame(16, $request['guardianConsentAge']);

		$days = (new \DateTimeImmutable($request['deadline']))->diff(new \DateTimeImmutable())->days;
		$this->assertContains($days, [29, 30]);

	}//end testMissingFieldsTakeTheAppDefaults()

	/**
	 * Values the caller gives win over the defaults.
	 *
	 * @return void
	 */
	public function testCallerValuesOverrideTheDefaults(): void {
		$request = $this->draft->draft(
			data: ['signatureLevel' => 'QES', 'provider' => 'libresign', 'signingMode' => 'parallel', 'deadline' => '2027-01-31T00:00:00+00:00'],
			initiatorUserId: 'bob'
		);

		$this->assertSame('QES', $request['signatureLevel']);
		$this->assertSame('libresign', $request['provider']);
		$this->assertSame('parallel', $request['signingMode']);
		$this->assertSame('2027-01-31T00:00:00+00:00', $request['deadline']);

	}//end testCallerValuesOverrideTheDefaults()

	/**
	 * An unsupported provider and level pair is rejected before the request is returned.
	 *
	 * @return void
	 */
	public function testUnsupportedProviderLevelPairIsRejected(): void {
		$this->validator->method('validateProviderLevelPair')->willThrowException(new InvalidArgumentException('QES needs a qualified provider'));

		$this->expectException(InvalidArgumentException::class);
		$this->draft->draft(data: ['signatureLevel' => 'QES', 'provider' => 'native'], initiatorUserId: 'alice');

	}//end testUnsupportedProviderLevelPairIsRejected()
}//end class
