<?php

/**
 * Filinq OdsSpreadsheetCodec
 *
 * Cell access for ODF spreadsheets (`.ods`).
 *
 * ⚠️ ODS compresses runs of identical columns with
 * `table:number-columns-repeated`, so ONE element can stand for many columns.
 * Ignoring the repeat count puts every cell after a gap at the wrong address —
 * silently, and for the whole row — and writing into such a run must SPLIT it
 * rather than rewrite every column it stood for.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use RuntimeException;

/**
 * Cell access for ODF spreadsheets.
 */
class OdsSpreadsheetCodec implements SpreadsheetFamilyCodec {

	/**
	 * Constructor.
	 *
	 * @param OdsCellRunSplitter $splitter Cuts a repeated cell element around the written column.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OdsCellRunSplitter $splitter = new OdsCellRunSplitter(),
	) {
	}//end __construct()

	/**
	 * A named sheet: [whole, attributes, name, body]. The name must be followed by
	 * whitespace, so `table:table-row` and its kin never match.
	 */
	private const SHEET_PATTERN = '/<table:table(\s[^>]*?table:name="([^"]*)"[^>]*?)(?<!\/)>(.*?)<\/table:table>/s';

	/**
	 * A row: [whole, attributes, cells]. `table:table-row-group` and
	 * `table:table-rows` do not match, nor does a self-closing row.
	 */
	private const ROW_PATTERN = '/<table:table-row(\s[^>]*?)?(?<!\/)>(.*?)<\/table:table-row>/s';

	/**
	 * Whether this codec handles an extension.
	 *
	 * @param string $extension The lower-case file extension.
	 *
	 * @return bool True when handled.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
	 */
	public function supports(string $extension): bool {
		return (strtolower($extension) === 'ods');
	}//end supports()

	/**
	 * The package part carrying cell values.
	 *
	 * @return string The part path.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
	 */
	public function valuePart(): string {
		return 'content.xml';
	}//end valuePart()

	/**
	 * Read ODS cells.
	 *
	 * @param string $xml The content.xml.
	 * @param string $packageBytes The whole package. Unused here — ODF keeps its
	 *                             cell text inline, so nothing else has to be
	 *                             opened. Accepted so the codec matches the
	 *                             interface OOXML needs, where the text lives in
	 *                             a separate shared-string part.
	 *
	 * @return array<int, array{cell: string, value: string, formula: string|null}> The cells.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface hands every codec the package; ODF keeps its text inline.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
	 */
	public function readCells(string $xml, string $packageBytes): array {
		$cells = [];

		preg_match_all(self::SHEET_PATTERN, $xml, $tables, PREG_SET_ORDER);
		foreach ($tables as $table) {
			array_push($cells, ...$this->sheetCells(sheet: $table[2], body: $table[3]));
		}

		return $cells;
	}//end readCells()

	/**
	 * The populated cells of one sheet.
	 *
	 * @param string $sheet The sheet name.
	 * @param string $body  The sheet's inner markup.
	 *
	 * @return array<int, array{cell: string, value: string, formula: string|null}> The cells.
	 */
	private function sheetCells(string $sheet, string $body): array {
		preg_match_all(self::ROW_PATTERN, $body, $rows, PREG_SET_ORDER);

		$cells = [];
		$rowNumber = 0;
		foreach ($rows as $row) {
			array_push($cells, ...$this->repeatedRowCells(at: ['sheet' => $sheet, 'row' => $row], rowNumber: $rowNumber));
		}

		return $cells;
	}//end sheetCells()

	/**
	 * The populated cells of one row element, once for every row it stands for.
	 *
	 * An empty repeated row ends the run: its remaining repeats are skipped in one step.
	 *
	 * @param array{sheet: string, row: array<int, string>} $at        The sheet name and the row match: [whole, attributes, cells].
	 * @param int                                          $rowNumber The running row number, advanced by this call.
	 *
	 * @return array<int, array{cell: string, value: string, formula: string|null}> The cells.
	 */
	private function repeatedRowCells(array $at, int &$rowNumber): array {
		$row = $at['row'];
		$cells = [];
		$repeat = $this->repeatCount(attributes: $row[1], axis: 'rows');
		for ($i = 0; $i < $repeat; $i++) {
			$rowNumber++;
			$found = $this->rowCells(sheet: $at['sheet'], rowNumber: $rowNumber, row: $row[2]);
			if ($found === []) {
				$rowNumber += ($repeat - $i - 1);
				break;
			}

			array_push($cells, ...$found);
		}

		return $cells;
	}//end repeatedRowCells()

