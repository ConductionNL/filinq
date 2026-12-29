<?php

/**
 * Signing Mail
 *
 * Mails a signer when it is their turn and the initiator when a signer
 * declines, bound to the signing request so OpenRegister links each mail to it.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Service\ObjectBoundMail;
use OCA\Filinq\Service\ObjectBoundMailTarget;
use OCA\Filinq\Service\ObjectBoundMessage;
use OCP\IL10N;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The two mails a signing request sends itself.
 *
 * Both go out through OpenRegister bound to the signing request, so the
 * request's Emails tab lists them and filinq keeps no record of its own. Only
 * a request filinq signs natively sends them: an external provider mails its
 * own signers. The order of signing is untouched; this only says who is told.
 * A mail that cannot go never stops the signing act it follows.
 *
 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
 */
class SigningMail {

	/**
	 * The provider whose requests filinq mails itself.
	 */
	private const NATIVE = 'native';

	/**
	 * Constructor.
	 *
	 * @param ObjectBoundMail    $mail   Sends a mail bound to the signing request.
	 * @param IL10N              $l10n   Words the mails.
	 * @param LoggerInterface    $logger Logs a mail that did not go.
	 * @param IURLGenerator|null $urls   Builds the link to the request; null leaves the link out.
	 */
	public function __construct(
		private readonly ObjectBoundMail $mail,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls = null,
	) {
	}//end __construct()

	/**
	 * Tell each signer whose turn it now is.
	 *
	 * @param array<string, mixed>                $request The signing request, with its id.
	 * @param array<string, array<string, mixed>> $signers Every signer record, by id.
	 * @param ObjectBoundMailTarget               $target  The signing request as a mail target.
	 * @param string|null                         $after   The signer who just acted, or null at creation.
	 *
	 * @return list<string> The outcome per signer told, keyed `<signerId>:<outcome>`.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SigningTurn is the stateless rule for whose turn it is.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public function turnStarted(array $request, array $signers, ObjectBoundMailTarget $target, ?string $after = null): array {
		if ($this->mailsItself(request: $request) === false) {
			return [];
		}

		$document = $this->documentOf(request: $request);
		$subject  = $this->l10n->t('A document is waiting for your signature: %s', [$document]);
		$outcomes = [];
		foreach (SigningTurn::due(request: $request, signers: $signers, after: $after) as $signerId) {
			$message = new ObjectBoundMessage(
				subject: $subject,
				body: $this->turnBody(signer: $signers[$signerId], document: $document, requestId: $target->uuid),
				object: $target
			);
			$outcome = $this->deliver(signer: $signers[$signerId], message: $message);
			$this->logUndelivered(outcome: $outcome, requestId: $target->uuid);
			$outcomes[] = $signerId . ':' . $outcome;
		}

		return $outcomes;
	}//end turnStarted()

	/**
	 * Tell the initiator that a signer declined, and why.
	 *
	 * @param array<string, mixed>  $request    The signing request.
	 * @param string                $declinedBy The name of the signer who declined.
	 * @param string                $reason     The reason they gave.
	 * @param ObjectBoundMailTarget $target     The signing request as a mail target.
	 *
	 * @return string The outcome, or '' when nobody is told.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public function declined(array $request, string $declinedBy, string $reason, ObjectBoundMailTarget $target): string {
		$initiator = trim((string)($request['initiatorUserId'] ?? ''));
		if ($initiator === '' || $this->mailsItself(request: $request) === false) {
			return '';
		}

		$message = $this->declinedMessage(
			declinedBy: $declinedBy,
			document: $this->documentOf(request: $request),
			reason: $reason,
			target: $target
		);

		try {
			$outcome = $this->mail->toUser(uid: $initiator, message: $message);
		} catch (Throwable $e) {
			$outcome = 'failed';
		}

		$this->logUndelivered(outcome: $outcome, requestId: $target->uuid);

		return $outcome;
	}//end declined()

	/**
	 * The mail that tells the initiator a signer declined.
	 *
	 * @param string                $declinedBy The name of the signer who declined.
	 * @param string                $document   The document's name.
	 * @param string                $reason     The reason they gave; blank says none was given.
	 * @param ObjectBoundMailTarget $target     The signing request as a mail target.
	 *
	 * @return ObjectBoundMessage The message.
	 */
	private function declinedMessage(string $declinedBy, string $document, string $reason, ObjectBoundMailTarget $target): ObjectBoundMessage {
		$reason = trim($reason);
		if ($reason === '') {
			$reason = $this->l10n->t('No reason was given.');
		}

		return new ObjectBoundMessage(
			subject: $this->l10n->t('%1$s declined to sign %2$s', [$declinedBy, $document]),
			body: $this->l10n->t('%1$s declined to sign %2$s. The reason given: %3$s', [$declinedBy, $document, $reason]),
			object: $target
		);
	}//end declinedMessage()

