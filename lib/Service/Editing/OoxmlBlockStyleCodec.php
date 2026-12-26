<?php

/**
 * Filinq OoxmlBlockStyleCodec
 *
 * Block style for the OOXML family (`.docx`).
 *
 * OOXML writes style as properties INSIDE the paragraph — `<w:pPr>` for the
 * block and `<w:rPr>` on every run — so a styled block is self-contained and
 * this codec never asks the caller to inject anything document-level. That is
 * the whole difference from ODF, and the reason the two are separate classes.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://filinq.app
 *
 * @spec openspec/specs/document-rich-editing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

/**
 * Applies block style to OOXML packages.
 */
class OoxmlBlockStyleCodec implements BlockStyleFamilyCodec {

	/**
	 * Paragraph alignment values, mapped to their OOXML `w:jc` value.
	 *
	 * @var array<string, string>
	 */
	private const ALIGNMENTS = [
		'left' => 'left',
		'center' => 'center',
		'right' => 'right',
		'justify' => 'both',
	];

	/**
	 * Whether this codec handles the given package family.
	 *
	 * @param string $format The package family constant.
	 *
	 * @return bool True for OOXML.
	 *
	 * @spec openspec/specs/document-rich-editing/spec.md
	 */
	public function supports(string $format): bool {
		return ($format === PackageCodec::FORMAT_OOXML);
	}//end supports()

	/**
	 * Apply style properties to one paragraph's markup.
	 *
	 * @param string $markup The paragraph markup.
	 * @param array $style The style properties.
	 * @param string $styleName Unused: OOXML style is inline, so nothing is minted.
	 *
	 * @return array{markup: string, automaticStyle: string|null} The rewritten block; never a definition.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface hands every codec a style name; OOXML style is inline, so none is minted.
	 *
	 * @spec openspec/specs/document-rich-editing/spec.md
	 */
	public function applyStyle(string $markup, array $style, string $styleName): array {
		$markup = $this->applyParagraphProperties(markup: $markup, style: $style);

		return ['markup' => $this->applyRunProperties(markup: $markup, style: $style), 'automaticStyle' => null];
	}//end applyStyle()

	/**
	 * Apply the paragraph-level properties.
	 *
	 * @param string $markup The paragraph markup.
	 * @param array $style The style properties.
	 *
	 * @return string The rewritten markup.
	 */
	private function applyParagraphProperties(string $markup, array $style): string {
		$properties = $this->paragraphAdditions(style: $style);
		$removals = $this->paragraphRemovals(style: $style);

		if ($properties === '' && $removals === []) {
			return $markup;
		}

		return $this->mergeParagraphProperties(markup: $markup, change: ['properties' => $properties, 'removals' => $removals]);
	}//end applyParagraphProperties()

	/**
	 * The paragraph properties this style adds.
	 *
	 * @param array $style The style properties.
	 *
	 * @return string The property markup.
	 */
	private function paragraphAdditions(array $style): string {
		$properties = '';

		$heading = (int)($style['heading'] ?? 0);
		if ($heading > 0) {
			$properties .= sprintf('<w:pStyle w:val="Heading%d"/>', $heading);
		}

		$properties .= $this->flagMarkup(style: $style);

		if (isset($style['alignment']) === true) {
			$properties .= sprintf('<w:jc w:val="%s"/>', self::ALIGNMENTS[(string)$style['alignment']]);
		}

		return $properties;
	}//end paragraphAdditions()

	/**
	 * The markup of the on/off paragraph flags: a list item, and a page break before.
	 *
	 * @param array $style The style properties.
	 *
	 * @return string The property markup.
	 */
	private function flagMarkup(array $style): string {
		$properties = '';
		if (($style['list'] ?? false) === true) {
			$properties .= '<w:numPr><w:ilvl w:val="0"/><w:numId w:val="1"/></w:numPr>';
		}

		if (($style['pageBreakBefore'] ?? false) === true) {
			$properties .= '<w:pageBreakBefore/>';
		}

		return $properties;

	}//end flagMarkup()

	/**
	 * The paragraph properties this style REMOVES.
	 *
	 * Switching a property off is a removal, not an absence. Treating it as
	 * "nothing to add" leaves the existing element in place and reports the
	 * restyle as applied while changing nothing — which is exactly what the first
	 * version of this codec did with `heading: 0`.
	 *
	 * @param array $style The style properties.
	 *
	 * @return array<int, string> The element names to remove.
	 */
	private function paragraphRemovals(array $style): array {
		$removals = [];

		if (isset($style['heading']) === true && (int)$style['heading'] === 0) {
			$removals[] = 'w:pStyle';
		}

		if (isset($style['list']) === true && (bool)$style['list'] === false) {
			$removals[] = 'w:numPr';
		}

		if (isset($style['pageBreakBefore']) === true && (bool)$style['pageBreakBefore'] === false) {
			$removals[] = 'w:pageBreakBefore';
		}

		return $removals;
	}//end paragraphRemovals()

	/**
	 * Merge properties into the paragraph's `<w:pPr>`, creating it when absent.
	 *
	 * Existing properties of the SAME name are replaced; unrelated ones survive.
	 * Wholesale replacement of `<w:pPr>` would silently drop spacing, indentation
	 * and numbering the user set by hand — the class of loss ADR-087 §2 warns
	 * about, and one no test would notice.
	 *
	 * @param string                                             $markup The paragraph markup.
	 * @param array{properties: string, removals: array<string>} $change The properties to merge and the element names to remove outright.
	 *
	 * @return string The rewritten markup.
	 */
	private function mergeParagraphProperties(string $markup, array $change): string {
		$properties = $change['properties'];
		if (preg_match('#<w:pPr>(.*?)</w:pPr>#s', $markup, $matches) === 1) {
			$existing = $this->dropSameNamed(existing: $matches[1], incoming: $properties);
			$existing = $this->dropNamed(existing: $existing, names: $change['removals']);

			return (string)preg_replace(
				'#<w:pPr>.*?</w:pPr>#s',
				'<w:pPr>' . $existing . $properties . '</w:pPr>',
				$markup,
				1
			);
		}

		return $this->openParagraphProperties(markup: $markup, properties: $properties);
	}//end mergeParagraphProperties()

