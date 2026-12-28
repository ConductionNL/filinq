<?php

/**
 * SigningEnvelopeDraft: documents without a file id of their own, and the title and names it falls back to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\SigningEnvelope
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\SigningEnvelope;

use OCA\Filinq\Service\SigningEnvelope\SigningEnvelopeDraft;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SigningEnvelopeDraft::class)]
class SigningEnvelopeDraftTest extends TestCase {

	/**
	 * A repeated or missing file id is refused with 400, naming the document's position.
	 *
	 * @return void
	 */
	public function testEveryDocumentNeedsAFileIdOfItsOwn(): void {
		foreach ([[['documentFileId' => '7'], ['documentFileId' => '7']], [['documentFileId' => '7'], ['documentName' => 'b']]] as $documents) {
			try {
				new SigningEnvelopeDraft(input: ['documents' => $documents]);
				$this->fail('A document without its own file id was accepted.');
			} catch (RuntimeException $e) {
				$this->assertSame('Document 2 needs a file id of its own', $e->getMessage());
				$this->assertSame(400, $e->getCode());
			}
		}

	}//end testEveryDocumentNeedsAFileIdOfItsOwn()

	/**
	 * Without a title the first document's name is the title; a document without a name is named by its file id.
	 *
	 * @return void
	 */
	public function testTitleAndNamesFallBack(): void {
		$draft = new SigningEnvelopeDraft(input: ['title' => '  ', 'documents' => [['documentFileId' => '7', 'documentName' => 'besluit.pdf'], ['documentFileId' => ' 8 ']]]);

		$this->assertSame([['documentFileId' => '7', 'documentName' => 'besluit.pdf'], ['documentFileId' => '8', 'documentName' => '8']], $draft->documents);
		$this->assertSame('besluit.pdf', $draft->record(requestRefs: ['r-1', 'r-2'], userId: 'alice')['title']);

	}//end testTitleAndNamesFallBack()
}//end class
