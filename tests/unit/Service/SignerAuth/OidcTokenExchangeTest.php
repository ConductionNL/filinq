<?php

/**
 * OIDC token exchange tests
 *
 * The exchange of an authorization code for an ID token: a transport failure,
 * a non-200 answer and an answer without an ID token are all refused.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service\SignerAuth
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\SignerAuth;

require_once __DIR__ . '/OidcBrokerHarness.php';

use OCA\Filinq\Service\SignerAuth\BrokerCredentialResolver;
use OCA\Filinq\Service\SignerAuth\OidcTokenExchange;
use OCA\Filinq\Service\SignerAuth\SignerAuthSettings;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for the OIDC token exchange.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\SignerAuth
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
#[CoversClass(OidcTokenExchange::class)]
#[UsesClass(BrokerCredentialResolver::class)]
#[UsesClass(SignerAuthSettings::class)]
class OidcTokenExchangeTest extends TestCase {
	use OidcBrokerHarness;

	/**
	 * An exchange whose client answers with the given callback.
	 *
	 * @param callable $post The POST behaviour.
	 *
	 * @return OidcTokenExchange
	 */
	private function exchangeAnswering(callable $post): OidcTokenExchange {
		$this->configureBroker();
		$client = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback($post);
		$service = $this->createMock(IClientService::class);
		$service->method('newClient')->willReturn($client);

		return new OidcTokenExchange(settings: $this->settings(), clientService: $service, credentials: $this->resolver());

	}//end exchangeAnswering()

	/**
	 * A token response double.
	 *
	 * @param int $status The HTTP status.
	 * @param string $body The body.
	 *
	 * @return IResponse
	 */
	private function response(int $status, string $body): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);

		return $response;

	}//end response()

	/**
	 * A good answer returns the ID token.
	 *
	 * @return void
	 */
	public function testAGoodAnswerReturnsTheIdToken(): void {
		$exchange = $this->exchangeAnswering(fn (): IResponse => $this->response(200, '{"id_token":"abc.def.ghi"}'));

		$this->assertSame('abc.def.ghi', $exchange->idTokenFor(code: 'code-1'));

	}//end testAGoodAnswerReturnsTheIdToken()

	/**
	 * A transport failure is reported with its class, not its message.
	 *
	 * @return void
	 */
	public function testATransportFailureIsRefusedNamingOnlyTheClass(): void {
		$exchange = $this->exchangeAnswering(
			function (): IResponse {
				throw new \LogicException('connection refused with secret-ish detail');
			}
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The identity broker token exchange failed (LogicException)');
		$exchange->idTokenFor(code: 'code-1');

	}//end testATransportFailureIsRefusedNamingOnlyTheClass()

	/**
	 * A non-200 answer is refused.
	 *
	 * @return void
	 */
	public function testANonOkAnswerIsRefused(): void {
		$exchange = $this->exchangeAnswering(fn (): IResponse => $this->response(400, '{"id_token":"abc"}'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The identity broker returned no ID token');
		$exchange->idTokenFor(code: 'code-1');

	}//end testANonOkAnswerIsRefused()

	/**
	 * An answer without an ID token is refused.
	 *
	 * @return void
	 */
	public function testAnAnswerWithoutIdTokenIsRefused(): void {
		$exchange = $this->exchangeAnswering(fn (): IResponse => $this->response(200, '{"access_token":"x"}'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The identity broker returned no ID token');
		$exchange->idTokenFor(code: 'code-1');

	}//end testAnAnswerWithoutIdTokenIsRefused()
}//end class
