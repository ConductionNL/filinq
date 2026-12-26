<?php

/**
 * Unit tests for NewRequestDraft.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Signing;

use DateTimeImmutable;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\SignerAuth\SigningAssuranceGate;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\Signing\NewRequestDraft;
use OCA\Filinq\Service\Signing\NewRequestParts;
use OCA\Filinq\Service\SigningActorResolver;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A new signing request is drafted from the caller's data and the settings' defaults,
 * then completed with its document, provenance, placements and delegation.
 *
 * @covers \OCA\Filinq\Service\Signing\NewRequestDraft
 */
class NewRequestDraftTest extends TestCase {

	/**
	 * The settings the defaults come from.
	 *
	 * @var SettingsService&MockObject
	 */
	private SettingsService $settings;

	/**
	 * The request validator.
	 *
	 * @var SigningRequestValidator&MockObject
	 */
	private SigningRequestValidator $validator;

	/**
	 * The guardian consent guard.
	 *
	 * @var GuardianConsentGuard&MockObject
	 */
	private GuardianConsentGuard $consentGuard;

	/**
	 * The assurance gate.
	 *
	 * @var SigningAssuranceGate&MockObject
	 */
	private SigningAssuranceGate $assuranceGate;

	/**
	 * The artifact producer.
	 *
	 * @var SignedArtifactProducer&MockObject
	 */
	private SignedArtifactProducer $producer;

	/**
	 * The class under test.
	 *
	 * @var NewRequestDraft
	 */
	private NewRequestDraft $draft;

	/**
	 * Build the draft over mocked collaborators and the real parts helper.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->settings      = $this->createMock(SettingsService::class);
		$this->validator     = $this->createMock(SigningRequestValidator::class);
		$this->consentGuard  = $this->createMock(GuardianConsentGuard::class);
		$this->assuranceGate = $this->createMock(SigningAssuranceGate::class);
		$this->producer      = $this->createMock(SignedArtifactProducer::class);

		$this->settings->method('getFeatureToggles')->willReturn(
			[
				'signing_request_expiry_days' => '30',
				'signing_default_level' => 'SES',
				'signing_provider' => 'native',
			]
		);

		$guards  = new SigningGuards(
			validator: $this->validator,
			consentGuard: $this->consentGuard,
			assuranceGate: $this->assuranceGate
		);
		$outputs = new SigningOutputs(
			auditService: $this->createMock(SigningAuditService::class),
			artifactProducer: $this->producer,
			emitter: $this->createMock(SigningConclusionEmitter::class)
		);
		$parts   = new NewRequestParts(outputs: $outputs, actorResolver: $this->createMock(SigningActorResolver::class));

		$this->draft = new NewRequestDraft(
			settingsService: $this->settings,
			guards: $guards,
			outputs: $outputs,
			parts: $parts
		);
	}//end setUp()

	/**
	 * Without values of its own, a request takes the settings' level, provider and expiry.
	 *
	 * @return void
	 */
	public function testADraftTakesTheSettingsDefaults(): void {
		$this->consentGuard->method('appliedAge')->willReturn(16);
		$this->assuranceGate->method('applyToRequest')->willReturnCallback(
			static fn (array $request, array $data): array => $request + ['gated' => true]
		);

		$request = $this->draft->draft(data: ['documentFileId' => '42', 'documentName' => 'contract.pdf'], initiatorUserId: 'alice');

		$this->assertSame('42', $request['documentFileId']);
		$this->assertSame('contract.pdf', $request['documentName']);
		$this->assertSame('alice', $request['initiatorUserId']);
		$this->assertSame('SES', $request['signatureLevel']);
		$this->assertSame('native', $request['provider']);
		$this->assertSame('sequential', $request['signingMode']);
		$this->assertSame('PENDING', $request['status']);
		$this->assertSame([], $request['signerIds']);
		$this->assertSame(16, $request['guardianConsentAge']);
		$this->assertTrue($request['gated']);

		$deadline = new DateTimeImmutable($request['deadline']);
		$days     = (int)round(($deadline->getTimestamp() - time()) / 86400);
		$this->assertSame(30, $days);
	}//end testADraftTakesTheSettingsDefaults()

