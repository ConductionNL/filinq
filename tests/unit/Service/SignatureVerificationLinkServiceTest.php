<?php

/**
 * Unit tests for SignatureVerificationLinkService.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-4.1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SignatureVerificationLinkService;
use OCA\Filinq\Service\SigningVerificationService;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\SystemContextSeam;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Minting and finding verification records by token.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversClass(SignatureVerificationLinkService::class)]
#[UsesClass(SigningVerificationService::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
#[UsesClass(SystemContextSeam::class)]
class SignatureVerificationLinkServiceTest extends TestCase {

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objects;

	/**
	 * The verifier.
	 *
	 * @var SigningVerificationService&MockObject
	 */
	private SigningVerificationService&MockObject $verifier;

	/**
	 * The service under test.
	 *
	 * @var SignatureVerificationLinkService
	 */
	private SignatureVerificationLinkService $service;

	/**
	 * Set up.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->objects = $this->createMock(ObjectService::class);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);
		$this->verifier = $this->createMock(SigningVerificationService::class);

		$this->service = new SignatureVerificationLinkService(objectResolver: $resolver, verifier: $this->verifier);

	}//end setUp()

	/**
	 * Minting stores the outcome under a 128-bit token, system-owned and past RBAC, without the bytes.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signature-verification-portal/spec.md#scenario-what-the-record-holds-and-where-it-lives
	 */
	public function testMintStoresTheOutcomeNotTheDocument(): void {
		$bytes = "%PDF-1.7\nsecret contents of the besluit\n%%EOF\n";
		$summary = [['status' => 'verified', 'level' => 'SES', 'method' => 'native', 'signerAsserted' => 'Alice', 'signedAt' => '', 'integrityVerified' => true, 'identityBound' => true]];
		$this->verifier->expects($this->once())->method('summarise')->with($bytes)->willReturn($summary);

		$saved = null;
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true) use (&$saved): array {
				$saved = ['object' => $object, 'register' => $options->target->register, 'schema' => $options->target->schema, 'rbac' => $_rbac, 'unowned' => $options->actor->unowned];
				return $object + ['@self' => ['id' => 'uuid-1']];
			}
		);

		$record = $this->service->mint(signedBytes: $bytes, fileRef: '11:signed:abcd', fileName: 'besluit.pdf');

		$this->assertSame('filinq', $saved['register']);
		$this->assertSame('signatureVerification', $saved['schema']);
		$this->assertFalse($saved['rbac']);
		$this->assertTrue($saved['unowned']);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $saved['object']['token']);
		$this->assertSame(hash('sha256', $bytes), $saved['object']['contentHash']);
		$this->assertSame($summary, $saved['object']['signatures']);
		$this->assertSame('11:signed:abcd', $saved['object']['fileRef']);
		$this->assertSame('besluit.pdf', $saved['object']['fileName']);
		$this->assertFalse($saved['object']['revoked']);
		$this->assertArrayNotHasKey('waarmerkRef', $saved['object']);
		$this->assertStringNotContainsString('secret contents', (string)json_encode($saved['object']), 'no document bytes in the record');
		$this->assertSame($saved['object']['token'], $record['token']);
		$this->assertSame('uuid-1', $record['uuid']);

	}//end testMintStoresTheOutcomeNotTheDocument()

	/**
	 * Two tokens minted in sequence are distinct, well formed and not derivable from each other.
	 *
	 * @return void
	 */
	public function testTokensAreNonEnumerable(): void {
		$this->verifier->method('summarise')->willReturn([]);
		$tokens = [];
		$this->objects->method('saveObject')->willReturnCallback(
			static function (array $object) use (&$tokens): array {
				$tokens[] = $object['token'];
				return $object;
			}
		);

		for ($i = 0; $i < 20; $i++) {
			$this->service->mint(signedBytes: 'same bytes', fileRef: 'same-ref', fileName: 'same.pdf');
		}

		$this->assertCount(20, array_unique($tokens), 'the same input never gives the same token');
		foreach ($tokens as $token) {
			$this->assertTrue(SignatureVerificationLinkService::isWellFormed(token: $token));
		}

		// A counter or a timestamp shares its leading digits with the next
		// token; 64 random bits colliding is not a realistic outcome.
		for ($i = 1; $i < count($tokens); $i++) {
			$this->assertNotSame(substr($tokens[$i - 1], 0, 16), substr($tokens[$i], 0, 16), 'not a counter');
		}

	}//end testTokensAreNonEnumerable()

	/**
	 * A seal reference is stored when there is one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/signature-verification-portal/spec.md#scenario-what-the-record-holds-and-where-it-lives
	 */
	public function testMintKeepsASealReference(): void {
		$this->verifier->method('summarise')->willReturn([]);
		$this->objects->method('saveObject')->willReturnArgument(0);

		$record = $this->service->mint(signedBytes: 'x', fileRef: 'r', fileName: 'f.pdf', waarmerkRef: 'wm-7');

		$this->assertSame('wm-7', $record['waarmerkRef']);

	}//end testMintKeepsASealReference()

	/**
	 * A token taken before signing is the one the record is stored under.
	 *
	 * @return void
	 */
	public function testMintUsesATokenTakenBeforeSigning(): void {
		$this->verifier->method('summarise')->willReturn([]);
		$this->objects->expects($this->once())->method('saveObject')->willReturnArgument(0);
		$token = $this->service->newToken();

		$record = $this->service->mint(signedBytes: 'x', fileRef: 'r', fileName: 'f.pdf', token: $token);

		$this->assertTrue(SignatureVerificationLinkService::isWellFormed(token: $token));
		$this->assertSame($token, $record['token']);
		$this->assertNotSame($token, $this->service->newToken(), 'every token is new');

	}//end testMintUsesATokenTakenBeforeSigning()

	/**
	 * A malformed or nil token is refused before anything is stored.
	 *
	 * @return void
	 */
	public function testMintRefusesAMalformedToken(): void {
		$this->objects->expects($this->never())->method('saveObject');

		foreach (['ABC', SignatureVerificationLinkService::NIL_TOKEN] as $token) {
			try {
				$this->service->mint(signedBytes: 'x', fileRef: 'r', fileName: 'f.pdf', token: $token);
				$this->fail('A malformed token was accepted: ' . $token);
			} catch (RuntimeException $e) {
				$this->assertSame('A verification record needs a token of 32 lowercase hex characters', $e->getMessage());
			}
		}

	}//end testMintRefusesAMalformedToken()

	/**
	 * A failed write is raised, never swallowed.
	 *
	 * @return void
	 */
	public function testAFailedMintThrows(): void {
		$this->verifier->method('summarise')->willReturn([]);
		$this->objects->method('saveObject')->willThrowException(new \Exception('db down'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('db down');

		$this->service->mint(signedBytes: 'x', fileRef: 'r', fileName: 'f.pdf');

	}//end testAFailedMintThrows()

	/**
	 * A malformed or nil token finds nothing without reading the store.
	 *
	 * @return void
	 */
	public function testAMalformedTokenIsNeverLookedUp(): void {
		$this->objects->expects($this->never())->method('searchObjectsBySlug');

		foreach (['', 'abc', str_repeat('A', 32), str_repeat('g', 32), str_repeat('a', 33), SignatureVerificationLinkService::NIL_TOKEN, '%' . str_repeat('a', 31)] as $token) {
			$this->assertNull($this->service->findByToken(token: $token), $token);
		}

	}//end testAMalformedTokenIsNeverLookedUp()

	/**
	 * A token finds only the row whose token matches it exactly.
	 *
	 * @return void
	 */
	public function testFindByTokenMatchesExactly(): void {
		$token = str_repeat('ab', 16);
		$this->objects->expects($this->once())->method('searchObjectsBySlug')
			->with('filinq', 'signatureVerification', ['token' => $token], false)
			->willReturn([
				['token' => str_repeat('cd', 16), 'fileName' => 'other.pdf', '@self' => ['id' => 'u-0']],
				['token' => $token, 'fileName' => 'mine.pdf', '@self' => ['id' => 'u-1']],
			]);

		$record = $this->service->findByToken(token: $token);

		$this->assertSame('mine.pdf', $record['fileName']);
		$this->assertSame('u-1', $record['uuid']);
		$this->assertArrayNotHasKey('@self', $record);

	}//end testFindByTokenMatchesExactly()

	/**
	 * No matching row, or no array at all, is no record.
	 *
	 * @return void
	 */
	public function testNoMatchIsNull(): void {
		$this->objects->method('searchObjectsBySlug')->willReturnOnConsecutiveCalls(
			[['token' => str_repeat('cd', 16)]],
			null
		);

		$this->assertNull($this->service->findByToken(token: str_repeat('ab', 16)));
		$this->assertNull($this->service->findByToken(token: str_repeat('ab', 16)));

	}//end testNoMatchIsNull()

	/**
	 * An unreadable store is raised, not reported as "no such token".
	 *
	 * @return void
	 */
	public function testAnUnreadableStoreThrows(): void {
		$this->objects->method('searchObjectsBySlug')->willThrowException(new \Exception('index gone'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('index gone');

		$this->service->findByToken(token: str_repeat('ab', 16));

	}//end testAnUnreadableStoreThrows()

	/**
	 * A token that names a record answers with that record's verdict.
	 *
	 * @return void
	 */
	public function testVerdictForAKnownTokenIsTheRecordVerdict(): void {
		$token = str_repeat('ab', 16);
		$this->objects->method('searchObjectsBySlug')->willReturn([['token' => $token, 'fileName' => 'mine.pdf']]);
		$verdict = ['status' => 'valid', 'fileName' => 'mine.pdf'];
		$this->verifier->expects($this->once())->method('verifyByRecord')
			->with($this->callback(static fn (array $record): bool => $record['fileName'] === 'mine.pdf'))
			->willReturn($verdict);

		$this->assertSame($verdict, $this->service->verdictFor(token: $token));

	}//end testVerdictForAKnownTokenIsTheRecordVerdict()

	/**
	 * A token that names nothing, or a malformed one, answers with the unknown verdict and verifies nothing.
	 *
	 * @return void
	 */
	public function testVerdictForAnUnknownTokenIsUnknown(): void {
		$this->objects->method('searchObjectsBySlug')->willReturn([]);
		$this->verifier->expects($this->never())->method('verifyByRecord');

		$this->assertSame(SigningVerificationService::unknownVerdict(), $this->service->verdictFor(token: str_repeat('ab', 16)));
		$this->assertSame(SignatureVerificationLinkService::unknownVerdict(), $this->service->verdictFor(token: 'nope'));

	}//end testVerdictForAnUnknownTokenIsUnknown()

	/**
	 * An unreadable store is raised by verdictFor() too, for the caller to answer fail-closed.
	 *
	 * @return void
	 */
	public function testVerdictForAnUnreadableStoreThrows(): void {
		$this->objects->method('searchObjectsBySlug')->willThrowException(new \Exception('index gone'));
		$this->verifier->expects($this->never())->method('verifyByRecord');

		$this->expectException(RuntimeException::class);

		$this->service->verdictFor(token: str_repeat('ab', 16));

	}//end testVerdictForAnUnreadableStoreThrows()

	/**
	 * A visitor has no organisation, so the token lookup runs as the system
	 * through the logged seam, with its reason written at the call site.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/signature-verification-portal/spec.md#scenario-the-token-lookup-reaches-the-record-for-a-visitor-without-an-organisation
	 */
	public function testTheTokenLookupRunsThroughTheSeam(): void {
		$seam = new class($this->createMock(originalClassName: LoggerInterface::class)) extends SystemContextSeam {
			/**
			 * The reasons the seam was run with.
			 *
			 * @var array<int, string>
			 */
			public array $reasons = [];

			/**
			 * Record the reason and run the operation.
			 *
			 * @param mixed    $objectService The object service.
			 * @param string   $reason        Why.
			 * @param callable $operation     The operation.
			 *
			 * @return mixed
			 */
			public function run(mixed $objectService, string $reason, callable $operation): mixed {
				$this->reasons[] = $reason;
				return $operation();
			}
		};
		$resolver = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objects);
		$resolver->method('contract')->willReturn($this->createMock(originalClassName: ObjectServiceInterface::class));
		$service = new SignatureVerificationLinkService(objectResolver: $resolver, verifier: $this->verifier, seam: $seam);
		$token = str_repeat('ab', 16);
		$this->objects->method('searchObjectsBySlug')->willReturn([['token' => $token, 'fileName' => 'mine.pdf']]);

		$record = $service->findByToken(token: $token);

		$this->assertSame(expected: 'mine.pdf', actual: $record['fileName']);
		$this->assertSame(
			expected: ["a public verification link names its record by token, whatever the visitor's organisation"],
			actual: $seam->reasons
		);

	}//end testTheTokenLookupRunsThroughTheSeam()
}//end class