	/**
	 * The populated cells of one row.
	 *
	 * ⚠️ One element can stand for MANY columns via
	 * `table:number-columns-repeated`. Ignoring the repeat count puts every
	 * cell after the first gap at the wrong address — silently, and for the
	 * whole row.
	 *
	 * @param string $sheet The sheet name.
	 * @param int $rowNumber The 1-based row number.
	 * @param string $row The row's inner markup.
	 *
	 * @return array<int, array{cell: string, value: string, formula: string|null}> The cells.
	 */
	private function rowCells(string $sheet, int $rowNumber, string $row): array {
		preg_match_all('/<table:table-cell\\b([^>]*?)(?:\\/>|>(.*?)<\\/table:table-cell>)/s', $row, $found, PREG_SET_ORDER);

		$cells = [];
		$column = 0;
		foreach ($found as $match) {
			$run = [
				'repeat' => $this->repeatCount(attributes: $match[1]),
				'text' => $this->cellText(body: ($match[2] ?? '')),
				'formula' => $this->cellFormula(attributes: $match[1]),
			];
			array_push($cells, ...$this->runCells(at: ['sheet' => $sheet, 'rowNumber' => $rowNumber, 'firstColumn' => ($column + 1)], run: $run));
			$column += $run['repeat'];
		}

		return $cells;
	}//end rowCells()

	/**
	 * The populated cells one cell element stands for; an empty run yields none.
	 *
	 * @param array{sheet: string, rowNumber: int, firstColumn: int} $at  The sheet name, the 1-based row number and the 1-based column the run starts
	 *                                                                    at.
	 * @param array{repeat: int, text: string, formula: string|null} $run The cell element: repeat count, text, formula.
	 *
	 * @return array<int, array{cell: string, value: string, formula: string|null}> The cells.
	 */
	private function runCells(array $at, array $run): array {
		if ($run['text'] === '' && $run['formula'] === null) {
			return [];
		}

		$cells = [];
		for ($i = 0; $i < $run['repeat']; $i++) {
			$cells[] = [
				'cell' => $at['sheet'] . '!' . $this->columnName(index: ($at['firstColumn'] + $i)) . $at['rowNumber'],
				'value' => html_entity_decode($run['text'], ENT_QUOTES | ENT_HTML5),
				'formula' => $run['formula'],
			];
		}

		return $cells;
	}//end runCells()

	/**
	 * How many columns one cell element, or how many rows one row element, stands for.
	 *
	 * @param string $attributes The element's attributes.
	 * @param string $axis       `columns` for a cell, `rows` for a row.
	 *
	 * @return int The repeat count, at least 1.
	 */
	private function repeatCount(string $attributes, string $axis = 'columns'): int {
		if (preg_match('/table:number-' . $axis . '-repeated="(\\d+)"/', $attributes, $match) === 1) {
			return max(1, (int)$match[1]);
		}

		return 1;
	}//end repeatCount()

	/**
	 * The visible text of a cell.
	 *
	 * @param string $body The cell's inner markup.
	 *
	 * @return string The text.
	 */
	private function cellText(string $body): string {
		if (preg_match_all('/<text:p[^>]*>(.*?)<\\/text:p>/s', $body, $paragraphs) > 0) {
			return strip_tags(implode(' ', $paragraphs[1]));
		}

		return '';
	}//end cellText()

	/**
	 * The formula a cell carries, if any.
	 *
	 * @param string $attributes The cell's attributes.
	 *
	 * @return string|null The formula, or null.
	 */
	private function cellFormula(string $attributes): ?string {
		if (preg_match('/table:formula="([^"]*)"/', $attributes, $match) === 1) {
			return htmlspecialchars_decode($match[1], ENT_QUOTES);
		}

		return null;
	}//end cellFormula()

