<?php

/**
 * Unit tests for PageScopeBurner: a burn that fails removes the copy, even when the removal fails too.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Review;

use OCA\Filinq\Service\Review\ImageSeamGateway;
use OCA\Filinq\Service\Review\PageScopeBurner;
use OCA\Filinq\Service\Review\ScopeDecisionRefusedException;
use OCA\Filinq\Service\Review\ScopeDecisionStore;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The failing burn.
 */
#[CoversClass(PageScopeBurner::class)]
class PageScopeBurnerTest extends TestCase {

	/**
	 * A copy that cannot be removed after a failed burn still ends in the refusal, and the link is marked pending.
	 *
	 * @return void
	 */
	public function testAFailedRemovalDoesNotHideTheRefusal(): void {
		$scopes = $this->createMock(ScopeDecisionStore::class);
		$scopes->method('decisionsFor')->willReturn([['scope' => 'page', 'fromPage' => 2, 'bases' => ['5.1.2.e']]]);
		$scopes->expects($this->once())->method('markPending')->with(7);
		$output = $this->createMock(File::class);
		$output->method('getMimeType')->willReturn('application/vnd.oasis.opendocument.text');
		$output->expects($this->once())->method('delete')->willThrowException(new RuntimeException('locked'));
		$output->expects($this->never())->method('putContent');

		try {
			(new PageScopeBurner(seam: $this->createMock(ImageSeamGateway::class), scopes: $scopes))->burnInto(sourceFileId: 7, output: $output);
			$this->fail('A failed burn was not refused.');
		} catch (ScopeDecisionRefusedException $e) {
			$this->assertSame(
				'The decided pages could not be burned, so the anonymised copy was removed: the output of this run is not a PDF.',
				$e->getMessage()
			);
		}
	}//end testAFailedRemovalDoesNotHideTheRefusal()
}//end class
