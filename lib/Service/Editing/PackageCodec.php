<?php

/**
 * Package Codec
 *
 * Reads and edits ODF/OOXML word-processing packages in place: it locates the
 * paragraph elements inside the single body part, exposes them as anchored
 * blocks, and applies edits by rewriting only the byte range of a targeted
 * paragraph. Every other byte of the part -- and every other entry of the ZIP
 * package -- is left untouched.
 *
 * This is deliberately NOT a parse-to-model-and-re-serialise codec. A general
 * document library round-trips through its own object model and silently drops
 * comments, tracked changes, headers, styles and embedded objects. Those losses
 * are invisible in a diff of the visible text, which is exactly why they are
 * made structurally impossible here rather than guarded by a test.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Editing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-05-document-editing-tools/tasks.md#task-2-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use RuntimeException;

/**
 * Byte-surgical reader/editor for ODF and OOXML word-processing packages.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) WMC 52 at threshold 50 on
 * 2026-10-30. Reading and editing both
 * package families goes through one codec so an edit cannot reach a part the
 * reader did not see; each check of an edit is its own small method.
 */
class PackageCodec {

	/**
	 * OOXML word-processing package (`.docx`).
	 *
	 * @var string
	 */
	public const FORMAT_OOXML = 'ooxml';

	/**
	 * ODF text package (`.odt`).
	 *
	 * @var string
	 */
	public const FORMAT_ODF = 'odf';

	/**
	 * Supported extensions mapped to their package family, body part and
	 * paragraph element name.
	 *
	 * Spreadsheets and presentations are deliberately absent: their block model
	 * is a cell/slide, not a paragraph, and giving them a paragraph anchor would
	 * produce anchors that resolve to nothing. They are specified separately in
	 * `multi-format-editing-tools`.
	 *
	 * @var array<string, array{format: string, part: string, tag: string, blockTags: array<int, string>}>
	 */
	private const PACKAGES = [
		'docx' => [
			'format' => self::FORMAT_OOXML,
			'part' => 'word/document.xml',
			'tag' => 'w:p',
			'blockTags' => ['w:p'],
		],
		'odt' => [
			'format' => self::FORMAT_ODF,
			'part' => 'content.xml',
			'tag' => 'text:p',
			// 🔴 `text:h` too. ODF writes a heading as its OWN element, not as
			// a styled paragraph, so scanning `text:p` alone made every heading
			// in an .odt invisible to readDocument — and an anchor an agent
			// could never resolve for text plainly on the page.
			'blockTags' => ['text:p', 'text:h'],
		],
	];

	/**
	 * Edit action: replace the anchored paragraph's visible text.
	 *
	 * @var string
	 */
	public const ACTION_REPLACE = 'replace';

	/**
	 * Edit action: insert a new paragraph after the anchored one, inheriting its markup.
	 *
	 * @var string
	 */
	public const ACTION_INSERT_AFTER = 'insertAfter';

	/**
	 * Edit action: remove the anchored paragraph.
	 *
	 * @var string
	 */
	public const ACTION_DELETE = 'delete';

	/**
	 * Edit action: change the anchored paragraph's style or layout, not its text.
	 *
	 * Separate from `replace` on purpose. Restyling and rewording are different
	 * intentions, and folding them together would mean a caller that wanted bold
	 * had to resend the text — which, when the caller is a language model, is an
	 * invitation to paraphrase the paragraph while "only" making it bold.
	 *
	 * @var string
	 */
	public const ACTION_STYLE = 'style';

	/**
	 * Every action this codec understands.
	 *
	 * @var array<int, string>
	 */
	public const ACTIONS = [
		self::ACTION_REPLACE,
		self::ACTION_INSERT_AFTER,
		self::ACTION_DELETE,
		self::ACTION_STYLE,
	];

