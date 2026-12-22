<?php

/**
 * Filinq OdfBlockStyleCodec
 *
 * Block style for the ODF family (`.odt`).
 *
 * 🔴 ODF has NO direct formatting on a block. A property is expressed by
 * pointing the block at an AUTOMATIC STYLE defined elsewhere in `content.xml`,
 * so this codec returns a definition alongside the rewritten markup and the
 * caller injects it. That indirection is why ODF styling was refused outright
 * for a long time, and it is the whole of the difficulty.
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

use RuntimeException;

/**
 * Applies block style to ODF packages.
 */
class OdfBlockStyleCodec implements BlockStyleFamilyCodec {

	/**
	 * ODF's spelling of the same alignment vocabulary.
	 *
	 * ODF uses XSL-FO names: `start`/`end` rather than `left`/`right`, and
	 * `justify` rather than OOXML's `both`. Reusing the OOXML map here would
	 * emit values a reader silently ignores — a restyle that reports success
	 * and changes nothing.
	 *
	 * @var array<string, string>
	 */
	private const ODF_ALIGNMENTS = [
		'left' => 'start',
		'center' => 'center',
		'right' => 'end',
		'justify' => 'justify',
	];

	/**
	 * The on/off text properties: the ODF attribute, its value when on, its value when off.
	 *
	 * @var array<string, array{0: string, 1: string, 2: string}>
	 */
	private const TEXT_FLAGS = [
		'bold' => ['fo:font-weight', 'bold', 'normal'],
		'italic' => ['fo:font-style', 'italic', 'normal'],
		'underline' => ['style:text-underline-style', 'solid', 'none'],
	];

	/**
	 * Whether this codec handles the given package family.
	 *
	 * @param string $format The package family constant.
	 *
	 * @return bool True for ODF.
	 *
	 * @spec openspec/specs/document-rich-editing/spec.md
	 */
	public function supports(string $format): bool {
		return ($format === PackageCodec::FORMAT_ODF);
	}//end supports()

	/**
	 * Apply style to an ODF block.
	 *
	 * ⚠️ ODF has no direct formatting on a paragraph. A property is expressed by
	 * pointing the block at an AUTOMATIC STYLE defined in `content.xml`, so this
	 * returns the definition alongside the rewritten markup and the caller
	 * injects it. That indirection is the reason ODF styling was refused
	 * outright for so long, and it is the whole of the difficulty.
	 *
	 * 🔴 A heading is `text:h`, not a styled `text:p`, so `heading` REWRITES THE
	 * ELEMENT. That is only safe because the block scanner spans both names —
	 * before it did, converting a paragraph to a heading would have made the
	 * block vanish from the next read.
	 *
	 * @param string $markup The block markup.
	 * @param array $style The style properties.
	 * @param string $styleName The automatic style name to mint.
	 *
	 * @return array{markup: string, automaticStyle: string|null} The rewritten block and its style.
	 *
	 * @throws RuntimeException When a property has no ODF expression here.
	 *
	 * @spec openspec/specs/document-rich-editing/spec.md
	 */
	public function applyStyle(string $markup, array $style, string $styleName): array {
		$this->refuseList(style: $style);

		$markup = $this->applyOdfHeading(markup: $markup, style: $style);

		$definition = $this->styleDefinition(style: $style, styleName: $styleName);
		if ($definition === null) {
			return ['markup' => $markup, 'automaticStyle' => null];
		}

		return ['markup' => $this->pointAtStyle(markup: $markup, styleName: $styleName), 'automaticStyle' => $definition];
	}//end applyStyle()

	/**
	 * Refuse the `list` style key, which ODF cannot express as a block property.
	 *
	 * @param array $style The style.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When `list` is on.
	 */
	private function refuseList(array $style): void {
		if (($style['list'] ?? false) !== true) {
			return;
		}

		throw new RuntimeException(
			'`list` is not supported on .odt. An ODF list is a <text:list> element WRAPPING the '
			. 'paragraph, not a property of it, so turning one on restructures the document rather '
			. 'than restyling a block. Every other style key works on .odt.'
		);
	}//end refuseList()

	/**
	 * The automatic paragraph style that carries the style's properties, or null when it has none.
	 *
	 * @param array  $style     The style.
	 * @param string $styleName The style name.
	 *
	 * @return string|null The style definition.
	 */
	private function styleDefinition(array $style, string $styleName): ?string {
		$paragraphProperties = $this->odfParagraphProperties(style: $style);
		$textProperties = $this->odfTextProperties(style: $style);
		if ($paragraphProperties === '' && $textProperties === '') {
			return null;
		}

		$definition = sprintf('<style:style style:name="%s" style:family="paragraph">', $styleName);
		if ($paragraphProperties !== '') {
			$definition .= sprintf('<style:paragraph-properties%s/>', $paragraphProperties);
		}

		if ($textProperties !== '') {
			$definition .= sprintf('<style:text-properties%s/>', $textProperties);
		}

		return $definition . '</style:style>';
	}//end styleDefinition()

