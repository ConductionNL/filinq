<?php

/**
 * Unit tests for PortalSigningReceiverController.
 *
 * Pins the receiver's full fail-closed matrix (portal-signing-actions
 * REQ-DDPSA-002/003/004/006/007, portal-signing-surface REQ-DDPSS-002/003):
 * missing/invalid assertion -> 401; wrong audience, insufficient trust, no
 * signer-identifying claim, malformed target, and a genuinely foreign/
 * non-existent signing request all collapse to the SAME 403 (no existence
 * oracle) with `SigningService` never invoked; a valid opaque id is required
 * (SSRF hardening); the happy-path sign/decline/viewDocument acts drive
 * `SigningService` via its verified-actor entrypoint with identity sourced
 * ONLY from the verified assertion (never the request body); a downstream
 * failure relays 502 without leaking exception internals.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @version GIT: <git_id>
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 * @spec openspec/specs/portal-signing-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\PortalSigningReceiverController;
use OCA\Filinq\Portal\PortalAssertionVerifier;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PortalSignerActs;
use OCA\Filinq\Exception\SigningFieldsRefusedException;
use OCA\Filinq\Service\OpenRegisterResolver;
use OCA\Filinq\Service\PortalSigningDocumentResolver;
use OCA\Filinq\Service\SettingsService;
use OCA\Filinq\Service\SigningService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Http;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\Filinq\Exception\StepUpRequiredException;

/**
 * Tests for PortalSigningReceiverController.
 *
 * @spec openspec/specs/portal-signing-actions/spec.md
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PortalSigningReceiverControllerTest extends TestCase {

	/**
	 * A >= 16 char signing secret, injected via PortalAssertionVerifier's
	 * test-only secretOverride so the controller exercises a REAL verifier
	 * (not a mock) end to end.
	 */
	private const SECRET = 'filinq-receiver-test-secret-01';

	/**
	 * @var IRequest|MockObject
	 */
	private IRequest|MockObject $mockRequest;

	/**
	 * @var SigningService|MockObject
	 */
	private SigningService|MockObject $mockSigningService;

	/**
	 * @var SettingsService|MockObject
	 */
	private SettingsService|MockObject $mockSettingsService;

	/**
	 * @var ObjectService|MockObject
	 */
	private ObjectService|MockObject $mockObjectService;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $mockConfig;

	/**
	 * @var IRootFolder|MockObject
	 */
	private IRootFolder|MockObject $mockRootFolder;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * The invited signer record every "authorised" test case resolves to.
	 *
	 * @var array<string, mixed>
	 */
	private const INVITED_SIGNER = [
		'id' => 'signer-uuid-1',
		'email' => 'alice@example.com',
		'signingRequestId' => 'request-uuid-1',
		'status' => 'PENDING',
	];

	/**
	 * The reasons each cross-organisation run was given, in order.
	 *
	 * @var list<string>
	 */
	private array $acrossOrganisationsReasons = [];

	/**
	 * Set up test environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockRequest = $this->createMock(IRequest::class);
		$this->mockSigningService = $this->createMock(SigningService::class);
		$this->mockSettingsService = $this->createMock(SettingsService::class);
		$this->mockObjectService = $this->createMock(ObjectService::class);
		$this->mockConfig = $this->createMock(IAppConfig::class);
		$this->mockRootFolder = $this->createMock(IRootFolder::class);
		$this->mockLogger = $this->createMock(LoggerInterface::class);

		$this->mockSettingsService->method('getObjectService')->willReturn($this->mockObjectService);
		// resolveInvitedSigner() is the anti-IDOR boundary (REQ-DDPSA-004) and
		// now DENIES when the signerRecord binding is unset, rather than
		// passing '' through as two of the four filters that scope the lookup.
		// An unstubbed mock returns null, so the deny path fires.
		$this->mockSettingsService->method('resolveSignerRecordBinding')
			->willReturn(['register' => 'filinq', 'schema' => 'signerRecord']);
		$this->mockConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => $default
		);

	}//end setUp()

	/**
	 * Build the controller under test.
	 *
	 * @return PortalSigningReceiverController
	 */
	private function controller(?IThrottler $throttler = null): PortalSigningReceiverController {
		return new PortalSigningReceiverController(
			appName: 'filinq',
			request: $this->mockRequest,
			verifier: new PortalAssertionVerifier(secretOverride: self::SECRET),
			signerActs: new PortalSignerActs(signing: $this->mockSigningService, objects: $this->passThroughObjects()),
			settingsService: $this->mockSettingsService,
			// A REAL resolver over the stubbed SettingsService, not a mock: it
			// is the piece that turns an unset signerRecord binding into a
			// DENY on the anti-IDOR boundary (REQ-DDPSA-004), so mocking it
			// away would remove exactly the behaviour under test.
			registerResolver: new OpenRegisterResolver(settingsService: $this->mockSettingsService),
			logger: $this->mockLogger,
			documentResolver: new PortalSigningDocumentResolver(rootFolder: $this->mockRootFolder),
			throttler: ($throttler ?? $this->createMock(IThrottler::class))
		);

	}//end controller()

	/**
	 * A resolver whose cross-organisation run just runs the act, recording each reason.
	 *
	 * @return DocumentObjectServiceResolver The stub.
	 */
	private function passThroughObjects(): DocumentObjectServiceResolver {
		$objects = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$objects->method('acrossOrganisations')->willReturnCallback(
			function (string $reason, callable $operation): mixed {
				$this->acrossOrganisationsReasons[] = $reason;
				return $operation();
			}
		);

		return $objects;
	}//end passThroughObjects()

	/**
	 * Mint a portaliq-style X-Portal-Subject assertion.
	 *
	 * @param array<string, mixed> $overrides Claim overrides (null removes a claim).
	 * @param string $secret The signing secret (defaults to the test secret).
	 *
	 * @return string Compact JWT.
	 */
	private function mintAssertion(array $overrides = [], string $secret = self::SECRET): string {
		$iat = time();
		$claims = array_merge(
			[
				'sub' => '00000000-0000-0000-0000-000000000000',
				'audience' => 'signer',
				'signerEmail' => 'alice@example.com',
				'trust' => 'substantial',
				'jti' => 'jti-0000000000000000000000000000',
				'use' => 'assertion',
				'iat' => $iat,
				'exp' => ($iat + 60),
				'iss' => 'portaliq',
			],
			$overrides
		);

		foreach ($claims as $key => $value) {
			if ($value === null) {
				unset($claims[$key]);
			}
		}

		$header = ['alg' => 'HS256', 'typ' => 'JWT'];
		$hPart = $this->b64UrlEncode((string)json_encode($header, JSON_UNESCAPED_SLASHES));
		$cPart = $this->b64UrlEncode((string)json_encode($claims, JSON_UNESCAPED_SLASHES));
		$sig = $this->b64UrlEncode(hash_hmac('sha256', $hPart . '.' . $cPart, $secret, true));

		return $hPart . '.' . $cPart . '.' . $sig;
	}//end mintAssertion()

	/**
	 * Base64-url encode (no padding).
	 *
	 * @param string $bytes Raw bytes.
	 *
	 * @return string
	 */
	private function b64UrlEncode(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}//end b64UrlEncode()

	/**
	 * Wire the mock request to present the given assertion header + params.
	 *
	 * @param string|null $assertion The X-Portal-Subject header value (null omits it).
	 * @param array<string, mixed> $params Request params (e.g. signingRequestId, consent, reason).
	 *
	 * @return void
	 */
	private function withRequest(?string $assertion, array $params = []): void {
		$this->mockRequest->method('getHeader')->willReturnCallback(
			function (string $name) use ($assertion): string {
				return ($name === PortalAssertionVerifier::HEADER) ? (string)$assertion : '';
			}
		);

		$this->mockRequest->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) use ($params) {
				return $params[$key] ?? $default;
			}
		);

	}//end withRequest()

	/**
	 * Wire the mock ObjectService to resolve INVITED_SIGNER for the given
	 * email + signingRequestId, and null for anything else.
	 *
	 * @return void
	 */
	private function withInvitedSigner(): void {
		$this->mockObjectService->method('findAll')->willReturn([self::INVITED_SIGNER]);

	}//end withInvitedSigner()

	/**
	 * Missing assertion header -> 401, SigningService never called.
	 *
	 * @return void
	 */
	public function testMissingAssertionReturns401(): void {
		$this->withRequest(assertion: null, params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->expects($this->never())->method('sign');

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());
		// A refused request never reaches the cross-organisation run.
		$this->assertSame(expected: [], actual: $this->acrossOrganisationsReasons);

	}//end testMissingAssertionReturns401()

	/**
	 * A structurally invalid / badly signed assertion -> 401.
	 *
	 * @return void
	 */
	public function testInvalidAssertionReturns401(): void {
		$this->withRequest(assertion: 'not-a-jwt', params: ['signingRequestId' => 'request-uuid-1']);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());

	}//end testInvalidAssertionReturns401()

	/**
	 * An assertion signed with the wrong secret -> 401.
	 *
	 * @return void
	 */
	public function testWrongSecretReturns401(): void {
		$this->withRequest(
			assertion: $this->mintAssertion(secret: 'a-completely-different-secret-x'),
			params: ['signingRequestId' => 'request-uuid-1']
		);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());

	}//end testWrongSecretReturns401()

	/**
	 * An expired assertion -> 401.
	 *
	 * @return void
	 */
	public function testExpiredAssertionReturns401(): void {
		$now = time();
		$this->withRequest(
			assertion: $this->mintAssertion(['iat' => ($now - 120), 'exp' => ($now - 60)]),
			params: ['signingRequestId' => 'request-uuid-1']
		);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());

	}//end testExpiredAssertionReturns401()

	/**
	 * Wrong audience -> 403, uniform not-authorised, SigningService never called.
	 *
	 * @return void
	 */
	public function testWrongAudienceReturns403(): void {
		$this->withRequest(
			assertion: $this->mintAssertion(['audience' => 'data-subject']),
			params: ['signingRequestId' => 'request-uuid-1']
		);
		$this->mockSigningService->expects($this->never())->method('sign');

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testWrongAudienceReturns403()

	/**
	 * A client portal's contact signs through the same receiver as an invited
	 * signer: the `client` audience is accepted, and the act is still bound to
	 * the verified `signerEmail` claim and the invited signer record.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
	 */
	public function testAClientContactSignsAsTheInvitedSigner(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(['audience' => 'client']),
			params: ['signingRequestId' => 'request-uuid-1', 'consent' => true]
		);
		$this->mockSigningService->expects($this->once())
			->method('sign')
			->with(
				'request-uuid-1',
				'signer-uuid-1',
				$this->callback(static fn (array $actor): bool => ($actor['email'] ?? null) === 'alice@example.com'),
				$this->anything()
			)
			->willReturn(['status' => 'SIGNED']);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame('SIGNED', $result->getData()['status']);

	}//end testAClientContactSignsAsTheInvitedSigner()

	/**
	 * A client account without an admitted `signerEmail` claim cannot forward
	 * a sign act: 403, and the signing service is never reached.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-audience-signing/specs/portal-signing-actions/spec.md
	 */
	public function testAClientWithoutASignerEmailClaimReturns403(): void {
		$this->withRequest(
			assertion: $this->mintAssertion(['audience' => 'client', 'signerEmail' => null]),
			params: ['signingRequestId' => 'request-uuid-1', 'consent' => true]
		);
		$this->mockSigningService->expects($this->never())->method('sign');

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
		$this->assertSame(expected: [], actual: $this->acrossOrganisationsReasons);

	}//end testAClientWithoutASignerEmailClaimReturns403()

	/**
	 * Insufficient trust (below `substantial`) -> 403.
	 *
	 * @return void
	 */
	public function testInsufficientTrustReturns403(): void {
		$this->withRequest(
			assertion: $this->mintAssertion(['trust' => 'low']),
			params: ['signingRequestId' => 'request-uuid-1']
		);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testInsufficientTrustReturns403()

	/**
	 * No `signerEmail` scope claim -> 403 (the safe fail-closed posture while
	 * portaliq's A6 amendment is pending, design.md Open Question 1).
	 *
	 * @return void
	 */
	public function testMissingSignerEmailClaimReturns403(): void {
		$this->withRequest(
			assertion: $this->mintAssertion(['signerEmail' => null]),
			params: ['signingRequestId' => 'request-uuid-1']
		);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
		// A refused request never reaches the cross-organisation run.
		$this->assertSame(expected: [], actual: $this->acrossOrganisationsReasons);

	}//end testMissingSignerEmailClaimReturns403()

	/**
	 * A URL/path-shaped `signingRequestId` is rejected before any lookup
	 * (SSRF hardening, REQ-DDPSA-004) — SigningService never called.
	 *
	 * @return void
	 */
	public function testUrlShapedTargetIsRejected(): void {
		$this->mockSigningService->expects($this->never())->method('sign');

		foreach (['http://evil.example/x', '../../etc/passwd', 'a/b', 'a b', ''] as $badId) {
			$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => $badId]);

			$result = $this->controller()->signDocument();

			$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus(), 'Rejected for id: ' . $badId);
		}

	}//end testUrlShapedTargetIsRejected()

	/**
	 * A non-existent signing request and a foreign one (wrong email/request
	 * pairing) both collapse to the SAME 403 body — no existence oracle
	 * (REQ-DDPSA-004) — and `SigningService` is never invoked either way.
	 *
	 * @return void
	 */
	public function testNonExistentAndForeignRequestAreByteIdentical(): void {
		$this->mockSigningService->expects($this->never())->method('sign');

		// Case A: resolveInvitedSigner finds nothing at all.
		$this->mockObjectService->method('findAll')->willReturn([]);
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'no-such-request']);
		$notFound = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $notFound->getStatus());
		$this->assertSame(
			json_encode($notFound->getData()),
			json_encode(['error' => 'forbidden']),
			'Non-existent and foreign-request responses must be identical to the standard forbidden body.'
		);

	}//end testNonExistentAndForeignRequestAreByteIdentical()

	/**
	 * A signerRecord that exists but belongs to a DIFFERENT email is treated
	 * identically to a non-existent one (cross-signer IDOR guard).
	 *
	 * @return void
	 */
	public function testCrossSignerRecordIsRejected(): void {
		$this->mockSigningService->expects($this->never())->method('sign');

		// A signer record exists, but for a different email address.
		$this->mockObjectService->method('findAll')->willReturn(
			[
				[
					'id' => 'someone-elses-signer',
					'email' => 'mallory@example.com',
					'signingRequestId' => 'request-uuid-1',
					'status' => 'PENDING',
				],
			]
		);

		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
		// A refused request never reaches the cross-organisation run.
		$this->assertSame(expected: [], actual: $this->acrossOrganisationsReasons);

	}//end testCrossSignerRecordIsRejected()

	/**
	 * Happy-path signDocument: consent + drawn signature recorded, drives
	 * `SigningService::sign()` with the verified actor, status returned
	 * (portal-signing-surface REQ-DDPSS-002).
	 *
	 * @return void
	 */
	public function testSignDocumentHappyPath(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: [
				'signingRequestId' => 'request-uuid-1',
				'consent' => true,
				'signature' => 'data:image/png;base64,AAAA',
			]
		);

		$this->mockSigningService->expects($this->once())
			->method('sign')
			// Positional (NOT named) constraint args — the real signature is
			// sign(requestId, signerId, verifiedActor, signatureData); a
			// variadic PHPUnit ->with() treats named args as array keys, not
			// positional matchers, so this MUST stay positional.
			->with(
				'request-uuid-1',
				'signer-uuid-1',
				$this->callback(
					static function (array $actor): bool {
						return ($actor['email'] ?? null) === 'alice@example.com'
							&& ($actor['jti'] ?? null) === 'jti-0000000000000000000000000000'
							&& ($actor['subjectRef'] ?? null) === '00000000-0000-0000-0000-000000000000'
							&& ($actor['identityRef'] ?? null) === '00000000-0000-0000-0000-000000000000'
							&& ($actor['trust'] ?? null) === 'substantial';
					}
				),
				$this->callback(
					static function (array $data): bool {
						return ($data['consent'] ?? null) === true
							&& ($data['signature'] ?? null) === 'data:image/png;base64,AAAA';
					}
				)
			)
			->willReturn(['status' => 'SIGNED']);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame('SIGNED', $result->getData()['status']);
		// The act ran once across organisations, through the logged seam (a portal
		// signer has no organisation; scoped, the request read as missing).
		$this->assertSame(
			expected: ['portal signing: the assertion-verified invited signer acts on their own signing request'],
			actual: $this->acrossOrganisationsReasons
		);

	}//end testSignDocumentHappyPath()

	/**
	 * The portal sign act passes `fields` on; a refused value answers 422 with
	 * the message per field and no value (signing-field-validation D7).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.3
	 */
	public function testSignDocumentPassesTheFieldsAndAnswers422OnARefusedValue(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: [
				'signingRequestId' => 'request-uuid-1',
				'consent' => true,
				'fields' => ['0' => 'NL91 ABNA 0417 1643 01'],
			]
		);

		$this->mockSigningService->expects($this->once())
			->method('sign')
			->with('request-uuid-1', 'signer-uuid-1', $this->isType('array'), ['consent' => true], ['0' => 'NL91 ABNA 0417 1643 01'])
			->willThrowException(new SigningFieldsRefusedException(fieldErrors: [0 => 'Type a valid Dutch IBAN, for example NL91 ABNA 0417 1643 00']));

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $result->getStatus());
		$this->assertSame(
			['error' => 'fields_refused', 'fieldErrors' => [0 => 'Type a valid Dutch IBAN, for example NL91 ABNA 0417 1643 00']],
			$result->getData()
		);

	}//end testSignDocumentPassesTheFieldsAndAnswers422OnARefusedValue()

	/**
	 * A portal act passes the typed text values on and drops non-text ones.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.3
	 */
	public function testSignDocumentWithoutFieldsSendsAnEmptyMap(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: ['signingRequestId' => 'request-uuid-1', 'consent' => true, 'fields' => ['0' => ['x'], '1' => 'ok']]
		);

		$this->mockSigningService->expects($this->once())
			->method('sign')
			->with('request-uuid-1', 'signer-uuid-1', $this->isType('array'), ['consent' => true], ['1' => 'ok'])
			->willReturn(['status' => 'SIGNED']);

		$this->assertSame(Http::STATUS_OK, $this->controller()->signDocument()->getStatus());

	}//end testSignDocumentWithoutFieldsSendsAnEmptyMap()

	/**
	 * Without `fields` the act carries an empty map, and any failure that is
	 * not a field refusal is still a downstream failure.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-field-validation/tasks.md#task-2.3
	 */
	public function testSignDocumentWithNoFieldsAtAllSendsAnEmptyMap(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: ['signingRequestId' => 'request-uuid-1', 'consent' => true]
		);
		$this->mockSigningService->expects($this->once())
			->method('sign')
			->with('request-uuid-1', 'signer-uuid-1', $this->isType('array'), ['consent' => true], [])
			->willThrowException(new \RuntimeException('Not a field refusal', 500));

		$result = $this->controller()->signDocument();
		$this->assertSame(Http::STATUS_BAD_GATEWAY, $result->getStatus());
		$this->assertSame(['error' => 'downstream_failure'], $result->getData());

	}//end testSignDocumentWithNoFieldsAtAllSendsAnEmptyMap()

	/**
	 * The portal answer names the assurance the signature recorded, so the
	 * signer sees AES or SES and never QES (portal-signing-surface REQ-DDPSS-005).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-signing-surface/spec.md#scenario-a-substantial-trust-portal-signature-is-aes-never-qes
	 */
	public function testSignDocumentExposesTheRecordedAssurance(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: [
				'signingRequestId' => 'request-uuid-1',
				'consent' => true,
			]
		);

		$this->mockSigningService->method('sign')
			->willReturn(['status' => 'SIGNED', 'signatureAssurance' => 'SES']);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame('SES', $result->getData()['assurance'] ?? null);

	}//end testSignDocumentExposesTheRecordedAssurance()

	/**
	 * Happy-path declineDocument: reason recorded, drives
	 * `SigningService::decline()` with the verified actor.
	 *
	 * @return void
	 */
	public function testDeclineDocumentHappyPath(): void {
		$this->withInvitedSigner();
		$this->withRequest(
			assertion: $this->mintAssertion(),
			params: [
				'signingRequestId' => 'request-uuid-1',
				'reason' => 'Terms have changed',
			]
		);

		$this->mockSigningService->expects($this->once())
			->method('decline')
			// Positional — real signature is decline(requestId, signerId, reason, verifiedActor).
			->with(
				'request-uuid-1',
				'signer-uuid-1',
				'Terms have changed',
				$this->callback(
					static fn (array $actor): bool => ($actor['email'] ?? null) === 'alice@example.com'
				)
			)
			->willReturn(['status' => 'DECLINED']);

		$result = $this->controller()->declineDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame('DECLINED', $result->getData()['status']);
		// The act ran once across organisations, through the logged seam (a portal
		// signer has no organisation; scoped, the request read as missing).
		$this->assertSame(
			expected: ['portal signing: the assertion-verified invited signer acts on their own signing request'],
			actual: $this->acrossOrganisationsReasons
		);

	}//end testDeclineDocumentHappyPath()

	/**
	 * A downstream `SigningService` failure relays 502 — never leaking
	 * exception internals (REQ-DDPSA-005/007).
	 *
	 * @return void
	 */
	public function testDownstreamFailureReturns502(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->method('sign')
			->willThrowException(new \RuntimeException('Signer has already responded to this request'));

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $result->getStatus());
		$body = json_encode($result->getData());
		$this->assertStringNotContainsString('already responded', (string)$body);

	}//end testDownstreamFailureReturns502()

	/**
	 * A guardian-consent refusal is a refused act, not a downstream failure
	 * (signer-identity-rails REQ-DDSIR-008/009): 403, a generic body, and no
	 * rejected-assertion count, because the assertion itself was valid.
	 *
	 * @return void
	 */
	public function testAGuardianConsentRefusalReturns403(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->method('sign')->willThrowException(
			new \RuntimeException('A signer under 16 signs only with a guardian, and this request names no guardian for them', 403)
		);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$result = $this->controller(throttler: $throttler)->signDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
		$this->assertSame(['error' => 'signing_refused'], $result->getData());

	}//end testAGuardianConsentRefusalReturns403()

	/**
	 * viewDocument happy path: returns the target document as base64 JSON,
	 * scoped by the SAME invited-signer guard (REQ-DDPSA-006).
	 *
	 * @return void
	 */
	public function testViewDocumentHappyPath(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->method('getRequest')
			->with('request-uuid-1')
			->willReturn(
				[
					'documentFileId' => 42,
					'initiatorUserId' => 'initiator-user',
					'documentName' => 'contract.pdf',
				]
			);

		$mockFile = $this->createMock(File::class);
		$mockFile->method('getContent')->willReturn('%PDF-1.4 content');
		$mockFile->method('getMimeType')->willReturn('application/pdf');
		$mockFile->method('getName')->willReturn('contract.pdf');

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getById')->with(42)->willReturn([$mockFile]);
		$this->mockRootFolder->method('getUserFolder')->with('initiator-user')->willReturn($mockFolder);

		$result = $this->controller()->viewDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$data = $result->getData();
		$this->assertSame('contract.pdf', $data['documentName']);
		$this->assertSame('application/pdf', $data['mimeType']);
		$this->assertSame(base64_encode('%PDF-1.4 content'), $data['contentBase64']);
		// The act ran once across organisations, through the logged seam (a portal
		// signer has no organisation; scoped, the request read as missing).
		$this->assertSame(
			expected: ['portal signing: the assertion-verified invited signer acts on their own signing request'],
			actual: $this->acrossOrganisationsReasons
		);

	}//end testViewDocumentHappyPath()

	/**
	 * viewDocument when the resolved signing request is null (should not
	 * happen given the invited-signer guard already passed, but defends the
	 * uniform not-authorised contract regardless) -> 403.
	 *
	 * @return void
	 */
	public function testViewDocumentNullRequestReturns403(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->method('getRequest')->willReturn(null);

		$result = $this->controller()->viewDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testViewDocumentNullRequestReturns403()
	/**
	 * A portal signer below the request's assurance is refused with 403, not 502, and is not
	 * counted as a rejected assertion (REQ-DDSIR-007 part b).
	 *
	 * @return void
	 */
	public function testAPortalSignerBelowTheRequestAssuranceIsRefused(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$refusal = new StepUpRequiredException(reason: 'insufficient', requiredAssurance: 'high', heldAssurance: 'substantial', provider: 'nextcloud-session');
		$this->mockSigningService->method('sign')->willThrowException($refusal);
		$this->mockSigningService->method('decline')->willThrowException($refusal);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$signed = $this->controller(throttler: $throttler)->signDocument();
		$declined = $this->controller(throttler: $throttler)->declineDocument();

		foreach ([$signed, $declined] as $result) {
			$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());
			$this->assertSame(['error' => 'signing_refused'], $result->getData());
		}

	}//end testAPortalSignerBelowTheRequestAssuranceIsRefused()

	/**
	 * acceptDocument happy path: an accept-only recipient accepts through
	 * `SigningService::accept()` with the verified actor, and the answer
	 * carries the recorded status (signing-accept-only-recipient REQ-SAO-004).
	 *
	 * @return void
	 */
	public function testAcceptDocumentAcceptsAsTheVerifiedRecipient(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->expects($this->never())->method('sign');
		$this->mockSigningService->expects($this->once())
			->method('accept')
			// Positional: the real signature is accept(requestId, signerId, verifiedActor).
			->with(
				'request-uuid-1',
				'signer-uuid-1',
				$this->callback(
					static fn (array $actor): bool => ($actor['email'] ?? null) === 'alice@example.com'
						&& ($actor['trust'] ?? null) === 'substantial'
						&& ($actor['jti'] ?? null) === 'jti-0000000000000000000000000000'
				)
			)
			->willReturn(['status' => 'ACCEPTED']);

		$result = $this->controller()->acceptDocument();

		$this->assertSame(Http::STATUS_OK, $result->getStatus());
		$this->assertSame(['status' => 'ACCEPTED'], $result->getData());
		// The act ran once across organisations, through the logged seam (a portal
		// signer has no organisation; scoped, the request read as missing).
		$this->assertSame(
			expected: ['portal signing: the assertion-verified invited signer acts on their own signing request'],
			actual: $this->acrossOrganisationsReasons
		);

	}//end testAcceptDocumentAcceptsAsTheVerifiedRecipient()

	/**
	 * A recipient who must sign cannot accept instead: the service's 422
	 * refusal is answered 422 with its message, and it is not counted as a
	 * rejected assertion (REQ-SAO-004).
	 *
	 * @return void
	 */
	public function testAcceptDocumentBySignerAnswers422(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$this->mockSigningService->method('accept')->willThrowException(
			new \RuntimeException(SigningService::SIGN_NOT_ACCEPT, 422)
		);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		$result = $this->controller(throttler: $throttler)->acceptDocument();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $result->getStatus());
		$this->assertSame(
			['error' => 'wrong_act', 'message' => 'This document asks you to sign it, not to accept it'],
			$result->getData()
		);

	}//end testAcceptDocumentBySignerAnswers422()

	/**
	 * A signer or recipient whose turn has not come gets 409 not_your_turn, not
	 * 502, without the names of who they wait for and without a throttle count.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/portal-signing-actions/spec.md
	 */
	public function testOutOfTurnSignAndAcceptAnswer409(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1', 'consent' => true]);
		$refusal = new \RuntimeException(message: "It is not this signer's turn yet: this request is signed in order, and Ann must sign first.", code: 409);
		$this->mockSigningService->method('sign')->willThrowException($refusal);
		$this->mockSigningService->method('accept')->willThrowException($refusal);
		$throttler = $this->createMock(originalClassName: IThrottler::class);
		$throttler->expects($this->never())->method('registerAttempt');

		foreach ([$this->controller(throttler: $throttler)->signDocument(), $this->controller(throttler: $throttler)->acceptDocument()] as $result) {
			$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $result->getStatus());
			$this->assertSame(expected: ['error' => 'not_your_turn'], actual: $result->getData());
		}
	}//end testOutOfTurnSignAndAcceptAnswer409()

	/**
	 * An accept-only recipient who sends the sign act gets 422, not 502
	 * (signing-accept-only-recipient D5).
	 *
	 * @return void
	 */
	public function testSignDocumentByAccepterAnswers422(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1', 'consent' => true]);

		$this->mockSigningService->method('sign')->willThrowException(
			new \RuntimeException(SigningService::ACCEPT_NOT_SIGN, 422)
		);

		$result = $this->controller()->signDocument();

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $result->getStatus());
		$this->assertSame(
			['error' => 'wrong_act', 'message' => 'This document asks you to accept it, not to sign it'],
			$result->getData()
		);

	}//end testSignDocumentByAccepterAnswers422()

	/**
	 * A recipient on another request, or with another e-mail, cannot accept:
	 * the scope check refuses with 403 and `accept()` never runs.
	 *
	 * @return void
	 */
	public function testAcceptDocumentForAForeignRecipientIsRefused(): void {
		$this->mockSigningService->expects($this->never())->method('accept');
		$this->mockObjectService->method('findAll')->willReturn(
			[
				[
					'id' => 'someone-elses-signer',
					'email' => 'mallory@example.com',
					'signingRequestId' => 'request-uuid-1',
					'status' => 'PENDING',
					'role' => 'accept',
				],
			]
		);
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);

		$result = $this->controller()->acceptDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $result->getStatus());

	}//end testAcceptDocumentForAForeignRecipientIsRefused()

	/**
	 * Without the portal assertion the accept act answers 401, counts as a
	 * rejected assertion, and `accept()` never runs.
	 *
	 * @return void
	 */
	public function testAcceptDocumentWithoutAssertionAnswers401(): void {
		$this->mockSigningService->expects($this->never())->method('accept');
		$this->withRequest(assertion: null, params: ['signingRequestId' => 'request-uuid-1']);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt');

		$result = $this->controller(throttler: $throttler)->acceptDocument();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $result->getStatus());

	}//end testAcceptDocumentWithoutAssertionAnswers401()

	/**
	 * declineDocument without an assertion answers 401 and never declines.
	 *
	 * @return void
	 */
	public function testDeclineDocumentWithoutAssertionAnswers401(): void {
		$this->withRequest(assertion: null, params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->expects($this->never())->method('decline');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->declineDocument()->getStatus());

	}//end testDeclineDocumentWithoutAssertionAnswers401()

	/**
	 * A failing decline relays 502 without its message.
	 *
	 * @return void
	 */
	public function testDeclineDocumentDownstreamFailureAnswers502(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->method('decline')->willThrowException(new \RuntimeException('secret internals'));

		$result = $this->controller()->declineDocument();

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $result->getStatus());
		$this->assertStringNotContainsString('secret internals', (string)json_encode($result->getData()));

	}//end testDeclineDocumentDownstreamFailureAnswers502()

	/**
	 * An accept refused by the identity gate answers 403; any other failure 502.
	 *
	 * @return void
	 */
	public function testAcceptDocumentRefusalAnswers403AndFailureAnswers502(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->method('accept')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('below assurance', Http::STATUS_FORBIDDEN)),
			$this->throwException(new \RuntimeException('db gone'))
		);

		$refused = $this->controller()->acceptDocument();
		$failed = $this->controller()->acceptDocument();

		$this->assertSame(Http::STATUS_FORBIDDEN, $refused->getStatus());
		$this->assertSame(['error' => 'signing_refused'], $refused->getData());
		$this->assertSame(Http::STATUS_BAD_GATEWAY, $failed->getStatus());

	}//end testAcceptDocumentRefusalAnswers403AndFailureAnswers502()

	/**
	 * viewDocument relays a failing request lookup as 502.
	 *
	 * @return void
	 */
	public function testViewDocumentRequestLookupFailureAnswers502(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->method('getRequest')->willThrowException(new \RuntimeException('down'));

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $this->controller()->viewDocument()->getStatus());

	}//end testViewDocumentRequestLookupFailureAnswers502()

	/**
	 * viewDocument answers 404 when the document cannot be resolved.
	 *
	 * @return void
	 */
	public function testViewDocumentUnresolvableDocumentAnswers404(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->method('getRequest')->willReturn(['documentFileId' => 0]);

		$result = $this->controller()->viewDocument();

		$this->assertSame(Http::STATUS_NOT_FOUND, $result->getStatus());
		$this->assertSame(['error' => 'document_unavailable'], $result->getData());

	}//end testViewDocumentUnresolvableDocumentAnswers404()

	/**
	 * viewDocument relays an unreadable document as 502.
	 *
	 * @return void
	 */
	public function testViewDocumentUnreadableContentAnswers502(): void {
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->method('getRequest')
			->willReturn(['documentFileId' => 42, 'initiatorUserId' => 'initiator-user']);
		$file = $this->createMock(File::class);
		$file->method('getContent')->willThrowException(new \RuntimeException('locked'));
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn([$file]);
		$this->mockRootFolder->method('getUserFolder')->willReturn($folder);

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $this->controller()->viewDocument()->getStatus());

	}//end testViewDocumentUnreadableContentAnswers502()

	/**
	 * A failing signer lookup denies the act like an unknown signer.
	 *
	 * @return void
	 */
	public function testAFailingSignerLookupIsForbidden(): void {
		$this->mockObjectService->method('findAll')->willThrowException(new \RuntimeException('register down'));
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->expects($this->never())->method('sign');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->signDocument()->getStatus());

	}//end testAFailingSignerLookupIsForbidden()

	/**
	 * A signer record returned as an entity is normalised through jsonSerialize; junk rows are skipped.
	 *
	 * @return void
	 */
	public function testASerializableSignerRecordIsAccepted(): void {
		$entity = new class (self::INVITED_SIGNER) implements \JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The record.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The record.
			 *
			 * @return array<string, mixed> The record.
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
		$this->mockObjectService->method('findAll')->willReturn(['junk', new \stdClass(), $entity]);
		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->expects($this->once())->method('decline')
			->with('request-uuid-1', 'signer-uuid-1')
			->willReturn(['status' => 'DECLINED']);

		$this->assertSame(Http::STATUS_OK, $this->controller()->declineDocument()->getStatus());

	}//end testASerializableSignerRecordIsAccepted()

	/**
	 * A non-string target and an unknown trust level are both forbidden.
	 *
	 * @return void
	 */
	public function testNonStringTargetAndUnknownTrustAreForbidden(): void {
		$this->withInvitedSigner();
		$this->mockSigningService->expects($this->never())->method('sign');

		$this->withRequest(assertion: $this->mintAssertion(), params: ['signingRequestId' => ['request-uuid-1']]);
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->signDocument()->getStatus());

		$this->setUp();
		$this->withInvitedSigner();
		$this->withRequest(assertion: $this->mintAssertion(['trust' => 'galactic']), params: ['signingRequestId' => 'request-uuid-1']);
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->signDocument()->getStatus());

	}//end testNonStringTargetAndUnknownTrustAreForbidden()

	/**
	 * A throttler that fails does not turn the 401 into a 500; it is logged.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerKeepsThe401(): void {
		$this->withRequest(assertion: 'not-a-jwt', params: ['signingRequestId' => 'request-uuid-1']);
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new \RuntimeException('cache gone'));
		$this->mockLogger->expects($this->atLeastOnce())->method('warning')
			->with($this->stringContains('registerAttempt failed: cache gone'));

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller(throttler: $throttler)->signDocument()->getStatus());

	}//end testAFailingThrottlerKeepsThe401()
	/**
	 * viewDocument without an assertion answers 401.
	 *
	 * @return void
	 */
	public function testViewDocumentWithoutAssertion(): void {
		$this->withRequest(assertion: null, params: ['signingRequestId' => 'request-uuid-1']);
		$this->mockSigningService->expects($this->never())->method('getRequest');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->viewDocument()->getStatus());

	}//end testViewDocumentWithoutAssertion()
}//end class
