<?php

/**
 * The beta-alignment audit, as checks on info.xml and the docs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\AppInfo
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/beta-alignment/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\AppInfo;

use OCA\Filinq\Service\DocumentService;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClassConstant;
use SimpleXMLElement;

/**
 * What the audit flags stays fixed: a language-less summary, a dead docs host,
 * and a docs claim about a WCAG service lib/ does not have.
 */
class BetaAlignmentTest extends TestCase {

	private const ROOT = __DIR__ . '/../../..';

	/**
	 * Document generation supports PDF, ODF, HTML and DOCX, and not the spreadsheet formats a product page might claim.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-a-claim-about-output-format-matches-the-codes-supported-set
	 */
	public function testGenerationSupportsPdfOdfHtmlAndDocx(): void {
		$formats = (new ReflectionClassConstant(DocumentService::class, 'VALID_FORMATS'))->getValue();

		$this->assertEqualsCanonicalizing(['pdf', 'odf', 'html', 'docx'], $formats);
		$this->assertNotContains('xlsx', $formats);

	}//end testGenerationSupportsPdfOdfHtmlAndDocx()

	/**
	 * Every summary carries a language; English and Dutch are both there and the Dutch one is a translation.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-infoxml-has-a-single-language-less-summary
	 */
	public function testTheSummaryIsSplitIntoEnglishAndDutch(): void {
		$summaries = [];
		foreach ($this->info()->summary as $summary) {
			$lang = (string)$summary['lang'];
			$this->assertNotSame('', $lang, 'info.xml has a <summary> without a lang attribute');
			$summaries[$lang] = trim((string)$summary);
		}

		$this->assertArrayHasKey('en', $summaries);
		$this->assertArrayHasKey('nl', $summaries);
		$this->assertNotSame('', $summaries['nl']);
		$this->assertNotSame($summaries['en'], $summaries['nl'], 'the Dutch summary is the English text');
	}//end testTheSummaryIsSplitIntoEnglishAndDutch()

	/**
	 * The documentation links point at the live docs site the docs/ Docusaurus build deploys to, not the old gitbook host.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-infoxml-points-at-a-dead-docs-host
	 */
	public function testTheDocumentationLinksPointAtTheLiveDocsSite(): void {
		$config = (string)file_get_contents(self::ROOT . '/docs/docusaurus.config.js');
		$this->assertSame(1, preg_match("/^\s*url:\s*'([^']+)'/m", $config, $match));
		$site = rtrim($match[1], '/');

		$links = 0;
		foreach (['user', 'admin', 'developer'] as $kind) {
			foreach ($this->info()->documentation->{$kind} as $link) {
				$links++;
				$url = (string)$link;
				$this->assertStringNotContainsString('gitbook.io', $url);
				$this->assertStringStartsWith($site, $url, $kind . ' documentation link is not on ' . $site);
			}
		}

		$this->assertGreaterThan(0, $links);
	}//end testTheDocumentationLinksPointAtTheLiveDocsSite()

	/**
	 * No docs page claims a WCAG compliance service unless lib/ has one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/beta-alignment/spec.md#scenario-a-claim-references-a-service-that-does-not-exist-in-lib
	 */
	public function testNoDocsPageClaimsAWcagServiceLibDoesNotHave(): void {
		$libHasIt = $this->anyFileMatches(dir: self::ROOT . '/lib', pattern: '/wcagService|class\s+Wcag\w*/i', extensions: ['php']);
		if ($libHasIt === true) {
			$this->addToAssertionCount(1);
			return;
		}

		$docsClaimIt = $this->anyFileMatches(dir: self::ROOT . '/docs', pattern: '/\$wcagService|->checkCompliance\(/', extensions: ['md', 'mdx']);
		$this->assertFalse($docsClaimIt, 'a docs page describes a WCAG service that does not exist in lib/');
	}//end testNoDocsPageClaimsAWcagServiceLibDoesNotHave()

	/**
	 * The parsed info.xml.
	 *
	 * @return SimpleXMLElement The document.
	 */
	private function info(): SimpleXMLElement {
		$xml = simplexml_load_file(self::ROOT . '/appinfo/info.xml');
		$this->assertInstanceOf(SimpleXMLElement::class, $xml);
		return $xml;
	}//end info()

	/**
	 * Whether any file under a directory, with one of the extensions, matches a pattern.
	 *
	 * @param string        $dir        The directory.
	 * @param string        $pattern    The regular expression.
	 * @param array<string> $extensions The file extensions.
	 *
	 * @return bool True on a match.
	 */
	private function anyFileMatches(string $dir, string $pattern, array $extensions): bool {
		$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
		foreach ($files as $file) {
			$path = $file->getPathname();
			if (str_contains($path, '/node_modules/') === true || in_array($file->getExtension(), $extensions, true) === false) {
				continue;
			}

			if (preg_match($pattern, (string)file_get_contents($path)) === 1) {
				return true;
			}
		}

		return false;
	}//end anyFileMatches()
}//end class
