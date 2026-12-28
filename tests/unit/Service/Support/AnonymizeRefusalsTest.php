<?php

/**
 * The refusals an anonymisation run can end in map onto their response payloads: status, message and structured details.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service\Support
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Exception\DetectionUnavailableException;
use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCA\Filinq\Service\Support\AnonymizeRefusals;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(AnonymizeRefusals::class)]
class AnonymizeRefusalsTest extends TestCase {

	private function refusals(?LoggerInterface $logger = null): AnonymizeRefusals {
		$l10n = $this->createStub(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf($text, $params)
		);

		return new AnonymizeRefusals(logger: $logger ?? $this->createStub(LoggerInterface::class), l10n: $l10n);
	}

	public function testADisabledDetectorIsA503NamingTheReasonAndLogsIt(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('off', ['fileId' => 7, 'reason' => DetectionUnavailableException::REASON_DISABLED]);

		$payload = $this->refusals($logger)->detectionUnavailable(
			refusal: new DetectionUnavailableException(reason: DetectionUnavailableException::REASON_DISABLED, message: 'off'),
			fileId: 7
		);

		self::assertSame(503, $payload['status']);
		self::assertStringContainsString('entity detection is disabled', $payload['body']['error']);
		self::assertSame(DetectionUnavailableException::REASON_DISABLED, $payload['body']['detectionUnavailable']);
		self::assertSame('', $payload['body']['detectionBackend']);
	}

	public function testAnUnavailableDetectorNamesItsBackend(): void {
		$payload = $this->refusals()->detectionUnavailable(
			refusal: new DetectionUnavailableException(
				reason: DetectionUnavailableException::REASON_UNAVAILABLE,
				message: 'down',
				backend: 'presidio'
			),
			fileId: 1
		);

		self::assertStringContainsString('the entity detector presidio is unavailable', $payload['body']['error']);
		self::assertSame('presidio', $payload['body']['detectionBackend']);
	}

	public function testAnUnknownDetectorStateGetsTheGenericMessage(): void {
		$payload = $this->refusals()->detectionUnavailable(
			refusal: new DetectionUnavailableException(reason: DetectionUnavailableException::REASON_UNKNOWN, message: '?'),
			fileId: 1
		);

		self::assertSame(503, $payload['status']);
		self::assertStringContainsString('could not read which entity detector is live', $payload['body']['error']);
	}

	public function testAMissingEngineIsA503NamingTheRelease(): void {
		$payload = $this->refusals()->engineMissing(refusal: new EngineVerificationMissingException(release: '3.4.0'), fileId: 2);

		self::assertSame(503, $payload['status']);
		self::assertStringContainsString('OpenRegister 3.4.0 or later', $payload['body']['error']);
		self::assertSame('3.4.0', $payload['body']['engineRelease']);
	}

	public function testNoViolationsIsNoRefusal(): void {
		self::assertNull($this->refusals()->absoluteProhibition(violations: []));
	}

	public function testAnAbsoluteProhibitionViolationIsA422WithTheMatches(): void {
		$violations = [['entity' => 'BSN 123456782']];

		$payload = $this->refusals()->absoluteProhibition(violations: $violations);

		self::assertSame(422, $payload['status']);
		self::assertStringContainsString('prohibition-listed entities would be left un-redacted', $payload['body']['error']);
		self::assertSame($violations, $payload['body']['missingProhibitionMatches']);
	}

	public function testAGateBlockIsA422WithMissingMatchesAndRejectedOverrides(): void {
		$gate = new ProhibitionGateException(missingMatches: [['entity' => 'A']], rejectedOverrides: [['entity' => 'B']]);

		$payload = $this->refusals()->prohibitionGate(gateError: $gate, fileId: 3);

		self::assertSame(422, $payload['status']);
		self::assertSame([['entity' => 'A']], $payload['body']['missingProhibitionMatches']);
		self::assertSame([['entity' => 'B']], $payload['body']['rejectedOverrides']);
	}

	public function testAGateThatFailedClosedIsA503AndLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning')->with('ProhibitionGate failed closed: store offline', ['fileId' => 4]);

		$payload = $this->refusals($logger)->prohibitionGate(
			gateError: new ProhibitionGateException(backendUnavailable: 'store offline'),
			fileId: 4
		);

		self::assertSame(503, $payload['status']);
		self::assertSame('store offline', $payload['body']['backendUnavailable']);
		self::assertStringContainsString('temporarily unavailable', $payload['body']['error']);
	}
}