	/**
	 * Create a `<w:pPr>` as the first child of the paragraph, when there is something to add.
	 *
	 * @param string $markup The paragraph markup.
	 * @param string $properties The properties to add.
	 *
	 * @return string The rewritten markup.
	 */
	private function openParagraphProperties(string $markup, string $properties): string {
		if ($properties === '') {
			// Nothing to add and no <w:pPr> to clean: creating an empty one would
			// be noise in the document.
			return $markup;
		}

		// `<w:pPr>` must be the FIRST child of `<w:p>`; Word rejects it elsewhere.
		return (string)preg_replace(
			'#(<w:p(?:\s[^>]*)?>)#',
			'$1<w:pPr>' . $properties . '</w:pPr>',
			$markup,
			1
		);
	}//end openParagraphProperties()

	/**
	 * Remove existing properties whose element name is being set again.
	 *
	 * @param string $existing The existing property markup.
	 * @param string $incoming The incoming property markup.
	 *
	 * @return string The retained existing markup.
	 */
	private function dropSameNamed(string $existing, string $incoming): string {
		preg_match_all('#<(w:[A-Za-z]+)#', $incoming, $matches);

		return $this->dropNamed(existing: $existing, names: array_unique($matches[1]));
	}//end dropSameNamed()

	/**
	 * Remove named elements from a property block.
	 *
	 * @param string $existing The existing property markup.
	 * @param array<string> $names The element names to remove.
	 *
	 * @return string The retained markup.
	 */
	private function dropNamed(string $existing, array $names): string {
		foreach ($names as $name) {
			$quoted = preg_quote($name, '#');
			$existing = (string)preg_replace('#<' . $quoted . '(?:\s[^>]*)?/>#', '', $existing);
			$existing = (string)preg_replace('#<' . $quoted . '(?:\s[^>]*)?>.*?</' . $quoted . '>#s', '', $existing);
		}

		return $existing;
	}//end dropNamed()

	/**
	 * Apply the run-level properties to every run in the paragraph.
	 *
	 * @param string $markup The paragraph markup.
	 * @param array $style The style properties.
	 *
	 * @return string The rewritten markup.
	 */
	private function applyRunProperties(string $markup, array $style): string {
		$properties = $this->runFlags(style: $style);

		if ($properties === '') {
			return $markup;
		}

		return (string)preg_replace_callback(
			'#<w:r(?:\s[^>]*)?>(.*?)</w:r>#s',
			function (array $match) use ($properties): string {
				return $this->mergeRunProperties(run: $match[0], properties: $properties);
			},
			$markup
		);
	}//end applyRunProperties()

	/**
	 * Build the run-property flag elements for the style keys that are set.
	 *
	 * @param array $style The style properties.
	 *
	 * @return string The concatenated flag markup.
	 */
	private function runFlags(array $style): string {
		$properties = '';

		foreach (['bold' => 'w:b', 'italic' => 'w:i', 'underline' => 'w:u'] as $key => $element) {
			if (isset($style[$key]) === true) {
				$properties .= $this->runFlag(element: $element, on: (bool)$style[$key]);
			}
		}

		return $properties;
	}//end runFlags()

	/**
	 * Build one run-property flag element.
	 *
	 * @param string $element The element name (w:b, w:i or w:u).
	 * @param bool $on Whether the flag is switched on.
	 *
	 * @return string The element markup.
	 */
	private function runFlag(string $element, bool $on): string {
		if ($on === false) {
			// Explicit off, not absent: `<w:b w:val="0"/>` overrides a style
			// that turns it on, which simply omitting the element would not.
			return sprintf('<%s w:val="0"/>', $element);
		}

		if ($element === 'w:u') {
			// Underline is the odd one out: it carries a STYLE, not a flag, so
			// a bare `<w:u/>` is not "underlined".
			return '<w:u w:val="single"/>';
		}

		return sprintf('<%s/>', $element);
	}//end runFlag()

	/**
	 * Merge run properties into one `<w:r>`, creating `<w:rPr>` when absent.
	 *
	 * @param string $run The run markup.
	 * @param string $properties The properties to merge.
	 *
	 * @return string The rewritten run.
	 */
	private function mergeRunProperties(string $run, string $properties): string {
		if (preg_match('#<w:rPr>(.*?)</w:rPr>#s', $run, $matches) === 1) {
			$existing = $this->dropSameNamed(existing: $matches[1], incoming: $properties);

			return (string)preg_replace(
				'#<w:rPr>.*?</w:rPr>#s',
				'<w:rPr>' . $existing . $properties . '</w:rPr>',
				$run,
				1
			);
		}

		return $this->openRunProperties(run: $run, properties: $properties);
	}//end mergeRunProperties()

	/**
	 * Give a run with no `w:rPr` a new one holding the properties.
	 *
	 * @param string $run The run's markup.
	 * @param string $properties The run properties to add.
	 *
	 * @return string The run with its new `w:rPr`.
	 */
	private function openRunProperties(string $run, string $properties): string {
		return (string)preg_replace(
			'#(<w:r(?:\s[^>]*)?>)#',
			'$1<w:rPr>' . $properties . '</w:rPr>',
			$run,
			1
		);
	}//end openRunProperties()
}//end class
