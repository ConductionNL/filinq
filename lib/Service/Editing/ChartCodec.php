<?php

/**
 * Filinq ChartCodec
 *
 * Embeds a native DrawingML chart into an OOXML word-processing package.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use RuntimeException;

/**
 * A real chart, not a picture of one.
 *
 * This is the first thing in the editing surface that ADDS package parts rather
 * than rewriting one. Five things must agree or the document is corrupt, and a
 * corrupt `.docx` does not degrade — the suite refuses to open it at all:
 *
 *   1. `word/charts/chartN.xml`           the chart definition
 *   2. `[Content_Types].xml`              an Override declaring its content type
 *   3. `word/_rels/document.xml.rels`     a Relationship with a fresh rId
 *   4. `word/document.xml`                a `<w:drawing>` referencing that rId
 *   5. the rId in 3 and 4 must be THE SAME and must not collide with an existing one
 *
 * Because of (5) the relationship id is derived by scanning the existing rels for
 * the highest `rId<n>` and taking the next. Hard-coding one would work on a
 * freshly generated document and silently overwrite a real relationship — an
 * image, a hyperlink, a header — on a document that already had six.
 *
 * ## Values are cached, and there is no embedded workbook
 *
 * A chart may reference an embedded `.xlsx` so a user can click it and edit the
 * data. It may also carry its values inline in `<c:numCache>` / `<c:strCache>`,
 * which is what every suite actually renders from. This writes the caches only.
 *
 * The consequence is stated rather than hidden: the chart RENDERS correctly and is
 * selectable, resizable and styleable, but "Edit data" has no worksheet to open.
 * Minting a valid embedded workbook is a second package format inside this one, and
 * a subtly wrong one produces exactly the corrupt-file failure above.
 *
 * ## OOXML only
 *
 * An ODF chart is an embedded OBJECT — its own sub-directory with a `content.xml`,
 * plus a `META-INF/manifest.xml` entry, referenced by a `<draw:frame>`. That is a
 * different construction, not a translation of this one, and it is refused by name
 * rather than silently ignored.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 *
 * @spec openspec/specs/document-chart-embedding/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ChartCodec {

	/**
	 * Chart content type.
	 *
	 * @var string
	 */
	private const CHART_CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.drawingml.chart+xml';

	/**
	 * The paragraph that holds the chart drawing: docPr id, docPr name, relationship id.
	 *
	 * @var string
	 */
	private const DRAWING_PARAGRAPH = '<w:p><w:r><w:drawing>'
		. '<wp:inline distT="0" distB="0" distL="0" distR="0" '
		. 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing">'
		. '<wp:extent cx="5486400" cy="3200400"/><wp:effectExtent l="0" t="0" r="0" b="0"/>'
		. '<wp:docPr id="%d" name="%s"/>'
		. '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
		. '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart">'
		. '<c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" '
		. 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:id="%s"/>'
		. '</a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';

	/**
	 * Chart relationship type.
	 *
	 * @var string
	 */
	private const CHART_REL_TYPE = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart';

	/**
	 * Constructor.
	 *
	 * @param PackagePartIo $io The package part reader/writer.
	 * @param XmlBlockScanner $scanner The element-span scanner.
	 * @param ChartXmlBuilder $xml The chart part XML builder.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PackagePartIo $io = new PackagePartIo(),
		private readonly XmlBlockScanner $scanner = new XmlBlockScanner(),
		private readonly ChartXmlBuilder $xml = new ChartXmlBuilder(),
	) {
	}//end __construct()

	/**
	 * The chart types this codec can build.
	 *
	 * @return array<int, string> The type names.
	 *
	 * @spec openspec/specs/document-chart-embedding/spec.md
	 */
	public function types(): array {
		return array_keys(ChartXmlBuilder::TYPES);
	}//end types()

	/**
	 * Whether a chart can be embedded in this extension.
	 *
	 * @param string $extension The file extension.
	 *
	 * @return bool True when supported.
	 *
	 * @spec openspec/specs/document-chart-embedding/spec.md
	 */
	public function supports(string $extension): bool {
		return (strtolower($extension) === 'docx');
	}//end supports()

	/**
	 * Embed a chart, placing it after an anchored paragraph or at the end.
	 *
	 * @param string $packageBytes The raw package bytes.
	 * @param string $extension The file extension.
	 * @param array $chart The chart definition.
	 * @param string|null $afterAnchor The anchor to place it after, or null for the end.
	 *
	 * @return array{bytes: string, chartPart: string, relationshipId: string}
	 *
	 * @throws RuntimeException When the format or definition is invalid.
	 *
	 * @spec openspec/specs/document-chart-embedding/spec.md
	 */
	public function embedChart(
		string $packageBytes,
		string $extension,
		array $chart,
		?string $afterAnchor = null,
	): array {
		$this->requireDocx(extension: $extension);
		$chart = $this->validate(chart: $chart);

		$plan = $this->planEmbedding(packageBytes: $packageBytes, request: ['chart' => $chart, 'afterAnchor' => $afterAnchor]);
		$bytes = $this->writeEmbedding(packageBytes: $packageBytes, plan: ($plan + ['chartXml' => $this->xml->build(chart: $chart)]));

		return ['bytes' => $bytes, 'chartPart' => $plan['chartPart'], 'relationshipId' => $plan['relId']];
	}//end embedChart()

	/**
	 * Work out the part name, relationship id and the rewritten rels and document XML.
	 *
	 * @param string                                      $packageBytes The package bytes.
	 * @param array{chart: array, afterAnchor: string|null} $request      The validated chart definition and the anchor to place it after (null for
	 *                                                                    the end).
	 *
	 * @return array{chartPart: string, relId: string, relationships: string, drawing: string} The plan.
	 *
	 * @throws RuntimeException When the package or the anchor is unusable.
	 */
	private function planEmbedding(string $packageBytes, array $request): array {
		$documentXml = $this->io->readPart(packageBytes: $packageBytes, part: 'word/document.xml');
		$relsXml = $this->relationships(packageBytes: $packageBytes);

		$index = $this->nextChartIndex(packageBytes: $packageBytes);
		$relId = $this->nextRelationshipId(relsXml: $relsXml);
		$target = sprintf('charts/chart%d.xml', $index);

		return [
			'chartPart' => sprintf('word/charts/chart%d.xml', $index),
			'relId' => $relId,
			'relationships' => $this->withRelationship(xml: $relsXml, relId: $relId, target: $target),
			'drawing' => $this->withDrawing(xml: $documentXml, relId: $relId, title: $request['chart']['title'], afterAnchor: $request['afterAnchor']),
		];
	}//end planEmbedding()

	/**
	 * Write the four parts an embedded chart needs.
	 *
	 * Order matters only in that every write must land; each writePart returns
	 * new bytes, so they are threaded rather than applied to the original.
	 *
	 * @param string $packageBytes The package bytes.
	 * @param array  $plan         The embedding plan, with the chart part XML as `chartXml`.
	 *
	 * @return string The new package bytes.
	 */
	private function writeEmbedding(string $packageBytes, array $plan): string {
		$bytes = $this->io->writePart(packageBytes: $packageBytes, part: $plan['chartPart'], xml: $plan['chartXml']);
		$bytes = $this->withChartContentType(packageBytes: $bytes, chartPart: $plan['chartPart']);
		$bytes = $this->io->writePart(packageBytes: $bytes, part: 'word/_rels/document.xml.rels', xml: $plan['relationships']);

		return $this->io->writePart(packageBytes: $bytes, part: 'word/document.xml', xml: $plan['drawing']);
	}//end writeEmbedding()

	/**
	 * Refuse any package that is not a .docx.
	 *
	 * @param string $extension The file extension.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the format is not .docx.
	 */
	private function requireDocx(string $extension): void {
		if ($this->supports(extension: $extension) === true) {
			return;
		}

		throw new RuntimeException(
			sprintf(
				'Charts can only be embedded in .docx files, not "%s". An ODF chart is an embedded object '
				. 'with its own manifest entry, which is a different construction and is not implemented.',
				$extension
			)
		);
	}//end requireDocx()

	/**
	 * Declare the chart part's content type in `[Content_Types].xml`.
	 *
	 * @param string $packageBytes The package bytes.
	 * @param string $chartPart The chart part, such as `word/charts/chart1.xml`.
	 *
	 * @return string The new package bytes.
	 */
	private function withChartContentType(string $packageBytes, string $chartPart): string {
		$types = $this->io->readPart(packageBytes: $packageBytes, part: '[Content_Types].xml');

		return $this->io->writePart(
			packageBytes: $packageBytes,
			part: '[Content_Types].xml',
			xml: $this->withContentTypeOverride(xml: $types, partName: '/' . $chartPart)
		);
	}//end withChartContentType()

	/**
	 * Validate and normalise a chart definition.
	 *
	 * The caller is a language model, so every constraint is checked and named.
	 * A series shorter than the category list is the interesting case: silently
	 * padding it would draw a chart the caller did not describe, and silently
	 * truncating the categories would drop data.
	 *
	 * @param array $chart The chart definition.
	 *
	 * @return array{type: string, title: string, categories: array<int, string>, series: array<int, array{name: string, values: array<int, float>}>}
	 *
	 * @throws RuntimeException When the definition is unusable.
	 */
	private function validate(array $chart): array {
		$type = $this->validatedType(chart: $chart);
		$categories = $this->nonEmptyList(value: $chart['categories'] ?? [], message: 'A chart needs at least one category.');
		$rawSeries = $this->nonEmptyList(value: $chart['series'] ?? [], message: 'A chart needs at least one series.');
		if ($type === 'pie' && count($rawSeries) > 1) {
			throw new RuntimeException('A pie chart can only show one series.');
		}

		$series = $this->validatedSeries(rawSeries: $rawSeries, categoryCount: count($categories));

		return [
			'type' => $type,
			'title' => (string)($chart['title'] ?? ''),
			'categories' => array_map(static fn ($category): string => (string)$category, $categories),
			'series' => $series,
		];
	}//end validate()

	/**
	 * The chart type, lower-cased, when this codec can build it.
	 *
	 * @param array $chart The chart definition.
	 *
	 * @return string The type.
	 *
	 * @throws RuntimeException When the type is missing or unknown.
	 */
	private function validatedType(array $chart): string {
		$type = strtolower((string)($chart['type'] ?? ''));
		if (isset(ChartXmlBuilder::TYPES[$type]) === false) {
			throw new RuntimeException(
				sprintf('Unknown chart type "%s". Supported: %s.', $type, implode(', ', array_keys(ChartXmlBuilder::TYPES)))
			);
		}

		return $type;
	}//end validatedType()

	/**
	 * A value as a list, refused when it is empty.
	 *
	 * @param mixed $value The raw value; a scalar becomes a one-entry list.
	 * @param string $message The refusal for an empty list.
	 *
	 * @return array<int, mixed> The list.
	 *
	 * @throws RuntimeException When the list is empty.
	 */
	private function nonEmptyList(mixed $value, string $message): array {
		$list = array_values((array)$value);
		if ($list === []) {
			throw new RuntimeException($message);
		}

		return $list;
	}//end nonEmptyList()

	/**
	 * Every series with its name and float values, each carrying one value per category.
	 *
	 * @param array<int, mixed> $rawSeries The raw series.
	 * @param int $categoryCount The number of categories.
	 *
	 * @return array<int, array{name: string, values: array<int, float>}> The series.
	 *
	 * @throws RuntimeException When a series has a different number of values.
	 */
	private function validatedSeries(array $rawSeries, int $categoryCount): array {
		$series = [];
		foreach ($rawSeries as $position => $entry) {
			$series[] = $this->validatedEntry(entry: (array)$entry, slot: ['position' => (int)$position, 'categoryCount' => $categoryCount]);
		}

		return $series;
	}//end validatedSeries()

	/**
	 * Validate one raw series entry against the number of categories.
	 *
	 * @param array<string, mixed>                        $entry The raw series entry.
	 * @param array{position: int, categoryCount: int}   $slot  Its zero-based position and the number of categories.
	 *
	 * @return array{name: string, values: array<int, float>} The series.
	 *
	 * @throws RuntimeException When the series has a different number of values.
	 */
	private function validatedEntry(array $entry, array $slot): array {
		$values   = array_values((array)($entry['values'] ?? []));
		$position = $slot['position'];
		if (count($values) !== $slot['categoryCount']) {
			throw $this->valueCountMismatch(position: $position, counts: ['got' => count($values), 'expected' => $slot['categoryCount']]);
		}

		return [
			'name' => (string)($entry['name'] ?? sprintf('Series %d', ($position + 1))),
			'values' => array_map(static fn ($value): float => (float)$value, $values),
		];
	}//end validatedEntry()

	/**
	 * The refusal for a series whose value count differs from the category count.
	 *
	 * @param int                            $position The series' zero-based position.
	 * @param array{got: int, expected: int} $counts   The number of values it carries and the number of categories.
	 *
	 * @return RuntimeException The refusal.
	 */
	private function valueCountMismatch(int $position, array $counts): RuntimeException {
		return new RuntimeException(
			sprintf(
				'Series %d has %d value(s) but there are %d categories. '
				. 'Every series must carry exactly one value per category.',
				($position + 1),
				$counts['got'],
				$counts['expected']
			)
		);
	}//end valueCountMismatch()

	/**
	 * Read the document relationships, or a minimal set when absent.
	 *
	 * @param string $packageBytes The package bytes.
	 *
	 * @return string The relationships XML.
	 */
	private function relationships(string $packageBytes): string {
		$part = 'word/_rels/document.xml.rels';
		if ($this->io->hasPart(packageBytes: $packageBytes, part: $part) === true) {
			return $this->io->readPart(packageBytes: $packageBytes, part: $part);
		}

		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '</Relationships>';
	}//end relationships()

	/**
	 * Pick a relationship id that is not already taken.
	 *
	 * Scanned rather than hard-coded. A fixed `rId1` works on a freshly generated
	 * document and silently REPLACES a real relationship — an image, a hyperlink,
	 * a header — on one that already has several.
	 *
	 * @param string $relsXml The relationships XML.
	 *
	 * @return string The new relationship id.
	 */
	private function nextRelationshipId(string $relsXml): string {
		preg_match_all('#Id="rId(\d+)"#', $relsXml, $matches);

		$highest = 0;
		foreach ($matches[1] as $value) {
			$highest = max($highest, (int)$value);
		}

		return 'rId' . ($highest + 1);
	}//end nextRelationshipId()

	/**
	 * Pick a chart part index that is not already taken.
	 *
	 * @param string $packageBytes The package bytes.
	 *
	 * @return int The next index.
	 */
	private function nextChartIndex(string $packageBytes): int {
		$index = 1;
		$exists = $this->io->hasPart(
			packageBytes: $packageBytes,
			part: sprintf('word/charts/chart%d.xml', $index)
		);

		while ($exists === true) {
			$index++;
			$exists = $this->io->hasPart(
				packageBytes: $packageBytes,
				part: sprintf('word/charts/chart%d.xml', $index)
			);
		}

		return $index;
	}//end nextChartIndex()

	/**
	 * Add the chart's content-type override.
	 *
	 * Without this the suite does not know what the part is and refuses the whole
	 * document — a missing Override is not a degraded chart, it is a corrupt file.
	 *
	 * @param string $xml The content types XML.
	 * @param string $partName The part name, with a leading slash.
	 *
	 * @return string The rewritten XML.
	 *
	 * @throws RuntimeException When the Types element cannot be found.
	 */
	private function withContentTypeOverride(string $xml, string $partName): string {
		$override = sprintf('<Override PartName="%s" ContentType="%s"/>', $partName, self::CHART_CONTENT_TYPE);

		if (str_contains($xml, '</Types>') === false) {
			throw new RuntimeException('[Content_Types].xml has no closing Types element; the package may be corrupt.');
		}

		return str_replace('</Types>', $override . '</Types>', $xml);
	}//end withContentTypeOverride()

	/**
	 * Add the chart relationship.
	 *
	 * @param string $xml The relationships XML.
	 * @param string $relId The relationship id.
	 * @param string $target The relationship target, relative to `word/`.
	 *
	 * @return string The rewritten XML.
	 *
	 * @throws RuntimeException When the Relationships element cannot be found.
	 */
	private function withRelationship(string $xml, string $relId, string $target): string {
		$relationship = sprintf(
			'<Relationship Id="%s" Type="%s" Target="%s"/>',
			$relId,
			self::CHART_REL_TYPE,
			$target
		);

		if (str_contains($xml, '</Relationships>') === false) {
			throw new RuntimeException('document.xml.rels has no closing Relationships element.');
		}

		return str_replace('</Relationships>', $relationship . '</Relationships>', $xml);
	}//end withRelationship()

	/**
	 * Insert the drawing paragraph into the body.
	 *
	 * @param string $xml The document XML.
	 * @param string $relId The chart relationship id.
	 * @param string $title The chart title, used as the drawing's name.
	 * @param string|null $afterAnchor The anchor to place it after, or null for the end.
	 *
	 * @return string The rewritten XML.
	 *
	 * @throws RuntimeException When the anchor does not resolve or the body cannot be found.
	 */
	private function withDrawing(string $xml, string $relId, string $title, ?string $afterAnchor): string {
		$paragraph = $this->buildDrawingParagraph(relId: $relId, title: $title);

		if ($afterAnchor === null || trim($afterAnchor) === '') {
			return $this->appendToBody(xml: $xml, paragraph: $paragraph);
		}

		$span = $this->spanForAnchor(xml: $xml, anchor: $afterAnchor);

		return substr_replace($xml, substr($xml, $span[0], $span[1]) . $paragraph, $span[0], $span[1]);
	}//end withDrawing()

	/**
	 * Put a paragraph at the end of the body, before the section properties.
	 *
	 * A sectPr must be the LAST child of the body, and a paragraph after it is invalid.
	 *
	 * @param string $xml       The document XML.
	 * @param string $paragraph The paragraph markup.
	 *
	 * @return string The rewritten XML.
	 *
	 * @throws RuntimeException When the body cannot be found.
	 */
	private function appendToBody(string $xml, string $paragraph): string {
		if (str_contains($xml, '</w:body>') === false) {
			throw new RuntimeException('word/document.xml has no closing body element.');
		}

		if (preg_match('#<w:sectPr[\s>]#', $xml) === 1) {
			return (string)preg_replace('#(<w:sectPr[\s>])#', $paragraph . '$1', $xml, 1);
		}

		return str_replace('</w:body>', $paragraph . '</w:body>', $xml);
	}//end appendToBody()

	/**
	 * The offset and length of the first paragraph carrying an anchor.
	 *
	 * @param string $xml    The document XML.
	 * @param string $anchor The anchor to find.
	 *
	 * @return array{0: int, 1: int} The span.
	 *
	 * @throws RuntimeException When no paragraph carries the anchor.
	 */
	private function spanForAnchor(string $xml, string $anchor): array {
		foreach ($this->scanner->spans(xml: $xml, tag: 'w:p') as $span) {
			if ($this->anchorOf(markup: substr($xml, $span[0], $span[1])) === $anchor) {
				return $span;
			}
		}

		throw new RuntimeException(
			sprintf(
				'Anchor "%s" does not match any paragraph in this document. Anchors are derived from '
				. 'paragraph content, so re-read the document and use a current anchor.',
				$anchor
			)
		);
	}//end spanForAnchor()

	/**
	 * Compute a paragraph's anchor, matching PackageCodec's scheme.
	 *
	 * Ordinals are not reproduced here: this resolves a single anchor for
	 * placement, and a duplicate-text paragraph resolves to its first occurrence,
	 * which is the same paragraph a reader would point at.
	 *
	 * @param string $markup The paragraph markup.
	 *
	 * @return string The anchor.
	 */
	private function anchorOf(string $markup): string {
		preg_match_all('#<w:t(?:\s[^>]*)?>(.*?)</w:t>#s', $markup, $matches);
		$text = html_entity_decode(implode('', $matches[1]), (ENT_QUOTES | ENT_XML1), 'UTF-8');

		return sprintf('b%s-1', substr(sha1($text), 0, 8));
	}//end anchorOf()

	/**
	 * Build the paragraph holding the drawing.
	 *
	 * @param string $relId The chart relationship id.
	 * @param string $title The chart title.
	 *
	 * @return string The paragraph XML.
	 */
	private function buildDrawingParagraph(string $relId, string $title): string {
		$name = $title;
		if ($name === '') {
			$name = 'Chart';
		}

		return sprintf(
			self::DRAWING_PARAGRAPH,
			(int)filter_var($relId, FILTER_SANITIZE_NUMBER_INT),
			$this->escape(value: $name),
			$relId
		);
	}//end buildDrawingParagraph()

	/**
	 * XML-escape a value.
	 *
	 * @param string $value The value.
	 *
	 * @return string The escaped value.
	 */
	private function escape(string $value): string {
		return htmlspecialchars($value, (ENT_QUOTES | ENT_XML1), 'UTF-8');
	}//end escape()
}//end class
