<?php

/**
 * Unit tests for the grondslagen summary templates
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Resources
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#scenario-null-bases-displays-a-labelled-placeholder
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Resources;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * An entity without a recorded basis reads "⟨geen grondslag vastgelegd⟩" on both summaries.
 */
class GrondslagenSummaryTemplatesTest extends TestCase {

	/**
	 * Render one summary template with a single entity that has no basis.
	 *
	 * @param string $template The template file name.
	 *
	 * @return string The rendered HTML.
	 */
	private function renderWithoutBasis(string $template): string {
		$twig = new Environment(loader: new FilesystemLoader(paths: __DIR__.'/../../../lib/Resources/templates/grondslagen'));
		$entity = ['placeholder' => '[PERSOON: 1]', 'count' => 2, 'basesText' => ''];

		$context = [
			'entities' => [$entity],
			'rows'     => [$entity],
			'document' => ['filename' => 'brief.pdf'],
			'dossier'  => ['name' => 'Dossier A'],
			'bases'    => [],
			'totals'   => [],
		];

		return $twig->render(name: $template, context: $context);

	}//end renderWithoutBasis()

	/**
	 * Both templates print the spec's placeholder for an entity without a basis.
	 *
	 * @spec openspec/specs/anonymisation-grondslagen-summary/spec.md#scenario-null-bases-displays-a-labelled-placeholder
	 *
	 * @return void
	 */
	public function testAnEntityWithoutABasisReadsNoBasisRecorded(): void {
		foreach (['summary_per_doc.twig', 'summary_per_dossier.twig'] as $template) {
			$html = $this->renderWithoutBasis(template: $template);
			$this->assertStringContainsString(needle: '⟨geen grondslag vastgelegd⟩', haystack: $html, message: $template);
		}

	}//end testAnEntityWithoutABasisReadsNoBasisRecorded()
}//end class
