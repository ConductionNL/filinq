<?php

/**
 * Unit tests for FinancialExtractionService
 *
 * Covers the heuristic pipeline shape/confidence (REQ-FIN-02..04), the
 * request validation + persistence path (REQ-FIN-01), the correction-
 * feedback path (REQ-FIN-07), and the AI-enhancement graceful-degradation +
 * checksum-lock guarantees (REQ-FIN-06).
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-07-12-financial-document-field-extraction/specs/financial-document-field-extraction/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Extraction\AmountExtractor;
use OCA\Filinq\Service\Extraction\DateExtractor;
use OCA\Filinq\Service\Extraction\IbanExtractor;
use OCA\Filinq\Service\Extraction\KvkExtractor;
use OCA\Filinq\Service\Extraction\TotalsReconciler;
use OCA\Filinq\Service\Extraction\VatIdExtractor;
use OCA\Filinq\Service\Extraction\ExtractionDuplicateLookup;
use OCA\Filinq\Service\Extraction\UnattendedVerdict;
use OCA\Filinq\Event\ExtractionVerdictEvent;
use OCA\Filinq\Event\FinancialExtractionCompletedEvent;
use OCA\Filinq\Service\FinancialExtractionService;
use OCA\Filinq\Service\OcrService;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\SettingsService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * Tests for FinancialExtractionService.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class FinancialExtractionServiceTest extends TestCase {

	private FinancialExtractionService $service;

	private SettingsService|MockObject $settingsService;

	private ObjectService|MockObject $objectService;

	private IAppConfig|MockObject $config;

	private IUserSession|MockObject $userSession;

	private IRootFolder|MockObject $rootFolder;

	private OcrService|MockObject $ocrService;

	private IEventDispatcher|MockObject $eventDispatcher;

	private ContainerInterface|MockObject $container;

	/**
	 * Example supplier-invoice text (mirrors the design.md seed example).
	 *
	 * @var string
	 */
	private const INVOICE_TEXT = <<<TEXT
