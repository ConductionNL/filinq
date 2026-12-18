<?php

/**
 * The format and version bits of a QR code matrix.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Qr
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Qr;

/**
 * The BCH-coded format bits (error correction level M and the mask), where
 * they go in a matrix of a given size, and the version bits from version 7.
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 */
final class QrFormatBits {

	/**
	 * The format bits of error correction level M.
	 *
	 * @var int
	 */
	private const LEVEL_M = 0;

	/**
	 * Constructor.
	 *
	 * @param int $size The side of the matrix.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly int $size,
	) {
	}//end __construct()

	/**
	 * The 15 format bits of level M and a mask, BCH-coded and XOR-masked.
	 *
	 * @param int $mask The mask number.
	 *
	 * @return int The format bits.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function bits(int $mask): int {
		$data = ((self::LEVEL_M << 3) | $mask);
		$remainder = $data;
		for ($i = 0; $i < 10; $i++) {
			$remainder = (($remainder << 1) ^ (($remainder >> 9) * 0x537));
		}

		return ((($data << 10) | $remainder) ^ 0x5412);
	}//end bits()

	/**
	 * Every format module as [row, column, bit index], both copies.
	 *
	 * @return array<int, array{0: int, 1: int, 2: int}> The positions.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function positions(): array {
		return [...$this->firstCopyPositions(), ...$this->secondCopyPositions()];
	}//end positions()

	/**
	 * The format modules around the top-left finder, as [row, column, bit index].
	 *
	 * @return array<int, array{0: int, 1: int, 2: int}> The positions.
	 */
	private function firstCopyPositions(): array {
		$positions = [];
		for ($i = 0; $i <= 5; $i++) {
			$positions[] = [$i, 8, $i];
		}

		$positions[] = [7, 8, 6];
		$positions[] = [8, 8, 7];
		$positions[] = [8, 7, 8];
		for ($i = 9; $i < 15; $i++) {
			$positions[] = [8, (14 - $i), $i];
		}

		return $positions;
	}//end firstCopyPositions()

	/**
	 * The format modules beside the top-right and bottom-left finders, as [row, column, bit index].
	 *
	 * @return array<int, array{0: int, 1: int, 2: int}> The positions.
	 */
	private function secondCopyPositions(): array {
		$positions = [];
		for ($i = 0; $i < 8; $i++) {
			$positions[] = [8, ($this->size - 1 - $i), $i];
		}

		for ($i = 8; $i < 15; $i++) {
			$positions[] = [($this->size - 15 + $i), 8, $i];
		}

		return $positions;
	}//end secondCopyPositions()

	/**
	 * The 18 version modules of a version, both copies, as [row, column, dark];
	 * none below version 7.
	 *
	 * @param int $version The version.
	 *
	 * @return array<int, array{0: int, 1: int, 2: bool}> The modules.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function versionModules(int $version): array {
		if ($version < 7) {
			return [];
		}

		$bits    = $this->versionBits(version: $version);
		$modules = [];
		for ($i = 0; $i < 18; $i++) {
			$dark      = ((($bits >> $i) & 1) === 1);
			$near      = ($this->size - 11 + ($i % 3));
			$far       = intdiv($i, 3);
			$modules[] = [$far, $near, $dark];
			$modules[] = [$near, $far, $dark];
		}

		return $modules;
	}//end versionModules()

	/**
	 * The 18-bit version information: the version and its BCH(18,6) remainder.
	 *
	 * @param int $version The version, 7 or more.
	 *
	 * @return int The bits.
	 */
	private function versionBits(int $version): int {
		$remainder = $version;
		for ($i = 0; $i < 12; $i++) {
			$remainder = (($remainder << 1) ^ (($remainder >> 11) * 0x1F25));
		}

		return (($version << 12) | $remainder);
	}//end versionBits()
}//end class