	/**
	 * Values the caller gives win over the defaults, and the validator sees the drafted request.
	 *
	 * @return void
	 */
	public function testTheCallersValuesWinAndAreValidated(): void {
		$data = [
			'documentFileId' => '7',
			'signatureLevel' => 'QES',
			'provider' => 'libresign',
			'signingMode' => 'parallel',
			'deadline' => '2027-01-31T00:00:00+00:00',
		];

		$this->validator->expects($this->once())->method('validateRequestData')->with(
			$this->callback(static fn (array $request): bool => $request['signatureLevel'] === 'QES' && $request['status'] === 'PENDING')
		);
		$this->validator->expects($this->once())->method('validateProviderLevelPair')->with('libresign', 'QES');
		$this->assuranceGate->method('applyToRequest')->willReturnArgument(0);

		$request = $this->draft->draft(data: $data, initiatorUserId: 'bob');

		$this->assertSame('QES', $request['signatureLevel']);
		$this->assertSame('libresign', $request['provider']);
		$this->assertSame('parallel', $request['signingMode']);
		$this->assertSame('2027-01-31T00:00:00+00:00', $request['deadline']);
	}//end testTheCallersValuesWinAndAreValidated()

	/**
	 * A request the validator refuses never reaches the assurance gate.
	 *
	 * @return void
	 */
	public function testARefusedRequestStopsBeforeTheAssuranceGate(): void {
		$this->validator->method('validateRequestData')->willThrowException(new RuntimeException('Document file ID is required', 400));
		$this->assuranceGate->expects($this->never())->method('applyToRequest');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Document file ID is required');

		$this->draft->draft(data: [], initiatorUserId: 'alice');
	}//end testARefusedRequestStopsBeforeTheAssuranceGate()

	/**
	 * Completing a request resolves the initiator's document, copies provenance, adds placements,
	 * delegates and records the channel it came through.
	 *
	 * @return void
	 */
	public function testCompletingARequestAddsDocumentProvenanceAndChannel(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(99);
		$file->method('getName')->willReturn('resolved.pdf');
		$this->producer->expects($this->once())->method('initiatorDocument')->with('42', 'alice')->willReturn($file);

		$this->validator->method('withPlacements')->willReturnCallback(
			static fn (array $request, array $data, SignedArtifactProducer $producer): array => $request + ['placed' => true]
		);
		$this->producer->expects($this->once())->method('delegate')->with(
			$this->callback(static fn (array $request): bool => $request['placed'] === true),
			['s1']
		)->willReturnCallback(static fn (array $request, array $signers): array => $request + ['delegatedTo' => $signers]);

		$request = $this->draft->complete(
			request: ['documentFileId' => '42', 'initiatorUserId' => 'alice'],
			context: [
				'data' => ['sourceApp' => 'dossiq', 'subjectId' => '', 'envelopeRef' => 'env-1'],
				'signers' => ['s1'],
				'via' => 'portal',
			]
		);

		$this->assertSame('99', $request['documentFileId']);
		$this->assertSame('resolved.pdf', $request['documentName']);
		$this->assertSame('dossiq', $request['sourceApp']);
		$this->assertSame('env-1', $request['envelopeRef']);
		$this->assertArrayNotHasKey('subjectId', $request);
		$this->assertSame(['s1'], $request['delegatedTo']);
		$this->assertSame('portal', $request['initiatedVia']);
	}//end testCompletingARequestAddsDocumentProvenanceAndChannel()

	/**
	 * A request with no channel carries no channel field.
	 *
	 * @return void
	 */
	public function testARequestWithoutAChannelCarriesNone(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(1);
		$file->method('getName')->willReturn('a.pdf');
		$this->producer->method('initiatorDocument')->willReturn($file);
		$this->validator->method('withPlacements')->willReturnArgument(0);
		$this->producer->method('delegate')->willReturnArgument(0);

		$request = $this->draft->complete(
			request: ['documentFileId' => '1', 'initiatorUserId' => 'alice'],
			context: ['data' => [], 'signers' => [], 'via' => '']
		);

		$this->assertArrayNotHasKey('initiatedVia', $request);
	}//end testARequestWithoutAChannelCarriesNone()
}//end class
