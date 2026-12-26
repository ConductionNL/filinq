<?php

/**
 * Tests for CorrespondenceLetterHtml.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/letter-correspondence-generation/spec.md#requirement-huisstijl-default-configuration
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\CorrespondenceLetterHtml;
use OCA\Filinq\Service\TemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A letter renders between its house style's header and footer.
 */
#[CoversClass(CorrespondenceLetterHtml::class)]
class CorrespondenceLetterHtmlTest extends TestCase {

	/**
	 * The header and footer frame the body, and only they see the house style.
	 *
	 * @return void
	 */
	public function testTheHouseStyleFramesTheBody(): void {
		$seen      = [];
		$huisstijl = ['headerHtml' => 'HEAD', 'footerHtml' => 'FOOT'];
		$renderer  = $this->renderer(seen: $seen);

		$html = (new CorrespondenceLetterHtml(renderer: $renderer, huisstijl: $huisstijl))->render(templateContent: 'BODY', data: ['name' => 'Jan']);

		$this->assertSame(expected: '[HEAD][BODY][FOOT]', actual: $html);
		$this->assertSame(expected: ['HEAD', 'BODY', 'FOOT'], actual: array_column($seen, 'template'));
		$this->assertSame(expected: $huisstijl, actual: $seen[0]['data']['huisstijl']);
		$this->assertArrayNotHasKey(key: 'huisstijl', array: $seen[1]['data']);
		$this->assertSame(expected: 'Jan', actual: $seen[2]['data']['name']);
	}//end testTheHouseStyleFramesTheBody()

	/**
	 * Without a house style, or with an empty header, only the body renders.
	 *
	 * @return void
	 */
	public function testNoHouseStyleRendersTheBodyAlone(): void {
		$seen = [];

		$bare       = new CorrespondenceLetterHtml(renderer: $this->renderer(seen: $seen), huisstijl: null);
		$onlyFooter = new CorrespondenceLetterHtml(renderer: $this->renderer(seen: $seen), huisstijl: ['headerHtml' => '', 'footerHtml' => 'FOOT']);

		$this->assertSame(expected: '[BODY]', actual: $bare->render(templateContent: 'BODY', data: []));
		$this->assertSame(expected: '[BODY][FOOT]', actual: $onlyFooter->render(templateContent: 'BODY', data: []));
	}//end testNoHouseStyleRendersTheBodyAlone()

	/**
	 * A renderer that wraps each template in brackets and records what it rendered with.
	 *
	 * @param list<array{template: string, data: array<string, mixed>}> $seen The calls, in order.
	 *
	 * @return TemplateRenderer&MockObject
	 */
	private function renderer(array &$seen): TemplateRenderer {
		$renderer = $this->createMock(originalClassName: TemplateRenderer::class);
		$renderer->method('renderTemplate')->willReturnCallback(
			static function (string $templateContent, array $data) use (&$seen): string {
				$seen[] = ['template' => $templateContent, 'data' => $data];
				return '['.$templateContent.']';
			}
		);

		return $renderer;
	}//end renderer()
}//end class
