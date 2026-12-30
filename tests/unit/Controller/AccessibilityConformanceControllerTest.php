<?php

/**
 * POST api/validation/accessibility/{fileId}, over the real check, the
 * recorded veraPDF stand-in and an in-memory register.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AccessibilityConformanceController;
use OCA\Filinq\Exception\AccessibleRegenerationRefused;
use OCA\Filinq\Exception\VeraPdfException;
use OCA\Filinq\Kernel\Contracts\ConformanceServiceInterface;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\Validation\AccessibilityChecks;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceReportRepository;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceService;
use OCA\Filinq\Service\VeraPdf\AccessibilityConformanceState;
use OCA\Filinq\Service\VeraPdf\AccessibilityGuidance;
use OCA\Filinq\Service\VeraPdf\AccessibleRegenerationService;
use OCA\Filinq\Service\VeraPdf\ConformanceGuidance;
use OCA\Filinq\Service\VeraPdf\ConformanceReportRepository;
use OCA\Filinq\Service\VeraPdf\ConformanceService;
use OCA\Filinq\Service\VeraPdf\VeraPdfProcess;
use OCA\Filinq\Service\VeraPdf\VeraPdfReportParser;
use OCA\Filinq\Service\VeraPdf\VeraPdfService;
use OCA\Filinq\Tests\Unit\Service\SubjectErasure\SubjectErasureDoubles;
use OCA\Filinq\Tests\Unit\Service\VeraPdf\VeraPdfDoubles;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The UA reports the stand-in answers with are hand-written in veraPDF's
 * JSON shape (tests/fixtures/verapdf/pdfua1-*.json), not recorded.
 */
#[CoversClass(AccessibilityConformanceController::class)]
#[CoversClass(AccessibilityConformanceService::class)]
#[CoversClass(AccessibilityConformanceReportRepository::class)]
#[UsesClass(AccessibilityConformanceState::class)]
#[UsesClass(AccessibilityChecks::class)]
#[UsesClass(AccessibleRegenerationRefused::class)]
#[UsesClass(VeraPdfException::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(AccessibilityGuidance::class)]
#[UsesClass(ConformanceGuidance::class)]
#[UsesClass(ConformanceReportRepository::class)]
#[UsesClass(ConformanceService::class)]
#[UsesClass(VeraPdfProcess::class)]
#[UsesClass(VeraPdfReportParser::class)]
#[UsesClass(VeraPdfService::class)]
#[\PHPUnit\Framework\Attributes\UsesTrait(\OCA\Filinq\Controller\ResolvesOwnFile::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\OwnFileResolver::class)]
class AccessibilityConformanceControllerTest extends TestCase {
	use SubjectErasureDoubles;
	use VeraPdfDoubles;

	/**
	 * The caller's own files: file id => [mime, bytes].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $own = [
		42 => ['application/pdf', "%PDF-1.7\n<< /Creator (Word) >>\n<< /StructTreeRoot 4 0 R >>"],
		43 => ['text/plain', 'tekst'],
		44 => ['application/pdf', "%PDF-1.7\n<< /Type /Catalog /StructTreeRoot 5 0 R /MarkInfo << /Marked true >> /Lang (nl-NL) >>\n<< /Title (Besluit) >>\n<pdfuaid:part>1</pdfuaid:part>"],
	];

	/**
	 * The files alice may read but not change.
	 *
	 * @var array<int, int>
	 */
	private array $readOnly = [];

	/**
	 * The files whose content cannot be read.
	 *
	 * @var array<int, int>
	 */
	private array $unreadable = [];

	protected function tearDown(): void {
		putenv('FAKE_VERAPDF_REPORT');
		foreach ($this->tempFiles as $path) {
			@unlink($path);
		}

		parent::tearDown();

	}//end tearDown()

	/**
	 * The register OpenRegister would be, shared by both checks.
	 *
	 * @return DocumentObjectServiceResolver The resolver.
	 */
	private function register(): DocumentObjectServiceResolver {
		return new DocumentObjectServiceResolver($this->container(), $this->apps());

	}//end register()

	/**
	 * The PDF/UA check over the stand-in and the register.
	 *
	 * @return AccessibilityConformanceService The service.
	 */
	private function service(): AccessibilityConformanceService {
		return new AccessibilityConformanceService(
			$this->veraPdf(),
			new AccessibilityGuidance(new ConformanceGuidance()),
			new AccessibilityConformanceReportRepository($this->register()),
			$this->clock()
		);

	}//end service()

