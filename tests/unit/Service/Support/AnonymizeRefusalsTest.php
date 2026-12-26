<?php

/**
 * Unit tests for AnonymizeRefusals: each refusal maps onto its status and body.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Exception\DetectionUnavailableException;
use OCA\Filinq\Exception\ProhibitionGateException;
use OCA\Filinq\Service\Redaction\EngineVerificationMissingException;
use OCA\Filinq\Service\Support\AnonymizeRefusals;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The refusal payloads an anonymisation run answers with.
 */
class AnonymizeRefusalsTest extends TestCase {

	/**
	 * Build the mapper with a logger mock and an l10n that substitutes %s.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return AnonymizeRefusals The mapper.
	 */
	private function refusals(LoggerInterface $logger): AnonymizeRefusals {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, $params = []): string => vsprintf($text, (array)$params)
		);

		return new AnonymizeRefusals(logger: $logger, l10n: $l10n);
	}

	/**
	 * A disabled detector answers 503 with its reason and no backend name in the text.
	 *
	 * @return void
	 */
	public function testDetectionDisabledAnswers503(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('off', ['fileId' => 7, 'reason' => DetectionUnavailableException::REASON_DISABLED]);

		$result = $this->refusals($logger)->detectionUnavailable(
			new DetectionUnavailableException(DetectionUnavailableException::REASON_DISABLED, 'off'),
			7
		);

		$this->assertSame(503, $result['status']);
		$this->assertStringContainsString('entity detection is disabled', $result['body']['error']);
		$this->assertSame(DetectionUnavailableException::REASON_DISABLED, $result['body']['detectionUnavailable']);
		$this->assertSame('', $result['body']['detectionBackend']);
	}

	/**
	 * An unavailable backend names the backend in the message and the body.
	 *
	 * @return void
	 */
	public function testDetectionUnavailableNamesTheBackend(): void {
		$result = $this->refusals($this->createMock(LoggerInterface::class))->detectionUnavailable(
			new DetectionUnavailableException(DetectionUnavailableException::REASON_UNAVAILABLE, 'down', 'presidio'),
			1
		);

		$this->assertStringContainsString('the entity detector presidio is unavailable', $result['body']['error']);
		$this->assertSame('presidio', $result['body']['detectionBackend']);
	}

	/**
	 * An unknown reason falls back to the "could not read" message.
	 *
	 * @return void
	 */
	public function testDetectionUnknownReasonFallsBack(): void {
		$result = $this->refusals($this->createMock(LoggerInterface::class))->detectionUnavailable(
			new DetectionUnavailableException(DetectionUnavailableException::REASON_UNKNOWN, 'unknown'),
			1
		);

		$this->assertStringContainsString('could not read which entity detector is live', $result['body']['error']);
		$this->assertSame(DetectionUnavailableException::REASON_UNKNOWN, $result['body']['detectionUnavailable']);
	}

	/**
	 * A missing engine release answers 503 and names the release.
	 *
	 * @return void
	 */
	public function testEngineMissingNamesTheRelease(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$result = $this->refusals($logger)->engineMissing(new EngineVerificationMissingException('1.2.3'), 9);

		$this->assertSame(503, $result['status']);
		$this->assertStringContainsString('OpenRegister 1.2.3 or later', $result['body']['error']);
		$this->assertSame('1.2.3', $result['body']['engineRelease']);
	}

	/**
	 * No violations means no refusal.
	 *
	 * @return void
	 */
	public function testAbsoluteProhibitionWithoutViolationsIsNull(): void {
		$this->assertNull($this->refusals($this->createMock(LoggerInterface::class))->absoluteProhibition([]));
	}

	/**
	 * Violations answer 422 and carry the violations.
	 *
	 * @return void
	 */
	public function testAbsoluteProhibitionAnswers422WithViolations(): void {
		$violations = [['entity' => 'BSN', 'text' => '123']];
		$result = $this->refusals($this->createMock(LoggerInterface::class))->absoluteProhibition($violations);

		$this->assertSame(422, $result['status']);
		$this->assertSame($violations, $result['body']['missingProhibitionMatches']);
		$this->assertStringContainsString('prohibition-listed entities would be left un-redacted', $result['body']['error']);
	}

	/**
	 * A gate that failed closed answers 503 with the backend reason, and logs it.
	 *
	 * @return void
	 */
	public function testProhibitionGateFailedClosedAnswers503(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('ProhibitionGate failed closed: timeout', ['fileId' => 4]);

		$result = $this->refusals($logger)->prohibitionGate(new ProhibitionGateException(backendUnavailable: 'timeout'), 4);

		$this->assertSame(503, $result['status']);
		$this->assertSame('timeout', $result['body']['backendUnavailable']);
		$this->assertArrayNotHasKey('missingProhibitionMatches', $result['body']);
	}

	/**
	 * A rule-match block answers 422 with the missing matches and rejected overrides.
	 *
	 * @return void
	 */
	public function testProhibitionGateRuleBlockAnswers422(): void {
		$missing = [['entity' => 'IBAN']];
		$rejected = [['id' => 'o1']];

		$result = $this->refusals($this->createMock(LoggerInterface::class))->prohibitionGate(
			new ProhibitionGateException(missingMatches: $missing, rejectedOverrides: $rejected),
			4
		);

		$this->assertSame(422, $result['status']);
		$this->assertSame($missing, $result['body']['missingProhibitionMatches']);
		$this->assertSame($rejected, $result['body']['rejectedOverrides']);
		$this->assertArrayNotHasKey('backendUnavailable', $result['body']);
	}
}//end class
