<?php

/**
 * Correspondence letter HTML
 *
 * Renders one letter's body between the header and footer of its house
 * style (huisstijl).
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Support
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use Exception;
use OCA\Filinq\Service\TemplateRenderer;

/**
 * A letter's HTML: the house style's header, the rendered template, the house style's footer.
 *
 * The header and footer are Twig templates of their own; they see the letter's
 * data plus the house style under `huisstijl`. The body sees the data only.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 */
final class CorrespondenceLetterHtml {

	/**
	 * Constructor.
	 *
	 * @param TemplateRenderer          $renderer  The Twig renderer
	 * @param array<string, mixed>|null $huisstijl The letter's house style, or null when none applies
	 *
	 * @return void
	 */
	public function __construct(
		private readonly TemplateRenderer $renderer,
		private readonly ?array $huisstijl,
	) {

	}//end __construct()

	/**
	 * Render the template with the house style's header and footer around it.
	 *
	 * @param string               $templateContent The Twig template content
	 * @param array<string, mixed> $data            The data context
	 *
	 * @return string The rendered HTML
	 *
	 * @throws Exception If rendering fails
	 *
	 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
	 */
	public function render(string $templateContent, array $data): string {
		$html  = $this->frame(key: 'headerHtml', data: $data);
		$html .= $this->renderer->renderTemplate(templateContent: $templateContent, data: $data);

		return $html.$this->frame(key: 'footerHtml', data: $data);

	}//end render()

	/**
	 * One house style frame (header or footer), rendered with the data and the house style; empty when not configured.
	 *
	 * @param string               $key  The house style field: headerHtml or footerHtml
	 * @param array<string, mixed> $data The data context
	 *
	 * @return string
	 *
	 * @throws Exception If rendering fails
	 */
	private function frame(string $key, array $data): string {
		if ($this->huisstijl === null || empty($this->huisstijl[$key]) === true) {
			return '';
		}

		return $this->renderer->renderTemplate(
			templateContent: $this->huisstijl[$key],
			data: array_merge($data, ['huisstijl' => $this->huisstijl])
		);

	}//end frame()
}//end class
