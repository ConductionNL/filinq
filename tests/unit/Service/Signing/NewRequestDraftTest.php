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
use InvalidArgumentException;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\SignerAuth\SigningAssuranceGate;
use OCA\Filinq\Service\Signing\GuardianConsentGuard;
use OCA\Filinq\Service\Signing\NewRequestDraft;
use OCA\Filinq\Service\Signing\NewRequestParts;
use OCA\Filinq\Service\SigningAuditService;
use OCA\Filinq\Service\SigningConclusionEmitter;
use OCA\Filinq\Service\SigningRequestValidator;
use OCA\Filinq\Service\Support\SigningGuards;
use OCA\Filinq\Service\Support\SigningOutputs;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A new signing request: its draft from the settings defaults, and its completion.
 *
 * @covers \OCA\Filinq\Service\Signing\NewRequestDraft
 * @uses   \OCA\Filinq\Service\Support\SigningGuards
 * @uses   \OCA\Filinq\Service\Support\SigningOutputs
 * @uses   \OCA\Filinq\Service\Signing\SigningAttribution
 */
class NewRequestDraftTest extends TestCase {

	/** @var SettingsService&MockObject */
	private SettingsService $settings;

	/** @var SigningRequestValidator&MockObject */
	private SigningRequestValidator $validator;

	/** @var GuardianConsentGuard&MockObject */
	private GuardianConsentGuard $consent;

	/** @var SigningAssuranceGate&MockObject */
	private SigningAssuranceGate $gate;

	/** @var SignedArtifactProducer&MockObject */
	private SignedArtifactProducer $producer;

	/** @var NewRequestParts&MockObject */
	private NewRequestParts $parts;

	/**
	 * Build the draft over mocked collaborators and the default settings.
	 *
	 * @return NewRequestDraft
	 */
	private function subject(): NewRequestDraft {
		$this->settings  = $this->createMock(SettingsService::class);
		$this->validator = $this->createMock(SigningRequestValidator::class);
		$this->consent   = $this->createMock(GuardianConsentGuard::class);
		$this->gate      = $this->createMock(SigningAssuranceGate::class);
		$this->producer  = $this->createMock(SignedArtifactProducer::class);
		$this->parts     = $this->createMock(NewRequestParts::class);

		$this->settings->method('getFeatureToggles')->willReturn(
			['signing_request_expiry_days' => '30', 'signing_default_level' => 'SES', 'signing_provider' => 'native']
		);
		$this->gate->method('applyToRequest')->willReturnCallback(
			static fn (array $request, array $data): array => $request + ['gated' => true]
		);

		return new NewRequestDraft(
			$this->settings,
			new SigningGuards($this->validator, $this->consent, $this->gate),
			new SigningOutputs($this->createMock(SigningAuditService::class), $this->producer, $this->createMock(SigningConclusionEmitter::class)),
			$this->parts,
		);
	}//end subject()

	/**
	 * An empty input takes every default from the settings and starts PENDING for the initiator.
	 *
	 * @return void
	 */
	public function testDraftTakesDefaultsFromTheSettings(): void {
		$subject = $this->subject();
		$this->consent->method('appliedAge')->willReturn(16);

		$request = $subject->draft(data: [], initiatorUserId: 'mira');

		$this->assertSame('PENDING', $request['status']);
		$this->assertSame('mira', $request['initiatorUserId']);
		$this->assertSame('SES', $request['signatureLevel']);
		$this->assertSame('native', $request['provider']);
		$this->assertSame('sequential', $request['signingMode']);
		$this->assertSame([], $request['signerIds']);
		$this->assertSame(16, $request['guardianConsentAge']);
		$this->assertTrue($request['gated']);
	}//end testDraftTakesDefaultsFromTheSettings()

	/**
	 * The default deadline is the configured number of days ahead.
	 *
	 * @return void
	 */
	public function testDraftDeadlineIsExpiryDaysAhead(): void {
		$subject = $this->subject();
		$this->consent->method('appliedAge')->willReturn(16);

		$request  = $subject->draft(data: [], initiatorUserId: 'mira');
		$deadline = new DateTimeImmutable($request['deadline']);
		$days     = (int) round(($deadline->getTimestamp() - time()) / 86400);

		$this->assertSame(30, $days);
	}//end testDraftDeadlineIsExpiryDaysAhead()

