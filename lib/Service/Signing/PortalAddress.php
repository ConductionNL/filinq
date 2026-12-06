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
 * @spec openspec/changes/signing-turn-mail-carries-a-link/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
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
 * @spec openspec/changes/signing-turn-mail-carries-a-link/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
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
	 * @spec openspec/changes/signing-turn-mail-carries-a-link/specs/document-signing/spec.md#requirement-the-turn-mail-says-where-to-sign
	 */
	public static function of(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		$address = trim($value);
		if ($address === '' || strlen($address) > self::MAX_LENGTH || preg_match('/\s/', $address) === 1) {
			return '';
		}

		$scheme = strtolower((string)parse_url($address, PHP_URL_SCHEME));
		$host   = (string)parse_url($address, PHP_URL_HOST);
		if (in_array($scheme, ['http', 'https'], true) === false || $host === '') {
			return '';
		}

		return $address;

	}//end of()
}//end class
