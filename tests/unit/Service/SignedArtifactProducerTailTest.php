<?php

/**
 * Unit tests for SignedArtifactProducer: the refusals around reading and storing
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\FinalDocumentService;
use OCA\Filinq\Service\SignedArtifactProducer;
use OCA\Filinq\Service\Signing\RecipientRole;
use OCA\Filinq\Service\Signing\RecipientSplit;
use OCA\Filinq\Service\Signing\SigningProviderFactory;
use OCA\Filinq\Service\Signing\SigningProviderInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A signature is refused loudly when the document cannot be found, read or stored.
 */
#[CoversClass(SignedArtifactProducer::class)]
#[UsesClass(RecipientRole::class)]
#[UsesClass(RecipientSplit::class)]
class SignedArtifactProducerTailTest extends TestCase {

	/**
	 * The producer over a root folder and a provider.
	 *
	 * @param IRootFolder                   $root     The root folder.
	 * @param SigningProviderInterface|null $provider The provider every name resolves to.
	 *
	 * @return SignedArtifactProducer
	 */
	private function producer(IRootFolder $root, ?SigningProviderInterface $provider = null): SignedArtifactProducer {
		$factory = $this->createMock(SigningProviderFactory::class);
		if ($provider !== null) {
			$factory->method('getProvider')->willReturn($provider);
		}

		return new SignedArtifactProducer(
			providerFactory: $factory,
			userSession: $this->createMock(IUserSession::class),
			request: $this->createMock(IRequest::class),
			rootFolder: $root,
			finalDocuments: $this->createMock(FinalDocumentService::class),
		);
	}//end producer()

	/**
	 * A root whose initiator folder holds the file under id 11.
	 *
	 * @param File $file The file.
	 *
	 * @return IRootFolder
	 */
	private function rootHolding(File $file): IRootFolder {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(11)->willReturn([$file]);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('griffier')->willReturn($folder);
		return $root;
	}//end rootHolding()

	/**
	 * A request without a document is refused before anything is read.
	 *
	 * @return void
	 */
	public function testARequestWithoutADocumentIsRefused(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->expects($this->never())->method('getUserFolder');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('the request has no document file id');
		$this->producer(root: $root)->produce(request: ['initiatorUserId' => 'griffier']);
	}//end testARequestWithoutADocumentIsRefused()

	/**
	 * A document that cannot be read is refused naming why.
	 *
	 * @return void
	 */
	public function testAnUnreadableDocumentIsRefused(): void {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willThrowException(new RuntimeException('storage offline'));
		$file->expects($this->never())->method('putContent');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Cannot read the document to sign: storage offline');
		$this->producer(root: $this->rootHolding(file: $file))->produce(request: ['documentFileId' => 11, 'initiatorUserId' => 'griffier']);
	}//end testAnUnreadableDocumentIsRefused()

	/**
	 * A signed artifact that cannot be written is refused; an external actor
	 * without an email signs as "External signer", and malformed typed values are skipped.
	 *
	 * @return void
	 */
	public function testAnUnstorableArtifactIsRefusedAfterSigningAsTheExternalSigner(): void {
		$file = $this->createMock(File::class);
		$file->method('getContent')->willReturn('%PDF-1.7');
		$file->method('putContent')->willThrowException(new RuntimeException('quota exceeded'));
		$context = [];
		$provider = $this->createMock(SigningProviderInterface::class);
		$provider->expects($this->once())->method('produceSignedArtifact')->willReturnCallback(
			static function (string $content, array $given) use (&$context): string {
				$context = $given;
				return '%PDF-signed';
			}
		);
		$request = [
			'documentFileId' => 11,
			'initiatorUserId' => 'griffier',
			'fieldPlacements' => [['type' => 'text', 'signerIndex' => 0]],
			'signerIds' => ['s-1'],
		];
		$signers = ['s-1' => ['email' => 'a@example.org', 'fieldValues' => ['not an entry', ['placement' => 0, 'value' => 'Ja']]]];

		try {
			$this->producer(root: $this->rootHolding(file: $file), provider: $provider)->produce(request: $request, verifiedActor: ['email' => ''], signers: $signers);
			$this->fail('An artifact that cannot be stored must be refused');
		} catch (RuntimeException $e) {
			$this->assertSame('Cannot store the signed artifact as a new file version: quota exceeded', $e->getMessage());
		}

		$this->assertSame('External signer', $context['signer']);
		$this->assertSame('Ja', $context['fieldPlacements'][0]['value']);
	}//end testAnUnstorableArtifactIsRefusedAfterSigningAsTheExternalSigner()

	/**
	 * A folder that cannot be opened is the same 403 as a file the initiator cannot read.
	 *
	 * @return void
	 */
	public function testAnUnopenableFolderIsA403(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('no such user'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(403);
		$this->producer(root: $root)->initiatorDocument(fileId: '11', initiatorUserId: 'griffier');
	}//end testAnUnopenableFolderIsA403()
}//end class
