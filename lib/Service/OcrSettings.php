<?php

/**
 * OCR Settings
 *
 * Reads the admin's OCR settings for OcrService: whether OCR is on, the
 * tesseract languages and the DPI a PDF page is rendered at.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCP\IAppConfig;

/**
 * The admin's OCR settings, as OcrService reads them.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/ocr-document-scanning/spec.md
 */
class OcrSettings {

	/**
	 * The app the settings are stored under.
	 *
	 * @var string
	 */
	private const APP_NAME = 'filinq';

	/**
	 * Constructor for OcrSettings
	 *
	 * @param IAppConfig $config App configuration interface
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IAppConfig $config,
	) {

	}//end __construct()

	/**
	 * Check if OCR is enabled in admin settings
	 *
	 * @return bool True if OCR is enabled
	 *
	 * @spec openspec/specs/ocr-document-scanning/spec.md
	 */
	public function isOcrEnabled(): bool {
		return $this->config->getValueString(
			self::APP_NAME,
			'ocr_enabled',
			'1'
		) === '1';

	}//end isOcrEnabled()

	/**
	 * Get configured OCR languages
	 *
	 * @param string $default The languages when the admin set none.
	 *
	 * @return string Tesseract language string (e.g., "nld+eng")
	 *
	 * @spec openspec/specs/ocr-document-scanning/spec.md
	 */
	public function languages(string $default): string {
		// Canonical manifest-declared key (docudesk-adopt-or-abstractions task 10);
		// legacy 'ocr_languages' read kept as a one-release migration fallback so
		// existing admin overrides do not regress.
		$value = $this->config->getValueString(
			self::APP_NAME,
			'ocr.default_languages',
			''
		);
		if ($value !== '') {
			return $value;
		}

		return $this->config->getValueString(
			self::APP_NAME,
			'ocr_languages',
			$default
		);

	}//end languages()

	/**
	 * Get configured OCR DPI for PDF conversion
	 *
	 * @param int $default The DPI when the admin set none.
	 *
	 * @return int DPI value
	 *
	 * @spec openspec/specs/ocr-document-scanning/spec.md
	 */
	public function dpi(int $default): int {
		// Canonical manifest-declared key (docudesk-adopt-or-abstractions task 10);
		// legacy 'ocr_dpi' read kept as a one-release migration fallback so existing
		// admin overrides do not regress.
		$value = $this->config->getValueString(
			self::APP_NAME,
			'ocr.default_dpi',
			''
		);
		if ($value !== '') {
			return (int)$value;
		}

		return (int)$this->config->getValueString(
			self::APP_NAME,
			'ocr_dpi',
			(string)$default
		);

	}//end dpi()
}//end class
