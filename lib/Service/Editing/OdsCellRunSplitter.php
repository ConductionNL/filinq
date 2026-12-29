<?php

/**
 * Filinq OdsCellRunSplitter
 *
 * Splits one repeated ODS cell element around the column being written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

/**
 * One `table:table-cell` can stand for many columns via `table:number-columns-repeated`.
 * Writing one of them leaves the others untouched: the element is cut into a blank run
 * before, the written cell, and a blank run after.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
 */
class OdsCellRunSplitter {

	/**
	 * Replace one column of a repeated ODS cell, preserving the others.
	 *
	 * @param string                                           $attributes The original cell attributes.
	 * @param array{repeat: int, offset: int, value: string} $run        How many columns the element stood for, which of them is being written, and
	 *                                                                   the escaped literal.
	 *
	 * @return string The replacement markup.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
	 */
	public function split(string $attributes, array $run): string {
		$blank = preg_replace('/\s*table:formula="[^"]*"/', '', $attributes);
		$blank = preg_replace('/\s*table:number-columns-repeated="\d+"/', '', $blank);

		$written = sprintf(
			'<table:table-cell office:value-type="string"><text:p>%s</text:p></table:table-cell>',
			$run['value']
		);

		return $this->blankRun(attributes: $blank, count: $run['offset'])
			. $written
			. $this->blankRun(attributes: $blank, count: ($run['repeat'] - $run['offset'] - 1));
	}//end split()

	/**
	 * A run of untouched cells, or nothing when the count is not positive.
	 *
	 * @param string $attributes The cell attributes.
	 * @param int    $count      How many columns.
	 *
	 * @return string The markup.
	 */
	private function blankRun(string $attributes, int $count): string {
		if ($count <= 0) {
			return '';
		}

		return $this->repeatedBlank(attributes: $attributes, count: $count);
	}//end blankRun()

	/**
	 * A run of untouched cells preserving the original attributes.
	 *
	 * @param string $attributes The cell attributes.
	 * @param int $count How many columns.
	 *
	 * @return string The markup.
	 */
	private function repeatedBlank(string $attributes, int $count): string {
		$repeat = '';
		if ($count > 1) {
			$repeat = sprintf(' table:number-columns-repeated="%d"', $count);
		}

		return sprintf('<table:table-cell%s%s/>', rtrim($attributes), $repeat);
	}//end repeatedBlank()
}//end class
