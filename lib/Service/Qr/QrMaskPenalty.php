<?php

/**
 * The mask patterns of a QR code matrix and their penalty.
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
 * Which modules each of the eight masks flips, and the QR penalty score of a
 * masked matrix; the encoder keeps the mask with the lowest score.
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 */
final class QrMaskPenalty {

	/**
	 * Whether a mask flips a module.
	 *
	 * @param int $mask   The mask number.
	 * @param int $row    The row.
	 * @param int $column The column.
	 *
	 * @return bool True when the module is flipped.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function flips(int $mask, int $row, int $column): bool {
		return match ($mask) {
			0 => (($row + $column) % 2) === 0,
			1 => ($row % 2) === 0,
			2 => ($column % 3) === 0,
			3 => (($row + $column) % 3) === 0,
			4 => ((intdiv($row, 2) + intdiv($column, 3)) % 2) === 0,
			5 => ((($row * $column) % 2) + (($row * $column) % 3)) === 0,
			6 => (((($row * $column) % 2) + (($row * $column) % 3)) % 2) === 0,
			default => (((($row + $column) % 2) + (($row * $column) % 3)) % 2) === 0,
		};
	}//end flips()

	/**
	 * The ISO 18004 penalty of a masked matrix: runs, 2x2 blocks, finder-like
	 * sequences and dark balance.
	 *
	 * @param array<int, array<int, bool>> $matrix The matrix.
	 *
	 * @return int The penalty, lower is better.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function penalty(array $matrix): int {
		$size = count($matrix);
		$penalty = 0;
		foreach (self::matrixLines(matrix: $matrix) as $line) {
			$penalty += self::linePenalty(line: $line);
		}

		$dark = 0;
		for ($i = 0; $i < $size; $i++) {
			$dark += array_sum(array_map('intval', $matrix[$i]));
			for ($j = 0; ($j + 1) < $size && ($i + 1) < $size; $j++) {
				$penalty += (3 * (int)self::isUniformBlock(matrix: $matrix, origin: [$i, $j]));
			}
		}

		$penalty += (10 * intdiv(abs((int)(($dark * 100) / ($size * $size)) - 50), 5));

		return $penalty;
	}//end penalty()

	/**
	 * Every row and every column of a matrix as a string of 0 and 1.
	 *
	 * @param array<int, array<int, bool>> $matrix The matrix.
	 *
	 * @return array<int, string> The lines, row and column interleaved.
	 */
	private static function matrixLines(array $matrix): array {
		$size = count($matrix);
		$lines = [];
		for ($i = 0; $i < $size; $i++) {
			$row = '';
			$column = '';
			for ($j = 0; $j < $size; $j++) {
				$row .= (string)(int)$matrix[$i][$j];
				$column .= (string)(int)$matrix[$j][$i];
			}

			$lines[] = $row;
			$lines[] = $column;
		}

		return $lines;
	}//end matrixLines()

	/**
	 * The penalty of one line: runs of five or more, and finder-like sequences.
	 *
	 * @param string $line The line as 0 and 1.
	 *
	 * @return int The penalty.
	 */
	private static function linePenalty(string $line): int {
		$penalty = 0;
		preg_match_all('/0{5,}|1{5,}/', $line, $runs);
		foreach ($runs[0] as $run) {
			$penalty += (3 + strlen($run) - 5);
		}

		return $penalty + (40 * (substr_count($line, '10111010000') + substr_count($line, '00001011101')));
	}//end linePenalty()

	/**
	 * Whether the 2x2 block at an origin is one colour.
	 *
	 * @param array<int, array<int, bool>> $matrix The matrix.
	 * @param array{0: int, 1: int}        $origin The top-left row and column.
	 *
	 * @return bool True when all four modules match.
	 */
	private static function isUniformBlock(array $matrix, array $origin): bool {
		[$row, $column] = $origin;
		$colour = $matrix[$row][$column];

		return $matrix[$row][($column + 1)] === $colour && $matrix[($row + 1)][$column] === $colour && $matrix[($row + 1)][($column + 1)] === $colour;
	}//end isUniformBlock()
}//end class
