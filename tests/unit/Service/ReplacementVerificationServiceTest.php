<?php

/**
 * Unit tests for ReplacementVerificationService.
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ReplacementVerificationService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Text is read only from text-like nodes, and entities without text are not counted as found.
 */
#[CoversClass(ReplacementVerificationService::class)]
class ReplacementVerificationServiceTest extends TestCase {

	/**
	 * A node double with a MIME type and content, or a content read that throws.
	 *
	 * @param string      $mime    The MIME type.
	 * @param string|null $content The content, or null to throw.
	 *
	 * @return object The node.
	 */
	private function node(string $mime, ?string $content): object {
		return new class ($mime, $content) {
			/**
			 * @param string      $mime    The MIME type.
			 * @param string|null $content The content.
			 */
			public function __construct(private string $mime, private ?string $content) {
			}

			/**
			 * @return string
			 */
			public function getMimeType(): string {
				return $this->mime;
			}

			/**
			 * @return string
			 */
			public function getContent(): string {
				if ($this->content === null) {
					throw new RuntimeException('storage gone');
				}

				return $this->content;
			}
		};
	}//end node()

	/**
	 * Only a text-like node with content yields text.
	 *
	 * @return void
	 */
	public function testReadNodeText(): void {
		$service = new ReplacementVerificationService(logger: $this->createMock(LoggerInterface::class));

		$this->assertNull($service->readNodeText(node: 'not a node'));
		$this->assertNull($service->readNodeText(node: new \stdClass()));
		$this->assertNull($service->readNodeText(node: $this->node(mime: 'application/pdf', content: '%PDF')));
		$this->assertNull($service->readNodeText(node: $this->node(mime: 'text/plain', content: '')));
		$this->assertSame('Jan', $service->readNodeText(node: $this->node(mime: 'text/plain', content: 'Jan')));
		$this->assertSame('{}', $service->readNodeText(node: $this->node(mime: 'application/json', content: '{}')));
		$this->assertSame('a: 1', $service->readNodeText(node: $this->node(mime: 'application/x-yaml', content: 'a: 1')));
	}//end testReadNodeText()

	/**
	 * A failing read is logged at debug level and reads as not verifiable.
	 *
	 * @return void
	 */
	public function testAFailingReadIsNull(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('storage gone'));
		$service = new ReplacementVerificationService(logger: $logger);

		$this->assertNull($service->readNodeText(node: $this->node(mime: 'text/csv', content: null)));
	}//end testAFailingReadIsNull()

	/**
	 * An entity without text is attempted but neither applied nor unmatched.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutTextIsSkipped(): void {
		$service = new ReplacementVerificationService(logger: $this->createMock(LoggerInterface::class));

		$result = $service->verify(
			mappedEntities: [['text' => '', 'entityType' => 'PERSON'], ['text' => 'jan', 'entityType' => 'PERSON'], ['text' => 'Piet', 'entityType' => 'PERSON']],
			originalText: 'Beste Jan,'
		);

		$this->assertSame(3, $result['replacementsAttempted']);
		$this->assertSame(1, $result['replacementsApplied']);
		$this->assertTrue($result['replacementsVerified']);
		$this->assertSame([['text' => 'Piet', 'entityType' => 'PERSON']], $result['unmatchedEntities']);
	}//end testAnEntityWithoutTextIsSkipped()

	/**
	 * A verified run that applied fewer replacements than it attempted warns once; a matching run does not.
	 *
	 * @return void
	 */
	public function testLogStatsWarnsOnlyOnADiscrepancy(): void {
		$verification = [
			'replacementsAttempted' => 3,
			'replacementsApplied' => 2,
			'replacementsVerified' => true,
			'unmatchedEntities' => [['text' => 'Piet', 'entityType' => 'PERSON']],
		];

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info');
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('discrepancy'),
			$this->callback(static fn (array $context): bool => $context['fileId'] === 7 && $context['replacementsApplied'] === 2)
		);
		(new ReplacementVerificationService(logger: $logger))->logStats(fileId: 7, verification: $verification, residualCount: 0);

		$quiet = $this->createMock(LoggerInterface::class);
		$quiet->expects($this->never())->method('warning');
		(new ReplacementVerificationService(logger: $quiet))->logStats(
			fileId: 7,
			verification: ['replacementsApplied' => 3] + $verification,
			residualCount: 0
		);

		$unverified = $this->createMock(LoggerInterface::class);
		$unverified->expects($this->never())->method('warning');
		(new ReplacementVerificationService(logger: $unverified))->logStats(
			fileId: 7,
			verification: ['replacementsVerified' => false] + $verification,
			residualCount: 0
		);
	}//end testLogStatsWarnsOnlyOnADiscrepancy()
}//end class
