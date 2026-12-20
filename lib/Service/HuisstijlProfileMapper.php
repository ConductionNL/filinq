<?php

/**
 * Huisstijl Profile Mapper
 *
 * The one place that knows the shape of thematiq's document house style
 * profile, and what a house style adds to the PDF options.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Kernel\Contracts\ManagedHuisstijlInterface;

/**
 * Maps a thematiq profile onto `huisstijl` fields, and a house style onto PDF options.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class HuisstijlProfileMapper implements ManagedHuisstijlInterface {

	/**
	 * filinq's own font, used for a role the house style gives no family.
	 *
	 * @var string
	 */
	public const FALLBACK_FONT = 'DejaVu Sans';

	/**
	 * The version of this mapping; raised when the stored fields change.
	 */
	public const MAPPING_VERSION = '2';

	/**
	 * Map a thematiq profile onto the `huisstijl` fields.
	 *
	 * The only place that knows the profile's shape:
	 * `{tokenSet: {id, name}, organisation, logo: {url, mime}|null, cover|null,
	 * colours: {primary, ...}, fonts: {heading, body: {family, url}},
	 * footer: {lines, accessibilityUrl, privacyUrl}}`.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return array<string, mixed> The house style, `profileHash` included.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-1.2
	 */
	public function mapProfile(array $profile): array {
		$tokenSet = $this->arrayOf(value: ($profile['tokenSet'] ?? null));
		$footer = $this->arrayOf(value: ($profile['footer'] ?? null));
		$lines = $this->footerLines(footer: $footer);
		$tokenSetId = $this->stringOf(value: ($tokenSet['id'] ?? null));
		$name = $this->nameOf(profile: $profile, tokenSet: $tokenSet, tokenSetId: $tokenSetId);

		$logo = $this->urlOf(asset: ($profile['logo'] ?? null));
		$primary = $this->stringOrNull(value: ($this->arrayOf(value: ($profile['colours'] ?? null))['primary'] ?? null));

		return [
			'name' => $name,
			'managedBy' => HuisstijlProfileSync::MANAGED_BY,
			'tokenSetId' => $tokenSetId,
			'profileHash' => $this->profileHash(profile: $profile),
			'logo' => $logo,
			'primaryColor' => $primary,
			'headerHtml' => $this->headerHtml(logo: $logo, colour: $primary, name: $name),
			'fonts' => $this->fontsOf(fonts: $this->arrayOf(value: ($profile['fonts'] ?? null))),
			'coverImage' => $this->urlOf(asset: ($profile['cover'] ?? null)),
			'footerLines' => $lines,
			'footerHtml' => $this->footerHtmlOf(footer: $footer, lines: $lines),
		];

	}//end mapProfile()

	/**
	 * The heading and body fonts of the profile.
	 *
	 * @param array<string, mixed> $fonts The profile's fonts.
	 *
	 * @return array{heading: mixed, body: mixed} The fonts as the template reads them.
	 */
	private function fontsOf(array $fonts): array {
		return [
			'heading' => $this->fontOf(font: ($fonts['heading'] ?? null)),
			'body' => $this->fontOf(font: ($fonts['body'] ?? null)),
		];

	}//end fontsOf()

	/**
	 * The footer as HTML: its lines, then the accessibility and privacy links.
	 *
	 * @param array<string, mixed> $footer The profile's footer.
	 * @param array<int, string>   $lines  The footer lines.
	 *
	 * @return string The footer HTML.
	 */
	private function footerHtmlOf(array $footer, array $lines): string {
		return $this->footerHtml(
			lines: $lines,
			links: [
				$this->stringOf(value: ($footer['accessibilityUrl'] ?? null)),
				$this->stringOf(value: ($footer['privacyUrl'] ?? null)),
			]
		);

	}//end footerHtmlOf()

	/**
	 * The house style's name: the token set's, else the organisation's, else the token set id.
	 *
	 * @param array<string, mixed> $profile    The profile.
	 * @param array<string, mixed> $tokenSet   The profile's token set.
	 * @param string               $tokenSetId The token set id.
	 *
	 * @return string The name.
	 */
	private function nameOf(array $profile, array $tokenSet, string $tokenSetId): string {
		$name = $this->stringOf(value: ($tokenSet['name'] ?? null));
		if ($name === '') {
			$name = $this->stringOf(value: ($profile['organisation'] ?? null));
		}

		if ($name === '') {
			return $tokenSetId;
		}

		return $name;

	}//end nameOf()

	/**
	 * The letterhead: the token set's logo over a rule in its primary colour.
	 *
	 * Without it a managed house style reached the letter only through its
	 * footer, so two token sets gave the same letter. The colour is used only
	 * when it is a hex colour, and every value is escaped, so nothing from the
	 * profile can be read as markup, CSS or Twig.
	 *
	 * @param string|null $logo   The logo's address.
	 * @param string|null $colour The primary colour.
	 * @param string      $name   The house style's name, the logo's alternative text.
	 *
	 * @return string The header HTML, or '' with neither a logo nor a colour.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/specs/letter-correspondence-generation/spec.md#requirement-a-document-without-a-named-house-style-uses-the-user-s-own-req-hsp-002
	 */
	private function headerHtml(?string $logo, ?string $colour, string $name): string {
		$hex = null;
		if ($colour !== null && preg_match('/^#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?$/', $colour) === 1) {
			$hex = $colour;
		}

		if ($logo === null && $hex === null) {
			return '';
		}

		$style = 'margin-bottom: 12pt; padding-bottom: 6pt;';
		if ($hex !== null) {
			$style .= ' border-bottom: 3pt solid ' . $hex . ';';
		}

		$image = '';
		if ($logo !== null) {
			$image = '<img src="' . $this->escape(text: $logo) . '" alt="' . $this->escape(text: $name) . '" style="height: 40pt;">';
		}

		return '<div class="huisstijl-header" style="' . $style . '">' . $image . '</div>';

	}//end headerHtml()

	/**
	 * Whether a house style follows thematiq.
	 *
	 * @param array<string, mixed> $huisstijl The house style.
	 *
	 * @return bool Whether it is managed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.2
	 */
	public function isManaged(array $huisstijl): bool {
		return ($huisstijl['managedBy'] ?? null) === ManagedHuisstijlInterface::MANAGED_BY;

	}//end isManaged()

	/**
	 * The PDF options a house style adds: its fonts, and its cover when the template asks for one.
	 *
	 * A role without a family of its own falls back to filinq's bundled font.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed>|null $huisstijl The house style, or null.
	 *
	 * @return array<string, mixed> `fonts` and `coverImage` where they apply; [] otherwise.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	public function pdfAssets(array $template, ?array $huisstijl): array {
		if ($huisstijl === null) {
			return [];
		}

		$options = [];
		$fonts = $this->pdfFonts(fonts: ($huisstijl['fonts'] ?? null));
		if ($fonts !== null) {
			$options['fonts'] = $fonts;
		}

		$cover = $this->coverOf(template: $template, huisstijl: $huisstijl);
		if ($cover !== null) {
			$options['coverImage'] = $cover;
		}

		return $options;

	}//end pdfAssets()

	/**
	 * The heading and body PDF fonts of a house style's fonts, or null without fonts.
	 *
	 * @param mixed $fonts The house style's `fonts`.
	 *
	 * @return array{heading: array{family: string, url: string|null}, body: array{family: string, url: string|null}}|null The fonts.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	private function pdfFonts(mixed $fonts): ?array {
		if (is_array($fonts) === false) {
			return null;
		}

		return [
			'heading' => $this->pdfFont(font: ($fonts['heading'] ?? null)),
			'body' => $this->pdfFont(font: ($fonts['body'] ?? null)),
		];

	}//end pdfFonts()

	/**
	 * The cover image a template asks for, when the house style has one.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $huisstijl The house style.
	 *
	 * @return string|null The cover image, or null.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-2.1
	 */
	private function coverOf(array $template, array $huisstijl): ?string {
		if (($template['coverPage'] ?? false) !== true) {
			return null;
		}

		return $this->filled(value: ($huisstijl['coverImage'] ?? null));

	}//end coverOf()

	/**
	 * A value as it is when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string, untrimmed.
	 */
	private function filled(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;

	}//end filled()

	/**
	 * One font role for the PDF: its family, else filinq's own, and its file URL.
	 *
	 * @param mixed $font The house style font, `{family, url}`.
	 *
	 * @return array{family: string, url: string|null} The font.
	 */
	private function pdfFont(mixed $font): array {
		$resolved = ['family' => self::FALLBACK_FONT, 'url' => null];
		if (is_array($font) === false) {
			return $resolved;
		}

		$family = $this->stringOrNull(value: ($font['family'] ?? null));
		if ($family !== null) {
			$resolved['family'] = $family;
		}

		$resolved['url'] = $this->filled(value: ($font['url'] ?? null));

		return $resolved;

	}//end pdfFont()

	/**
	 * The hash of the profile, its warnings left out.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return string The sha256 hash.
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/specs/letter-correspondence-generation/spec.md#requirement-a-document-without-a-named-house-style-uses-the-user-s-own-req-hsp-002
	 */
	private function profileHash(array $profile): string {
		unset($profile['warnings']);

		// The mapping version is part of the hash, so a house style stored by an
		// older mapping (one without the letterhead) is rewritten on its next use.
		return hash('sha256', self::MAPPING_VERSION . (string) json_encode($profile, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

	}//end profileHash()

	/**
	 * The non-empty footer lines.
	 *
	 * @param array<string, mixed> $footer The profile footer.
	 *
	 * @return list<string> The lines.
	 */
	private function footerLines(array $footer): array {
		$lines = [];
		foreach ($this->arrayOf(value: ($footer['lines'] ?? null)) as $line) {
			$text = $this->stringOf(value: $line);
			if ($text !== '') {
				$lines[] = $text;
			}
		}

		return $lines;

	}//end footerLines()

	/**
	 * The footer markup: one paragraph per line, then the statement links.
	 *
	 * The footer is rendered as a Twig template, so profile text is escaped for
	 * HTML and its braces are written as entities: a footer line can never be
	 * read as a Twig expression.
	 *
	 * @param list<string> $lines The footer lines.
	 * @param list<string> $links The statement URLs, '' when not set.
	 *
	 * @return string The markup, or '' when there is nothing to show.
	 */
	private function footerHtml(array $lines, array $links): string {
		$parts = [];
		foreach ($lines as $line) {
			$parts[] = '<p>' . $this->escape(text: $line) . '</p>';
		}

		$linkLine = $this->linkLine(links: $links);
		if ($linkLine !== null) {
			$parts[] = $linkLine;
		}

		if ($parts === []) {
			return '';
		}

		return '<div class="huisstijl-footer">' . implode('', $parts) . '</div>';

	}//end footerHtml()

	/**
	 * The footer paragraph of the links, or null when there are none.
	 *
	 * @param array<int, string> $links The links.
	 *
	 * @return string|null The paragraph.
	 */
	private function linkLine(array $links): ?string {
		$anchors = [];
		foreach ($links as $link) {
			if ($link !== '') {
				$anchors[] = '<a href="' . $this->escape(text: $link) . '">' . $this->escape(text: $link) . '</a>';
			}
		}

		if ($anchors === []) {
			return null;
		}

		return '<p>' . implode(' | ', $anchors) . '</p>';

	}//end linkLine()

	/**
	 * Escape text for HTML and for Twig.
	 *
	 * @param string $text The text.
	 *
	 * @return string The escaped text.
	 */
	private function escape(string $text): string {
		return str_replace(
			['{', '}'],
			['&#123;', '&#125;'],
			htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')
		);

	}//end escape()

	/**
	 * A font role as `{family, url}`.
	 *
	 * @param mixed $font The profile font.
	 *
	 * @return array{family: string|null, url: string|null} The font.
	 */
	private function fontOf(mixed $font): array {
		$font = $this->arrayOf(value: $font);

		return [
			'family' => $this->stringOrNull(value: ($font['family'] ?? null)),
			'url' => $this->stringOrNull(value: ($font['url'] ?? null)),
		];

	}//end fontOf()

	/**
	 * The URL of a profile asset, or null.
	 *
	 * @param mixed $asset The asset, `{url, mime}`.
	 *
	 * @return string|null The URL.
	 */
	private function urlOf(mixed $asset): ?string {
		return $this->stringOrNull(value: ($this->arrayOf(value: $asset)['url'] ?? null));

	}//end urlOf()

	/**
	 * A value as an array, [] when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed> The array.
	 */
	private function arrayOf(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];

	}//end arrayOf()

	/**
	 * A value as a trimmed string, '' when it is not a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The string.
	 */
	private function stringOf(mixed $value): string {
		if (is_string($value) === true) {
			return trim($value);
		}

		return '';

	}//end stringOf()

	/**
	 * A value as a non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string.
	 */
	private function stringOrNull(mixed $value): ?string {
		$text = $this->stringOf(value: $value);
		if ($text === '') {
			return null;
		}

		return $text;

	}//end stringOrNull()
}//end class