	/**
	 * Constructor.
	 *
	 * @param XmlBlockScanner $scanner The element-span scanner.
	 * @param BlockStyleCodec $styles The paragraph style/layout codec.
	 * @param PackagePartIo $io The package part reader/writer.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly XmlBlockScanner $scanner = new XmlBlockScanner(),
		private readonly BlockStyleCodec $styles = new BlockStyleCodec(),
		private readonly PackagePartIo $io = new PackagePartIo(),
	) {

	}//end __construct()

	/**
	 * Whether this codec can address the given file extension.
	 *
	 * @param string $extension The file extension, without a leading dot, any case.
	 *
	 * @return bool True when the extension names a supported package.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-editing-session-availability-is-probed-never-inferred
	 */
	public function supports(string $extension): bool {
		return isset(self::PACKAGES[strtolower($extension)]);
	}//end supports()

	/**
	 * Every extension this codec can address.
	 *
	 * @return array<int, string> The supported extensions.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-editing-session-availability-is-probed-never-inferred
	 */
	public function supportedExtensions(): array {
		return array_keys(self::PACKAGES);
	}//end supportedExtensions()

	/**
	 * Read the anchored blocks of a package.
	 *
	 * Anchors are derived from block CONTENT, not from position: a human
	 * inserting a paragraph shifts every index, and an index-addressed edit
	 * would then land in the wrong place with no error. They are recomputed on
	 * every read, so an anchor is only valid for as long as the block's text is
	 * unchanged -- which is the property that makes a stale edit fail loudly.
	 *
	 * @param string $packageBytes The raw package bytes.
	 * @param string $extension The file extension, without a leading dot.
	 *
	 * @return array{format: string, blocks: array<int, array{anchor: string, text: string}>}
	 *
	 * @throws RuntimeException When the extension is unsupported or the package is unreadable.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-edits-address-stable-anchors-never-positional-indexes
	 */
	public function readBlocks(string $packageBytes, string $extension): array {
		$package = $this->packageFor(extension: $extension);
		$xml = $this->io->readPart(packageBytes: $packageBytes, part: $package['part']);

		$blocks = [];
		foreach ($this->scanner->spansForTags(xml:$xml, tags: $package['blockTags']) as $span) {
			$markup = substr($xml, $span[0], $span[1]);
			$blocks[] = $this->extractText(markup: $markup, format: $package['format']);
		}

		return [
			'format' => $package['format'],
			'blocks' => $this->anchor(texts: $blocks),
		];

	}//end readBlocks()

	/**
	 * Apply anchored edits and return the new package bytes.
	 *
	 * Edits are applied from the LAST matched span backwards, so the byte
	 * offsets of the spans still to be edited are never invalidated by an
	 * earlier rewrite.
	 *
	 * @param string $packageBytes The raw package bytes.
	 * @param string $extension The file extension, without a leading dot.
	 * @param array<int, array<string, mixed>> $edits The edits to apply, each
	 *                                                `{anchor, action?, text?}`. Loosely typed because they arrive as
	 *                                                decoded JSON from a model; `resolveEdits()` validates them.
	 *
	 * @return array{bytes: string, applied: array<int, string>}
	 *
	 * @throws RuntimeException When an anchor does not resolve, an action is unknown,
	 *                          or the package cannot be rewritten.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
	 */
	public function applyEdits(string $packageBytes, string $extension, array $edits): array {
		if ($edits === []) {
			throw new RuntimeException('At least one edit is required.');
		}

		$package = $this->packageFor(extension: $extension);
		$xml = $this->io->readPart(packageBytes: $packageBytes, part: $package['part']);
		$spans = $this->scanner->spansForTags(xml: $xml, tags: $package['blockTags']);
		$resolved = $this->resolveEdits(
			edits: $edits,
			anchors: $this->anchorsOf(xml: $xml, block: ['spans' => $spans, 'format' => $package['format']])
		);

		// Descending by span index: rewriting a later span cannot move an earlier one.
		usort($resolved, static fn (array $a, array $b): int => ($b['index'] <=> $a['index']));

		$rewritten = $this->rewriteAll(xml: $xml, plan: ['spans' => $spans, 'resolved' => $resolved, 'format' => $package['format']]);

		return [
			'bytes' => $this->io->writePart(
				packageBytes: $packageBytes,
				part: $package['part'],
				xml: $rewritten['xml']
			),
			'applied' => array_reverse($rewritten['applied']),
		];

	}//end applyEdits()