	/**
	 * Write a literal into an ODS cell.
	 *
	 * @param string $xml The content.xml.
	 * @param string $cell The address.
	 * @param string $value The literal.
	 *
	 * @return string The rewritten XML.
	 *
	 * @throws RuntimeException When the cell is absent.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-1.2
	 */
	public function writeCell(string $xml, string $cell, string $value): string {
		$write = $this->newWrite(cell: $cell, value: $value);

		$xml = preg_replace_callback(
			self::SHEET_PATTERN,
			function (array $table) use (&$write): string {
				return $this->writeIntoTable(table: $table, write: $write);
			},
			$xml
		);

		if ($write['rewritten'] === false) {
			throw new RuntimeException(
				sprintf('Cell %s does not exist in this sheet. Only populated cells can be written.', $cell)
			);
		}

		return (string)$xml;
	}//end writeCell()

	/**
	 * The write in progress for one cell: target, value, and the cursor.
	 *
	 * @param string $cell The address.
	 * @param string $value The literal.
	 *
	 * @return array<string, mixed> The write.
	 *
	 * @spec exclude Helper behind writeCell.
	 */
	private function newWrite(string $cell, string $value): array {
		$target = $this->normaliseAddress(address: $cell);

		return [
			'target' => $target,
			'value' => htmlspecialchars($value, ENT_QUOTES | ENT_XML1),
			'rewritten' => false,
			'targetRow' => (int)preg_replace('/^.*?(\\d*)$/', '$1', $target),
			'targetSheet' => (string)substr($target, 0, (int)strrpos($target, '!')),
		];
	}//end newWrite()

	/**
	 * Rewrite one sheet, numbering its rows from 1.
	 *
	 * @param array<int, string>   $table The sheet match: [whole, attributes, name, body].
	 * @param array<string, mixed> $write The write in progress: target, value, rewritten, and the cursor.
	 *
	 * @return string The rewritten sheet.
	 */
	private function writeIntoTable(array $table, array &$write): string {
		$write['sheet'] = $table[2];
		$write['row'] = 0;

		$body = preg_replace_callback(
			self::ROW_PATTERN,
			function (array $row) use (&$write): string {
				return $this->writeIntoRow(row: $row, write: $write);
			},
			$table[3]
		);

		return '<table:table' . $table[1] . '>' . $body . '</table:table>';
	}//end writeIntoTable()

	/**
	 * Rewrite one row element, which stands for one row or for a run of identical rows.
	 *
	 * A run that holds the target row is SPLIT around it, or writing one row
	 * would rewrite every row the element stood for.
	 *
	 * @param array<int, string>   $row   The row match: [whole, attributes, cells].
	 * @param array<string, mixed> $write The write in progress.
	 *
	 * @return string The rewritten row or run.
	 */
	private function writeIntoRow(array $row, array &$write): string {
		$repeat = $this->repeatCount(attributes: $row[1], axis: 'rows');
		$first = ($write['row'] + 1);
		$offset = ($write['targetRow'] - $first);
		$write['row'] = $first;

		if ($repeat === 1 || $write['sheet'] !== $write['targetSheet'] || $offset < 0 || $offset >= $repeat) {
			return $this->writeWholeRow(row: $row, write: $write);
		}

		$write['row'] = $write['targetRow'];
		$single = [$row[0], $this->withRowRepeat(attributes: $row[1], count: 1), $row[2]];
		$rewritten = $this->writeIntoRowCells(row: $single, write: $write);
		$write['row'] = ($first + $repeat - 1);

		return $this->rowRun(row: $row, count: $offset) . $rewritten . $this->rowRun(row: $row, count: ($repeat - $offset - 1));
	}//end writeIntoRow()

	/**
	 * Rewrite a row element that does not hold the target row, then move the counter past it.
	 *
	 * @param array<int, string>   $row   The row match: [whole, attributes, cells].
	 * @param array<string, mixed> $write The write in progress, with `row` at the first row the element stands for.
	 *
	 * @return string The rewritten row.
	 */
	private function writeWholeRow(array $row, array &$write): string {
		$last = ($write['row'] + $this->repeatCount(attributes: $row[1], axis: 'rows') - 1);
		$rewritten = $this->writeIntoRowCells(row: $row, write: $write);
		$write['row'] = $last;

		return $rewritten;
	}//end writeWholeRow()