	/**
	 * Alice's file with this id, when she has one.
	 *
	 * @param int $id The file id.
	 *
	 * @return array<int, File> The file, or none.
	 */
	private function filesById(int $id): array {
		if (isset($this->own[$id]) === false) {
			return [];
		}

		[$mime, $bytes] = $this->own[$id];
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getMimetype')->willReturn($mime);
		if (in_array($id, $this->unreadable, true) === true) {
			$file->method('getContent')->willThrowException(new RuntimeException('storage gone'));
		} else {
			$file->method('getContent')->willReturn($bytes);
		}
		$file->method('isUpdateable')->willReturn(in_array($id, $this->readOnly, true) === false);

		return [$file];

	}//end filesById()

	/**
	 * The controller for alice.
	 *
	 * @param AccessibilityConformanceService|null $service The service to use instead of the real one.
	 *
	 * @return AccessibilityConformanceController The controller.
	 */
	private function controller(?AccessibilityConformanceService $service = null, ?AccessibleRegenerationService $regeneration = null): AccessibilityConformanceController {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnCallback(fn (int $id): array => $this->filesById(id: $id));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($folder);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AccessibilityConformanceController(
			$this->createMock(IRequest::class),
			$service ?? $this->service(),
			new \OCA\Filinq\Service\OwnFileResolver($root, $session),
			$l10n,
			new NullLogger(),
			new \OCA\Filinq\Service\VeraPdf\AccessibilityConformanceState(),
			$regeneration
		);

	}//end controller()

	/**
	 * The stored accessibility reports.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function storedReports(): array {
		return array_values($this->rows[AccessibilityConformanceReportRepository::SCHEMA] ?? []);

	}//end storedReports()

	public function testAFailingCheckIsStoredWithItsChecksAndGuidance(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');

		$response = $this->controller()->check(fileId: 42);

		$this->assertSame(200, $response->getStatus());
		$report = $response->getData()['report'];
		$this->assertTrue($response->getData()['validated']);
		$this->assertSame(42, $report['fileId']);
		$this->assertSame('ua1', $report['flavour']);
		$this->assertFalse($report['compliant']);
		$this->assertSame(2, $report['failedCheckCount']);
		$this->assertSame(
			[
				['clause' => '7.1', 'testNumber' => 3, 'checkpoint' => 'ISO14289-1_7.1-3'],
				['clause' => '7.3', 'testNumber' => 1, 'checkpoint' => 'ISO14289-1_7.3-1'],
			],
			$report['failedChecks']
		);
		$this->assertSame(AccessibilityGuidance::REAUTHOR_FROM_SOURCE, $report['guidance']);
		$this->assertSame('veraPDF 1.30.2', $report['validatorVersion']);
		$this->assertSame(AccessibilityConformanceService::TRIGGER_MANUAL, $report['trigger']);
		$this->assertStringNotContainsString('StructTreeRoot', (string) json_encode($report), 'No content from the document.');
		$this->assertCount(1, $this->storedReports());

	}//end testAFailingCheckIsStoredWithItsChecksAndGuidance()

	public function testARerunUpdatesTheSameReport(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');
		$this->controller()->check(fileId: 42);
		putenv('FAKE_VERAPDF_REPORT=pdfua1-conformant.json');

		$report = $this->controller()->check(fileId: 42)->getData()['report'];

		$this->assertTrue($report['compliant']);
		$this->assertSame(AccessibilityGuidance::NONE, $report['guidance']);
		$this->assertCount(1, $this->storedReports());
		$this->assertSame(array_diff_key($report, ['id' => true]), array_diff_key((array) $this->service()->reportFor(fileId: 42), ['id' => true]));

	}//end testARerunUpdatesTheSameReport()

	public function testThePdfAReportIsLeftAlone(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfa3b-rendered.json');
		$pdfa = new ConformanceService($this->veraPdf(), new ConformanceGuidance(), new ConformanceReportRepository($this->register()), $this->clock());
		$file = $this->filesById(id: 42)[0];
		$pdfaReport = $pdfa->checkFile(file: $file, trigger: ConformanceServiceInterface::TRIGGER_MANUAL);

		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');
		$this->controller()->check(fileId: 42);

		$this->assertSame(['file'], array_keys($pdfa->reportsFor(fileId: 42)));
		$this->assertSame(array_diff_key($pdfaReport, ['id' => true]), array_diff_key($pdfa->reportsFor(fileId: 42)['file'], ['id' => true]));
		$this->assertTrue($pdfaReport['compliant']);
		$this->assertFalse($this->service()->reportFor(fileId: 42)['compliant']);

	}//end testThePdfAReportIsLeftAlone()

	/**
	 * A file the caller cannot open is a 404, and nothing is checked.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pdfua-verapdf-matterhorn/spec.md#scenario-the-reports-fields-and-why-it-stands-apart
	 */
	public function testAFileTheCallerCannotOpenIs404AndNothingIsChecked(): void {
		foreach ([99, 0] as $id) {
			$response = $this->controller()->check(fileId: $id);
			$this->assertSame(404, $response->getStatus());
			$this->assertSame(['error' => 'File not found'], $response->getData());
		}

		$this->assertSame([], $this->storedReports());

	}//end testAFileTheCallerCannotOpenIs404AndNothingIsChecked()