	/**
	 * The anchors of the blocks in document order.
	 *
	 * @param string                                                  $xml   The part markup.
	 * @param array{spans: array<int, array<int, int>>, format: string} $block The block spans, as offset and length, and the package format.
	 *
	 * @return array<int, string> The anchors.
	 */
	private function anchorsOf(string $xml, array $block): array {
		$texts = [];
		foreach ($block['spans'] as $span) {
			$texts[] = $this->extractText(markup: substr($xml, $span[0], $span[1]), format: $block['format']);
		}

		return array_column($this->anchor(texts: $texts), 'anchor');
	}//end anchorsOf()

	/**
	 * Rewrite the resolved spans one after another, in the order given.
	 *
	 * @param string                                                                                         $xml  The part markup.
	 * @param array{spans: array<int, array<int, int>>, resolved: array<int, array<string, mixed>>, format: string} $plan The block spans, the
	 *                                                                                                                    resolved edits (descending
	 *                                                                                                                    by index) and the package
	 *                                                                                                                    format.
	 *
	 * @return array{xml: string, applied: array<int, string>} The new markup and the applied anchors.
	 */
	private function rewriteAll(string $xml, array $plan): array {
		$applied = [];
		foreach ($plan['resolved'] as $edit) {
			$xml = $this->rewriteSpan(xml: $xml, span: $plan['spans'][$edit['index']], edit: $edit, format: $plan['format']);
			$applied[] = $edit['anchor'];
		}

		return ['xml' => $xml, 'applied' => $applied];
	}//end rewriteAll()

	/**
	 * Resolve every edit's anchor to a block index, failing on the first miss.
	 *
	 * Failing the WHOLE edit set on one unresolvable anchor is deliberate: a
	 * partially applied edit set leaves a document in a state neither the user
	 * nor the agent asked for, and no caller can tell which half landed.
	 *
	 * The declared shape is deliberately loose: these arrive as decoded JSON from
	 * a language model, so `anchor` and `action` may be absent, and this method
	 * is the thing that finds out. Typing them as present would make the checks
	 * below look redundant to a static analyser and invite their removal.
	 *
	 * @param array<int, array<string, mixed>> $edits The requested edits.
	 * @param array<int, string> $anchors The anchors of the current blocks, in document order.
	 *
	 * @return array<int, array{index: int, anchor: string, action: string, text: string, style: array<string, mixed>}>
	 *
	 * @throws RuntimeException When an anchor is unknown or an action is not supported.
	 */
	private function resolveEdits(array $edits, array $anchors): array {
		$byAnchor = array_flip($anchors);
		$resolved = [];

		foreach ($edits as $position => $edit) {
			$number = ((int)$position + 1);
			$edit['action'] = $this->actionOf(edit: $edit, number: $number);

			$anchor = $this->knownAnchor(edit: $edit, known: ['byAnchor' => $byAnchor, 'number' => $number]);

			$resolved[] = [
				'index' => (int)$byAnchor[$anchor],
				'anchor' => $anchor,
				'action' => $edit['action'],
				'text' => $this->textOf(edit: $edit, number: $number),
				'style' => $this->styleOf(edit: $edit, number: $number),
			];
		}//end foreach

		return $resolved;
	}//end resolveEdits()

