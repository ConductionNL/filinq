<?php

/**
 * Skip-marked relation consent gate tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\SkipRelationConsentClassifier;
use OCA\Filinq\Service\SkipRelationConsentGate;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The gate reads the file's relations and consent records and lets the classifier judge them.
 */
#[CoversClass(SkipRelationConsentGate::class)]
#[UsesClass(SkipRelationConsentClassifier::class)]
class SkipRelationConsentGateTest extends TestCase {

	/**
	 * The gate over a file whose detected relations and anonymise set are given.
	 *
	 * @param array<int, array<string, mixed>> $detected   Every relation of the file.
	 * @param array<int, array<string, mixed>> $redacted   The relations that are anonymised.
	 * @param array<int, array<string, mixed>> $consents   The file's consent records.
	 * @param array<string, string>|null       $config     The consent register config, or null when not set.
	 * @param LoggerInterface|null             $logger     The logger.
	 *
	 * @return SkipRelationConsentGate
	 */
	private function gate(array $detected, array $redacted, array $consents, ?array $config=['register' => 'r', 'schema' => 's'], ?LoggerInterface $logger=null): SkipRelationConsentGate {
		$mapper = new class($detected, $redacted) {
			/**
			 * Hold the rows.
			 *
			 * @param array $detected Every relation.
			 * @param array $redacted The anonymised ones.
			 */
			public function __construct(private array $detected, private array $redacted) {
			}

			/**
			 * Every relation of the file.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array
			 */
			public function findEntitiesForFile(int $fileId): array {
				return $this->detected;
			}

			/**
			 * The relations that are anonymised.
			 *
			 * @param int $fileId The file.
			 *
			 * @return array
			 */
			public function findEntitiesForAnonymization(int $fileId): array {
				return $this->redacted;
			}
		};
		$locator = $this->createMock(OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($mapper);
		$locator->method('entityRelationReads')->willReturn($mapper);
		$crud = $this->createMock(ConsentCrudService::class);
		$crud->method('getConsentConfig')->willReturn($config);
		$service = $this->createMock(ConsentService::class);
		$service->method('getConsentsByDocument')->willReturn($consents);

		return new SkipRelationConsentGate(locator: $locator, consentConfig: $crud, consents: $service, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}

	/**
	 * A skipped relation with a pending consent inside its window is blocking; a redacted one is not looked at.
	 *
	 * @return void
	 */
	public function testASkippedRelationInsideItsWindowBlocks(): void {
		$gate = $this->gate(
			detected: [['relation_id' => 1, 'entity_value' => 'Anneke Jansen'], ['relation_id' => 2, 'entity_value' => 'Bert']],
			redacted: [['relation_id' => 2]],
			consents: [['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2027-01-06T12:00:00+00:00']]
		);

		$blocking = $gate->blockingConsents(fileId: 7, now: new DateTimeImmutable('2026-12-27T12:00:00+00:00'));

		$this->assertSame(['c-1'], array_column($blocking, 'consentId'));
		$this->assertSame(SkipRelationConsentClassifier::WINDOW_OPEN, $blocking[0]['reason']);
	}

	/**
	 * A blocked file is a 422 with the translated error and the blocking list; a clear file is null.
	 *
	 * @return void
	 */
	public function testARefusalIsA422WithTheBlockingList(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$now = new DateTimeImmutable('2026-12-27T12:00:00+00:00');
		$consents = [['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2099-01-06T12:00:00+00:00']];
		$detected = [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']];

		$blocked = $this->gate(detected: $detected, redacted: [], consents: $consents)->refusal(fileId: 7, l10n: $l10n);
		$clear = $this->gate(detected: $detected, redacted: [['relation_id' => 1]], consents: $consents)->refusal(fileId: 7, l10n: $l10n);

		$this->assertSame(422, $blocked['status']);
		$this->assertSame(['c-1'], array_column($blocked['body']['blockingConsents'], 'consentId'));
		$this->assertNull($clear);
	}

	/**
	 * A file with no skipped relation, or no consent register, is not blocked.
	 *
	 * @return void
	 */
	public function testNothingSkippedOrNoRegisterMeansNoBlock(): void {
		$consent = [['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2027-01-06T12:00:00+00:00']];
		$now = new DateTimeImmutable('2026-12-27T12:00:00+00:00');

		$noneSkipped = $this->gate(detected: [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']], redacted: [['relation_id' => 1]], consents: $consent);
		$noRegister = $this->gate(detected: [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']], redacted: [], consents: $consent, config: null);

		$this->assertSame([], $noneSkipped->blockingConsents(fileId: 7, now: $now));
		$this->assertSame([], $noRegister->blockingConsents(fileId: 7, now: $now));
	}

	/**
	 * A skipped relation with no consent record proceeds and is logged by count, without its text.
	 *
	 * @return void
	 */
	public function testAMissingRecordProceedsWithAWarningWithoutTheText(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->anything(), ['fileId' => 7, 'count' => 1]);
		$gate = $this->gate(detected: [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']], redacted: [], consents: [], logger: $logger);

		$this->assertSame([], $gate->blockingConsents(fileId: 7, now: new DateTimeImmutable('2026-12-27T12:00:00+00:00')));
	}
}
