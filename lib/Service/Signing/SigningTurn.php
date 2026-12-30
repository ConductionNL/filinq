<?php

/**
 * Signing Turn
 *
 * Whose turn it is on a sequential signing request.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use RuntimeException;

/**
 * Refuses a sequential signer whose turn has not come.
 *
 * In sequential mode a signer may sign once every signer ordered before them
 * has signed. In parallel mode anybody may sign at any time. A request that
 * names no mode is sequential, which is the schema's default: reading an
 * absent mode as parallel would let the last signer sign first on every
 * request written before the mode was stored.
 *
 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#4-signing
 */
final class SigningTurn {

	/**
	 * The mode in which signers sign in any order.
	 *
	 * @var string
	 */
	public const PARALLEL = 'parallel';

	/**
	 * Refuse the signature when an earlier signer has not signed yet.
	 *
	 * A signer's place is its `order`, else its position in the request's
	 * `signerIds`. A signer placed before this one whose record is given and
	 * is anything but SIGNED (pending, declined, unreadable) holds the turn.
	 * A signer whose record is not given is not judged.
	 *
	 * @param array<string, mixed>                $request  The signing request.
	 * @param string                              $signerId The signer who wants to sign.
	 * @param array<string, array<string, mixed>> $signers  Every signer record of the request, by id.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the signers whose turn comes first.
	 *
	 * @spec openspec/changes/archive/2026-11-20-finish-half-built-capabilities/tasks.md#4-signing
	 */
	public static function assertTurn(array $request, string $signerId, array $signers): void {
		if ((string)($request['signingMode'] ?? '') === self::PARALLEL) {
			return;
		}

		$positions = self::positions(request: $request, signers: $signers);
		if (isset($positions[$signerId]) === false) {
			return;
		}

		self::assertNoneWaiting(
			waitingFor: self::unsignedAmong(
				ids: self::placedBefore(positions: $positions, signerId: $signerId),
				signers: $signers
			)
		);
	}//end assertTurn()

	/**
	 * Refuse the signature when any earlier signer is still unsigned.
	 *
	 * @param list<string> $waitingFor The names of the signers whose turn comes first.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the signers whose turn comes first.
	 */
	private static function assertNoneWaiting(array $waitingFor): void {
		if ($waitingFor === []) {
			return;
		}

		// 409, as the accept act's order check: the request is fine, the
		// signer only has to wait, so callers answer a conflict, not a 500.
		throw new RuntimeException(
			'It is not this signer\'s turn yet: this request is signed in order, and '
			. implode(', ', $waitingFor) . ' must sign first.',
			409
		);
	}//end assertNoneWaiting()

	/**
	 * The ids of the signers placed before the given one.
	 *
	 * @param array<string, int> $positions Each signer's place.
	 * @param string             $signerId  The signer who wants to sign.
	 *
	 * @return list<string> The ids, in order of place.
	 */
	private static function placedBefore(array $positions, string $signerId): array {
		$before = [];
		foreach ($positions as $otherId => $position) {
			if ($position < $positions[$signerId] && (string)$otherId !== $signerId) {
				$before[] = (string)$otherId;
			}
		}

		return $before;
	}//end placedBefore()

	/**
	 * The names of those of the given signers who have not signed.
	 *
	 * @param list<string>                        $ids     The signer ids to look at, in order of place.
	 * @param array<string, array<string, mixed>> $signers Every signer record, by id.
	 *
	 * @return list<string> The names, in order of place.
	 */
	private static function unsignedAmong(array $ids, array $signers): array {
		$known    = array_filter(
			array: $ids,
			callback: static fn (string $otherId): bool => isset($signers[$otherId]) === true
		);
		$unsigned = array_filter(
			array: $known,
			callback: static fn (string $otherId): bool => (string)($signers[$otherId]['status'] ?? '') !== 'SIGNED'
		);

		return array_map(
			callback: static fn (string $otherId): string => self::nameOf(signerId: $otherId, signer: $signers[$otherId]),
			array: array_values(array: $unsigned)
		);
	}//end unsignedAmong()