	/**
	 * The edit's anchor, refused when no block carries it.
	 *
	 * @param array<string, mixed>                       $edit  The requested edit.
	 * @param array{byAnchor: array<string, int>, number: int} $known The block indexes keyed by anchor, and the edit's place in the set (from 1).
	 *
	 * @return string The anchor.
	 *
	 * @throws RuntimeException When no block has this anchor.
	 */
	private function knownAnchor(array $edit, array $known): string {
		$anchor = (string)($edit['anchor'] ?? '');
		if (isset($known['byAnchor'][$anchor]) === true) {
			return $anchor;
		}

		throw new RuntimeException(
			sprintf(
				'Edit %d: anchor "%s" does not match any block in this document. '
				. 'Anchors are derived from block content, so re-read the document and use current anchors.',
				$known['number'],
				$anchor
			)
		);
	}//end knownAnchor()

	/**
	 * The edit's action, `replace` when it names none.
	 *
	 * @param array<string, mixed> $edit   The requested edit.
	 * @param int                  $number The edit's place in the set, from 1.
	 *
	 * @return string The action.
	 *
	 * @throws RuntimeException When the action is not supported.
	 */
	private function actionOf(array $edit, int $number): string {
		$action = (string)($edit['action'] ?? self::ACTION_REPLACE);
		if (in_array($action, self::ACTIONS, true) === false) {
			throw new RuntimeException(
				sprintf('Edit %d: unknown action "%s".', $number, $action)
			);
		}

		return $action;

	}//end actionOf()

	/**
	 * The edit's text, which every action but delete and style needs.
	 *
	 * @param array<string, mixed> $edit   The requested edit, with its resolved action.
	 * @param int                  $number The edit's place in the set, from 1.
	 *
	 * @return string The text.
	 *
	 * @throws RuntimeException When an action that writes text has none.
	 */
	private function textOf(array $edit, int $number): string {
		$text = (string)($edit['text'] ?? '');
		$textless = [self::ACTION_DELETE, self::ACTION_STYLE];
		if (in_array($edit['action'], $textless, true) === false && $text === '') {
			throw new RuntimeException(
				sprintf('Edit %d: action "%s" requires non-empty text.', $number, $edit['action'])
			);
		}

		return $text;

	}//end textOf()

	/**
	 * The edit's style properties, which a style edit must carry.
	 *
	 * A style edit carries no text by design — see ACTION_STYLE. It must
	 * carry style properties instead, or it is a request to change nothing
	 * that would otherwise report success.
	 *
	 * @param array<string, mixed> $edit   The requested edit, with its resolved action.
	 * @param int                  $number The edit's place in the set, from 1.
	 *
	 * @return array<string, mixed> The style properties.
	 *
	 * @throws RuntimeException When a style edit carries no style properties.
	 */
	private function styleOf(array $edit, int $number): array {
		$style = ($edit['style'] ?? []);
		if ($edit['action'] === self::ACTION_STYLE && (is_array($style) === false || $style === [])) {
			throw new RuntimeException(
				sprintf(
					'Edit %d: action "style" requires a non-empty "style" object. Supported properties: %s.',
					$number,
					implode(', ', BlockStyleCodec::STYLE_KEYS)
				)
			);
		}

		return (array)$style;

	}//end styleOf()