Hostbaar B.V.
KvK: 12345678
BTW-nummer: NL001234567B01
IBAN: NL91ABNA0417164300
Factuurnummer: 2024-0042
Factuurdatum: 15-03-2024
Vervaldatum: 14-04-2024
Managed hosting maart 2024
Subtotaal € 100,00
BTW € 21,00
Totaal € 121,00
TEXT;

	/**
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objectService = $this->getMockBuilder(className: ObjectService::class)
			->disableOriginalConstructor()
			->disableOriginalClone()
			->disableArgumentCloning()
			->disallowMockingUnknownTypes()
			->onlyMethods(['saveObject', 'find'])
			->getMock();

		$this->settingsService = $this->createMock(SettingsService::class);
		$this->settingsService->method('getObjectService')->willReturn($this->objectService);
		// The binding is resolved through SettingsService and FAILS CLOSED when
		// unset, instead of defaulting to register '' / schema ''. An unstubbed
		// mock returns null, which is precisely what the guard exists to catch.
		$this->settingsService->method('resolveFinancialExtractionBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'financialExtraction']);

		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default = ''): string {
				$map = [
					'financialExtraction_register' => 'document',
					'financialExtraction_schema' => 'financialExtraction',
				];
				return $map[$key] ?? $default;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('annemarie');

		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn($user);

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->ocrService = $this->createMock(OcrService::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);
		$this->container = $this->createMock(ContainerInterface::class);
		$logger = $this->createMock(LoggerInterface::class);

		$this->service = new FinancialExtractionService(
			settingsService: $this->settingsService,
			// A REAL resolver over the stubbed SettingsService, not a mock: it
			// is the piece that turns an unset binding into
			// RegisterNotConfiguredException, so mocking it away would remove
			// the behaviour these tests are meant to run through.
			registerResolver: new OpenRegisterResolver(settingsService: $this->settingsService),
			userSession: $this->userSession,
			rootFolder: $this->rootFolder,
			ocrService: $this->ocrService,
			eventDispatcher: $this->eventDispatcher,
			container: $this->container,
			logger: $logger,
			ibanExtractor: new IbanExtractor(),
			kvkExtractor: new KvkExtractor(),
			vatIdExtractor: new VatIdExtractor(),
			dateExtractor: new DateExtractor(),
			amountExtractor: new AmountExtractor(),
			totalsReconciler: new TotalsReconciler(),
		);

	}//end setUp()

	/**
	 * runExtraction() on fixture text shapes the full field set with bounded
	 * confidences and boosts reconciling totals (task 3.1 acceptance).
	 *
	 * @return void
	 */
	public function testRunExtractionShapesFullFieldSetWithBoundedConfidence(): void {
		$result = $this->service->runExtraction(text: self::INVOICE_TEXT, docType: 'supplier-invoice');

		// Every declared key is present (REQ-FIN-03).
		foreach (['supplierName', 'supplierIban', 'supplierKvk', 'supplierVatId', 'invoiceNumber', 'issueDate', 'dueDate', 'currency', 'totalExcl', 'totalVat', 'totalIncl', 'vatBreakdown', 'lines'] as $key) {
			$this->assertArrayHasKey($key, $result['fields']);
		}

		$this->assertSame('NL91ABNA0417164300', $result['fields']['supplierIban']);
		$this->assertSame('12345678', $result['fields']['supplierKvk']);
		$this->assertSame('NL001234567B01', $result['fields']['supplierVatId']);
		$this->assertSame('2024-03-15', $result['fields']['issueDate']);
		$this->assertSame('2024-04-14', $result['fields']['dueDate']);
		$this->assertSame(100.0, $result['fields']['totalExcl']);
		$this->assertSame(21.0, $result['fields']['totalVat']);
		$this->assertSame(121.0, $result['fields']['totalIncl']);
		$this->assertTrue($result['reconciled']);

		foreach ($result['fieldConfidence'] as $confidence) {
			$this->assertGreaterThanOrEqual(0.0, $confidence);
			$this->assertLessThanOrEqual(1.0, $confidence);
		}

		$this->assertGreaterThanOrEqual(0.0, $result['overallConfidence']);
		$this->assertLessThanOrEqual(1.0, $result['overallConfidence']);

	}//end testRunExtractionShapesFullFieldSetWithBoundedConfidence()

	/**
	 * A field the pipeline cannot determine is null, never omitted, and
	 * contributes nothing to fieldConfidence (REQ-FIN-04).
	 *
	 * @return void
	 */
	public function testRunExtractionMissingFieldIsNullNotOmitted(): void {
		$result = $this->service->runExtraction(text: 'Lunch € 18,50', docType: 'receipt');

		$this->assertArrayHasKey('supplierKvk', $result['fields']);
		$this->assertNull($result['fields']['supplierKvk']);
		$this->assertArrayNotHasKey('supplierKvk', $result['fieldConfidence']);

	}//end testRunExtractionMissingFieldIsNullNotOmitted()

	/**
	 * Non-reconciling totals do not receive a confidence boost.
	 *
	 * @return void
	 */
	public function testNonReconcilingTotalsGetNoBoost(): void {
		$result = $this->service->runExtraction(
			text: 'Subtotaal € 100,00 BTW € 21,00 Totaal € 130,00',
			docType: 'supplier-invoice'
		);

		$this->assertFalse($result['reconciled']);

	}//end testNonReconcilingTotalsGetNoBoost()

	/**
	 * Reconciling totals raise the confidence of the three amounts; totals that do not add up get no raise.
	 *
	 * @return void
	 */
	public function testReconcilingTotalsRaiseTheAmountConfidence(): void {
		$reconciled = $this->service->runExtraction(text: 'Subtotaal € 100,00 BTW € 21,00 Totaal € 121,00', docType: 'supplier-invoice');
		$unreconciled = $this->service->runExtraction(text: 'Subtotaal € 100,00 BTW € 21,00 Totaal € 130,00', docType: 'supplier-invoice');

		$this->assertTrue(condition: $reconciled['reconciled']);
		foreach (['totalExcl', 'totalVat', 'totalIncl'] as $field) {
			$this->assertGreaterThan(
				expected: $unreconciled['fieldConfidence'][$field],
				actual: $reconciled['fieldConfidence'][$field],
				message: $field.' is raised only when the totals reconcile'
			);
		}

	}//end testReconcilingTotalsRaiseTheAmountConfidence()

	/**
	 * A VAT breakdown with two distinct rates yields two entries, each
	 * carrying its own base and amount.
	 *
	 * @return void
	 */
	public function testVatBreakdownCapturedPerRate(): void {
		$result = $this->service->runExtraction(
			text: "21% BTW over € 100,00 = € 21,00\n9% BTW over € 16,97 = € 1,53",
			docType: 'supplier-invoice'
		);

		$rates = array_column($result['fields']['vatBreakdown'], 'rate');
		$this->assertCount(2, $result['fields']['vatBreakdown']);
		$this->assertContains(21, $rates);
		$this->assertContains(9, $rates);

	}//end testVatBreakdownCapturedPerRate()

	/**
	 * An invalid docType is rejected with a 400-coded exception before any
	 * extraction runs.
	 *
	 * @return void
	 */
	public function testExtractFinancialRejectsInvalidDocType(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);

		$this->service->extractFinancial(data: ['docType' => 'invoice', 'fileId' => 1], requestedBy: 'annemarie');

	}//end testExtractFinancialRejectsInvalidDocType()

	/**
	 * Neither fileId nor documentUri supplied is rejected with a 400-coded
	 * exception and nothing is persisted.
	 *
	 * @return void
	 */
	public function testExtractFinancialRejectsMissingFileReference(): void {
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(400);

		$this->service->extractFinancial(data: ['docType' => 'receipt'], requestedBy: 'annemarie');

	}//end testExtractFinancialRejectsMissingFileReference()

	/**
	 * A valid request resolves OCR text, populates fields, and persists a
	 * financialExtraction object; no event is dispatched when callbackEvent
	 * is false (REQ-FIN-01).
	 *
	 * @return void
	 */
	public function testExtractFinancialHappyPathPersistsWithoutEvent(): void {
		$this->mockResolvableImageFile(fileId: 42, text: self::INVOICE_TEXT);

		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function ($object, ObjectSaveOptions $options = new ObjectSaveOptions()) {
				$register = $options->target->register;
				$schema = $options->target->schema;
				$this->assertSame('filinq', $register);
				$this->assertSame('financialExtraction', $schema);
				$this->assertSame('supplier-invoice', $object['docType']);
				$this->assertSame('annemarie', $object['requestedBy']);
				$this->assertSame('shillinq', $object['sourceApp']);
				$this->assertSame('NL91ABNA0417164300', $object['fields']['supplierIban']);
				$this->assertSame([], $object['corrections']);

				$saved = $object;
				$saved['id'] = 'extraction-1';
				return new class($saved) implements \JsonSerializable {
					public function __construct(
						private array $data,
					) {
					}
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			});

		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$result = $this->service->extractFinancial(
			data: ['fileId' => 42, 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq', 'callbackEvent' => false],
			requestedBy: 'annemarie'
		);

		$this->assertSame('extraction-1', $result['id']);

	}//end testExtractFinancialHappyPathPersistsWithoutEvent()

	/**
	 * A read that found nothing still stores a confidence for every single-value field, at 0.0,
	 * because OpenRegister refuses an empty `fieldConfidence` (seen live as a 500 on the capture route).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/specs/receipt-photo-capture/spec.md#requirement-one-call-stores-a-photo-and-starts-the-read-req-erp-001
	 */
	public function testAReadThatFoundNothingStoresEveryFieldAtZero(): void {
		$this->mockResolvableImageFile(fileId: 42, text: 'PARKEERGARAGE');

		$stored = null;
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function ($object) use (&$stored) {
				$stored = $object;
				return $object;
			});

		$this->service->extractFinancial(
			data: ['fileId' => 42, 'docType' => 'receipt', 'sourceApp' => 'shillinq', 'callbackEvent' => false],
			requestedBy: 'annemarie'
		);

		$this->assertNotSame(expected: [], actual: $stored['fieldConfidence']);
		$singleValued = [
			'supplierName', 'supplierIban', 'supplierKvk', 'supplierVatId', 'invoiceNumber', 'issueDate',
			'dueDate', 'currency', 'totalExcl', 'totalVat', 'totalIncl',
		];
		$this->assertSame(expected: $singleValued, actual: array_keys($stored['fieldConfidence']));
		$this->assertSame(expected: [0.0], actual: array_values(array_unique($stored['fieldConfidence'])));
	}//end testAReadThatFoundNothingStoresEveryFieldAtZero()

	/**
	 * A receipt that came in through the capture route keeps the photo it was read from (REQ-ERP-001);
	 * any other extraction carries no capturedFileId.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-extraction-receipt-photo-and-invoice-agent/tasks.md#task-2.1
	 */
	public function testACapturedReceiptKeepsItsPhoto(): void {
		$this->mockResolvableImageFile(fileId: 42, text: self::INVOICE_TEXT);
		$stored = [];
		$this->objectService->expects($this->exactly(2))
			->method('saveObject')
			->willReturnCallback(function ($object) use (&$stored) {
				$stored[] = $object;
				return new class($object) implements \JsonSerializable {
					public function __construct(
						private array $data,
					) {
					}
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			});

		$this->service->extractFinancial(data: ['fileId' => 42, 'capturedFileId' => '42', 'docType' => 'receipt'], requestedBy: 'annemarie');
		$this->service->extractFinancial(data: ['fileId' => 42, 'capturedFileId' => 'x', 'docType' => 'receipt'], requestedBy: 'annemarie');

		$this->assertSame(42, $stored[0]['capturedFileId']);
		$this->assertArrayNotHasKey('capturedFileId', $stored[1]);
	}//end testACapturedReceiptKeepsItsPhoto()

	/**
	 * callbackEvent: true dispatches the canonical completion event exactly
	 * once (REQ-FIN-05).
	 *
	 * @return void
	 */
	public function testExtractFinancialDispatchesEventWhenRequested(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);

		$this->objectService->method('saveObject')->willReturnCallback(function ($object) {
			$saved = $object;
			$saved['id'] = 'extraction-2';
			return new class($saved) implements \JsonSerializable {
				public function __construct(
					private array $data,
				) {
				}
				public function jsonSerialize(): array {
					return $this->data;
				}
			};
		});

		$this->eventDispatcher->expects($this->once())
			->method('dispatchTyped')
			->with($this->isInstanceOf(\OCA\Filinq\Event\FinancialExtractionCompletedEvent::class));

		$this->service->extractFinancial(
			data: ['fileId' => 7, 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

	}//end testExtractFinancialDispatchesEventWhenRequested()

	/**
	 * Corrections for an unknown extraction id return a 404-coded exception
	 * and store nothing (REQ-FIN-07).
	 *
	 * @return void
	 */
	public function testAddCorrectionUnknownIdThrows404(): void {
		$this->objectService->method('find')->willReturn(null);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);

		$this->service->addCorrection(id: 'missing', correctedFields: ['supplierName' => 'ACME B.V.'], correctedBy: 'annemarie');

	}//end testAddCorrectionUnknownIdThrows404()

	/**
	 * A correction is stored paired with the original value, additively —
	 * the original extraction fields are left untouched (REQ-FIN-07).
	 *
	 * @return void
	 */
	public function testAddCorrectionStoredAdditively(): void {
		$existing = new class([ 'id' => 'extraction-3', 'fields' => ['supplierName' => null, 'totalIncl' => 18.50], 'fieldConfidence' => ['totalIncl' => 0.71], 'overallConfidence' => 0.71, 'corrections' => [], ]) implements \JsonSerializable {
			public function __construct(
				private array $data,
			) {
			}
			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		$this->objectService->method('find')->willReturn($existing);
		$this->objectService->expects($this->once())
			->method('saveObject')
			->willReturnCallback(function ($object) {
				$this->assertSame(18.50, $object['fields']['totalIncl']);
				$this->assertCount(1, $object['corrections']);
				$this->assertSame('supplierName', $object['corrections'][0]['field']);
				$this->assertNull($object['corrections'][0]['original']);
				$this->assertSame('Lunchroom De Hoek', $object['corrections'][0]['corrected']);
				$this->assertSame('annemarie', $object['corrections'][0]['correctedBy']);

				return new class($object) implements \JsonSerializable {
					public function __construct(
						private array $data,
					) {
					}
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			});

		$result = $this->service->addCorrection(
			id: 'extraction-3',
			correctedFields: ['supplierName' => 'Lunchroom De Hoek'],
			correctedBy: 'annemarie'
		);

		$this->assertSame(18.50, $result['fields']['totalIncl']);

	}//end testAddCorrectionStoredAdditively()

	/**
	 * A correction keeps the value it replaced and appends to the earlier corrections.
	 *
	 * @return void
	 */
	public function testAddCorrectionKeepsTheReplacedValueAndEarlierCorrections(): void {
		$existing = new class(['id' => 'extraction-4', 'fields' => ['supplierName' => 'Lunch'], 'corrections' => [['field' => 'totalIncl']]]) implements \JsonSerializable {
			public function __construct(
				private array $data,
			) {
			}
			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		$this->objectService->method('find')->willReturn($existing);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;

				return new class($object) implements \JsonSerializable {
					public function __construct(
						private array $data,
					) {
					}
					public function jsonSerialize(): array {
						return $this->data;
					}
				};
			}
		);

		$this->service->addCorrection(id: 'extraction-4', correctedFields: ['supplierName' => 'Lunchroom'], correctedBy: 'annemarie');

		$this->assertCount(2, $saved['corrections']);
		$this->assertSame('totalIncl', $saved['corrections'][0]['field']);
		$this->assertSame('Lunch', $saved['corrections'][1]['original']);
		$this->assertSame('Lunchroom', $saved['corrections'][1]['corrected']);

	}//end testAddCorrectionKeepsTheReplacedValueAndEarlierCorrections()

	/**
	 * No AI provider available (container resolution fails for both
	 * managers): the heuristic-only result is returned unchanged and no
	 * error is raised (REQ-FIN-06 graceful degradation).
	 *
	 * @return void
	 */
	public function testApplyAiEnhancementNoProviderReturnsUnchanged(): void {
		$this->container->method('get')->willThrowException(new \Exception('service not found'));

		$heuristicOnly = $this->service->runExtraction(text: 'Lunch € 18,50', docType: 'receipt');
		$enhanced = $this->service->applyAiEnhancement(text: 'Lunch € 18,50', result: $heuristicOnly, requestedBy: 'annemarie');

		$this->assertSame($heuristicOnly, $enhanced);

	}//end testApplyAiEnhancementNoProviderReturnsUnchanged()

	/**
	 * An available AI provider fills a null field but never overwrites a
	 * checksum-validated field (mod-97-valid supplierIban) (REQ-FIN-06).
	 *
	 * @return void
	 */
	public function testApplyAiEnhancementFillsNullFieldWithoutOverwritingLockedField(): void {
		$manager = $this->createMock(\OCP\TaskProcessing\IManager::class);
		$manager->method('runTask')->willReturnCallback(function (\OCP\TaskProcessing\Task $task) {
			$task->setStatus(\OCP\TaskProcessing\Task::STATUS_SUCCESSFUL);
			$task->setOutput(['output' => json_encode(['supplierName' => 'Hostbaar B.V.', 'supplierIban' => 'NL00FAKE0000000000'])]);
			return $task;
		});

		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager) {
				if ($class === 'OCP\\TaskProcessing\\IManager') {
					return $manager;
				}
				throw new \Exception('unexpected service: ' . $class);
			}
		);

		$text = 'IBAN: NL91ABNA0417164300';
		$baseline = $this->service->runExtraction(text: $text, docType: 'receipt');
		$this->assertSame('NL91ABNA0417164300', $baseline['fields']['supplierIban']);
		$this->assertNull($baseline['fields']['supplierName']);

		$enhanced = $this->service->applyAiEnhancement(text: $text, result: $baseline, requestedBy: 'annemarie');

		$this->assertSame('Hostbaar B.V.', $enhanced['fields']['supplierName']);
		// The checksum-valid IBAN is never overwritten by the AI's (bogus) suggestion.
		$this->assertSame('NL91ABNA0417164300', $enhanced['fields']['supplierIban']);

	}//end testApplyAiEnhancementFillsNullFieldWithoutOverwritingLockedField()

	/**
	 * runExtraction() on the invoice fixture returns exactly this result,
	 * including the order in which field confidences are recorded.
	 *
	 * @return void
	 */
	public function testRunExtractionPinsTheWholeInvoiceResult(): void {
		$result = $this->service->runExtraction(text: self::INVOICE_TEXT, docType: 'supplier-invoice');

		$this->assertSame(
			[
				'fields' => [
					'supplierName' => 'Hostbaar B.V.',
					'supplierIban' => 'NL91ABNA0417164300',
					'supplierKvk' => '12345678',
					'supplierVatId' => 'NL001234567B01',
					'invoiceNumber' => '2024-0042',
					'issueDate' => '2024-03-15',
					'dueDate' => '2024-04-14',
					'currency' => 'EUR',
					'totalExcl' => 100.0,
					'totalVat' => 21.0,
					'totalIncl' => 121.0,
					'vatBreakdown' => [],
					'lines' => [],
				],
				'fieldConfidence' => [
					'supplierIban' => 0.99,
					'supplierKvk' => 0.85,
					'supplierVatId' => 0.9,
					'invoiceNumber' => 0.7,
					'supplierName' => 0.55,
					'currency' => 0.8,
					'issueDate' => 0.8,
					'dueDate' => 0.8,
					'totalExcl' => 0.95,
					'totalVat' => 0.95,
					'totalIncl' => 0.95,
				],
				'overallConfidence' => 0.84,
				'reconciled' => true,
			],
			$result
		);

	}//end testRunExtractionPinsTheWholeInvoiceResult()

	/**
	 * The completion event carries the request's document, requester, app
	 * and type, and the pipeline's fields and confidences.
	 *
	 * @return void
	 */
	public function testCompletionEventCarriesRequestAndPipeline(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object);

		$events = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			function ($event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->service->extractFinancial(
			data: ['documentUri' => 'nc://file/7', 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

		$expected = $this->service->runExtraction(text: self::INVOICE_TEXT, docType: 'supplier-invoice');
		$this->assertCount(1, $events);
		$event = $events[0];
		$this->assertSame('nc://file/7', $event->getDocumentUri());
		$this->assertSame('annemarie', $event->getRequestedBy());
		$this->assertSame('shillinq', $event->getSourceApp());
		$this->assertSame('supplier-invoice', $event->getDocType());
		$this->assertSame($expected['fields'], $event->getFields());
		$this->assertSame($expected['fieldConfidence'], $event->getFieldConfidence());
		$this->assertSame($expected['overallConfidence'], $event->getOverallConfidence());

	}//end testCompletionEventCarriesRequestAndPipeline()

	/**
	 * A failing event dispatch is logged and the saved extraction is still returned.
	 *
	 * @return void
	 */
	public function testFailingEventDispatchStillReturnsTheSavedExtraction(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object + ['id' => 'extraction-9']);
		$this->eventDispatcher->method('dispatchTyped')->willThrowException(new RuntimeException('bus down'));

		$result = $this->service->extractFinancial(
			data: ['fileId' => 7, 'docType' => 'receipt', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

		$this->assertSame('extraction-9', $result['id']);

	}//end testFailingEventDispatchStillReturnsTheSavedExtraction()

	/**
	 * The AI fill writes only fillable, non-empty values, in the order of the
	 * fillable fields, and recomputes the overall confidence; the task runs
	 * for the requesting user.
	 *
	 * @return void
	 */
	public function testAiFillWritesFillableValuesInFieldOrder(): void {
		$tasks = [];
		$manager = $this->createMock(\OCP\TaskProcessing\IManager::class);
		$manager->method('runTask')->willReturnCallback(function (\OCP\TaskProcessing\Task $task) use (&$tasks) {
			$tasks[] = $task;
			$task->setOutput(['output' => "```json\n" . json_encode(['currency' => 'EUR', 'supplierName' => 'Hostbaar B.V.', 'invoiceNumber' => null, 'supplierKvk' => '', 'supplierIban' => 'X', 'notAField' => 'y']) . "\n```"]);
			return $task;
		});
		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager) {
				if ($class === 'OCP\\TaskProcessing\\IManager') {
					return $manager;
				}
				throw new \Exception('unexpected service: ' . $class);
			}
		);

		$text = 'IBAN: NL91ABNA0417164300';
		$enhanced = $this->service->applyAiEnhancement(
			text: $text,
			result: $this->service->runExtraction(text: $text, docType: 'receipt'),
			requestedBy: 'annemarie'
		);

		$this->assertSame(['supplierIban' => 0.99, 'supplierName' => 0.55, 'currency' => 0.55], $enhanced['fieldConfidence']);
		$this->assertSame(0.7, $enhanced['overallConfidence']);
		$this->assertSame('Hostbaar B.V.', $enhanced['fields']['supplierName']);
		$this->assertSame('EUR', $enhanced['fields']['currency']);
		$this->assertNull($enhanced['fields']['invoiceNumber']);
		$this->assertNull($enhanced['fields']['supplierKvk']);
		$this->assertArrayNotHasKey('notAField', $enhanced['fields']);
		$this->assertCount(1, $tasks);
		$this->assertSame('annemarie', (fn () => $this->userId)->call($tasks[0]));
		$this->assertSame('filinq', (fn () => $this->appId)->call($tasks[0]));
		$this->assertStringContainsString('exactly these keys: supplierName, supplierKvk, supplierVatId, invoiceNumber, issueDate, dueDate, currency, totalExcl, totalVat, totalIncl.', $tasks[0]->getInput()['input']);

	}//end testAiFillWritesFillableValuesInFieldOrder()

	/**
	 * Without a TaskProcessing manager the legacy TextProcessing manager runs
	 * the prompt; an empty requester runs the task without a user.
	 *
	 * @return void
	 */
	public function testAiFillFallsBackToTextProcessingWithoutUser(): void {
		$tasks = [];
		$manager = $this->createMock(\OCP\TextProcessing\IManager::class);
		$manager->method('runTask')->willReturnCallback(function (\OCP\TextProcessing\Task $task) use (&$tasks): string {
			$tasks[] = $task;
			return json_encode(['supplierName' => 'Lunchroom De Hoek']);
		});
		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager) {
				if ($class === 'OCP\\TextProcessing\\IManager') {
					return $manager;
				}
				throw new \Exception('unexpected service: ' . $class);
			}
		);

		$text = 'IBAN: NL91ABNA0417164300';
		$enhanced = $this->service->applyAiEnhancement(
			text: $text,
			result: $this->service->runExtraction(text: $text, docType: 'receipt'),
			requestedBy: ''
		);

		$this->assertSame('Lunchroom De Hoek', $enhanced['fields']['supplierName']);
		$this->assertCount(1, $tasks);
		$this->assertNull((fn () => $this->userId)->call($tasks[0]));
		$this->assertSame('filinq', (fn () => $this->appId)->call($tasks[0]));
		$this->assertSame(\OCP\TextProcessing\FreePromptTaskType::class, $tasks[0]->jsonSerialize()['type']);
		$this->assertStringStartsWith('You extract structured fields', $tasks[0]->jsonSerialize()['input']);

	}//end testAiFillFallsBackToTextProcessingWithoutUser()

	/**
	 * A failing OCR run leaves the extraction empty instead of failing the request.
	 *
	 * @return void
	 */
	public function testOcrFailureFallsBackToEmptyText(): void {
		$this->mockResolvableImageFile(fileId: 42, text: self::INVOICE_TEXT);
		$ocr = $this->createMock(OcrService::class);
		$ocr->method('needsOcr')->willReturn(true);
		$ocr->method('isTesseractAvailable')->willReturn(true);
		$ocr->method('extractTextFromImage')->willThrowException(new RuntimeException('tesseract crashed'));
		$this->replaceOcrService(ocr: $ocr);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;
				return $object;
			}
		);

		$this->service->extractFinancial(data: ['fileId' => 42, 'docType' => 'receipt'], requestedBy: 'annemarie');

		$this->assertNull($saved['fields']['supplierIban']);
		// Nothing was read, so every single-value field is stored at 0.0: OpenRegister refuses an empty object here.
		$this->assertSame(expected: [0.0], actual: array_values(array_unique($saved['fieldConfidence'])));

	}//end testOcrFailureFallsBackToEmptyText()

	/**
	 * An image is OCR'd as an image, with the configured languages and DPI,
	 * from a staged temp copy that is removed afterwards.
	 *
	 * @return void
	 */
	public function testImageIsOcrdFromAStagedCopy(): void {
		$this->mockResolvableImageFile(fileId: 42, text: self::INVOICE_TEXT);
		$calls = [];
		$ocr = $this->createMock(OcrService::class);
		$ocr->method('needsOcr')->willReturn(true);
		$ocr->method('isTesseractAvailable')->willReturn(true);
		$ocr->method('getOcrLanguages')->willReturn('nld+eng');
		$ocr->method('getOcrDpi')->willReturn(300);
		$ocr->method('extractTextFromPdf')->willReturnCallback(
			function (string $filePath, string $languages, int $dpi) use (&$calls): array {
				$calls[] = ['pdf', file_get_contents($filePath), $languages, $dpi];
				return ['text' => 'Kvk: 87654321', 'confidence' => 50.0];
			}
		);
		$ocr->method('extractTextFromImage')->willReturnCallback(
			function (string $filePath, string $languages, int $dpi) use (&$calls): array {
				$calls[] = ['image', file_get_contents($filePath), $languages, $dpi, $filePath];
				return ['text' => self::INVOICE_TEXT, 'confidence' => 92.0];
			}
		);
		$this->replaceOcrService(ocr: $ocr);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;
				return $object;
			}
		);

		$this->service->extractFinancial(data: ['fileId' => 42, 'docType' => 'receipt'], requestedBy: 'annemarie');

		$this->assertSame('12345678', $saved['fields']['supplierKvk']);
		$this->assertCount(2, $calls);
		$this->assertSame(['pdf', 'binary-image-bytes', 'nld+eng', 300], $calls[0]);
		$this->assertSame(['image', 'binary-image-bytes', 'nld+eng', 300], array_slice($calls[1], 0, 4));
		$this->assertStringEndsWith('.jpg', $calls[1][4]);
		$this->assertFileDoesNotExist($calls[1][4]);

	}//end testImageIsOcrdFromAStagedCopy()

	/**
	 * Swap the OCR service of the service under test.
	 *
	 * @param OcrService $ocr The OCR service to use.
	 *
	 * @return void
	 */
	private function replaceOcrService(OcrService $ocr): void {
		$property = new \ReflectionProperty(FinancialExtractionService::class, 'ocrService');
		$clone = (new \ReflectionClass(FinancialExtractionService::class))->newInstanceWithoutConstructor();
		foreach ((new \ReflectionClass(FinancialExtractionService::class))->getProperties() as $one) {
			$value = $one->getValue($this->service);
			if ($one->getName() === $property->getName()) {
				$value = $ocr;
			}

			$one->setValue($clone, $value);
		}

		$this->service = $clone;

	}//end replaceOcrService()

	/**
	 * Mock a resolvable image file (fileId -> IUserSession/IRootFolder/File)
	 * whose OCR extraction yields the given text.
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param string $text The text OcrService should return.
	 *
	 * @return void
	 */
	private function mockResolvableImageFile(int $fileId, string $text): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('getName')->willReturn('receipt.jpg');
		$file->method('getContent')->willReturn('binary-image-bytes');

		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with($fileId)->willReturn([$file]);

		$this->rootFolder->method('getUserFolder')->with('annemarie')->willReturn($folder);

		$this->ocrService->method('needsOcr')->willReturn(true);
		$this->ocrService->method('isTesseractAvailable')->willReturn(true);
		$this->ocrService->method('getOcrLanguages')->willReturn('nld+eng');
		$this->ocrService->method('getOcrDpi')->willReturn(300);
		$this->ocrService->method('extractTextFromImage')->willReturn(['text' => $text, 'confidence' => 92.0]);

	}//end mockResolvableImageFile()

	/**
	 * A service with the unattended verdict wired (extraction-receipt-photo-and-invoice-agent 3.1, 3.2).
	 *
	 * @param bool                 $duplicate Whether the duplicate lookup finds an earlier extraction.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return FinancialExtractionService
	 */
	private function serviceWithVerdict(bool $duplicate = false, ?LoggerInterface $logger = null): FinancialExtractionService {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $key === UnattendedVerdict::SETTING_KEY ? '0.8' : $default
		);
		$duplicates = $this->createMock(ExtractionDuplicateLookup::class);
		$duplicates->method('hasEarlier')->willReturn($duplicate);

		return new FinancialExtractionService(
			settingsService: $this->settingsService,
			registerResolver: new OpenRegisterResolver(settingsService: $this->settingsService),
			userSession: $this->userSession,
			rootFolder: $this->rootFolder,
			ocrService: $this->ocrService,
			eventDispatcher: $this->eventDispatcher,
			container: $this->container,
			logger: $logger ?? $this->createMock(LoggerInterface::class),
			ibanExtractor: new IbanExtractor(),
			kvkExtractor: new KvkExtractor(),
			vatIdExtractor: new VatIdExtractor(),
			dateExtractor: new DateExtractor(),
			amountExtractor: new AmountExtractor(),
			totalsReconciler: new TotalsReconciler(),
			unattendedVerdict: new UnattendedVerdict($config, $duplicates),
		);
	}

	/**
	 * The verdict is stored on the extraction with the threshold it used (REQ-ERP-003).
	 *
	 * @return void
	 */
	public function testTheVerdictIsStoredWithItsThreshold(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;
				return $object + ['id' => 'extraction-3'];
			}
		);
		$service = $this->serviceWithVerdict(duplicate: true);

		$service->extractFinancial(data: ['fileId' => 7, 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq'], requestedBy: 'annemarie');

		$pipeline = $service->runExtraction(text: self::INVOICE_TEXT, docType: 'supplier-invoice');
		$expected = UnattendedVerdict::decide(
			fields: $pipeline['fields'],
			confidence: $pipeline['fieldConfidence'],
			reconciled: $pipeline['reconciled'],
			modelFilled: [],
			duplicate: true,
			threshold: 0.8
		);
		$this->assertSame('review', $saved['unattendedVerdict']);
		$this->assertContains('possible-duplicate', $saved['verdictReasons']);
		$this->assertSame($expected->reasons, $saved['verdictReasons']);
		$this->assertSame(0.8, $saved['verdictThreshold']);
	}

	/**
	 * A file with no text path is stored with the reason and the type that names it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/financial-document-field-extraction/spec.md
	 */
	public function testAFileWithNoTextPathIsStoredWithItsType(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('application/zip');
		$file->method('getName')->willReturn('archief.zip');
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(7)->willReturn([$file]);
		$this->rootFolder->method('getUserFolder')->with('annemarie')->willReturn($folder);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;
				return $object + ['id' => 'extraction-4'];
			}
		);
		$service = $this->serviceWithVerdict();

		$service->extractFinancial(data: ['fileId' => 7, 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq'], requestedBy: 'annemarie');

		$this->assertSame('review', $saved['unattendedVerdict']);
		$this->assertContains('unsupported-type', $saved['verdictReasons']);
		$this->assertSame('application/zip', $saved['unsupportedType']);
	}

	/**
	 * Without the verdict wired, the stored extraction is what it was.
	 *
	 * @return void
	 */
	public function testWithoutAVerdictServiceNothingIsAdded(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function ($object) use (&$saved) {
				$saved = $object;
				return $object;
			}
		);

		$this->service->extractFinancial(data: ['fileId' => 7, 'docType' => 'receipt'], requestedBy: 'annemarie');

		$this->assertArrayNotHasKey('unattendedVerdict', $saved);
		$this->assertArrayNotHasKey('verdictReasons', $saved);
	}

	/**
	 * The verdict event follows the completed event, which keeps its own payload (REQ-ERP-004).
	 *
	 * @return void
	 */
	public function testTheVerdictEventFollowsAnUnchangedCompletedEvent(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object + ['@self' => ['id' => 'extraction-4']]);
		$events = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			function ($event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->serviceWithVerdict()->extractFinancial(
			data: ['documentUri' => 'nc://file/7', 'docType' => 'supplier-invoice', 'sourceApp' => 'shillinq', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

		$this->assertCount(2, $events);
		$this->assertInstanceOf(FinancialExtractionCompletedEvent::class, $events[0]);
		$this->assertInstanceOf(ExtractionVerdictEvent::class, $events[1]);
		$this->assertSame(
			['documentUri', 'requestedBy', 'sourceApp', 'docType', 'fields', 'fieldConfidence', 'overallConfidence'],
			array_keys($events[0]->toPayload())
		);
		$verdict = $events[1]->toPayload();
		$this->assertSame('extraction-4', $verdict['extractionId']);
		$this->assertSame('nc://file/7', $verdict['documentUri']);
		$this->assertSame('shillinq', $verdict['sourceApp']);
		$this->assertSame('supplier-invoice', $verdict['docType']);
		$this->assertSame(0.8, $verdict['threshold']);
	}

	/**
	 * No callback, no verdict event.
	 *
	 * @return void
	 */
	public function testNoCallbackSendsNoVerdictEvent(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object);
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->serviceWithVerdict()->extractFinancial(data: ['fileId' => 7, 'docType' => 'receipt'], requestedBy: 'annemarie');
	}

	/**
	 * A failing verdict dispatch is logged and does not fail the extraction.
	 *
	 * @return void
	 */
	public function testAFailingVerdictEventIsLoggedAndTheExtractionStands(): void {
		$this->mockResolvableImageFile(fileId: 7, text: self::INVOICE_TEXT);
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object + ['id' => 'extraction-5']);
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			function ($event): void {
				if ($event instanceof ExtractionVerdictEvent) {
					throw new RuntimeException('bus down');
				}
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('verdict event'));

		$result = $this->serviceWithVerdict(logger: $logger)->extractFinancial(
			data: ['fileId' => 7, 'docType' => 'receipt', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

		$this->assertSame('extraction-5', $result['id']);
		$this->assertSame('review', $result['unattendedVerdict']);
	}

	/**
	 * A field the heuristics left empty and the model filled is model-only.
	 *
	 * @return void
	 */
	public function testModelFilledFieldsAreThoseTheHeuristicsLeftEmpty(): void {
		$this->assertSame(
			['dueDate', 'lines'],
			FinancialExtractionService::modelFilledFields(
				heuristic: ['supplierName' => 'A', 'dueDate' => null, 'lines' => [], 'currency' => 'EUR', 'totalVat' => null],
				final: ['supplierName' => 'B', 'dueDate' => '2026-05-01', 'lines' => [['x' => 1]], 'currency' => 'EUR', 'totalVat' => null]
			)
		);
	}

	/**
	 * A repeated rate is listed once; a rate line with one amount is the VAT
	 * amount only, and one without amounts carries neither.
	 *
	 * @return void
	 */
	public function testVatBreakdownWithOneOrNoAmountAndARepeatedRate(): void {
		$result = $this->service->runExtraction(
			text: "21% BTW € 21,00\nnogmaals 21%\n6% vrijgesteld",
			docType: 'supplier-invoice'
		);

		$this->assertSame(
			[['rate' => 21, 'base' => null, 'amount' => 21.0], ['rate' => 6, 'base' => null, 'amount' => null]],
			$result['fields']['vatBreakdown']
		);
	}

	/**
	 * A model answer that is no JSON object leaves the heuristic result as it was.
	 *
	 * @return void
	 */
	public function testApplyAiEnhancementIgnoresAnAnswerThatIsNoObject(): void {
		$manager = $this->createMock(\OCP\TaskProcessing\IManager::class);
		$manager->expects($this->once())->method('runTask')->willReturnCallback(function (\OCP\TaskProcessing\Task $task) {
			$task->setStatus(\OCP\TaskProcessing\Task::STATUS_SUCCESSFUL);
			$task->setOutput(['output' => 'no idea']);
			return $task;
		});
		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager) {
				if ($class === 'OCP\\TaskProcessing\\IManager') {
					return $manager;
				}
				throw new \Exception('unexpected service: ' . $class);
			}
		);

		$baseline = $this->service->runExtraction(text: 'IBAN: NL91ABNA0417164300', docType: 'receipt');

		$this->assertSame($baseline, $this->service->applyAiEnhancement(text: 'IBAN: NL91ABNA0417164300', result: $baseline, requestedBy: 'annemarie'));
	}

	/**
	 * A document reference without a trailing id reads no file; a saved
	 * extraction whose `@self` is unreadable is named by its own id.
	 *
	 * @return void
	 */
	public function testTheVerdictEventFallsBackToTheSavedIdAndAnUnresolvableUriReadsNoFile(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');
		$this->objectService->method('saveObject')->willReturnCallback(fn ($object) => $object + ['@self' => 'broken', 'id' => 'extraction-9']);
		$events = [];
		$this->eventDispatcher->method('dispatchTyped')->willReturnCallback(
			function ($event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->serviceWithVerdict()->extractFinancial(
			data: ['documentUri' => 'nc://file/abc', 'docType' => 'receipt', 'sourceApp' => 'shillinq', 'callbackEvent' => true],
			requestedBy: 'annemarie'
		);

		$this->assertCount(2, $events);
		$verdict = $events[1]->toPayload();
		$this->assertSame(['extraction-9', 'nc://file/abc'], [$verdict['extractionId'], $verdict['documentUri']]);
	}

	/**
	 * The AI enhancement reaches only the local Nextcloud task and text managers:
	 * every service it asks the container for is one of them, and the filled
	 * value comes from the local answer (REQ-FIN-06, local processing guarantee).
	 *
	 * @return void
	 */
	public function testApplyAiEnhancementAsksOnlyTheLocalProviders(): void {
		$manager = $this->createMock(\OCP\TaskProcessing\IManager::class);
		$manager->expects($this->once())->method('runTask')->willReturnCallback(function (\OCP\TaskProcessing\Task $task) {
			$task->setStatus(\OCP\TaskProcessing\Task::STATUS_SUCCESSFUL);
			$task->setOutput(['output' => json_encode(['supplierName' => 'Hostbaar B.V.'])]);
			return $task;
		});

		$asked = [];
		$this->container->method('get')->willReturnCallback(
			function (string $class) use ($manager, &$asked) {
				$asked[] = $class;
				if ($class === 'OCP\\TaskProcessing\\IManager') {
					return $manager;
				}
				throw new \Exception('unexpected service: ' . $class);
			}
		);

		$text = 'IBAN: NL91ABNA0417164300';
		$baseline = $this->service->runExtraction(text: $text, docType: 'receipt');
		$enhanced = $this->service->applyAiEnhancement(text: $text, result: $baseline, requestedBy: 'annemarie');

		$this->assertSame('Hostbaar B.V.', $enhanced['fields']['supplierName']);
		$this->assertNotSame([], $asked);
		foreach ($asked as $class) {
			$this->assertContains($class, ['OCP\\TaskProcessing\\IManager', 'OCP\\TextProcessing\\IManager']);
		}

	}//end testApplyAiEnhancementAsksOnlyTheLocalProviders()

	/**
	 * Storing a correction retrains nothing: it asks the container for no
	 * service, dispatches no event, and leaves the confidences as they were
	 * (REQ-FIN-07, captured not applied).
	 *
	 * @return void
	 */
	public function testAddCorrectionTriggersNoModelOrEvent(): void {
		$existing = new class(['id' => 'extraction-5', 'fields' => ['supplierName' => null], 'fieldConfidence' => ['totalIncl' => 0.71], 'overallConfidence' => 0.71, 'corrections' => []]) implements \JsonSerializable {
			public function __construct(
				private array $data,
			) {
			}
			public function jsonSerialize(): array {
				return $this->data;
			}
		};

		$this->objectService->method('find')->willReturn($existing);
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(function ($object) {
			$this->assertSame(['totalIncl' => 0.71], $object['fieldConfidence']);
			$this->assertSame(0.71, $object['overallConfidence']);
			$this->assertSame('Lunchroom De Hoek', $object['corrections'][0]['corrected']);

			return new class($object) implements \JsonSerializable {
				public function __construct(
					private array $data,
				) {
				}
				public function jsonSerialize(): array {
					return $this->data;
				}
			};
		});
		$this->container->expects($this->never())->method('get');
		$this->eventDispatcher->expects($this->never())->method('dispatchTyped');

		$this->service->addCorrection(id: 'extraction-5', correctedFields: ['supplierName' => 'Lunchroom De Hoek'], correctedBy: 'annemarie');

	}//end testAddCorrectionTriggersNoModelOrEvent()
}//end class
