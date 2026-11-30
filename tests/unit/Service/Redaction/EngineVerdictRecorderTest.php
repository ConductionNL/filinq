<?php

/**
 * OpenRegister's verdict is the one filinq stores (REQ-RWB-01).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Redaction
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Service\AnonymisationRunRecords;
use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\Pseudonymisation\PseudonymMapRecorder;
use OCA\Filinq\Service\Redaction\RedactionVerdictRecorder;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The doubles carry OpenRegister's real `verification` shape, read on its
 * main branch (FileTextController::anonymizeFile(), pinned there by
 * tests/Unit/Contract/RedactionGuaranteeContractTest.php): verdict,
 * mayBePublished, outputMode, routesChecked[] and findings[].route|count.
 *
 * @covers \OCA\Filinq\Service\Redaction\RedactionVerdictRecorder
 * @covers \OCA\Filinq\Service\AnonymisationRunRecords
 * @covers \OCA\Filinq\Service\OpenRegisterServiceLocator
 */
class EngineVerdictRecorderTest extends TestCase {

	/**
	 * OpenRegister's verification for a copy that still leaks.
	 *
	 * @return array<string, mixed>
	 */
	private static function leaking(): array {
		return [
			'verdict' => 'leaking',
			'mayBePublished' => false,
			'outputMode' => 'pdf',
			'routesChecked' => ['text_under_mark', 'embedded_preview', 'xmp', 'exif', 'incremental_update', 'annotations_and_fields', 'embedded_attachment'],
			'findings' => [['route' => 'incremental_update', 'count' => 1]],
		];
	}//end leaking()

	/**
	 * The result the link write receives for a run with this verification.
	 *
	 * @param mixed $verification The engine's verification, or null.
	 *
	 * @return array<string, mixed>
	 */
	private function linkInputFor(mixed $verification): array {
		$captured = [];
		$persistence = $this->createMock(AnonymizationPersistenceService::class);
		$persistence->expects($this->once())->method('recordAnonymizationLink')->willReturnCallback(
			static function (int $fileId, mixed $sourceNode, array $resultInfo) use (&$captured): array {
				$captured = $resultInfo;
				return $resultInfo;
			}
		);
		$keys = $this->createMock(PseudonymMapRecorder::class);
		$keys->method('record')->willReturnArgument(0);

		$records = new AnonymisationRunRecords(verdicts: new RedactionVerdictRecorder(), persistence: $persistence, keys: $keys);
		$records->record(
			resultInfo: ['anonymizedFileId' => 99],
			context: ['fileId' => 10, 'sourceNode' => 'source', 'anonymisedNode' => null, 'engineVerification' => $verification]
		);

		return $captured;
	}//end linkInputFor()

	/**
	 * GIVEN `leaking` from the engine WHEN stored THEN the link reads `leaking` with its route.
	 *
	 * @return void
	 */
	public function testTheEngineVerdictIsStored(): void {
		$verification = $this->linkInputFor(verification: self::leaking())['redactionVerification'];

		$this->assertSame('leaking', $verification['verdict']);
		$this->assertFalse($verification['mayBePublished']);
		$this->assertSame('pdf', $verification['outputMode']);
		$this->assertSame([['route' => 'incremental_update', 'count' => 1]], $verification['findings']);
		$this->assertContains('incremental_update', $verification['routesChecked']);
	}//end testTheEngineVerdictIsStored()

	/**
	 * GIVEN no `verification` THEN the link reads `unverifiable`.
	 *
	 * @return void
	 */
	public function testAMissingVerificationIsUnverifiable(): void {
		$verification = $this->linkInputFor(verification: null)['redactionVerification'];

		$this->assertSame('unverifiable', $verification['verdict']);
		$this->assertFalse($verification['mayBePublished']);
		$this->assertSame([], $verification['routesChecked']);
	}//end testAMissingVerificationIsUnverifiable()

	/**
	 * A verdict word nobody declared, or a clean word with a leak flag, is not published.
	 *
	 * @return void
	 */
	public function testAnUnknownVerdictIsUnverifiableAndOnlyCleanMayBePublished(): void {
		$recorder = new RedactionVerdictRecorder();

		$this->assertSame('unverifiable', $recorder->normalise(verification: ['verdict' => 'probably-fine', 'mayBePublished' => true])['verdict']);
		$this->assertFalse($recorder->normalise(verification: ['verdict' => 'probably-fine', 'mayBePublished' => true])['mayBePublished']);
		$this->assertFalse($recorder->normalise(verification: ['verdict' => 'leaking', 'mayBePublished' => true])['mayBePublished']);
		$this->assertTrue($recorder->normalise(verification: ['verdict' => 'clean', 'mayBePublished' => true])['mayBePublished']);
		$this->assertFalse($recorder->normalise(verification: ['verdict' => 'clean'])['mayBePublished']);
	}//end testAnUnknownVerdictIsUnverifiableAndOnlyCleanMayBePublished()

	/**
	 * The locator reads the engine's last verification, and null from an engine without one.
	 *
	 * @return void
	 */
	public function testTheLocatorReadsTheEngineVerification(): void {
		$locator = new OpenRegisterServiceLocator(
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class)
		);
		$engine = new class(self::leaking()) {
			/**
			 * @param array<string, mixed> $verification The verification to answer.
			 */
			public function __construct(private readonly array $verification) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getLastVerification(): ?array {
				return $this->verification;
			}
		};

		$this->assertSame(self::leaking(), $locator->lastVerification(fileService: $engine));
		$this->assertNull($locator->lastVerification(fileService: new \stdClass()));
		$this->assertNull($locator->lastVerification(fileService: null));
	}//end testTheLocatorReadsTheEngineVerification()
}//end class
