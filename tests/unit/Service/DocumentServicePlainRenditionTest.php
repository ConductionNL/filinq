<?php

/**
 * Generation with a plain-language counterpart, end to end through DocumentService.
 *
 * 🔴 THE ORDERING IS THE WHOLE POINT AND IT IS INVISIBLE IN THE UNIT UNDER IT.
 * PlainLanguageRenditionService can refuse all it likes; whether the formal
 * letter is already on disk when it does depends on WHERE DocumentService calls
 * it, and nothing in that service's own tests can see the difference. So the
 * refusal test here asserts that the storage was never touched, which is the
 * only place "neither rendition is filed" is actually decided.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\PlainRenditionRefusedException;
use OCA\Filinq\Service\CaseSystemDeliveryService;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\DataResolverService;
use OCA\Filinq\Service\DocumentGenerationRecord;
use OCA\Filinq\Service\DocumentJobStore;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DocumentRenderPipeline;
use OCA\Filinq\Service\DocumentService;
use OCA\Filinq\Service\DocumentStorageService;
use OCA\Filinq\Service\GeneratedDocumentLogger;
use OCA\Filinq\Service\HuisstijlProfileMapper;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\PlainLanguageRenditionService;
use OCA\Filinq\Service\PlainRenditionAcceptanceGate;
use OCA\Filinq\Service\Support\DocumentOutput;
use OCA\Filinq\Service\Support\DocumentProduction;
use OCA\Filinq\Service\Support\PdfRendering;
use OCA\Filinq\Service\Support\TemplateSources;
use OCA\Filinq\Service\TemplateRenderer;
use OCA\Filinq\Service\TemplateService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * `DocumentService` with a plain-language counterpart.
 *
 */
#[CoversClass(DocumentService::class)]
#[UsesClass(PlainRenditionRefusedException::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(DocumentRenderPipeline::class)]
#[UsesClass(PdfRendering::class)]
#[UsesClass(GeneratedDocumentLogger::class)]
#[UsesClass(DocumentGenerationRecord::class)]
#[UsesClass(PlainLanguageRenditionService::class)]
#[UsesClass(PlainRenditionAcceptanceGate::class)]
#[UsesClass(DocumentOutput::class)]
#[UsesClass(DocumentProduction::class)]
#[UsesClass(TemplateSources::class)]
#[UsesClass(CaseSystemDeliveryService::class)]
#[UsesClass(HuisstijlProfileMapper::class)]
#[UsesClass(TemplateService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\CartesianChartRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\CartesianFrame::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\ChartLabelFormatter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\ChartLegendRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\ChartSvgRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\PieChartRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\TableCellFormatter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Charts\TableHtmlRenderer::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\TemplateRenderer::class)]
class DocumentServicePlainRenditionTest extends TestCase {

	/**
	 * The template store double.
	 *
	 * @var TemplateService
	 */
	private TemplateService $templates;

	/**
	 * The storage double, which the refusal test asserts is never touched.
	 *
	 * @var DocumentStorageService
	 */
	private DocumentStorageService $storage;

	/**
	 * The formal template, declaring a plain counterpart.
	 *
	 * @var array<string, mixed>
	 */
	private array $formalTemplate = [
		'name' => 'Besluit',
		'content' => 'De formele tekst.',
		'namespace' => 'besluiten',
		'version' => 3,
		'plainLanguage' => [
			'templateId' => 'plain-besluit',
			'requiredStatements' => ['besluit', 'bezwaartermijn'],
			'source' => 'template',
		],
	];

	/**
	 * The template content the renderer saw last.
	 *
	 * @var string
	 */
	private string $lastRendered = '';

	/**
	 * What the renderer warns about after rendering the plain template.
	 *
	 * @var list<string>
	 */
	private array $plainRenderWarnings = [];