	/**
	 * The ODF paragraph-level properties for a style.
	 *
	 * @param array $style The style properties.
	 *
	 * @return string The attribute string, empty when none apply.
	 */
	private function odfParagraphProperties(array $style): string {
		$properties = '';

		if (isset($style['alignment']) === true) {
			$properties .= sprintf(' fo:text-align="%s"', self::ODF_ALIGNMENTS[(string)$style['alignment']]);
		}

		if (($style['pageBreakBefore'] ?? false) === true) {
			$properties .= ' fo:break-before="page"';
		}

		return $properties;
	}//end odfParagraphProperties()

	/**
	 * The ODF text-level properties for a style.
	 *
	 * Each property is written whenever the key is PRESENT, including when it
	 * is false: switching bold off is `fo:font-weight="normal"`, not the
	 * absence of the attribute. Omitting it would leave the inherited value in
	 * place and report the restyle as applied while changing nothing.
	 *
	 * @param array $style The style properties.
	 *
	 * @return string The attribute string, empty when none apply.
	 */
	private function odfTextProperties(array $style): string {
		$properties = '';

		foreach (array_keys(self::TEXT_FLAGS) as $key) {
			$properties .= $this->flagAttribute(style: $style, key: $key);
		}

		return $properties;
	}//end odfTextProperties()

	/**
	 * One on/off text property as an attribute; empty when the style does not mention it.
	 *
	 * @param array  $style The style properties.
	 * @param string $key   The style key: bold, italic or underline.
	 *
	 * @return string The attribute string, empty when absent.
	 */
	private function flagAttribute(array $style, string $key): string {
		if (array_key_exists($key, $style) === false) {
			return '';
		}

		[$attribute, $on, $off] = self::TEXT_FLAGS[$key];

		$value = $off;
		if ($style[$key] === true) {
			$value = $on;
		}

		return sprintf(' %s="%s"', $attribute, $value);
	}//end flagAttribute()

	/**
	 * Convert between `text:p` and `text:h` for the `heading` property.
	 *
	 * @param string $markup The block markup.
	 * @param array $style The style properties.
	 *
	 * @return string The rewritten markup.
	 */
	private function applyOdfHeading(string $markup, array $style): string {
		if (isset($style['heading']) === false) {
			return $markup;
		}

		$level = (int)$style['heading'];

		if ($level > 0) {
			return $this->promoteToHeading(markup: $markup, level: $level);
		}

		return $this->demoteToParagraph(markup: $markup);
	}//end applyOdfHeading()

	/**
	 * Turn a paragraph into a heading of the given outline level.
	 *
	 * @param string $markup The block markup.
	 * @param int    $level  The outline level, above 0.
	 *
	 * @return string The heading markup.
	 */
	private function promoteToHeading(string $markup, int $level): string {
		$markup = preg_replace('/^<text:p\b/', '<text:h', $markup, 1);
		$markup = preg_replace('/<\/text:p>$/', '</text:h>', $markup, 1);
		$markup = preg_replace('/\s+text:outline-level="\d+"/', '', $markup, 1);

		return (string)preg_replace(
			'/^<text:h\b/',
			sprintf('<text:h text:outline-level="%d"', $level),
			$markup,
			1
		);
	}//end promoteToHeading()

	/**
	 * Turn a heading back into a paragraph.
	 *
	 * Switching a property off is a removal, not an absence: leaving text:h in
	 * place would report the restyle as applied and change nothing.
	 *
	 * @param string $markup The block markup.
	 *
	 * @return string The paragraph markup.
	 */
	private function demoteToParagraph(string $markup): string {
		$markup = preg_replace('/\s+text:outline-level="\d+"/', '', $markup, 1);
		$markup = preg_replace('/^<text:h\b/', '<text:p', $markup, 1);

		return (string)preg_replace('/<\/text:h>$/', '</text:p>', $markup, 1);
	}//end demoteToParagraph()

	/**
	 * Point a block at an automatic style, replacing any existing reference.
	 *
	 * @param string $markup The block markup.
	 * @param string $styleName The automatic style name.
	 *
	 * @return string The rewritten markup.
	 */
	private function pointAtStyle(string $markup, string $styleName): string {
		$stripped = preg_replace('/\s+text:style-name="[^"]*"/', '', $markup, 1);

		return (string)preg_replace(
			'/^<(text:[ph])\b/',
			sprintf('<$1 text:style-name="%s"', $styleName),
			$stripped,
			1
		);
	}//end pointAtStyle()
}//end class