	/**
	 * Apply a style edit, injecting any ODF automatic style it mints.
	 *
	 * ⚠️ A style edit produces TWO things: the rewritten block, and — for ODF —
	 * a document-level automatic style the block only POINTS at. Both are
	 * handled here, together, because they are only correct together: a
	 * definition that never lands leaves the block referencing a style that
	 * does not exist, and the restyle silently does nothing.
	 *
	 * They used to be split, with the definition handed back through a mutable
	 * `$pendingOdfStyle` property that the caller read after the fact. That is
	 * action at a distance in the one place it is least affordable, and it also
	 * defeated static analysis: phpstan could not see the property ever being
	 * assigned across the `match` arm, so it read the caller's `!== null` check
	 * as comparing null with null and reported the injection as unreachable.
	 * Returning the finished XML removes the property and the false reading at
	 * once.
	 *
	 * @param string $xml The part XML.
	 * @param array{0: int, 1: int} $span The span offset and length.
	 * @param string $markup The block markup.
	 * @param array $edit The edit.
	 * @param string $format The package family.
	 *
	 * @return string The rewritten part XML, style definition included.
	 *
	 * @spec openspec/specs/document-rich-editing/spec.md
	 */
	private function rewriteStyledSpan(string $xml, array $span, string $markup, array $edit, string $format): string {
		// Unique per document: a name that collided with an existing automatic
		// style would silently restyle unrelated blocks that reference it.
		$styleName = 'DdAgent' . (substr_count($xml, '<style:style') + 1);

		$result = $this->styles->applyStyle(
			markup: $markup,
			style: $edit['style'],
			format: $format,
			styleName: $styleName
		);

		$xml = substr_replace($xml, $result['markup'], $span[0], $span[1]);

		if ($result['automaticStyle'] === null) {
			return $xml;
		}

		return $this->injectAutomaticStyle(xml: $xml, definition: $result['automaticStyle']);
	}//end rewriteStyledSpan()

	/**
	 * Insert an automatic style definition into `content.xml`.
	 *
	 * @param string $xml The part XML.
	 * @param string $definition The `<style:style>` element.
	 *
	 * @return string The part XML with the definition in place.
	 */
	private function injectAutomaticStyle(string $xml, string $definition): string {
		if (str_contains($xml, '</office:automatic-styles>') === true) {
			return str_replace('</office:automatic-styles>', $definition . '</office:automatic-styles>', $xml);
		}

		// No automatic-styles section at all — mint one immediately before the
		// body, which is where ODF requires it.
		if (str_contains($xml, '<office:body') === true) {
			return str_replace(
				'<office:body',
				'<office:automatic-styles>' . $definition . '</office:automatic-styles><office:body',
				$xml
			);
		}

		return $xml;
	}//end injectAutomaticStyle()

	/**
	 * Rewrite one span according to one edit.
	 *
	 * @param string $xml The part XML.
	 * @param array{0: int, 1: int} $span The span offset and length.
	 * @param array{action: string, text: string, style: array<string, mixed>} $edit The edit to apply.
	 * @param string $format The package family.
	 *
	 * @return string The rewritten part XML.
	 */
	private function rewriteSpan(string $xml, array $span, array $edit, string $format): string {
		$markup = substr($xml, $span[0], $span[1]);

		// Handled apart from the match because a style edit rewrites the part in
		// two places — the block, and the document-level style it points at.
		if ($edit['action'] === self::ACTION_STYLE) {
			return $this->rewriteStyledSpan(
				xml: $xml,
				span: $span,
				markup: $markup,
				edit: $edit,
				format: $format
			);
		}

		$replacement = $this->replacementFor(block: ['markup' => $markup, 'format' => $format], edit: $edit);

		return substr_replace($xml, $replacement, $span[0], $span[1]);
	}//end rewriteSpan()

	/**
	 * The markup that replaces a block for a non-style edit.
	 *
	 * @param array{markup: string, format: string}                           $block The block markup and the package family.
	 * @param array{action: string, text: string, style: array<string, mixed>} $edit  The edit.
	 *
	 * @return string The replacement markup.
	 */
	private function replacementFor(array $block, array $edit): string {
		if ($edit['action'] === self::ACTION_DELETE) {
			return '';
		}

		$text = $this->setText(markup: $block['markup'], text: $edit['text'], format: $block['format']);
		if ($edit['action'] === self::ACTION_INSERT_AFTER) {
			return $block['markup'] . $text;
		}

		return $text;
	}//end replacementFor()

