<?php

/**
 * Filinq PortalAddress.
 *
 * The portal address an initiating app records on an accountless signer.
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
 *
 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

/**
 * Keeps a portal address only when it is an absolute http(s) address.
 *
 * The address goes into a mail to someone outside the organisation, so
 * anything else (a relative path, javascript:, mailto:, a bare word) is
 * dropped rather than mailed.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
 */
final class PortalAddress {

	/**
	 * The longest address kept, the schema's maxLength.
	 *
	 * @var integer
	 */
	public const MAX_LENGTH = 2048;

	/**
	 * The address when it is an absolute http(s) address with a host, else ''.
	 *
	 * @param mixed $value What the signer entry or record holds.
	 *
	 * @return string The address, or ''.
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
	 */
	public static function absoluteOrEmpty(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		$address = trim($value);
		if (self::isOneBoundedWord(address: $address) === false || self::hasWebHost(address: $address) === false) {
			return '';
		}

		return $address;
	}//end absoluteOrEmpty()

	/**
	 * Whether the text is non-empty, at most MAX_LENGTH long and free of whitespace.
	 *
	 * @param string $address The trimmed text.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
	 */
	private static function isOneBoundedWord(string $address): bool {
		return $address !== '' && strlen($address) <= self::MAX_LENGTH && preg_match('/\s/', $address) !== 1;
	}//end isOneBoundedWord()

	/**
	 * Whether the address has an http(s) scheme and a host.
	 *
	 * @param string $address The trimmed address.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
	 */
	private static function hasWebHost(string $address): bool {
		$scheme = strtolower((string)parse_url($address, PHP_URL_SCHEME));
		$host   = (string)parse_url($address, PHP_URL_HOST);

		return in_array($scheme, ['http', 'https'], true) === true && $host !== '';
	}//end hasWebHost()
}//end class
