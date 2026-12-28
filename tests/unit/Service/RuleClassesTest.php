<?php

/**
 * Unit tests for the Service rule classes
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Filinq\Kernel\Contracts\OutputLayoutMoverInterface;
use OCA\Filinq\Service\BasisMappingReader;
use OCA\Filinq\Service\Conversion\SubfolderPlacement;
use OCA\Filinq\Service\Publication\PublicationRecordRules;
use OCA\Filinq\Service\Support\SettingsSaveRules;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for the basis mapping reader, subfolder placement, settings save rules and publication record rules
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\BasisMappingReader
 * @covers \OCA\Filinq\Service\Conversion\SubfolderPlacement
 * @covers \OCA\Filinq\Service\Support\SettingsSaveRules
 * @covers \OCA\Filinq\Service\Publication\PublicationRecordRules
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Extraction\UnattendedThresholdSetting::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Review\CheckedGateModeRule::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Review\ReviewSettingsRules::class)]
class RuleClassesTest extends TestCase {

	/**
	 * Invalid JSON and non-array JSON give an empty mapping.
	 *
	 * @return void
	 */
	public function testBasisMappingRejectsNonArrays(): void {
		$reader = new BasisMappingReader();
		$this->assertSame([], $reader->fromJson('not json'));
		$this->assertSame([], $reader->fromJson('"text"'));
	}//end testBasisMappingRejectsNonArrays()

	/**
	 * Only non-empty string slugs survive and types without any slug drop out.
	 *
	 * @return void
	 */
	public function testBasisMappingKeepsOnlyNonEmptyStringSlugs(): void {
		$raw = json_encode(['a' => ['x', '', 3, 'y'], 'b' => ['', null], 'c' => 'nope', 'd' => ['z']]);
		$this->assertSame(['a' => ['x', 'y'], 'd' => ['z']], (new BasisMappingReader())->fromJson($raw));
	}//end testBasisMappingKeepsOnlyNonEmptyStringSlugs()

	/**
	 * A list-shaped JSON array has integer types, which are refused.
	 *
	 * @return void
	 */
	public function testBasisMappingRefusesNumericTypes(): void {
		$this->assertSame([], (new BasisMappingReader())->fromJson('[["x"]]'));
	}//end testBasisMappingRefusesNumericTypes()

	/**
	 * Without the subfolder layout the result passes through and the mover is never asked.
	 *
	 * @return void
	 */
	public function testPlacementLeavesOtherLayoutsAlone(): void {
		$mover = $this->createMock(OutputLayoutMoverInterface::class);
		$mover->expects($this->never())->method('relocate');
		$result = ['anonymizedFileId' => 5, 'anonymizedFilePath' => '/a.pdf'];
		$placement = new SubfolderPlacement($mover);

		$this->assertSame($result, $placement->apply($result, ['outputLayout' => 'flat'], 'u1'));
		$this->assertSame($result, $placement->apply($result, ['outputLayout' => 'subfolder'], ''));
		$this->assertSame(['x' => 1], $placement->apply(['x' => 1], ['outputLayout' => 'subfolder'], 'u1'));
		$this->assertSame($result, (new SubfolderPlacement(null))->apply($result, ['outputLayout' => 'subfolder'], 'u1'));
	}//end testPlacementLeavesOtherLayoutsAlone()

	/**
	 * The anonymised and sanitised files are both relocated and a warning is carried over.
	 *
	 * @return void
	 */
	public function testPlacementRelocatesBothFilesAndCarriesWarning(): void {
		$mover = $this->createMock(OutputLayoutMoverInterface::class);
		$mover->expects($this->exactly(2))->method('relocate')->willReturnCallback(
			static fn (string $userId, int $anonymizedFileId, string $legacyPath): array => [
				'path'    => '/sub/' . $anonymizedFileId,
				'warning' => $anonymizedFileId === 5 ? 'moved late' : null,
			]
		);

		$result = (new SubfolderPlacement($mover))->apply(
			['anonymizedFileId' => '5', 'anonymizedFilePath' => '/a.pdf', 'sanitization' => ['sanitizedFileId' => 9]],
			['outputLayout' => 'subfolder'],
			'u1'
		);

		$this->assertSame('/sub/5', $result['anonymizedFilePath']);
		$this->assertSame('moved late', $result['warning']);
		$this->assertSame('/sub/9', $result['sanitization']['sanitizedFilePath']);
	}//end testPlacementRelocatesBothFilesAndCarriesWarning()

	/**
	 * Without a sanitised file or a warning only the anonymised path changes.
	 *
	 * @return void
	 */
	public function testPlacementWithoutWarningOrSanitisedFile(): void {
		$mover = $this->createMock(OutputLayoutMoverInterface::class);
		$mover->expects($this->once())->method('relocate')->willReturn(['path' => '/sub/5', 'warning' => null]);

		$result = (new SubfolderPlacement($mover))->apply(['anonymizedFileId' => 5], ['outputLayout' => 'subfolder'], 'u1');

		$this->assertSame(['anonymizedFileId' => 5, 'anonymizedFilePath' => '/sub/5'], $result);
	}//end testPlacementWithoutWarningOrSanitisedFile()

	/**
	 * An empty payload is valid.
	 *
	 * @return void
	 */
	public function testSettingsRulesAcceptEmptyAndValidData(): void {
		$rules = new SettingsSaveRules();
		$rules->assertValid([]);
		$rules->assertValid([SettingsSaveRules::SUBFOLDER_KEY => 'out_put-1', SettingsSaveRules::FOUR_EYES_KEY => 'always']);
		$this->addToAssertionCount(1);
	}//end testSettingsRulesAcceptEmptyAndValidData()

	/**
	 * An empty subfolder name is refused with 400.
	 *
	 * @return void
	 */
	public function testSettingsRulesRefuseEmptySubfolder(): void {
		try {
			(new SettingsSaveRules())->assertValid([SettingsSaveRules::SUBFOLDER_KEY => '']);
			$this->fail('expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertSame('The output subfolder name cannot be empty.', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}//end testSettingsRulesRefuseEmptySubfolder()

	/**
	 * A subfolder name names each distinct disallowed character once.
	 *
	 * @return void
	 */
	public function testSettingsRulesNameTheDisallowedCharacters(): void {
		try {
			(new SettingsSaveRules())->assertValid([SettingsSaveRules::SUBFOLDER_KEY => 'Ab/c/ d']);
			$this->fail('expected a refusal');
		} catch (RuntimeException $e) {
			$this->assertStringEndsWith('it contains "A", "/", " ".', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}//end testSettingsRulesNameTheDisallowedCharacters()

	/**
	 * An unknown four-eyes mode, or a non-string one, is refused.
	 *
	 * @return void
	 */
	public function testSettingsRulesRefuseUnknownFourEyesMode(): void {
		foreach (['sometimes', 1, null] as $value) {
			try {
				(new SettingsSaveRules())->assertValid([SettingsSaveRules::FOUR_EYES_KEY => $value]);
				$this->fail('expected a refusal');
			} catch (RuntimeException $e) {
				$this->assertSame('redaction_four_eyes must be one of woo, always, off.', $e->getMessage());
				$this->assertSame(400, $e->getCode());
			}
		}
	}//end testSettingsRulesRefuseUnknownFourEyesMode()

	/**
	 * Values must name a settable field with a non-blank scalar, and are trimmed.
	 *
	 * @return void
	 */
	public function testRecordRulesValues(): void {
		$rules = new PublicationRecordRules();
		$this->assertSame(['publisher' => 'Gemeente', 'wooCategory' => '7'], $rules->values(['publisher' => ' Gemeente ', 'wooCategory' => 7]));

		foreach ([[], ['unknown' => 'x'], ['publisher' => '  '], ['publisher' => ['a']]] as $bad) {
			try {
				$rules->values($bad);
				$this->fail('expected a refusal');
			} catch (InvalidArgumentException $e) {
				$this->assertSame(400, $e->getCode());
			}
		}
	}//end testRecordRulesValues()

	/**
	 * The refusal names the field.
	 *
	 * @return void
	 */
	public function testRecordRulesRefusalNamesTheField(): void {
		$rules = new PublicationRecordRules();
		try {
			$rules->values(['unknown' => 'x']);
			$this->fail('expected a refusal');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('This field cannot be set on a selection: unknown', $e->getMessage());
		}
		try {
			$rules->values(['publisher' => '']);
			$this->fail('expected a refusal');
		} catch (InvalidArgumentException $e) {
			$this->assertSame('A value for publisher is required', $e->getMessage());
		}
	}//end testRecordRulesRefusalNamesTheField()

	/**
	 * Records already handed off are skipped, the rest are targets.
	 *
	 * @return void
	 */
	public function testRecordRulesPartition(): void {
		$records = [
			['uuid' => 'a', 'status' => 'draft'],
			['uuid' => 'b', 'status' => 'published'],
			['uuid' => 'c'],
			['status' => 'depublished'],
		];
		$outcome = (new PublicationRecordRules())->partition($records);
		$this->assertSame([$records[0], $records[2]], $outcome['targets']);
		$this->assertSame(
			[['uuid' => 'b', 'reason' => 'already handed off'], ['uuid' => '', 'reason' => 'already handed off']],
			$outcome['skipped']
		);
	}//end testRecordRulesPartition()

	/**
	 * A category is accepted when blank, when no codes are known, or when listed.
	 *
	 * @return void
	 */
	public function testRecordRulesKnownCategory(): void {
		$rules = new PublicationRecordRules();
		$rules->assertKnownCategory('', ['1']);
		$rules->assertKnownCategory('9', []);
		$rules->assertKnownCategory('1', ['1', '2']);
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('Unknown Woo information category: 9');
		$rules->assertKnownCategory('9', ['1', '2']);
	}//end testRecordRulesKnownCategory()

	/**
	 * Only handed-off or published records listed by document or dossier ref match.
	 *
	 * @return void
	 */
	public function testRecordRulesReferencing(): void {
		$records = [
			['documentFileRef' => 'd1', 'status' => 'handed_off'],
			['dossierRef' => 'x1', 'status' => 'published'],
			['documentFileRef' => 'd1', 'status' => 'draft'],
			['documentFileRef' => 'other', 'status' => 'published'],
			['documentFileRef' => 'd1'],
		];
		$this->assertSame([$records[0], $records[1]], (new PublicationRecordRules())->referencing($records, ['d1', 'x1']));
	}//end testRecordRulesReferencing()

	/**
	 * Records move on once their date is reached and not before.
	 *
	 * @return void
	 */
	public function testRecordRulesNextStatus(): void {
		$rules = new PublicationRecordRules();
		$clock = ['today' => '2026-12-21', 'now' => '2026-12-21T10:00:00'];

		$this->assertSame('published', $rules->nextStatus(['status' => 'handed_off', 'publicatiedatum' => '2026-12-21'], $clock));
		$this->assertNull($rules->nextStatus(['status' => 'handed_off', 'publicatiedatum' => '2026-12-22'], $clock));
		$this->assertNull($rules->nextStatus(['status' => 'handed_off'], $clock));
		$this->assertSame('depublished', $rules->nextStatus(['status' => 'depublication_requested', 'depublicationRequestedAt' => '2026-12-21T09:00:00'], $clock));
		$this->assertNull($rules->nextStatus(['status' => 'depublication_requested', 'depublicationRequestedAt' => '2026-12-21T11:00:00'], $clock));
		$this->assertNull($rules->nextStatus(['status' => 'draft'], $clock));
		$this->assertNull($rules->nextStatus([], $clock));
	}//end testRecordRulesNextStatus()
}//end class