	/**
	 * Build a service whose collaborators answer as told.
	 *
	 * @param array<string, mixed> $data The resolved generation data.
	 *
	 * @return DocumentService The service.
	 */
	/**
	 * The content each stored file was written with, by file name.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	private function service(array $data, ?string $plainContent = null): DocumentService {
		$this->templates = $this->getMockBuilder(TemplateService::class)
			->disableOriginalConstructor()
			->onlyMethods(['getTemplate'])
			->getMock();
		$this->templates->method('getTemplate')->willReturnCallback(
			fn (string $id): array => ($id === 'plain-besluit'
				? ['name' => 'Besluit in gewone taal', 'content' => ($plainContent ?? 'Wij hebben nee gezegd.'), 'namespace' => 'besluiten']
				: $this->formalTemplate)
		);

		$resolver = $this->getMockBuilder(DataResolverService::class)
			->disableOriginalConstructor()
			->onlyMethods(['resolve'])
			->getMock();
		$resolver->method('resolve')->willReturn(['data' => $data, 'warnings' => [], 'errors' => []]);

		if ($plainContent !== null) {
			// The real Twig renderer, so the test sees what the plain letter carries.
			$renderer = new TemplateRenderer(new NullLogger(), new ChartSvgRenderer(), new TableHtmlRenderer());
		} else {
			$renderer = $this->createMock(TemplateRenderer::class);
			$renderer->method('renderTemplate')->willReturnCallback(
				function (string $content): string {
					$this->lastRendered = $content;
					return '<p>' . $content . '</p>';
				}
			);
			$renderer->method('getLastRenderWarnings')->willReturnCallback(
				fn (): array => ($this->lastRendered === 'Wij hebben nee gezegd.' ? $this->plainRenderWarnings : [])
			);
		}

		$this->storage = $this->getMockBuilder(DocumentStorageService::class)
			->disableOriginalConstructor()
			->onlyMethods(['store'])
			->getMock();
		$this->storage->method('store')->willReturnCallback(
			function (string $userId, string $targetPath, string $filename, string $content): array {
				$this->stored[$filename] = $content;

				return [
					'fileId' => (str_contains($filename, 'gewone-taal') === true ? 42 : 41),
					'path' => $targetPath . '/' . $filename,
					'name' => $filename,
					'size' => 100,
				];
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(null);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn([]);
		$objectResolver = new DocumentObjectServiceResolver($container, $appManager);

		return new DocumentService(
			new TemplateSources(templates: $this->templates, data: $resolver),
			new DocumentProduction(pipeline: new DocumentRenderPipeline(
				new PdfRendering(renderer: $renderer, pdf: $this->createMock(PdfService::class)),
				$objectResolver,
				new NullLogger(),
				$this->passThroughRasterizer()
			), jobs: $this->createMock(DocumentJobStore::class)),
			new DocumentOutput(storage: $this->storage, log: new GeneratedDocumentLogger($objectResolver, new NullLogger())),
			new PlainLanguageRenditionService(
				$this->templates,
				new PlainRenditionAcceptanceGate(),
				new NullLogger()
			)
		);
	}//end service()

	/**
	 * Both renditions come out of one generation, and the plain one names the formal document.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-a-correction-takes-the-twin-with-it
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-acceptance-is-recorded
	 */
	public function testBothRenditionsComeFromOneGeneration(): void {
		$service = $this->service(['besluit' => 'afgewezen', 'bezwaartermijn' => '6 weken']);

		$result = $service->generateDocument(
			templateId: 'formal-besluit',
			dataRefs: [],
			options: [
				'format' => 'html',
				'userId' => 'anne',
				'filename' => 'besluit',
				'output' => ['mode' => 'files', 'targetPath' => 'DocuDesk/besluiten'],
			]
		);

		self::assertNotNull($result['plainRendition']);
		self::assertSame(42, $result['plainRendition']['fileId']);
		self::assertSame('plain-besluit', $result['plainRendition']['templateId']);

		// The plain letter names the formal document it explains. Somebody gets
		// two letters about one decision; without this they cannot be matched.
		self::assertSame($result['output']['path'], $result['plainRendition']['explains']);
		self::assertStringContainsString('gewone-taal', (string)$result['plainRendition']['path']);
	}//end testBothRenditionsComeFromOneGeneration()