	public function testWithoutACallerEveryFileIs404(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');
		$controller = new AccessibilityConformanceController($this->createMock(IRequest::class), $this->service(), new \OCA\Filinq\Service\OwnFileResolver($root, $session), $this->createMock(IL10N::class), new NullLogger());

		$this->assertSame(404, $controller->check(fileId: 42)->getStatus());

	}//end testWithoutACallerEveryFileIs404()

	public function testANonPdfIsRefused(): void {
		$response = $this->controller()->check(fileId: 43);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame([], $this->storedReports());

	}//end testANonPdfIsRefused()

	public function testNoValidatorIsNotValidatedAndStoresNothing(): void {
		$this->config[VeraPdfService::CFG_BINARY_PATH] = '/nonexistent/verapdf';

		$response = $this->controller()->check(fileId: 42);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(
			[
				'validated' => false,
				'reason' => 'unavailable',
				'error' => 'The PDF/UA validator is not installed on the server, so this document was not checked for PDF/UA conformance.',
			],
			$response->getData()
		);
		$this->assertArrayNotHasKey('compliant', $response->getData());
		$this->assertFalse($this->service()->isAvailable());
		$this->assertSame([], $this->storedReports());

	}//end testNoValidatorIsNotValidatedAndStoresNothing()

	public function testAPdfAVerdictIsNeverStoredAsAPdfUaOne(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfa3b-rendered.json');

		$response = $this->controller()->check(fileId: 42);

		$this->assertSame(503, $response->getStatus());
		$this->assertSame('The PDF/UA validator could not read this document, so it was not checked for PDF/UA conformance.', $response->getData()['error']);
		$this->assertSame([], $this->storedReports());

	}//end testAPdfAVerdictIsNeverStoredAsAPdfUaOne()

	public function testAReportThatCannotBeStoredIs500(): void {
		$service = $this->createMock(AccessibilityConformanceService::class);
		$service->method('checkFile')->willThrowException(new RuntimeException('store down'));

		$response = $this->controller(service: $service)->check(fileId: 42);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame('The check ran, but its report could not be stored. Try again later.', $response->getData()['error']);

	}//end testAReportThatCannotBeStoredIs500()

	public function testShowSurfacesTheValidatorFailOverAHeuristicPass(): void {
		putenv('FAKE_VERAPDF_REPORT=pdfua1-not-conformant.json');
		$this->controller()->check(fileId: 44);

		$response = $this->controller()->show(fileId: 44);

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame([], $data['heuristicFindings'], 'Every heuristic passes.');
		$this->assertSame(['source' => 'validator', 'state' => 'non-conformant', 'validated' => true, 'validatorAvailable' => true], $data['conformance']);
		$this->assertFalse($data['report']['compliant']);
		$this->assertCount(1, $this->storedReports(), 'Show runs no validation.');

	}//end testShowSurfacesTheValidatorFailOverAHeuristicPass()

	public function testShowWithoutAReportLabelsTheHeuristics(): void {
		$this->config[VeraPdfService::CFG_BINARY_PATH] = '/nonexistent/verapdf';

		$data = $this->controller()->show(fileId: 42)->getData();

		$this->assertNull($data['report']);
		$this->assertSame(['source' => 'heuristic', 'state' => 'heuristic-issues', 'validated' => false, 'validatorAvailable' => false], $data['conformance']);
		$this->assertSame(['pdf-not-tagged', 'pdf-language-missing', 'pdf-title-missing'], array_column($data['heuristicFindings'], 'checkId'));
		$this->assertSame(['heuristic'], array_values(array_unique(array_column($data['heuristicFindings'], 'source'))));
		$this->assertSame([], $this->storedReports());

	}//end testShowWithoutAReportLabelsTheHeuristics()

	public function testShowRefusesWhatCheckRefuses(): void {
		$this->assertSame(404, $this->controller()->show(fileId: 99)->getStatus());
		$this->assertSame(['error' => 'File not found'], $this->controller()->show(fileId: 99)->getData());
		$this->assertSame(400, $this->controller()->show(fileId: 43)->getStatus());

	}//end testShowRefusesWhatCheckRefuses()

