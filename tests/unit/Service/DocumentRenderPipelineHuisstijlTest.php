<?php

/**
 * Unit tests for the organisation's default huisstijl in DocumentRenderPipeline.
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
 * @spec openspec/changes/archive/2026-11-28-multi-tenant-hardening/tasks.md#task-3.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\SvgRasterizer;
use OCA\Filinq\Service\Charts\TableCellFormatter;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\DocumentRenderPipeline;
use OCA\Filinq\Service\EffectiveSettings;
use OCA\Filinq\Service\HuisstijlProfileMapper;
use OCA\Filinq\Service\PdfService;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\Support\HuisstijlReader;
use OCA\Filinq\Service\Support\PdfRendering;
use OCA\Filinq\Service\TemplateRenderer;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * REQ-DDMTH-004: a document generated without a named huisstijl uses its organisation's default.
 */
#[CoversClass(DocumentRenderPipeline::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(TemplateRenderer::class)]
#[UsesClass(PdfRendering::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(CartesianFrame::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartLegendRenderer::class)]
#[UsesClass(ChartSvgRenderer::class)]
#[UsesClass(PieChartRenderer::class)]
#[UsesClass(TableCellFormatter::class)]
#[UsesClass(TableHtmlRenderer::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(HuisstijlProfileMapper::class)]
#[UsesClass(HuisstijlReader::class)]
class DocumentRenderPipelineHuisstijlTest extends TestCase {
	/**
	 * The pipeline over a store holding Demostad's huisstijl, with the given default.
	 *
	 * @param string|null $default The organisation's default huisstijl.
	 * @param array<int, string> $asked Receives the huisstijl ids looked up.
	 * @param array<int, mixed>|\Throwable $visible The huisstijl objects of the active organisation, or the failure reading them.
	 *
	 * @return DocumentRenderPipeline
	 */
	private function pipeline(?string $default, array &$asked, array|\Throwable $visible = []): DocumentRenderPipeline {
		$objects = $this->createMock(ObjectService::class);
		$searched = $objects->method('searchObjectsBySlug')->with('filinq', 'huisstijl', []);
		if ($visible instanceof \Throwable) {
			$searched->willThrowException($visible);
		} else {
			$searched->willReturn($visible);
		}

		$objects->method('find')->willReturnCallback(
			function (...$args) use (&$asked): ?array {
				$asked[] = (string)($args['id'] ?? $args[0]);
				return ['id' => 'hs-demostad', 'primaryColor' => '#004b87'];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);
		$effective = $this->createMock(EffectiveSettings::class);
		$effective->method('defaultHuisstijl')->willReturn($default);

		return new DocumentRenderPipeline(
			new PdfRendering(renderer: new TemplateRenderer(new NullLogger(), new ChartSvgRenderer(), new TableHtmlRenderer()), pdf: $this->createMock(PdfService::class)),
			new DocumentObjectServiceResolver($container, $apps),
			new NullLogger(),
			$this->createMock(SvgRasterizer::class),
			null,
			null,
			$effective
		);
	}//end pipeline()

	/**
	 * Without a named huisstijl the organisation's default is loaded; a named one wins.
	 *
	 * @return void
	 */
	public function testTheOrganisationsDefaultIsUsedWhenNoneIsNamed(): void {
		$asked = [];
		$this->assertSame(['id' => 'hs-demostad', 'primaryColor' => '#004b87'], $this->pipeline(default: 'hs-demostad', asked: $asked)->loadHuisstijl(null));
		$this->pipeline(default: 'hs-demostad', asked: $asked)->loadHuisstijl('hs-named');

		$this->assertSame(['hs-demostad', 'hs-named'], $asked);
	}//end testTheOrganisationsDefaultIsUsedWhenNoneIsNamed()

	/**
	 * Without a default, no huisstijl is loaded.
	 *
	 * @return void
	 */
	public function testWithoutADefaultNoHuisstijlIsLoaded(): void {
		$asked = [];

		$this->assertNull($this->pipeline(default: null, asked: $asked)->loadHuisstijl(''));
		$this->assertSame([], $asked);
	}//end testWithoutADefaultNoHuisstijlIsLoaded()

	/**
	 * Without a default, the organisation's only huisstijl is used.
	 *
	 * @return void
	 */
	public function testWithoutADefaultTheOrganisationsOnlyHuisstijlIsUsed(): void {
		$asked = [];
		$only = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'hs-only', 'primaryColor' => '#00785a'];
			}
		};

		$this->assertSame(['id' => 'hs-only', 'primaryColor' => '#00785a'], $this->pipeline(default: null, asked: $asked, visible: [$only])->loadHuisstijl(null));
		$this->assertSame([], $asked);
	}//end testWithoutADefaultTheOrganisationsOnlyHuisstijlIsUsed()

	/**
	 * Two huisstijl objects without a default, or an unreadable store, give neutral styling.
	 *
	 * @return void
	 */
	public function testSeveralOrNoReadableHuisstijlGiveNeutralStyling(): void {
		$asked = [];

		$this->assertNull($this->pipeline(default: null, asked: $asked, visible: [['id' => 'a'], ['id' => 'b']])->loadHuisstijl(null));
		$this->assertNull($this->pipeline(default: null, asked: $asked, visible: new \RuntimeException('down'))->loadHuisstijl(null));
		$this->assertSame([], $asked);
	}//end testSeveralOrNoReadableHuisstijlGiveNeutralStyling()

	/**
	 * A pipeline whose named-huisstijl lookup answers through $find.
	 *
	 * @param callable $find What find() does.
	 *
	 * @return DocumentRenderPipeline
	 */
	private function pipelineFinding(callable $find): DocumentRenderPipeline {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('find')->willReturnCallback($find);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['openregister']);

		return new DocumentRenderPipeline(
			new PdfRendering(renderer: new TemplateRenderer(new NullLogger(), new ChartSvgRenderer(), new TableHtmlRenderer()), pdf: $this->createMock(PdfService::class)),
			new DocumentObjectServiceResolver($container, $apps),
			new NullLogger(),
			$this->createMock(SvgRasterizer::class)
		);
	}//end pipelineFinding()

	/**
	 * A named huisstijl that is not found, or whose lookup fails, gives none.
	 *
	 * @return void
	 */
	public function testANamedHuisstijlThatIsMissingOrUnreadableGivesNone(): void {
		$this->assertNull($this->pipelineFinding(static fn (): ?array => null)->loadHuisstijl('hs-gone'));
		$this->assertNull(
			$this->pipelineFinding(
				static function (): never {
					throw new \Exception('register down');
				}
			)->loadHuisstijl('hs-1')
		);
	}//end testANamedHuisstijlThatIsMissingOrUnreadableGivesNone()

	/**
	 * The organisation's only huisstijl object, when it is empty, gives neutral styling.
	 *
	 * @return void
	 */
	public function testASoleEmptyHuisstijlGivesNeutralStyling(): void {
		$asked = [];

		$this->assertNull($this->pipeline(default: null, asked: $asked, visible: [[]])->loadHuisstijl(null));
	}//end testASoleEmptyHuisstijlGivesNeutralStyling()

	/**
	 * The huisstijl's margins become the PDF margins.
	 *
	 * @return void
	 */
	public function testTheHuisstijlMarginsBecomeThePdfMargins(): void {
		$options = $this->pipelineFinding(static fn (): ?array => null)->buildPdfOptions(
			template: ['format' => 'A5'],
			huisstijl: ['defaultMargins' => ['top' => 25]],
			options: []
		);

		$this->assertSame(['top' => 25], $options['margin']);
		$this->assertSame('A5', $options['format']);
	}//end testTheHuisstijlMarginsBecomeThePdfMargins()

	/**
	 * The house style's header and footer wrap the body and can read the house style itself.
	 *
	 * @return void
	 */
	public function testTheHeaderAndFooterReadTheHuisstijl(): void {
		$rendered = $this->pipelineFinding(static fn (): ?array => null)->renderWithHuisstijl(
			templateContent: '<p>{{ name }}</p>',
			data: ['name' => 'Jan'],
			huisstijl: ['headerHtml' => '<h1>{{ huisstijl.primaryColor }}</h1>', 'footerHtml' => '<i>{{ huisstijl.primaryColor }}</i>', 'primaryColor' => '#004b87']
		);

		$this->assertSame('<h1>#004b87</h1><p>Jan</p><i>#004b87</i>', $rendered['html']);
	}//end testTheHeaderAndFooterReadTheHuisstijl()

	/**
	 * The same template content carries each organisation's own branding and none of the other's.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/multi-tenant-hardening/spec.md
	 */
	public function testTheSameTemplateCarriesEachOrganisationsOwnBranding(): void {
		$pipeline = $this->pipelineFinding(static fn (): ?array => null);
		$template = '<p>{{ name }}</p>';
		$frame    = '<h1 style="color:{{ huisstijl.primaryColor }}">{{ huisstijl.name }}</h1>';
		$blue     = ['name' => 'Demostad blauw', 'primaryColor' => '#004b87', 'headerHtml' => $frame];
		$green    = ['name' => 'Rivierstad groen', 'primaryColor' => '#1b7f3b', 'headerHtml' => $frame];

		$fromA = $pipeline->renderWithHuisstijl(templateContent: $template, data: ['name' => 'Jan'], huisstijl: $blue)['html'];
		$fromB = $pipeline->renderWithHuisstijl(templateContent: $template, data: ['name' => 'Jan'], huisstijl: $green)['html'];

		$this->assertSame('<h1 style="color:#004b87">Demostad blauw</h1><p>Jan</p>', $fromA);
		$this->assertSame('<h1 style="color:#1b7f3b">Rivierstad groen</h1><p>Jan</p>', $fromB);
		$this->assertStringNotContainsString('Rivierstad', $fromA);
		$this->assertStringNotContainsString('Demostad', $fromB);

	}//end testTheSameTemplateCarriesEachOrganisationsOwnBranding()
}//end class
