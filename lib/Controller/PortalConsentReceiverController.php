<?php

/**
 * Portal Consent Receiver Controller
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Filinq-side receiver for portaliq's contract-v2 endpoint-forward actions
 * `consent` and `object` on the data subject's own publication consent.
 * portaliq forwards them server-to-server with a short-lived
 * `X-Portal-Subject` HS256 assertion and never the client's own credentials.
 * This controller verifies that assertion, takes the acting subject from its
 * `contactId` claim (never from the request body) and hands the act to
 * PortalConsentActs, which binds the subject to the consent.
 *
 * Fail-closed ordering, as the signing receiver: verify (401) -> audience,
 * trust and claim (403) -> validate input (403) -> authorise against the
 * consent (403, uniform, no existence oracle) -> act -> relay.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Exception\PortalConsentRefused;
use OCA\Filinq\Kernel\Contracts\PortalConsentActsInterface;
use OCA\Filinq\Kernel\PortalConsentTarget;
use OCA\Filinq\Portal\PortalAssertionVerifier;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Receives portaliq's forwarded consent and objection on the `data-subject` audience.
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */
class PortalConsentReceiverController extends Controller {
	/**
	 * Brute-force throttler action for rejected portal consent assertions.
	 *
	 * One action across both endpoints, so a caller cannot spread guesses
	 * over them to stay under a per-endpoint ceiling.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'filinq_portal_consent_assertion';

	/**
	 * The HTTP statuses this receiver answers itself.
	 */
	private const UNAUTHORIZED = 401;
	private const FORBIDDEN    = 403;
	private const BAD_GATEWAY  = 502;

	/**
	 * The trust levels that may act: `substantial` and above on the ordered scale.
	 *
	 * @var list<string>
	 */
	private const ADMITTED_TRUST = ['substantial', 'high'];

	/**
	 * Constructor.
	 *
	 * @param string                     $appName   App name.
	 * @param IRequest                   $request   Request object.
	 * @param PortalAssertionVerifier    $verifier  Verifies the X-Portal-Subject assertion.
	 * @param PortalConsentActsInterface $acts      The data subject's acts on their own consent.
	 * @param LoggerInterface            $logger    Logger.
	 * @param IThrottler                 $throttler Brute-force throttler; rejected assertions are registered against it.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PortalAssertionVerifier $verifier,
		private readonly PortalConsentActsInterface $acts,
		private readonly LoggerInterface $logger,
		private readonly IThrottler $throttler,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * POST /apps/filinq/api/portal/consent/consent
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function consent(): JSONResponse {
		return $this->act(run: fn (PortalConsentTarget $target): array => $this->acts->consent(target: $target));
	}//end consent()

	/**
	 * POST /apps/filinq/api/portal/consent/object
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 20, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function object(): JSONResponse {
		$reason = (string)$this->request->getParam('reason', '');
		return $this->act(run: fn (PortalConsentTarget $target): array => $this->acts->object(target: $target, reason: $reason));
	}//end object()

	/**
	 * Authorise the act, run it, and answer the consent's new status.
	 *
	 * @param callable(PortalConsentTarget): array<string, mixed> $run The act, given the verified target.
	 *
	 * @return JSONResponse The answer, or the refusal.
	 *
	 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
	 */
	private function act(callable $run): JSONResponse {
		$target = $this->authoriseAct();
		if ($target instanceof JSONResponse) {
			return $target;
		}

		try {
			$record = $run($target);
		} catch (PortalConsentRefused $refused) {
			return $this->refusal(refused: $refused);
		} catch (Throwable $e) {
			return $this->failure(exception: $e);
		}

		return new JSONResponse(['status' => (string)($record['consentStatus'] ?? '')]);
	}//end act()

