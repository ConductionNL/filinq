<?php

/**
 * Verification QR Placement
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Puts the QR code that links to a document's public verification page on the
 * document before it is signed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\IL10N;
use OCP\IURLGenerator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Stamps the verification link as a QR code with a translated caption.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 */
class VerificationQrPlacement {
	/**
	 * Constructor.
	 *
	 * @param VerificationQrStamp  $stamp        Draws the QR code on a PDF.
	 * @param IURLGenerator        $urlGenerator Builds the absolute verification link the QR code encodes.
	 * @param IL10N|null           $l10n         Translates the caption beside the QR code.
	 * @param LoggerInterface|null $logger       Logs a stamp that failed.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly VerificationQrStamp $stamp,
		private readonly IURLGenerator $urlGenerator,
		private readonly ?IL10N $l10n = null,
		private readonly ?LoggerInterface $logger = null,
	) {

	}//end __construct()

	/**
	 * The document with the QR code to its verification page, or unchanged.
	 *
	 * A document that is not an unencrypted PDF, or a stamp that fails, is
	 * signed as it is: the QR code is a convenience on top of a signature
	 * that must not fail because of it. The record is minted either way.
	 *
	 * @param string               $content  The document bytes about to be signed.
	 * @param array{0: string, 1: int} $document The verification token, and the file id for the log line.
	 *
	 * @return string The bytes to sign.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function apply(string $content, array $document): string {
		if ($this->stamp->canStamp(content: $content) === false) {
			return $content;
		}

		$url     = $this->urlGenerator->linkToRouteAbsolute('filinq.publicVerification.page', ['token' => $document[0]]);
		$caption = ($this->l10n?->t('Verify this document') ?? 'Verify this document');

		try {
			return $this->stamp->stamp(pdf: $content, url: $url, caption: $caption);
		} catch (Throwable $e) {
			$context = ['fileId' => $document[1], 'error' => $e->getMessage()];
			$this->logger?->warning('SignedArtifactProducer: the verification QR code could not be stamped; signing without it', $context);
			return $content;
		}

	}//end apply()
}//end class
