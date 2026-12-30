<?php

/**
 * A download that waits for the terms to be accepted, and records it.
 *
 * 🔴 AN UNRECORDED ACCEPTANCE IS THE SAME AS NONE, SO A WRITE THAT FAILS STOPS
 * THE DOWNLOAD. The convenient order is to serve the file and record the
 * acceptance afterwards, best effort, because the reader is standing there and
 * the store is usually up. What that produces is a file out of the building
 * with nothing saying anybody agreed to anything, which is precisely the
 * evidence the agreement exists to create. So the acceptance is written first
 * and the file is served only if the write returned.
 *
 * 🔴 A NEW VERSION ASKS AGAIN. Acceptance of an older text is acceptance of a
 * different text. Comparing on the agreement's identity rather than its version
 * would let the terms be rewritten under everybody who already agreed.
 *
 * 🔴 "NO TERMS WERE DECLARED" AND "I COULD NOT READ THE TERMS" ARE DIFFERENT
 * ANSWERS, AND CONFLATING THEM IS HOW THIS GATE FAILED OPEN. Measured on a live
 * instance on 2026-09-19: a document with a declared agreement nobody had
 * accepted and a document nobody had ever declared anything about both answered
 * `{"mayDownload":true,"gated":false}`, because the store swallowed its read
 * failure into an empty list and the empty list means ungated. The rule below
 * was right the whole time; it was never asked about a real agreement. The
 * three answers are now distinct: no terms is `gated:false`, terms not accepted
 * is `gated:true` with `not_accepted`, and a store that cannot be read is
 * `gated:true` with `not_known`. Only the first serves the file.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Redaction
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Redaction;

use OCA\Filinq\Exception\AgreementStoreUnreadableException;
use OCA\Filinq\Kernel\Contracts\DownloadAgreementGateInterface;
use OCP\IL10N;
use RuntimeException;

/**
 * Decides whether a gated file may be served, and records the acceptance.
 */
class DownloadAgreementGate implements DownloadAgreementGateInterface {

	/**
	 * Constructor.
	 *
	 * @param DownloadAgreementRepository $agreements Where the terms and the acceptances live.
	 * @param IL10N|null                  $l10n       The reader's language, when there is one. The
	 *                                                reader of a gated download is often a member
	 *                                                of the public rather than an operator, so
	 *                                                these strings are the ones that most need a
	 *                                                translation.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DownloadAgreementRepository $agreements,
		private readonly ?IL10N $l10n = null,
	) {

	}//end __construct()

	/**
	 * Whether this person may have this file yet.
	 *
	 * @param string $document The document being downloaded.
	 * @param string $person   Who is asking.
	 *
	 * @return array<string, mixed> `mayDownload`, and the agreement to show when not.
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function check(string $document, string $person): array {
		try {
			$agreement = $this->agreements->forDocument(document: $document);
			if ($agreement === null) {
				// Nothing gates this file: the gate applies where terms were declared, not everywhere.
				// Reached only after a read that SUCCEEDED and found no terms; a failed read raises.
				return ['mayDownload' => true, 'gated' => false];
			}

			$accepted = $this->agreements->acceptanceOf(document: $document, person: $person);
		} catch (AgreementStoreUnreadableException $e) {
			return $this->cannotTell(error: $e);
		}

		return $this->verdict(agreement: $agreement, accepted: $accepted);

	}//end check()

	/**
	 * Whether an acceptance covers the terms in force, and what to show when it does not.
	 *
	 * @param array<string, mixed>      $agreement The terms in force.
	 * @param array<string, mixed>|null $accepted  The reader's acceptance, or null.
	 *
	 * @return array<string, mixed> `mayDownload`, and the agreement to show when not.
	 */
	private function verdict(array $agreement, ?array $accepted): array {
		$version = trim((string)($agreement['version'] ?? ''));
		$acceptedVersion = trim((string)($accepted['acceptedVersion'] ?? ''));

		if ($acceptedVersion === '') {
			return $this->notAccepted(agreement: $agreement);
		}

		if ($acceptedVersion !== $version) {
			return $this->changedSinceAccepted(agreement: $agreement, versions: ['accepted' => $acceptedVersion, 'current' => $version]);
		}

		return [
			'mayDownload' => true,
			'gated' => true,
			'acceptedVersion' => $acceptedVersion,
		];

	}//end verdict()

	/**
	 * The refusal for a reader who has not accepted any version of the terms.
	 *
	 * @param array<string, mixed> $agreement The terms in force.
	 *
	 * @return array<string, mixed> The refusal.
	 */
	private function notAccepted(array $agreement): array {
		$message = $this->say(message: 'Read the conditions and accept them before this file is downloaded.');

		return $this->refused(agreement: $agreement, why: [self::NOT_ACCEPTED, $message]);

	}//end notAccepted()

	/**
	 * The refusal for a reader whose acceptance covers an older version of the terms.
	 *
	 * @param array<string, mixed> $agreement The terms in force.
	 * @param array<string, string> $versions  The version the reader accepted (accepted) and the version in force (current).
	 *
	 * @return array<string, mixed> The refusal.
	 */
	private function changedSinceAccepted(array $agreement, array $versions): array {
		$message = $this->say(
			message: 'The conditions have changed since you accepted them. You accepted version '
				.'%s and these are version %s. Read them and accept again.',
			parameters: [$versions['accepted'], $versions['current']]
		);

		return $this->refused(agreement: $agreement, why: [self::VERSION_MOVED_ON, $message]);

	}//end changedSinceAccepted()

