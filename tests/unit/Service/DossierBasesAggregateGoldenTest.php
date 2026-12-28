<?php

/**
 * Golden results of aggregating a dossier's per-file entities into the legal-bases summary rows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\BaseLabelResolver;
use OCA\Filinq\Service\DossierEntityCollector;
use OCA\Filinq\Service\DossierEntityTally;
use OCA\Filinq\Service\DossierObjectRepository;
use OCA\Filinq\Service\DossierPlaceholderRanker;
use OCA\Filinq\Service\DossierSummaryDataService;
use OCA\Filinq\Service\GrondslagenPdfWriter;
use OCA\Filinq\Service\Grounds\RefusalGroundsLegacyMap;
use OCA\Filinq\Service\Grounds\RefusalGroundsResolver;
use OCA\Filinq\Service\LegalBasesSummaryService;
use OCP\App\IAppManager;
use OCP\Files\IRootFolder;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Each dossier's rows and totals, compared with JSON recorded from the
 * implementation before aggregateForDossier() was split.
 */
#[CoversClass(LegalBasesSummaryService::class)]
#[UsesClass(DossierSummaryDataService::class)]
#[UsesClass(DossierEntityTally::class)]
#[UsesClass(BaseLabelResolver::class)]
#[UsesClass(DossierEntityCollector::class)]
#[UsesClass(DossierObjectRepository::class)]
#[UsesClass(DossierPlaceholderRanker::class)]
#[UsesClass(RefusalGroundsLegacyMap::class)]
#[UsesClass(RefusalGroundsResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\DossierFolderResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Support\DossierSummaryParts::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Support\DossierSummaryPartsFactory::class)]
class DossierBasesAggregateGoldenTest extends TestCase {

	/**
	 * The dossiers.
	 *
	 * @return array<string, array{0: array<int, mixed>}>
	 */
	public static function dossiers(): array {
		$jan = ['placeholder' => '[PERSOON 2]', 'entityType' => 'PERSON', 'entityId' => 2, 'count' => 3, 'bases' => ['5.1.2e'], 'baseLabels' => ['Privacy']];
		return [
			'no files' => [[]],
			'a file without entities' => [[['fileId' => 1, 'filename' => 'leeg.pdf']]],
			'one person in two files' => [[
				['fileId' => 1, 'filename' => 'b.pdf', 'entities' => [$jan]],
				['fileId' => 2, 'filename' => 'a.pdf', 'entities' => [['count' => 1, 'bases' => ['5.1.2e', '5.1.1c'], 'baseLabels' => ['Privacy', 'Bedrijfsgegevens']] + $jan]],
			]],
			'ids that sort numerically' => [[
				['fileId' => 1, 'filename' => 'x.pdf', 'entities' => [
					['placeholder' => '[PERSOON 10]', 'entityType' => 'PERSON', 'entityId' => 10, 'count' => 1],
					['placeholder' => '[DATUM 1]', 'entityType' => 'DATE', 'entityId' => 1, 'count' => 2, 'baseLabels' => 'Privacy'],
					['placeholder' => '[PERSOON 2]', 'entityType' => 'PERSON', 'entityId' => 2, 'count' => '4'],
				]],
			]],
			'a file without a name' => [[
				['fileId' => 1, 'entities' => [$jan]],
				['fileId' => 2, 'filename' => '', 'entities' => [$jan]],
			]],
			'an entity without type or id' => [[
				['fileId' => 1, 'filename' => 'c.pdf', 'entities' => [['count' => 1], ['placeholder' => '[X]', 'bases' => [7]]]],
			]],
		];
	}//end dossiers()

	/**
	 * The aggregate matches the recorded one.
	 *
	 * @param array<int, mixed> $perFile The per-file rows.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('dossiers')]
	public function testAggregateMatchesTheRecordedOne(array $perFile): void {
		$service = new LegalBasesSummaryService(
			logger: new NullLogger(),
			pdfWriter: $this->createMock(GrondslagenPdfWriter::class),
			userSession: $this->createMock(IUserSession::class),
			data: new DossierSummaryDataService(
				folders: new \OCA\Filinq\Service\DossierFolderResolver($this->createMock(IRootFolder::class), $this->createMock(IUserSession::class)),
				appManager: $this->createMock(IAppManager::class),
				container: $this->createMock(ContainerInterface::class),
				logger: new NullLogger()
			)
		);
		$result = (new ReflectionMethod(LegalBasesSummaryService::class, 'aggregateForDossier'))->invoke($service, $perFile, []);

		$path = __DIR__ . '/golden/dossier-bases-aggregate.json';
		$recorded = [];
		if (is_file($path) === true) {
			$recorded = json_decode((string)file_get_contents($path), true);
		}

		$name = (string)$this->dataName();
		if (getenv('GOLDEN_RECORD') === '1') {
			$recorded[$name] = $result;
			file_put_contents($path, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
		}

		$this->assertSame($recorded[$name] ?? null, $result);
	}//end testAggregateMatchesTheRecordedOne()
}//end class
