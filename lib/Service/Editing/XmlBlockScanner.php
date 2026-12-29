<?php

/**
 * XML Block Scanner
 *
 * Locates the byte spans of an element inside a document part, honouring
 * nesting. Split out of {@see PackageCodec} because it is the one genuinely
 * intricate piece of that class and it has nothing to do with packages, ZIPs or
 * documents -- it is a string scan.
 *
 * A regular expression cannot do this correctly. OOXML nests `w:p` inside text
 * boxes (`w:txbxContent`), so a non-greedy match closes the paragraph on the
 * wrong tag and silently corrupts the package. Depth counting is the cheapest
 * thing that is actually right.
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

/**
 * Finds element spans in a document part.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
 */
class XmlBlockScanner {

	/**
	 * Characters that may follow an element name in a well-formed start tag.
	 *
	 * Without this check, `<w:t` matches `<w:tab/>` and `<w:tbl>`.
	 *
	 * @var array<int, string>
	 */
	private const NAME_DELIMITERS = [' ', '>', '/', "\t", "\n", "\r"];

	/**
	 * Locate every top-level occurrence of ANY of several elements, in document
	 * order.
	 *
	 * 🔴 One block model, several element names. ODF writes a paragraph as
	 * `text:p` and a HEADING as `text:h` — a different element, not a styled
	 * paragraph. Scanning only `text:p` therefore made every heading in an
	 * `.odt` invisible: measured on a four-block document, readDocument
	 * reported three, and an agent asked to edit the heading was told its
	 * anchor did not exist for text plainly on the page.
	 *
	 * Nested occurrences are still not returned separately, and the merged
	 * result is sorted by offset so callers keep the descending-rewrite
	 * guarantee that stops one edit moving another's offsets.
	 *
	 * @param string $xml The part XML.
	 * @param array<int, string> $tags The element names that count as a block.
	 *
	 * @return array<int, array{0: int, 1: int}> Offset/length pairs, in document order.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
	 */
	public function spansForTags(string $xml, array $tags): array {
		$spans = [];
		foreach ($tags as $tag) {
			foreach ($this->spans(xml: $xml, tag: $tag) as $span) {
				$spans[] = $span;
			}
		}

		usort($spans, static fn (array $a, array $b): int => ($a[0] <=> $b[0]));

		return $spans;
	}//end spansForTags()

	/**
	 * Locate every top-level occurrence of ONE element, in document order.
	 *
	 * Nested occurrences are NOT returned separately: an outer element's span
	 * already contains them, and returning both would let one edit rewrite a
	 * range another edit is still holding an offset into.
	 *
	 * @param string $xml The part XML.
	 * @param string $tag The element name.
	 *
	 * @return array<int, array{0: int, 1: int}> Offset/length pairs.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-untouched-parts-of-a-document-package-survive-an-edit-unchanged
	 */
	public function spans(string $xml, string $tag): array {
		$spans = [];
		$offset = 0;

		while (($step = $this->nextSpan(scan: ['xml' => $xml, 'tag' => $tag], offset: $offset)) !== null) {
			if ($step['span'] !== null) {
				$spans[] = $step['span'];
			}

			$offset = $step['next'];
		}

		return $spans;
	}//end spans()

	/**
	 * Scan to the next element of the tag, from an offset.
	 *
	 * A start that is only a longer element name sharing the prefix yields no span but
	 * still moves the scan on. Null ends the scan: no more elements, or malformed XML.
	 *
	 * @param array{xml: string, tag: string} $scan   The part XML and the element name.
	 * @param int                            $offset Where to scan from.
	 *
	 * @return array{span: array{0: int, 1: int}|null, next: int}|null The span found, if any, and where to scan next.
	 */
	private function nextSpan(array $scan, int $offset): ?array {
		$start = strpos($scan['xml'], ('<' . $scan['tag']), $offset);
		if ($start === false) {
			return null;
		}

		$nameEnd = ($start + strlen('<' . $scan['tag']));
		if ($this->isElementStart(xml: $scan['xml'], position: $nameEnd) === false) {
			return ['span' => null, 'next' => $nameEnd];
		}

		$end = $this->elementEnd(scan: $scan, start: $start);
		if ($end === null) {
			return null;
		}

		return ['span' => [$start, ($end - $start)], 'next' => $end];
	}//end nextSpan()