	/**
	 * Rewrite the cells of one row, counting its columns from 1.
	 *
	 * @param array<int, string>   $row   The row match: [whole, attributes, cells].
	 * @param array<string, mixed> $write The write in progress.
	 *
	 * @return string The rewritten row.
	 */
	private function writeIntoRowCells(array $row, array &$write): string {
		$write['column'] = 0;

		$cells = preg_replace_callback(
			'/<table:table-cell\b([^>]*?)(?:\/>|>(.*?)<\/table:table-cell>)/s',
			function (array $match) use (&$write): string {
				return $this->writeIntoCell(match: $match, write: $write);
			},
			$row[2]
		);

		return '<table:table-row' . $row[1] . '>' . $cells . '</table:table-row>';
	}//end writeIntoRowCells()

	/**
	 * A row element standing for $count copies of a row; empty for none.
	 *
	 * @param array<int, string> $row   The row match: [whole, attributes, cells].
	 * @param int                $count How many rows it stands for.
	 *
	 * @return string The markup.
	 */
	private function rowRun(array $row, int $count): string {
		if ($count < 1) {
			return '';
		}

		return '<table:table-row' . $this->withRowRepeat(attributes: $row[1], count: $count) . '>' . $row[2] . '</table:table-row>';
	}//end rowRun()

	/**
	 * Row attributes with their repeat count set; a count of 1 leaves the attribute out.
	 *
	 * @param string $attributes The row's attributes.
	 * @param int    $count      The repeat count.
	 *
	 * @return string The attributes.
	 */
	private function withRowRepeat(string $attributes, int $count): string {
		$attributes = (string)preg_replace('/\s*table:number-rows-repeated="\d+"/', '', $attributes);
		if ($count === 1) {
			return $attributes;
		}

		return $attributes . sprintf(' table:number-rows-repeated="%d"', $count);
	}//end withRowRepeat()

	/**
	 * Rewrite one cell element when one of the columns it stands for is the target.
	 *
	 * @param array<int, string>   $match The cell match: [whole, attributes, body].
	 * @param array<string, mixed> $write The write in progress.
	 *
	 * @return string The cell markup, split around the written column when it was the target.
	 */
	private function writeIntoCell(array $match, array &$write): string {
		$attributes = $match[1];
		$repeat = $this->repeatCount(attributes: $attributes, axis: 'columns');
		$start = ($write['column'] + 1);
		$write['column'] += $repeat;

		for ($i = 0; $i < $repeat; $i++) {
			$address = $write['sheet'] . '!' . $this->columnName(index: ($start + $i)) . $write['row'];
			if ($this->normaliseAddress(address: $address) !== $write['target']) {
				continue;
			}

			// A repeated cell covering the target must be SPLIT, or writing one
			// column silently rewrites every column it stood for.
			$write['rewritten'] = true;

			return $this->splitter->split(attributes: $attributes, run: ['repeat' => $repeat, 'offset' => $i, 'value' => $write['value']]);
		}

		return $match[0];
	}//end writeIntoCell()

	/**
	 * The spreadsheet column name for a 1-based index.
	 *
	 * @param int $index The 1-based column index.
	 *
	 * @return string The column name (A, B, ..., AA).
	 */
	private function columnName(int $index): string {
		$name = '';
		while ($index > 0) {
			$index--;
			$name = chr(65 + ($index % 26)) . $name;
			$index = intdiv($index, 26);
		}

		return $name;
	}//end columnName()

	/**
	 * Normalise an address for comparison.
	 *
	 * ⚠️ Only the CELL REFERENCE is upper-cased. A sheet name is case-sensitive
	 * in every spreadsheet application, so upper-casing the whole address turns
	 * `Sales!b2` into `SALES!B2` and it matches no sheet at all — the write then
	 * fails on a document where the sheet plainly exists.
	 *
	 * @param string $address The `Sheet!Cell` address.
	 *
	 * @return string The normalised address.
	 */
	private function normaliseAddress(string $address): string {
		$position = strrpos($address, '!');
		if ($position === false) {
			return strtoupper($address);
		}

		return substr($address, 0, $position) . '!' . strtoupper(substr($address, ($position + 1)));
	}//end normaliseAddress()
}//end class