	public function testShowIs500WhenTheReportCannotBeRead(): void {
		$service = $this->createMock(AccessibilityConformanceService::class);
		$service->method('reportFor')->willThrowException(new RuntimeException('register down'));

		$response = $this->controller(service: $service)->show(fileId: 42);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame('The accessibility report could not be read. Try again later.', $response->getData()['error']);

	}//end testShowIs500WhenTheReportCannotBeRead()

	public function testRegenerateAnswersWithTheOutcome(): void {
		$regeneration = $this->createMock(AccessibleRegenerationService::class);
		$regeneration->expects($this->once())->method('regenerate')
			->with($this->callback(static fn (File $f): bool => $f->getId() === 42), 'alice')
			->willReturn(['replaced' => false, 'report' => ['compliant' => false]]);

		$response = $this->controller(regeneration: $regeneration)->regenerate(fileId: 42);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['replaced' => false, 'report' => ['compliant' => false]], $response->getData());

	}//end testRegenerateAnswersWithTheOutcome()

	public function testRegenerateRefusesAnImportedPdfWith409(): void {
		$regeneration = $this->createMock(AccessibleRegenerationService::class);
		$regeneration->method('regenerate')->willThrowException(new AccessibleRegenerationRefused(reason: AccessibleRegenerationService::NOT_GENERATED));

		$response = $this->controller(regeneration: $regeneration)->regenerate(fileId: 42);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('not-generated-by-filinq', $response->getData()['reason']);
		$this->assertStringContainsString('does not retag imported pages', $response->getData()['error']);

	}//end testRegenerateRefusesAnImportedPdfWith409()

	public function testRegenerateRefusesWhatTheCallerCannotOpenOrChange(): void {
		$regeneration = $this->createMock(AccessibleRegenerationService::class);
		$regeneration->expects($this->never())->method('regenerate');
		$this->readOnly = [42];
		$controller = $this->controller(regeneration: $regeneration);

		$this->assertSame(404, $controller->regenerate(fileId: 99)->getStatus());
		$this->assertSame(400, $controller->regenerate(fileId: 43)->getStatus());
		$this->assertSame(403, $controller->regenerate(fileId: 42)->getStatus());

	}//end testRegenerateRefusesWhatTheCallerCannotOpenOrChange()

	public function testRegenerateWithoutAVerdictIs503AndAFailureIs500(): void {
		$regeneration = $this->createMock(AccessibleRegenerationService::class);
		$regeneration->method('regenerate')->willReturnOnConsecutiveCalls(
			$this->throwException(new VeraPdfException(reason: VeraPdfException::REASON_TIMEOUT, message: 'slow')),
			$this->throwException(new RuntimeException('render down'))
		);
		$controller = $this->controller(regeneration: $regeneration);

		$noVerdict = $controller->regenerate(fileId: 42);
		$this->assertSame(503, $noVerdict->getStatus());
		$this->assertFalse($noVerdict->getData()['validated']);
		$failure = $controller->regenerate(fileId: 42);
		$this->assertSame(500, $failure->getStatus());
		$this->assertSame('The document could not be made accessible. Try again later.', $failure->getData()['error']);
		$this->assertSame(500, $this->controller()->regenerate(fileId: 42)->getStatus(), 'Without the service nothing is changed.');

	}//end testRegenerateWithoutAVerdictIs503AndAFailureIs500()

	public function testShowOffersRegenerationOnlyForAGeneratedPdf(): void {
		$regeneration = $this->createMock(AccessibleRegenerationService::class);
		$regeneration->method('provenanceOf')->willReturnCallback(
			static fn (int $id): ?array => ($id === 44 ? ['templateId' => 't', 'templateVersion' => 1, 'dataRefs' => []] : null)
		);
		$controller = $this->controller(regeneration: $regeneration);

		$this->assertTrue($controller->show(fileId: 44)->getData()['regenerable']);
		$this->assertFalse($controller->show(fileId: 42)->getData()['regenerable']);
		$this->assertFalse($this->controller()->show(fileId: 44)->getData()['regenerable']);

	}//end testShowOffersRegenerationOnlyForAGeneratedPdf()

	/**
	 * A PDF whose content cannot be read has no heuristic findings, and show still answers.
	 *
	 * @return void
	 */
	public function testShowWithAnUnreadableFileHasNoHeuristicFindings(): void {
		$this->unreadable = [42];
		$service = $this->createMock(AccessibilityConformanceService::class);
		$service->method('reportFor')->willReturn(null);
		$service->method('isAvailable')->willReturn(false);

		$response = $this->controller(service: $service)->show(fileId: 42);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([], $response->getData()['heuristicFindings']);
		$this->assertNull($response->getData()['report']);

	}//end testShowWithAnUnreadableFileHasNoHeuristicFindings()
}//end class