	/**
	 * Resolve the package descriptor for an extension.
	 *
	 * @param string $extension The file extension, without a leading dot.
	 *
	 * @return array{format: string, part: string, tag: string, blockTags: array<int, string>}
	 *
	 * @throws RuntimeException When the extension names no supported package.
	 */
	private function packageFor(string $extension): array {
		$key = strtolower($extension);
		if (isset(self::PACKAGES[$key]) === false) {
			throw new RuntimeException(
				sprintf(
					'Unsupported document format ".%s". Editable formats are: %s.',
					$key,
					implode(', ', array_keys(self::PACKAGES))
				)
			);
		}

		return self::PACKAGES[$key];
	}//end packageFor()

	/**
	 * Package part IO moved to {@see PackagePartIo}.
	 *
	 * Metadata lives in a different part from the body, so the choice was one
	 * shared reader or two divergent copies of the same ZipArchive dance. The
	 * property that untouched parts survive an edit byte-identical is a property
	 * of exactly that code, and it should exist once.
	 */

	/**
	 * Extract a block's visible text from its markup.
	 *
	 * @param string $markup The block markup.
	 * @param string $format The package family.
	 *
	 * @return string The visible text.
	 */
	private function extractText(string $markup, string $format): string {
		if ($format === self::FORMAT_OOXML) {
			return $this->ooxmlText(markup: $markup);
		}

		$inner = strstr($markup, '>');
		if ($inner === false) {
			return '';
		}

		return $this->decode(raw: strip_tags(substr($inner, 1)));
	}//end extractText()

	/**
	 * The concatenated text of an OOXML block's `w:t` runs, decoded.
	 *
	 * @param string $markup The block's markup.
	 *
	 * @return string The visible text.
	 */
	private function ooxmlText(string $markup): string {
		$text = '';
		foreach ($this->scanner->spans(xml:$markup, tag: 'w:t') as $span) {
			$run = substr($markup, $span[0], $span[1]);
			$inner = strstr($run, '>');
			if ($inner === false) {
				continue;
			}

			$text .= substr($inner, 1, -1 * strlen('</w:t>'));
		}

		return $this->decode(raw: $text);
	}//end ooxmlText()

	/**
	 * Replace a block's visible text, keeping the block's own markup.
	 *
	 * OOXML: the first `w:t` carries the new text and every later one is
	 * emptied, so the paragraph keeps its properties and its first run's
	 * formatting. ODF: the paragraph's children are replaced wholesale, so
	 * paragraph style survives but intra-paragraph spans do not.
	 *
	 * @param string $markup The block markup.
	 * @param string $text The new visible text.
	 * @param string $format The package family.
	 *
	 * @return string The rewritten block markup.
	 */
	private function setText(string $markup, string $text, string $format): string {
		$escaped = htmlspecialchars($text, (ENT_XML1 | ENT_QUOTES), 'UTF-8');

		if ($format === self::FORMAT_ODF) {
			return $this->setOdfText(markup: $markup, escaped: $escaped);
		}

		return $this->setOoxmlText(markup: $markup, escaped: $escaped);
	}//end setText()

	/**
	 * Replace the children of an ODF block with the escaped text.
	 *
	 * @param string $markup  The block markup.
	 * @param string $escaped The already XML-escaped text.
	 *
	 * @return string The rewritten block markup.
	 */
	private function setOdfText(string $markup, string $escaped): string {
		$openEnd = strpos($markup, '>');
		if ($openEnd === false || str_ends_with($markup, '/>') === true) {
			return $markup;
		}

		$closeStart = strrpos($markup, '</');

		return substr($markup, 0, ($openEnd + 1)) . $escaped . substr($markup, (int)$closeStart);
	}//end setOdfText()