	/**
	 * Verify the assertion and read the subject and the target consent.
	 *
	 * @return PortalConsentTarget|JSONResponse The verified target, or the refusal.
	 */
	private function authoriseAct(): PortalConsentTarget|JSONResponse {
		$claims = $this->verifier->verify((string)$this->request->getHeader(PortalAssertionVerifier::HEADER));
		if ($claims === null) {
			// The assertion is the only credential, so a failed verify is a
			// presented-secret failure: exactly what the counter is for.
			$this->throttle();
			return new JSONResponse(['error' => 'unauthorized'], self::UNAUTHORIZED);
		}

		$contactId = $this->contactOf(claims: $claims);
		$consentId = $this->consentIdParam();
		if ($contactId === null || $consentId === null) {
			return $this->forbidden();
		}

		return new PortalConsentTarget(contactId: $contactId, consentId: $consentId);
	}//end authoriseAct()

	/**
	 * Whether the claims are for the data-subject audience at `substantial` trust or above.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return boolean True when the audience and the trust admit the subject.
	 */
	private function admitted(array $claims): bool {
		return ($claims['audience'] ?? '') === 'data-subject' && in_array((string)($claims['trust'] ?? ''), self::ADMITTED_TRUST, true);
	}//end admitted()

	/**
	 * The `contactId` claim, or null when it is missing or empty.
	 *
	 * @param array<string, mixed> $claims The verified claims.
	 *
	 * @return string|null The contact.
	 */
	private function contactOf(array $claims): ?string {
		$contact = ($claims['contactId'] ?? null);
		if ($this->admitted(claims: $claims) === true && is_string($contact) === true && $contact !== '') {
			return $contact;
		}

		return null;
	}//end contactOf()

	/**
	 * The consent id of the request when it is an opaque id, never a URL or path.
	 *
	 * @return string|null The consent id.
	 */
	private function consentIdParam(): ?string {
		$consentId = $this->request->getParam('consentId');
		if (is_string($consentId) === true && preg_match('/^[A-Za-z0-9_-]+$/', $consentId) === 1) {
			return $consentId;
		}

		return null;
	}//end consentIdParam()

	/**
	 * The response for a refused act: the refusal's own status and message.
	 *
	 * @param PortalConsentRefused $refused The refusal.
	 *
	 * @return JSONResponse The response.
	 */
	private function refusal(PortalConsentRefused $refused): JSONResponse {
		if ($refused->getCode() === self::FORBIDDEN) {
			return $this->forbidden();
		}

		return new JSONResponse(['error' => $refused->getMessage()], $refused->getCode());
	}//end refusal()

	/**
	 * The response for an act that failed unexpectedly: logged, with a generic answer.
	 *
	 * @param Throwable $exception What the act threw.
	 *
	 * @return JSONResponse The 502 response.
	 */
	private function failure(Throwable $exception): JSONResponse {
		$this->logger->error('Filinq: portal consent act failed: ' . $exception->getMessage());
		return new JSONResponse(['error' => 'consent_failed'], self::BAD_GATEWAY);
	}//end failure()

	/**
	 * The uniform not-authorised response, counted against the throttle: identical for
	 * a wrong audience, low trust, a missing `contactId` claim, a malformed target
	 * and a consent that is not the subject's.
	 *
	 * @return JSONResponse
	 */
	private function forbidden(): JSONResponse {
		$this->throttle();
		return new JSONResponse(['error' => 'forbidden'], self::FORBIDDEN);
	}//end forbidden()

	/**
	 * Count a rejected assertion against the brute-force throttle. This is the
	 * counting half; `#[BruteForceProtection]` on each act enforces it (ADR-082).
	 *
	 * @return void
	 */
	private function throttle(): void {
		$address = $this->request->getRemoteAddress();
		try {
			$this->throttler->registerAttempt(self::THROTTLE_ACTION, $address);
		} catch (Throwable $failure) {
			$this->logger->warning('Filinq: portal consent throttler failed: ' . $failure->getMessage());
		}
	}//end throttle()
}//end class