	/**
	 * The offset just past the element that starts here: its own `/>`, or its matching close tag.
	 *
	 * @param array{xml: string, tag: string} $scan  The part XML and the element name.
	 * @param int                            $start The offset of the element's opening angle bracket.
	 *
	 * @return int|null The offset just past the element, or null when the XML is malformed.
	 */
	private function elementEnd(array $scan, int $start): ?int {
		$xml    = $scan['xml'];
		$tagEnd = strpos($xml, '>', $start);
		if ($tagEnd === false) {
			return null;
		}

		if ($xml[($tagEnd - 1)] === '/') {
			return ($tagEnd + 1);
		}

		return $this->matchingClose(scan: $scan, cursor: ($tagEnd + 1));
	}//end elementEnd()

	/**
	 * Walk forward to the close tag that matches an already-opened element.
	 *
	 * @param array{xml: string, tag: string} $scan   The part XML and the element name.
	 * @param int                            $cursor The offset just past the opening tag.
	 *
	 * @return int|null The offset just past the matching close tag, or null when the XML is malformed.
	 */
	private function matchingClose(array $scan, int $cursor): ?int {
		$depth = 1;

		while ($depth > 0) {
			$step = $this->depthStep(scan: $scan, cursor: $cursor);
			if ($step === null) {
				return null;
			}

			$depth += $step['delta'];
			$cursor = $step['cursor'];
		}

		return $cursor;
	}//end matchingClose()

	/**
	 * Move past the next open or close tag of the element, and say how the depth changed.
	 *
	 * @param array{xml: string, tag: string} $scan   The part XML and the element name.
	 * @param int                            $cursor Where to scan from.
	 *
	 * @return array{delta: int, cursor: int}|null The depth change and new cursor, or null when the XML is malformed.
	 */
	private function depthStep(array $scan, int $cursor): ?array {
		$xml   = $scan['xml'];
		$tag   = $scan['tag'];
		$open = '<' . $tag;
		$close = '</' . $tag . '>';

		$nextClose = strpos($xml, $close, $cursor);
		if ($nextClose === false) {
			return null;
		}

		$nextOpen = strpos($xml, $open, $cursor);
		if ($nextOpen === false || $nextOpen > $nextClose) {
			return ['delta' => -1, 'cursor' => ($nextClose + strlen($close))];
		}

		return $this->openStep(scan: $scan, nextOpen: $nextOpen);
	}//end depthStep()

	/**
	 * Move past a nested start tag of the element: one level deeper, unless it is self-closing.
	 *
	 * @param array{xml: string, tag: string} $scan     The part XML and the element name.
	 * @param int                            $nextOpen The offset of the start tag.
	 *
	 * @return array{delta: int, cursor: int}|null The depth change and new cursor, or null when the XML is malformed.
	 */
	private function openStep(array $scan, int $nextOpen): ?array {
		$xml    = $scan['xml'];
		$tag    = $scan['tag'];
		$tagEnd = strpos($xml, '>', $nextOpen);
		if ($tagEnd === false) {
			return null;
		}

		$delta = 0;
		if ($this->opensAnotherLevel(xml: $xml, nameEnd: ($nextOpen + strlen('<' . $tag)), tagEnd: $tagEnd) === true) {
			$delta = 1;
		}

		return ['delta' => $delta, 'cursor' => ($tagEnd + 1)];
	}//end openStep()

	/**
	 * Whether a start tag at this position opens a nested level of the same element.
	 *
	 * A self-closing tag does not: it opens and closes in one place.
	 *
	 * @param string $xml The part XML.
	 * @param int $nameEnd The offset just past the element name.
	 * @param int $tagEnd The offset of the tag's closing angle bracket.
	 *
	 * @return bool True when depth increases here.
	 */
	private function opensAnotherLevel(string $xml, int $nameEnd, int $tagEnd): bool {
		if ($this->isElementStart(xml: $xml, position: $nameEnd) === false) {
			return false;
		}

		return ($xml[($tagEnd - 1)] !== '/');
	}//end opensAnotherLevel()

	/**
	 * Whether the character at a position legitimately ends an element name.
	 *
	 * @param string $xml The part XML.
	 * @param int $position The offset just past the element name.
	 *
	 * @return bool True when the name ends here.
	 */
	private function isElementStart(string $xml, int $position): bool {
		return in_array(($xml[$position] ?? ''), self::NAME_DELIMITERS, true);
	}//end isElementStart()
}//end class