	/**
	 * A refused download: the reason, what the reader is told, and the terms to show.
	 *
	 * @param array<string, mixed> $agreement The terms in force.
	 * @param array{0: string, 1: string} $why The reason code and the message.
	 *
	 * @return array<string, mixed> The refusal.
	 */
	private function refused(array $agreement, array $why): array {
		return [
			'mayDownload' => false,
			'gated' => true,
			'reason' => $why[0],
			'message' => $why[1],
			'agreement' => $this->shownTerms(agreement: $agreement),
		];

	}//end refused()

	/**
	 * Record an acceptance, and say whether the file may now be served.
	 *
	 * @param string $document The document.
	 * @param string $person   Who accepted.
	 * @param string $version  Which version they were shown.
	 *
	 * @return array<string, mixed> `mayDownload`, and why not when it is false.
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function accept(string $document, string $person, string $version): array {
		try {
			$agreement = $this->agreements->forDocument(document: $document);
		} catch (AgreementStoreUnreadableException $e) {
			return $this->cannotTell(error: $e);
		}

		if ($agreement === null) {
			return ['mayDownload' => true, 'gated' => false];
		}

		$current = trim((string)($agreement['version'] ?? ''));
		if (trim($version) !== $current) {
			// They accepted a text that is no longer the one in force, which
			// happens when the terms change while somebody has the dialog open.
			return $this->versionMovedOn(agreement: $agreement);
		}

		return $this->record(who: ['document' => $document, 'person' => $person], agreement: $agreement);

	}//end accept()

	/**
	 * Store the acceptance of the terms in force and answer whether the file may be served.
	 *
	 * @param array<string, string> $who       The document (document) and who accepted (person).
	 * @param array<string, mixed>  $agreement The terms in force.
	 *
	 * @return array<string, mixed> The answer.
	 */
	private function record(array $who, array $agreement): array {
		$current = trim((string)($agreement['version'] ?? ''));
		try {
			$this->agreements->recordAcceptance(
				document: $who['document'],
				person: $who['person'],
				version: $current,
				text: (string)($agreement['text'] ?? '')
			);
		} catch (RuntimeException $e) {
			return $this->notRecorded(error: $e);
		}

		return ['mayDownload' => true, 'gated' => true, 'acceptedVersion' => $current];

	}//end record()

	/**
	 * The refusal for an acceptance of terms that are no longer in force; it shows the current terms.
	 *
	 * @param array<string, mixed> $agreement The agreement in force.
	 *
	 * @return array<string, mixed> `mayDownload` false, the reason and the terms to read again.
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	private function versionMovedOn(array $agreement): array {
		return [
			'mayDownload' => false,
			'gated' => true,
			'reason' => self::VERSION_MOVED_ON,
			'message' => $this->say(
				message: 'The conditions changed while you were reading them. Read them again and accept.'
			),
			'agreement' => $this->shownTerms(agreement: $agreement),
		];

	}//end versionMovedOn()

	/**
	 * The refusal when an acceptance could not be written: no record, no download.
	 *
	 * @param RuntimeException $error Why the write failed.
	 *
	 * @return array<string, mixed> `mayDownload` false, the reason and the error.
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	private function notRecorded(RuntimeException $error): array {
		return [
			'mayDownload' => false,
			'gated' => true,
			'reason' => self::NOT_RECORDED,
			'message' => $this->say(
				message: 'Your acceptance could not be recorded, so the file was not downloaded. '
					.'Try again in a moment.'
			),
			'error' => $error->getMessage(),
		];

	}//end notRecorded()

	/**
	 * The answer when the store could not be read at all.
	 *
	 * 🔴 NOT KNOWING IS NOT PERMISSION. The store used to answer a failed read
	 * with an empty result, which reads as "no terms were declared", which
	 * serves the file. The reader is told the conditions could not be read
	 * rather than being handed something nobody agreed to.
	 *
	 * @param AgreementStoreUnreadableException $error What went wrong.
	 *
	 * @return array<string, mixed> The refusal.
	 *
	 * @spec exclude Refusal helper behind check() and accept().
	 */
	private function cannotTell(AgreementStoreUnreadableException $error): array {
		return [
			'mayDownload' => false,
			'gated' => true,
			'reason' => self::NOT_KNOWN,
			'message' => $this->say(
				message: 'The conditions on this file could not be read, so it was not downloaded. '
					.'Try again in a moment.'
			),
			'error' => $error->getMessage(),
		];

	}//end cannotTell()

	/**
	 * One message in the reader's language, or in English when there is none.
	 *
	 * The parameters go to IL10N::t() itself: Nextcloud formats a translated
	 * string with exactly the parameters it was given, so a `%s` left for a
	 * later sprintf() throws instead of rendering.
	 *
	 * @param string       $message    The English source string.
	 * @param list<string> $parameters The values for its `%s` placeholders, in order.
	 *
	 * @return string The message.
	 *
	 * @spec exclude Localisation helper behind check() and accept().
	 */
	private function say(string $message, array $parameters = []): string {
		if ($this->l10n === null) {
			return vsprintf($message, $parameters);
		}

		return $this->l10n->t($message, $parameters);

	}//end say()

	/**
	 * The agreement as a reader sees it.
	 *
	 * @param array<string, mixed> $agreement The stored agreement.
	 *
	 * @return array<string, mixed> The text, its version and its language.
	 *
	 * @spec exclude Presentation helper behind check() and accept().
	 */
	private function shownTerms(array $agreement): array {
		return [
			'version' => (string)($agreement['version'] ?? ''),
			'text' => (string)($agreement['text'] ?? ''),
			'locale' => (string)($agreement['locale'] ?? ''),
		];

	}//end shownTerms()
}//end class
