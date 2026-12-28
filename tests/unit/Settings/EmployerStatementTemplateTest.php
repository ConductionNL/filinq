<?php

/**
 * Unit tests for the seeded employer statement template
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-templates-employer-statement/specs
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Settings;

use OCA\Filinq\Service\Charts\CartesianChartRenderer;
use OCA\Filinq\Service\Charts\CartesianFrame;
use OCA\Filinq\Service\Charts\ChartLabelFormatter;
use OCA\Filinq\Service\Charts\ChartLegendRenderer;
use OCA\Filinq\Service\Charts\ChartSvgRenderer;
use OCA\Filinq\Service\Charts\PieChartRenderer;
use OCA\Filinq\Service\Charts\TableCellFormatter;
use OCA\Filinq\Service\Charts\TableHtmlRenderer;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The seeded werkgeversverklaring renders, through the real sandbox, from
 * the data humaniq sends: merged values, "niet opgegeven" for what is
 * missing, and never a BSN.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(TemplateRenderer::class)]
#[UsesClass(ChartSvgRenderer::class)]
#[UsesClass(TableHtmlRenderer::class)]
#[UsesClass(CartesianChartRenderer::class)]
#[UsesClass(CartesianFrame::class)]
#[UsesClass(ChartLabelFormatter::class)]
#[UsesClass(ChartLegendRenderer::class)]
#[UsesClass(PieChartRenderer::class)]
#[UsesClass(TableCellFormatter::class)]
class EmployerStatementTemplateTest extends TestCase {

	/**
	 * The label of the statement's line on an intention to extend.
	 *
	 * @var string
	 */
	private const EXTENSION_LINE = 'Voornemen tot verlenging of vast dienstverband: ';

	/**
	 * The seeded template object.
	 *
	 * @return array<string, mixed>
	 */
	private function seed(): array {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$this->assertIsArray($register);
		$matches = array_values(
			array_filter(
				$register['components']['objects'],
				static fn (array $o): bool => ($o['@self']['schema'] ?? '') === 'template' && ($o['@self']['slug'] ?? '') === 'werkgeversverklaring-standaard'
			)
		);
		$this->assertCount(1, $matches);

		return $matches[0];

	}//end seed()

	/**
	 * Render the seeded content with data.
	 *
	 * @param array<string, mixed> $data The merge data.
	 *
	 * @return string The rendered HTML.
	 */
	private function render(array $data): string {
		$renderer = new TemplateRenderer($this->createMock(LoggerInterface::class), new ChartSvgRenderer(), new TableHtmlRenderer());

		return $renderer->renderTemplate($this->seed()['content'], $data);

	}//end render()

	/**
	 * The employee, as humaniq resolves it, with a BSN the template must never print.
	 *
	 * @return array<string, mixed>
	 */
	private static function employee(): array {
		return [
			'firstName' => 'Sanne',
			'lastName' => 'de Vries',
			'dateOfBirth' => '1990-04-12',
			'startDate' => '2019-02-01',
			'grossMonthlySalary' => 3850.5,
			'employeeNumber' => 'P-1042',
			'bsn' => '123456782',
		];

	}//end employee()

	/**
	 * Exactly one template in namespace hrmq with category werkgeversverklaring, versioned for in-place edits.
	 *
	 * @return void
	 */
	public function testHumaniqFindsExactlyOneTemplate(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$hits = array_filter(
			$register['components']['objects'],
			static fn (array $o): bool => ($o['@self']['schema'] ?? '') === 'template' && ($o['namespace'] ?? '') === 'hrmq' && ($o['category'] ?? '') === 'werkgeversverklaring'
		);

		$this->assertCount(1, $hits);
		$seed = $this->seed();
		$this->assertSame('1.0.0', $seed['@self']['version']);
		$this->assertSame(['A4', 'P'], [$seed['format'], $seed['orientation']]);

	}//end testHumaniqFindsExactlyOneTemplate()

	/**
	 * A permanent contract merges every value, the year salary and the statement block, and no BSN.
	 *
	 * @return void
	 */
	public function testAPermanentContractMergesEverything(): void {
		$html = $this->render(
			[
				'employer' => ['name' => 'Gemeente Zuiddrecht', 'address' => 'Markt 1, Zuiddrecht', 'kvkNumber' => '12345678', 'city' => 'Zuiddrecht', 'signatoryName' => 'P. Jansen', 'signatoryTitle' => 'Hoofd HR'],
				'Employee' => self::employee(),
				'EmploymentContract' => ['type' => 'permanent', 'startDate' => '2019-02-01', 'endDate' => null, 'hoursPerWeek' => 36],
				'document' => ['requestedAt' => '2026-11-13'],
				'statement' => ['holidayAllowance' => '8%', 'endOfYearPayment' => '8,3%', 'extensionIntended' => 'niet van toepassing', 'wageGarnishment' => 'nee', 'remarks' => 'Geen proeftijd.'],
			]
		);

		foreach (['Gemeente Zuiddrecht', 'Sanne de Vries', '12-04-1990', 'P-1042', '01-02-2019', 'onbepaalde tijd', 'Einddatum: geen', 'Uren per week: 36', '3.850,50', '46.206,00', 'Vakantietoeslag: 8%', 'Geen proeftijd.', 'te Zuiddrecht op 13-11-2026', 'Hoofd HR'] as $expected) {
			$this->assertStringContainsString($expected, $html);
		}

		$this->assertStringNotContainsString('niet opgegeven', $html);
		$this->assertStringNotContainsString('123456782', $html, 'the statement never carries a BSN');

	}//end testAPermanentContractMergesEverything()

	/**
	 * A permanent contract rendered without a statement block shows what humaniq sends and reads "niet opgegeven" for the rest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/hr-document-templates/spec.md#scenario-a-statement-for-a-permanent-contract
	 */
	public function testAPermanentContractWithoutAStatementBlockSaysNotStatedForTheRest(): void {
		$html = $this->render(
			[
				'employer' => ['name' => 'Gemeente Zuiddrecht', 'kvkNumber' => '12345678'],
				'Employee' => ['firstName' => 'Piet', 'lastName' => 'Jansen', 'dateOfBirth' => '1985-06-30', 'grossMonthlySalary' => 3800, 'bsn' => '123456782'],
				'EmploymentContract' => ['type' => 'permanent', 'startDate' => '2024-03-01', 'endDate' => null, 'hoursPerWeek' => 36],
			]
		);

		foreach (['Naam: Gemeente Zuiddrecht', 'KvK-nummer: 12345678', 'Naam: Piet Jansen', 'Geboortedatum: 30-06-1985', 'Soort dienstverband: onbepaalde tijd', 'Ingangsdatum: 01-03-2024', 'Uren per week: 36', 'Bruto maandsalaris: &euro; 3.800,00', 'Vakantietoeslag: niet opgegeven'] as $expected) {
			$this->assertStringContainsString($expected, $html);
		}

		$this->assertStringNotContainsString('123456782', $html, 'the statement never carries a BSN');

	}//end testAPermanentContractWithoutAStatementBlockSaysNotStatedForTheRest()

	/**
	 * A fixed-term contract shows its end date, and every item humaniq does not hold reads "niet opgegeven".
	 *
	 * @return void
	 */
	public function testAFixedTermContractWithMissingItemsSaysNotStated(): void {
		$employee = self::employee();
		unset($employee['grossMonthlySalary'], $employee['dateOfBirth']);

		$html = $this->render(
			[
				'employer' => ['name' => 'Gemeente Zuiddrecht'],
				'Employee' => $employee,
				'EmploymentContract' => ['type' => 'temporary', 'startDate' => '2026-01-01', 'endDate' => '2026-12-31', 'hoursPerWeek' => 24],
			]
		);

		$this->assertStringContainsString('bepaalde tijd', $html);
		$this->assertStringContainsString('Einddatum: 31-12-2026', $html);
		$this->assertStringContainsString('Geboortedatum: niet opgegeven', $html);
		$this->assertStringContainsString('Bruto maandsalaris: niet opgegeven', $html);
		$this->assertStringContainsString('Vakantietoeslag: niet opgegeven', $html);
		$this->assertStringContainsString('Loonbeslag of looncessie: niet opgegeven', $html);
		$this->assertStringContainsString('op niet opgegeven', $html, 'no request date is never printed as today');
		$this->assertStringContainsString(needle: 'Aldus naar waarheid ingevuld op ', haystack: $html, message: 'no employer city leaves the place out');
		$this->assertStringNotContainsString(needle: 'ingevuld te', haystack: $html, message: 'never "ingevuld te niet opgegeven"');
		$this->assertStringNotContainsString('123456782', $html);

	}//end testAFixedTermContractWithMissingItemsSaysNotStated()

	/**
	 * A fixed-term contract with an intention to extend shows its end date and a sentence, never "1".
	 *
	 * @spec openspec/specs/hr-document-templates/spec.md#scenario-a-fixed-term-contract-with-an-intention-to-extend
	 *
	 * @return void
	 */
	public function testAnIntentionToExtendReadsAsASentence(): void {
		$contract = ['type' => 'temporary', 'startDate' => '2025-03-01', 'endDate' => '2027-02-28'];
		$html = $this->render(data: ['EmploymentContract' => $contract, 'statement' => ['extensionIntended' => true]]);

		$this->assertStringContainsString(needle: 'Einddatum: 28-02-2027', haystack: $html);
		$this->assertStringContainsString(needle: self::EXTENSION_LINE.'ja, de werkgever is van plan het dienstverband te verlengen</p>', haystack: $html);
	}//end testAnIntentionToExtendReadsAsASentence()

	/**
	 * No intention to extend reads as a sentence, never an empty value.
	 *
	 * @spec openspec/specs/hr-document-templates/spec.md#scenario-no-intention-to-extend
	 *
	 * @return void
	 */
	public function testNoIntentionToExtendReadsAsASentence(): void {
		$html = $this->render(data: ['statement' => ['extensionIntended' => false]]);

		$sentence = 'nee, de werkgever is niet van plan het dienstverband te verlengen</p>';
		$this->assertStringContainsString(needle: self::EXTENSION_LINE.$sentence, haystack: $html);
	}//end testNoIntentionToExtendReadsAsASentence()

	/**
	 * A text value is printed as it is, and a missing one reads "niet opgegeven".
	 *
	 * @spec openspec/specs/hr-document-templates/spec.md#scenario-a-text-value-is-printed-as-it-is
	 *
	 * @return void
	 */
	public function testATextIntentionIsPrintedAsItIs(): void {
		$html = $this->render(data: ['statement' => ['extensionIntended' => 'niet van toepassing']]);
		$this->assertStringContainsString(needle: self::EXTENSION_LINE.'niet van toepassing</p>', haystack: $html);
		$this->assertStringContainsString(needle: self::EXTENSION_LINE.'niet opgegeven</p>', haystack: $this->render(data: []));
	}//end testATextIntentionIsPrintedAsItIs()

	/**
	 * The name and description carry a Dutch and an English form through the
	 * template's translatable fields; the statement itself stays Dutch.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-templates-employer-statement/specs/hr-document-templates/spec.md
	 */
	public function testTheNameAndDescriptionHaveADutchAndAnEnglishForm(): void {
		$register = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json'), true);
		$properties = $register['components']['schemas']['template']['properties'];
		$seed = $this->seed();

		foreach (['name', 'description'] as $field) {
			$this->assertTrue($properties[$field]['translatable'] ?? false, $field . ' is translatable on the schema');
			$this->assertIsArray($seed[$field], $field . ' is language-keyed');
			$this->assertSame(['nl', 'en'], array_keys($seed[$field]));
			$this->assertNotSame($seed[$field]['nl'], $seed[$field]['en'], 'the English form is written out, not copied');
		}

		$this->assertSame('Werkgeversverklaring (standaard)', $seed['name']['nl']);
		$this->assertSame('Employer statement (standard)', $seed['name']['en']);
		$this->assertIsString($seed['content'], 'the statement text stays Dutch only');
		$this->assertStringContainsString('Werkgeversverklaring', $seed['content']);

	}//end testTheNameAndDescriptionHaveADutchAndAnEnglishForm()
}//end class