	/**
	 * The caller's values win over the defaults.
	 *
	 * @return void
	 */
	public function testDraftKeepsWhatTheCallerGave(): void {
		$subject = $this->subject();
		$this->consent->method('appliedAge')->willReturn(18);

		$request = $subject->draft(
			data: ['documentFileId' => '42', 'documentName' => 'Contract', 'signatureLevel' => 'AES', 'provider' => 'libresign', 'signingMode' => 'parallel', 'deadline' => '2027-01-01T00:00:00+00:00'],
			initiatorUserId: 'mira'
		);

		$this->assertSame('42', $request['documentFileId']);
		$this->assertSame('Contract', $request['documentName']);
		$this->assertSame('AES', $request['signatureLevel']);
		$this->assertSame('libresign', $request['provider']);
		$this->assertSame('parallel', $request['signingMode']);
		$this->assertSame('2027-01-01T00:00:00+00:00', $request['deadline']);
	}//end testDraftKeepsWhatTheCallerGave()

	/**
	 * The provider and level pair is validated with the values the draft settled on.
	 *
	 * @return void
	 */
	public function testDraftValidatesTheProviderLevelPair(): void {
		$subject = $this->subject();
		$this->consent->method('appliedAge')->willReturn(16);
		$this->validator->expects($this->once())->method('validateProviderLevelPair')->with('native', 'SES');

		$subject->draft(data: [], initiatorUserId: 'mira');
	}//end testDraftValidatesTheProviderLevelPair()

	/**
	 * A validator refusal stops the draft before the gate runs.
	 *
	 * @return void
	 */
	public function testDraftStopsWhenValidationRefuses(): void {
		$subject = $this->subject();
		$this->validator->method('validateRequestData')->willThrowException(new InvalidArgumentException('bad'));
		$this->gate->expects($this->never())->method('applyToRequest');

		$this->expectException(InvalidArgumentException::class);
		$subject->draft(data: [], initiatorUserId: 'mira');
	}//end testDraftStopsWhenValidationRefuses()

	/**
	 * Completion adds the initiator document, provenance, placements and delegation, then how it was started.
	 *
	 * @return void
	 */
	public function testCompleteAppliesEveryPartThenTheAttribution(): void {
		$subject = $this->subject();
		$this->parts->method('withInitiatorDocument')->willReturnCallback(static fn (array $request): array => $request + ['doc' => 1]);
		$this->parts->method('withProvenance')->willReturnCallback(static fn (array $request, array $data): array => $request + ['prov' => $data['p']]);
		$this->validator->method('withPlacements')->willReturnCallback(static fn (array $request, array $data, SignedArtifactProducer $producer): array => $request + ['placed' => true]);
		$this->producer->method('delegate')->willReturnCallback(static fn (array $request, array $signers): array => $request + ['signers' => count($signers)]);

		$done = $subject->complete(request: ['id' => 'r-1'], context: ['data' => ['p' => 'x'], 'signers' => [1, 2], 'via' => 'mcp']);

		$this->assertSame(['id' => 'r-1', 'doc' => 1, 'prov' => 'x', 'placed' => true, 'signers' => 2, 'initiatedVia' => 'mcp'], $done);
	}//end testCompleteAppliesEveryPartThenTheAttribution()

	/**
	 * A request started without a channel carries no initiatedVia.
	 *
	 * @return void
	 */
	public function testCompleteLeavesOutAnEmptyChannel(): void {
		$subject = $this->subject();
		$this->parts->method('withInitiatorDocument')->willReturnArgument(0);
		$this->parts->method('withProvenance')->willReturnArgument(0);
		$this->validator->method('withPlacements')->willReturnArgument(0);
		$this->producer->method('delegate')->willReturnArgument(0);

		$done = $subject->complete(request: ['id' => 'r-1'], context: ['data' => [], 'signers' => [], 'via' => '']);

		$this->assertArrayNotHasKey('initiatedVia', $done);
	}//end testCompleteLeavesOutAnEmptyChannel()
}//end class
