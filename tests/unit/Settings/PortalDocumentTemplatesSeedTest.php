<?php

/**
 * The demo register carries a namespace-wide default for each document the
 * learner portal renders through the render endpoint, and each one renders
 * the data its caller sends.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Settings
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#requirement-default-templates-for-the-portal-documents-req-rra-05
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use OCA\Filinq\Kernel\Contracts\ReportRenderServiceInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversNothing]
class PortalDocumentTemplatesSeedTest extends TestCase {

	/**
	 * The demo template with this slug and no tenant.
	 *
	 * @param string $slug The template slug.
	 *
	 * @return array<string, mixed>|null
	 */
	private function defaultTemplate(string $slug): ?array {
		$file = __DIR__.'/../../../lib/Settings/filinq_mock_register.json';
		$rows = json_decode((string) file_get_contents($file), true)['components']['objects'];
		foreach ($rows as $row) {
			if (($row['@self']['schema'] ?? '') === 'template'
				&& ($row['slug'] ?? '') === $slug
				&& ($row['namespace'] ?? '') === ReportRenderServiceInterface::NAMESPACE
				&& empty($row['tenantId'] ?? null) === true
			) {
				return $row;
			}
		}

		return null;
	}//end defaultTemplate()

	/**
	 * Render a template's content with Twig.
	 *
	 * @param array<string, mixed> $template The template row.
	 * @param array<string, mixed> $data     The data the caller sends.
	 *
	 * @return string
	 */
	private function render(array $template, array $data): string {
		$twig = new Environment(new ArrayLoader(['t' => (string) $template['content']]), ['strict_variables' => false]);

		return $twig->render('t', $data);
	}//end render()

	/**
	 * Each portal document's data, as its caller sends it, and the texts
	 * that must appear in the rendered document.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: list<string>}>
	 */
	public static function documents(): array {
		$common = [
			'title' => 'Bewijs van inschrijving, schooljaar 2026-2027',
			'learnerName' => 'Milan de Vries',
			'cohortName' => 'Mechatronica 6.7',
			'programmeId' => 'p-1',
			'schoolYear' => '2026-2027',
			'issuedOn' => '2026-11-29',
		];

		return [
			'proof of enrolment' => [
				'proof-of-enrolment',
				$common + ['leerjaar' => 2, 'enrolledOn' => '2025-08-25'],
				['Milan de Vries', 'Mechatronica 6.7', '2026-2027', 'leerjaar 2', '2025-08-25', '2026-11-29'],
			],
			'results overview' => [
				'results-overview',
				$common + ['results' => [
					['subject' => 'Rekenen', 'value' => 7.5, 'passed' => true, 'passedText' => 'Behaald'],
					['subject' => 'Engels', 'value' => 5.1, 'passed' => false, 'passedText' => 'Niet behaald'],
				]],
				['Milan de Vries', 'Rekenen', '7.5', 'Behaald', 'Engels', 'Niet behaald'],
			],
			'permission answer' => [
				'permission-answer',
				[
					'title' => 'Uw antwoord op "Schoolreis"',
					'requestTitle' => 'Schoolreis',
					'explanation' => 'Een dag naar het museum.',
					'happensOn' => '2026-12-10',
					'learnerName' => 'Noor Jansen',
					'answer' => 'yes',
					'answerText' => 'Ja, ik geef toestemming',
					'answeredAt' => '2026-11-29T10:00:00+01:00',
					'assuranceLevel' => 'substantieel',
				],
				['Schoolreis', 'Een dag naar het museum.', '2026-12-10', 'Noor Jansen', 'Ja, ik geef toestemming', 'substantieel'],
			],
		];
	}//end documents()

	/**
	 * The default template exists and renders every field its caller sends.
	 *
	 * @param string               $slug     The template slug the caller names.
	 * @param array<string, mixed> $data     What the caller sends.
	 * @param list<string>         $expected Texts the document must show.
	 *
	 * @return void
	 *
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#scenario-each-portal-document-has-a-default-template
	 */
	#[DataProvider('documents')]
	public function testThePortalDocumentHasADefaultTemplateThatShowsItsData(string $slug, array $data, array $expected): void {
		$template = $this->defaultTemplate(slug: $slug);
		$this->assertNotNull(actual: $template, message: 'no namespace-wide default template for '.$slug);

		$html = $this->render(template: $template, data: $data);
		foreach ($expected as $text) {
			$this->assertStringContainsString(needle: htmlspecialchars($text, ENT_QUOTES), haystack: $html, message: $slug.' misses '.$text);
		}
	}//end testThePortalDocumentHasADefaultTemplateThatShowsItsData()

	/**
	 * A field the caller leaves empty leaves no empty label behind.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-render-returns-the-pdf/specs/report-render-api/spec.md#scenario-each-portal-document-has-a-default-template
	 */
	public function testAnEmptyOptionalFieldLeavesNoLabel(): void {
		$template = $this->defaultTemplate(slug: 'proof-of-enrolment');
		$this->assertNotNull(actual: $template);

		$data = ['title' => 'T', 'learnerName' => 'Milan', 'schoolYear' => '2026-2027', 'issuedOn' => '2026-11-29'];
		$html = $this->render(template: $template, data: $data);

		$this->assertStringNotContainsString(needle: 'leerjaar', haystack: $html);
		$this->assertStringNotContainsString(needle: 'Ingeschreven sinds', haystack: $html);
	}//end testAnEmptyOptionalFieldLeavesNoLabel()
}//end class