	/**
	 * The turn mail's body for one signer.
	 *
	 * A signer with an account gets the address of the request in Filinq. A
	 * signer without one cannot open Filinq, so their mail does not send them
	 * there; they sign through the portal they were invited through. The app
	 * that asked for the signature may record that portal's address on the
	 * signer (`portalUrl`); the mail then carries it.
	 *
	 * @param array<string, mixed> $signer    The signer record.
	 * @param string               $document  The document's name.
	 * @param string               $requestId The signing request's id.
	 *
	 * @return string The body.
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
	 */
	private function turnBody(array $signer, string $document, string $requestId): string {
		if (trim((string)($signer['userId'] ?? '')) === '') {
			$portal = (new PortalAddress())->absoluteOrEmpty(value: $signer['portalUrl'] ?? null);
			if ($portal !== '') {
				return $this->l10n->t('It is your turn to act on %1$s. Sign or decline it in the portal: %2$s', [$document, $portal]);
			}

			return $this->l10n->t('It is your turn to act on %1$s. Sign or decline it through the portal where you were invited to sign.', [$document]);
		}

		$link = $this->requestLink(requestId: $requestId);
		if ($link === '') {
			return $this->l10n->t('It is your turn to act on %1$s. Open the signing request in Filinq to sign or decline it.', [$document]);
		}

		return $this->l10n->t('It is your turn to act on %1$s. Open the signing request to sign or decline it: %2$s', [$document, $link]);
	}//end turnBody()

	/**
	 * The absolute address of a signing request in Filinq, or '' when it cannot be built.
	 *
	 * @param string $requestId The signing request's id.
	 *
	 * @return string The address.
	 */
	private function requestLink(string $requestId): string {
		if ($this->urls === null || trim($requestId) === '') {
			return '';
		}

		try {
			$base = $this->urls->linkToRouteAbsolute('filinq.dashboard.page');
		} catch (Throwable $e) {
			return '';
		}

		return rtrim($base, '/') . '/signing/' . rawurlencode($requestId);
	}//end requestLink()

	/**
	 * Mail one signer: at the address on their record, else at their account's.
	 *
	 * @param array<string, mixed> $signer  The signer record.
	 * @param ObjectBoundMessage   $message The mail.
	 *
	 * @return string The outcome; `no-address` when the record names neither, `failed` when sending threw.
	 */
	private function deliver(array $signer, ObjectBoundMessage $message): string {
		$email  = trim((string)($signer['email'] ?? ''));
		$userId = trim((string)($signer['userId'] ?? ''));

		try {
			if ($email !== '') {
				return $this->mail->toAddress(address: $email, displayName: trim((string)($signer['displayName'] ?? '')), message: $message);
			}

			if ($userId !== '') {
				return $this->mail->toUser(uid: $userId, message: $message);
			}
		} catch (Throwable $e) {
			return 'failed';
		}

		return 'no-address';
	}//end deliver()

	/**
	 * Whether filinq mails this request's signers itself: a native request.
	 *
	 * @param array<string, mixed> $request The signing request.
	 *
	 * @return bool
	 */
	private function mailsItself(array $request): bool {
		$provider = strtolower(trim((string)($request['provider'] ?? self::NATIVE)));

		return $provider === '' || $provider === self::NATIVE;
	}//end mailsItself()

	/**
	 * The document's name, or a neutral word when the request names none.
	 *
	 * @param array<string, mixed> $request The signing request.
	 *
	 * @return string The name.
	 */
	private function documentOf(array $request): string {
		$name = trim((string)($request['documentName'] ?? ''));
		if ($name === '') {
			return $this->l10n->t('a document');
		}

		return $name;
	}//end documentOf()

	/**
	 * Log a mail that did not go, without its address or body.
	 *
	 * @param string $outcome   The outcome.
	 * @param string $requestId The signing request.
	 *
	 * @return void
	 */
	private function logUndelivered(string $outcome, string $requestId): void {
		if ($outcome === ObjectBoundMail::OUTCOME_DISPATCHED) {
			return;
		}

		$this->logger->info(
			message: 'A signing mail was not sent: ' . $outcome,
			context: ['signingRequestId' => $requestId]
		);
	}//end logUndelivered()
}//end class
