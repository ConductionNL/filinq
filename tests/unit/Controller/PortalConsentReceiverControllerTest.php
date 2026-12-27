<?php

/**
 * PortalConsentReceiverController tests
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 * @version   GIT: <git_id>
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\PortalConsentReceiverController;
use OCA\Filinq\Exception\PortalConsentRefused;
use OCA\Filinq\Kernel\Contracts\PortalConsentActsInterface;
use OCA\Filinq\Kernel\PortalConsentTarget;
use OCA\Filinq\Portal\PortalAssertionVerifier;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The portal receiver for the data subject's consent and objection, over a real assertion verifier.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class PortalConsentReceiverControllerTest extends TestCase {
	private const SECRET = 'filinq-consent-receiver-test-secret';

	/**
	 * @var IRequest|MockObject
	 */
	private IRequest|MockObject $request;

	/**
	 * @var PortalConsentActsInterface|MockObject
	 */
	private PortalConsentActsInterface|MockObject $acts;

	/**
	 * @var IThrottler|MockObject
	 */
	private IThrottler|MockObject $throttler;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->acts = $this->createMock(PortalConsentActsInterface::class);
		$this->throttler = $this->createMock(IThrottler::class);
	}//end setUp()

	/**
	 * The target the acts are expected to receive.
	 *
	 * @param string $contactId The contact.
	 * @param string $consentId The consent.
	 *
	 * @return \PHPUnit\Framework\Constraint\Constraint The matcher.
	 */
	private function targetOf(string $contactId, string $consentId): \PHPUnit\Framework\Constraint\Constraint {
		return $this->equalTo(new PortalConsentTarget(contactId: $contactId, consentId: $consentId));
	}//end targetOf()

	/**
	 * The controller under test, over a real verifier.
	 *
	 * @return PortalConsentReceiverController
	 */
	private function controller(): PortalConsentReceiverController {
		return new PortalConsentReceiverController(
			appName: 'filinq',
			request: $this->request,
			verifier: new PortalAssertionVerifier(secretOverride: self::SECRET),
			acts: $this->acts,
			logger: $this->createMock(LoggerInterface::class),
			throttler: $this->throttler
		);
	}//end controller()

	/**
	 * Mint a portaliq-style assertion; a null override removes a claim.
	 *
	 * @param array<string, mixed> $overrides Claim overrides.
	 * @param string               $secret    The signing secret.
	 *
	 * @return string The compact JWT.
	 */
	private function assertion(array $overrides = [], string $secret = self::SECRET): string {
		$iat = time();
		$claims = array_merge(
			[
				'sub' => '00000000-0000-0000-0000-000000000000',
				'audience' => 'data-subject',
				'contactId' => 'contact-1',
				'trust' => 'substantial',
				'jti' => 'jti-0000000000000000000000000000',
				'use' => 'assertion',
				'iat' => $iat,
				'exp' => ($iat + 60),
				'iss' => 'portaliq',
			],
			$overrides
		);
		$claims = array_filter($claims, static fn ($value): bool => $value !== null);

		$encode = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
		$head = $encode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$body = $encode((string)json_encode($claims));

		return $head . '.' . $body . '.' . $encode(hash_hmac('sha256', $head . '.' . $body, $secret, true));
	}//end assertion()

	/**
	 * Present an assertion and request parameters.
	 *
	 * @param string|null          $assertion The X-Portal-Subject value; null omits it.
	 * @param array<string, mixed> $params    The request parameters.
	 *
	 * @return void
	 */
	private function withRequest(?string $assertion, array $params = ['consentId' => 'consent-1']): void {
		$this->request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === PortalAssertionVerifier::HEADER) ? (string)$assertion : ''
		);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);
	}//end withRequest()

	/**
	 * The subject's objection reaches the acts with the contact from the claim, never from the body.
	 *
	 * @return void
	 */
	public function testObjectionUsesTheContactFromTheAssertion(): void {
		$this->withRequest(assertion: $this->assertion(), params: ['consentId' => 'consent-1', 'reason' => 'Wrong person', 'contactId' => 'attacker']);
		$this->acts->expects($this->once())->method('object')
			->with($this->targetOf('contact-1', 'consent-1'), 'Wrong person')
			->willReturn(['consentStatus' => 'objection_received']);

		$response = $this->controller()->object();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'objection_received'], $response->getData());
	}//end testObjectionUsesTheContactFromTheAssertion()

	/**
	 * The subject's consent reaches the acts and answers its new status.
	 *
	 * @return void
	 */
	public function testConsentReachesTheActs(): void {
		$this->withRequest(assertion: $this->assertion());
		$this->acts->expects($this->once())->method('consent')->with($this->targetOf('contact-1', 'consent-1'))->willReturn(['consentStatus' => 'consent_given']);

		$response = $this->controller()->consent();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['status' => 'consent_given'], $response->getData());
	}//end testConsentReachesTheActs()

	/**
	 * A missing or badly signed assertion answers 401 and counts against the throttle.
	 *
	 * @return void
	 */
	public function testAMissingOrForgedAssertionIsUnauthorised(): void {
		$this->acts->expects($this->never())->method('consent');
		$this->throttler->expects($this->exactly(2))->method('registerAttempt');

		$this->withRequest(assertion: null);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->consent()->getStatus());

		$this->request = $this->createMock(IRequest::class);
		$this->withRequest(assertion: $this->assertion(secret: 'a-completely-different-secret-x'));
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->controller()->consent()->getStatus());
	}//end testAMissingOrForgedAssertionIsUnauthorised()

	/**
	 * Wrong audience, low trust and a missing contactId claim all answer the same 403.
	 *
	 * @return void
	 */
	public function testClaimsThatDoNotAdmitTheSubjectAreForbidden(): void {
		$this->acts->expects($this->never())->method('consent');
		$this->acts->expects($this->never())->method('object');

		foreach ([['audience' => 'signer'], ['trust' => 'low'], ['contactId' => null]] as $override) {
			$this->request = $this->createMock(IRequest::class);
			$this->withRequest(assertion: $this->assertion(overrides: $override));

			$response = $this->controller()->consent();

			$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus(), json_encode($override));
			$this->assertSame(['error' => 'forbidden'], $response->getData());
		}
	}//end testClaimsThatDoNotAdmitTheSubjectAreForbidden()

	/**
	 * A consent id that looks like a URL or path is refused before any act.
	 *
	 * @return void
	 */
	public function testAConsentIdThatIsNotOpaqueIsForbidden(): void {
		$this->withRequest(assertion: $this->assertion(), params: ['consentId' => '../../etc/passwd']);
		$this->acts->expects($this->never())->method('consent');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller()->consent()->getStatus());
	}//end testAConsentIdThatIsNotOpaqueIsForbidden()

	/**
	 * A refusal by the acts keeps its status and message, except that a foreign consent is the uniform 403.
	 *
	 * @return void
	 */
	public function testARefusalKeepsItsStatusAndMessage(): void {
		$this->withRequest(assertion: $this->assertion(), params: ['consentId' => 'consent-1', 'reason' => 'Late']);
		$this->acts->method('object')->willThrowException(
			new PortalConsentRefused(message: 'The objection period of this consent has ended.', code: Http::STATUS_CONFLICT)
		);

		$response = $this->controller()->object();

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => 'The objection period of this consent has ended.'], $response->getData());
	}//end testARefusalKeepsItsStatusAndMessage()

	/**
	 * The acts refusing a foreign consent answer the uniform 403 body.
	 *
	 * @return void
	 */
	public function testAForeignConsentAnswersTheUniformForbidden(): void {
		$this->withRequest(assertion: $this->assertion());
		$this->acts->method('consent')->willThrowException(new PortalConsentRefused(message: 'forbidden', code: Http::STATUS_FORBIDDEN));

		$response = $this->controller()->consent();

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		$this->assertSame(['error' => 'forbidden'], $response->getData());
	}//end testAForeignConsentAnswersTheUniformForbidden()

	/**
	 * An unexpected failure answers 502 without its message and throws nothing.
	 *
	 * @return void
	 */
	public function testAnUnexpectedFailureAnswersBadGateway(): void {
		$this->withRequest(assertion: $this->assertion());
		$this->acts->method('consent')->willThrowException(new RuntimeException('database password in message'));

		$response = $this->controller()->consent();

		$this->assertSame(Http::STATUS_BAD_GATEWAY, $response->getStatus());
		$this->assertSame(['error' => 'consent_failed'], $response->getData());
	}//end testAnUnexpectedFailureAnswersBadGateway()
}//end class