	/**
	 * The signers whose turn it is now, so each is told once.
	 *
	 * A parallel request has every pending signer's turn at once, so only its
	 * creation tells anyone. A request signed in order has the turn of the
	 * pending signers at the first position someone still has to act on; after
	 * a signature only those placed after the one who signed are new. A signer
	 * on an envelope is told by the envelope, and one who is done or declined is
	 * told nothing.
	 *
	 * @param array<string, mixed>                $request The signing request.
	 * @param array<string, array<string, mixed>> $signers Every signer record, by id.
	 * @param string|null                         $after   The signer who just acted, or null at creation.
	 *
	 * @return list<string> The signer ids to tell.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public static function due(array $request, array $signers, ?string $after = null): array {
		$parallel = (string)($request['signingMode'] ?? '') === self::PARALLEL;
		if ($parallel === true && $after !== null) {
			return [];
		}

		$positions = self::positions(request: $request, signers: $signers);
		$first     = self::firstOpenPosition(positions: $positions, signers: $signers);
		$floor     = ($positions[(string)$after] ?? null);

		$due = [];
		foreach ($positions as $signerId => $position) {
			$atTurn = $parallel === true || self::isNext(position: $position, open: ['first' => $first, 'floor' => $floor]);
			if ($atTurn === true && self::waits(signer: ($signers[$signerId] ?? [])) === true) {
				$due[] = (string)$signerId;
			}
		}

		return $due;
	}//end due()

	/**
	 * Whether a position is the first open one and past the signer who just acted.
	 *
	 * @param int                                       $position The signer's position.
	 * @param array{first: int|null, floor: int|null} $open     The lowest open position, and the position of the signer who just acted (or null).
	 *
	 * @return bool True when it is that position's turn.
	 */
	private static function isNext(int $position, array $open): bool {
		return $position === $open['first'] && ($open['floor'] === null || $position > $open['floor']);

	}//end isNext()

	/**
	 * The lowest position a signer who is not done yet holds.
	 *
	 * @param array<string, int>                  $positions The position per signer id.
	 * @param array<string, array<string, mixed>> $signers   The signer records, by id.
	 *
	 * @return integer|null The position, or null when everyone is done.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role.
	 */
	private static function firstOpenPosition(array $positions, array $signers): ?int {
		$first = null;
		foreach ($positions as $signerId => $position) {
			if (RecipientRole::isDone(recipient: ($signers[$signerId] ?? [])) === false && ($first === null || $position < $first)) {
				$first = $position;
			}
		}

		return $first;
	}//end firstOpenPosition()

	/**
	 * Whether a signer waits on this request itself: pending, and not on an envelope.
	 *
	 * @param array<string, mixed> $signer The signer record.
	 *
	 * @return bool
	 */
	private static function waits(array $signer): bool {
		return (string)($signer['status'] ?? '') === 'PENDING' && (string)($signer['envelopeRef'] ?? '') === '';
	}//end waits()

	/**
	 * Each signer's place in the order.
	 *
	 * @param array<string, mixed>                $request The signing request.
	 * @param array<string, array<string, mixed>> $signers The signer records, by id.
	 *
	 * @return array<string, int> Signer id => place.
	 */
	private static function positions(array $request, array $signers): array {
		$positions = [];
		foreach (array_values((array)($request['signerIds'] ?? [])) as $index => $signerId) {
			$order = ($signers[(string)$signerId]['order'] ?? null);
			if (is_int($order) === false && (is_string($order) === false || ctype_digit($order) === false)) {
				$order = $index;
			}

			$positions[(string)$signerId] = (int)$order;
		}

		return $positions;
	}//end positions()

	/**
	 * A signer's name for a refusal or a mail: display name, else email, else the fallback.
	 *
	 * @param string               $signerId The fallback: the id, or another name.
	 * @param array<string, mixed> $signer   The record.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/changes/archive/2026-11-29-signer-consent-notifications-to-email-leaf/tasks.md#d-1-signerinitiator-notifications-via-the-email-leaf-m
	 */
	public static function nameOf(string $signerId, array $signer): string {
		foreach (['displayName', 'name', 'email'] as $key) {
			$value = trim((string)($signer[$key] ?? ''));
			if ($value !== '') {
				return $value;
			}
		}

		return $signerId;
	}//end nameOf()
}//end class
