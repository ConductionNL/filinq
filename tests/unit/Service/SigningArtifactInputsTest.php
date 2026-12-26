<?php

/**
 * Tests for the SigningArtifactInputs trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-signing/spec.md
 * @spec openspec/specs/portal-signing-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\SigningArtifactInputs;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A signed artifact records who signed, with what evidence, on the initiator's own file.
 */
class SigningArtifactInputsTest extends TestCase {

	/**
	 * The context names the signed-in signer, splits signers from accept-only recipients, and keeps the recorded evidence.
	 *
	 * @return void
	 */
	public function testTheContextRecordsTheSignerAndEvidence(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getDisplayName')->willReturn('Anna de Vries');
		$host = $this->host(user: $user);

		$context = $host->context(request: [
			'signerIds' => ['a', 'b'],
			'accepterIds' => ['b'],
			'consentBasis' => ['art' => '6.1.a'],
			'signerEvidence' => [],
			'externalId' => 'ext-1',
		], verifiedActor: null);

		$this->assertSame(expected: 'Anna de Vries', actual: $context['signer']);
		$this->assertSame(expected: ['a'], actual: $context['signers']);
		$this->assertSame(expected: ['b'], actual: $context['accepted']);
		$this->assertSame(expected: '10.0.0.1', actual: $context['ip']);
		$this->assertSame(expected: 'SES', actual: $context['level']);
		$this->assertSame(expected: ['art' => '6.1.a'], actual: $context['consentBasis']);
		$this->assertArrayNotHasKey(key: 'signerEvidence', array: $context);
		$this->assertSame(expected: 'ext-1', actual: $context['externalId']);
	}//end testTheContextRecordsTheSignerAndEvidence()

	/**
	 * A portal signer is named by e-mail (else as external), and the verified portal fields are kept.
	 *
	 * @return void
	 */
	public function testAPortalSignerKeepsItsVerifiedFields(): void {
		$host  = $this->host(user: null);
		$actor = ['email' => 'jan@example.org', 'subjectRef' => 'sub-1', 'trust' => 'eidas-high', 'jti' => '', 'identityRef' => null];

		$context = $host->context(request: ['signatureLevel' => 'AES'], verifiedActor: $actor);

		$this->assertSame(expected: 'jan@example.org', actual: $context['signer']);
		$this->assertSame(expected: 'AES', actual: $context['level']);
		$this->assertSame(expected: 'sub-1', actual: $context['portalSubjectRef']);
		$this->assertSame(expected: 'eidas-high', actual: $context['portalTrust']);
		$this->assertArrayNotHasKey(key: 'portalJti', array: $context);
		$this->assertArrayNotHasKey(key: 'portalIdentityRef', array: $context);
		$this->assertSame(expected: 'External signer', actual: $host->context(request: [], verifiedActor: ['email' => ''])['signer']);
		$this->assertSame(expected: 'Unknown', actual: $host->context(request: [], verifiedActor: null)['signer']);
	}//end testAPortalSignerKeepsItsVerifiedFields()

	/**
	 * The document is the initiator's own file; anything else is refused with 403.
	 *
	 * @return void
	 */
	public function testTheDocumentIsTheInitiatorsOwnFile(): void {
		$file   = $this->createMock(originalClassName: File::class);
		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getById')->willReturnMap([[42, [$this->createMock(originalClassName: Folder::class), $file]], [43, []]]);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->with('anna')->willReturn($folder);
		$host = $this->host(user: null, root: $root);

		$this->assertSame(expected: $file, actual: $host->initiatorDocument(fileId: '42', initiatorUserId: 'anna'));

		foreach ([[43, 'anna'], ['x', 'anna'], [42, '']] as [$fileId, $initiator]) {
			try {
				$host->initiatorDocument(fileId: $fileId, initiatorUserId: $initiator);
				$this->fail(message: 'Expected a refusal');
			} catch (RuntimeException $e) {
				$this->assertSame(expected: 403, actual: $e->getCode());
			}
		}
	}//end testTheDocumentIsTheInitiatorsOwnFile()

	/**
	 * A host with a request from 10.0.0.1, the given signed-in user, and the given root folder.
	 *
	 * @param IUser|null       $user The signed-in user.
	 * @param IRootFolder|null $root The root folder.
	 *
	 * @return SigningArtifactInputsHost
	 */
	private function host(?IUser $user, ?IRootFolder $root=null): SigningArtifactInputsHost {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getRemoteAddress')->willReturn('10.0.0.1');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new SigningArtifactInputsHost(
			request: $request,
			userSession: $session,
			rootFolder: ($root ?? $this->createMock(originalClassName: IRootFolder::class))
		);
	}//end host()
}//end class

/**
 * A host for the trait with the request, session and root folder it reads.
 */
class SigningArtifactInputsHost {
	use SigningArtifactInputs;

	/**
	 * Hold what the trait reads.
	 *
	 * @param IRequest     $request     The request.
	 * @param IUserSession $userSession The session.
	 * @param IRootFolder  $rootFolder  The root folder.
	 */
	public function __construct(private IRequest $request, private IUserSession $userSession, private IRootFolder $rootFolder) {
	}

	/**
	 * The signing context.
	 *
	 * @param array<string, mixed>      $request       The signing request.
	 * @param array<string, mixed>|null $verifiedActor The portal signer, or null.
	 *
	 * @return array<string, mixed>
	 */
	public function context(array $request, ?array $verifiedActor): array {
		return $this->buildContext(request: $request, verifiedActor: $verifiedActor);
	}
}//end class