	/**
	 * Put the escaped text in an OOXML block's first run and empty the others.
	 *
	 * Runs are rewritten in descending order so an earlier span's offset stays
	 * valid after a later rewrite. Only the first run carries the new text, which
	 * keeps the paragraph's run structure and its first run's formatting.
	 *
	 * @param string $markup  The block markup.
	 * @param string $escaped The already XML-escaped text.
	 *
	 * @return string The rewritten block markup.
	 */
	private function setOoxmlText(string $markup, string $escaped): string {
		$spans = $this->scanner->spans(xml: $markup, tag: 'w:t');
		if ($spans === []) {
			return $this->injectRun(markup: $markup, escaped: $escaped);
		}

		$texts    = array_fill_keys(array_keys($spans), '');
		$texts[0] = $escaped;
		foreach (array_reverse($spans, true) as $ordinal => $span) {
			$run    = $this->rewriteTextRun(run: substr($markup, $span[0], $span[1]), escaped: $texts[$ordinal]);
			$markup = substr_replace($markup, $run, $span[0], $span[1]);
		}

		return $markup;
	}//end setOoxmlText()

	/**
	 * Set the contents of a single `w:t` element, preserving significant whitespace.
	 *
	 * @param string $run The `w:t` element markup.
	 * @param string $escaped The already XML-escaped replacement text.
	 *
	 * @return string The rewritten element.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
	 */
	private function rewriteTextRun(string $run, string $escaped): string {
		$openEnd = strpos($run, '>');
		if ($openEnd === false) {
			return $run;
		}

		$openTag = substr($run, 0, ($openEnd + 1));
		// A self-closing `<w:t/>` loses its slash first, so the attribute
		// and the text land inside a proper open tag.
		$head = substr($openTag, 0, -1);
		if (str_ends_with($openTag, '/>') === true) {
			$head = rtrim(substr($openTag, 0, -2));
		}

		if (str_contains($head, 'xml:space') === false) {
			$head .= ' xml:space="preserve"';
		}

		return $head . '>' . $escaped . '</w:t>';
	}//end rewriteTextRun()

	/**
	 * Give a run-less paragraph a run to carry text.
	 *
	 * An empty paragraph has no `w:t` to rewrite, so replacing its text means
	 * adding the run that holds it.
	 *
	 * @param string $markup The paragraph markup.
	 * @param string $escaped The already XML-escaped text.
	 *
	 * @return string The rewritten paragraph.
	 */
	private function injectRun(string $markup, string $escaped): string {
		$run = '<w:r><w:t xml:space="preserve">' . $escaped . '</w:t></w:r>';

		if (str_ends_with($markup, '/>') === true) {
			return substr($markup, 0, -2) . '>' . $run . '</w:p>';
		}

		$closeStart = strrpos($markup, '</w:p>');
		if ($closeStart === false) {
			return $markup;
		}

		return substr($markup, 0, $closeStart) . $run . substr($markup, $closeStart);
	}//end injectRun()

	/**
	 * Decode XML entities and collapse whitespace to a comparable form.
	 *
	 * @param string $raw The raw text.
	 *
	 * @return string The decoded text.
	 */
	private function decode(string $raw): string {
		return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode($raw, (ENT_XML1 | ENT_QUOTES), 'UTF-8')));
	}//end decode()

	/**
	 * Give each block a content-derived anchor, disambiguated by occurrence.
	 *
	 * Two paragraphs with identical text are common (empty ones especially), so
	 * the hash alone is not an address. The occurrence ordinal makes it one, and
	 * keeps it stable as long as the identical blocks stay in the same order.
	 *
	 * @param array<int, string> $texts The block texts, in document order.
	 *
	 * @return array<int, array{anchor: string, text: string}>
	 */
	private function anchor(array $texts): array {
		$seen = [];
		$blocks = [];

		foreach ($texts as $text) {
			$hash = substr(sha1($text), 0, 8);
			$seen[$hash] = (($seen[$hash] ?? 0) + 1);
			$blocks[] = [
				'anchor' => sprintf('b%s-%d', $hash, $seen[$hash]),
				'text' => $text,
			];
		}

		return $blocks;
	}//end anchor()
}//end class
