<?php

/**
 * Reed-Solomon error correction for the QR code encoder.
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
 * The error-correction codewords of a QR code: the data split into blocks,
 * each block's Reed-Solomon remainder over GF(256), both interleaved.
 *
 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
 */
final class QrErrorCorrection {

	/**
	 * GF(256) exponent table.
	 *
	 * @var array<int, int>
	 */
	private array $exp = [];

	/**
	 * GF(256) logarithm table.
	 *
	 * @var array<int, int>
	 */
	private array $log = [];

	/**
	 * Constructor: builds the GF(256) tables (primitive polynomial 0x11D).
	 *
	 * @return void
	 */
	public function __construct() {
		$value = 1;
		for ($i = 0; $i < 255; $i++) {
			$this->exp[$i] = $value;
			$this->log[$value] = $i;
			$value <<= 1;
			if ($value > 255) {
				$value ^= 0x11D;
			}
		}

		for ($i = 255; $i < 512; $i++) {
			$this->exp[$i] = $this->exp[$i - 255];
		}
	}//end __construct()

	/**
	 * Split the data into blocks, add each block's Reed-Solomon codewords, and interleave.
	 *
	 * @param array<int, int> $data       The data codewords.
	 * @param int             $blockCount The number of blocks.
	 * @param int             $ecPerBlock The error-correction codewords per block.
	 *
	 * @return array<int, int> The final codeword sequence.
	 *
	 * @spec openspec/changes/archive/2026-11-25-signature-verification-portal/tasks.md#task-2.4
	 */
	public function codewords(array $data, int $blockCount, int $ecPerBlock): array {
		$dataBlocks = $this->splitBlocks(data: $data, blockCount: $blockCount);
		$generator = $this->generator(degree: $ecPerBlock);
		$ecBlocks = [];
		foreach ($dataBlocks as $block) {
			$ecBlocks[] = $this->remainder(data: $block, generator: $generator);
		}

		return array_merge(
			self::interleave(blocks: $dataBlocks, width: (intdiv(count($data), $blockCount) + 1)),
			self::interleave(blocks: $ecBlocks, width: $ecPerBlock)
		);
	}//end codewords()

	/**
	 * Split the data codewords into blocks; the last (length mod count) blocks are one longer.
	 *
	 * @param array<int, int> $data       The data codewords.
	 * @param int             $blockCount The number of blocks.
	 *
	 * @return array<int, array<int, int>> The blocks.
	 */
	private function splitBlocks(array $data, int $blockCount): array {
		$shortLength = intdiv(count($data), $blockCount);
		$longBlocks = (count($data) % $blockCount);
		$blocks = [];
		$offset = 0;
		for ($block = 0; $block < $blockCount; $block++) {
			$length = $shortLength + (int)($block >= ($blockCount - $longBlocks));
			$blocks[] = array_slice($data, $offset, $length);
			$offset += $length;
		}

		return $blocks;
	}//end splitBlocks()

	/**
	 * Interleave blocks column by column, skipping positions a shorter block lacks.
	 *
	 * @param array<int, array<int, int>> $blocks The blocks.
	 * @param int                         $width  The length of the longest block.
	 *
	 * @return array<int, int> The interleaved codewords.
	 */
	private static function interleave(array $blocks, int $width): array {
		$result = [];
		for ($i = 0; $i < $width; $i++) {
			foreach ($blocks as $block) {
				if (isset($block[$i]) === true) {
					$result[] = $block[$i];
				}
			}
		}

		return $result;
	}//end interleave()

	/**
	 * The Reed-Solomon generator polynomial of a degree, highest coefficient first.
	 *
	 * @param int $degree The number of error-correction codewords.
	 *
	 * @return array<int, int> The coefficients, without the leading 1.
	 */
	private function generator(int $degree): array {
		$poly = [1];
		for ($i = 0; $i < $degree; $i++) {
			$next = array_fill(0, (count($poly) + 1), 0);
			foreach ($poly as $j => $coefficient) {
				$next[$j] ^= $coefficient;
				$next[($j + 1)] ^= $this->multiply(left: $coefficient, right: $this->exp[$i]);
			}

			$poly = $next;
		}

		return array_slice($poly, 1);
	}//end generator()

	/**
	 * The remainder of the data polynomial divided by the generator.
	 *
	 * @param array<int, int> $data      The data codewords.
	 * @param array<int, int> $generator The generator, without its leading 1.
	 *
	 * @return array<int, int> The error-correction codewords.
	 */
	private function remainder(array $data, array $generator): array {
		$result = array_fill(0, count($generator), 0);
		foreach ($data as $codeword) {
			$factor = ($codeword ^ $result[0]);
			array_shift($result);
			$result[] = 0;
			foreach ($generator as $i => $coefficient) {
				$result[$i] ^= $this->multiply(left: $coefficient, right: $factor);
			}
		}

		return $result;
	}//end remainder()

	/**
	 * Multiply two GF(256) elements.
	 *
	 * @param int $left  An element.
	 * @param int $right An element.
	 *
	 * @return int The product.
	 */
	private function multiply(int $left, int $right): int {
		if ($left === 0 || $right === 0) {
			return 0;
		}

		return $this->exp[($this->log[$left] + $this->log[$right])];
	}//end multiply()
}//end class