	/**
	 * The plain rendition carries the term, the date it ends and where to object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-the-term-is-in-the-plain-rendition
	 */
	public function testThePlainRenditionCarriesTheTermItsEndAndWhereToObject(): void {
		$this->formalTemplate['plainLanguage']['requiredStatements'] = ['besluit', 'bezwaartermijn', 'termijnEinde', 'bezwaarAdres'];
		$service = $this->service(
			[
				'besluit' => 'afgewezen',
				'bezwaartermijn' => '6 weken',
				'termijnEinde' => '3 februari 2027',
				'bezwaarAdres' => 'Postbus 16200, 3500 CE Utrecht',
			],
			'Wij hebben uw aanvraag {{ besluit }}. Bent u het er niet mee eens? Dan heeft u {{ bezwaartermijn }}, tot en met {{ termijnEinde }}. Stuur uw bezwaar naar {{ bezwaarAdres }}.'
		);

		$result = $service->generateDocument(
			templateId: 'formal-besluit',
			dataRefs: [],
			options: [
				'format' => 'html',
				'userId' => 'anne',
				'filename' => 'besluit',
				'output' => ['mode' => 'files', 'targetPath' => 'DocuDesk/besluiten'],
			]
		);

		self::assertNotNull($result['plainRendition']);
		$plain = (string)($this->stored[$result['plainRendition']['name'] ?? basename((string)$result['plainRendition']['path'])] ?? '');
		self::assertStringContainsString('6 weken', $plain);
		self::assertStringContainsString('3 februari 2027', $plain);
		self::assertStringContainsString('Postbus 16200, 3500 CE Utrecht', $plain);
	}//end testThePlainRenditionCarriesTheTermItsEndAndWhereToObject()

	/**
	 * What went wrong rendering the plain letter is reported with the generation's warnings.
	 *
	 * @return void
	 */
	public function testThePlainRenditionsRenderWarningsAreReported(): void {
		$this->plainRenderWarnings = ['Unknown placeholder in the plain letter: {{ termijn }}'];
		$service = $this->service(['besluit' => 'afgewezen', 'bezwaartermijn' => '6 weken']);

		$result = $service->generateDocument(
			templateId: 'formal-besluit',
			dataRefs: [],
			options: [
				'format' => 'html',
				'userId' => 'anne',
				'filename' => 'besluit',
				'output' => ['mode' => 'files', 'targetPath' => 'DocuDesk/besluiten'],
			]
		);

		self::assertNotNull($result['plainRendition']);
		self::assertContains('Unknown placeholder in the plain letter: {{ termijn }}', $result['warnings']);
	}//end testThePlainRenditionsRenderWarningsAreReported()

	/**
	 * A template with no counterpart generates the formal rendition only.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#scenario-no-counterpart-no-invention
	 */
	public function testNoCounterpartGeneratesTheFormalRenditionOnly(): void {
		unset($this->formalTemplate['plainLanguage']);
		$service = $this->service([]);

		$result = $service->generateDocument(
			templateId: 'formal-besluit',
			dataRefs: [],
			options: ['format' => 'html', 'userId' => 'anne']
		);

		self::assertNull($result['plainRendition']);
	}//end testNoCounterpartGeneratesTheFormalRenditionOnly()

	/**
	 * An unresolved statement refuses the generation before anything is filed.
	 *
	 * @return void
	 */
	public function testARefusalFilesNeitherRendition(): void {
		$service = $this->service(['besluit' => 'afgewezen']);

		// 🔴 THIS IS THE ASSERTION THAT MATTERS. The refusal itself is asserted
		// in PlainLanguageRenditionServiceTest; what only this test can see is
		// that the formal letter never reached the folder.
		$this->storage->expects(self::never())->method('store');

		$this->expectException(PlainRenditionRefusedException::class);
		$this->expectExceptionMessage('bezwaartermijn');

		$service->generateDocument(
			templateId: 'formal-besluit',
			dataRefs: [],
			options: [
				'format' => 'html',
				'userId' => 'anne',
				'output' => ['mode' => 'files', 'targetPath' => 'DocuDesk/besluiten'],
			]
		);
	}//end testARefusalFilesNeitherRendition()

	/**
	 * The real SvgRasterizer's method, passing HTML through unchanged.
	 *
	 * @return \OCA\Filinq\Service\Charts\SvgRasterizer
	 */
	private function passThroughRasterizer(): \OCA\Filinq\Service\Charts\SvgRasterizer {
		$rasterizer = $this->createMock(\OCA\Filinq\Service\Charts\SvgRasterizer::class);
		$rasterizer->method('rasterizeInlineSvg')->willReturnCallback(
			static fn (string $html, string $format): array => ['html' => $html, 'warnings' => []]
		);
		return $rasterizer;
	}//end passThroughRasterizer()
}//end class
