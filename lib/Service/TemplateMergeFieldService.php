<?php

/**
 * Template merge fields
 *
 * Names the fields a template fills: the variables its print tags read, and
 * the value each one has in a data context. A template may label its fields
 * for people with `mergeFields`; without them the printed paths are listed.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Throwable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * Extracts and resolves a template's merge fields.
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
class TemplateMergeFieldService {

	/**
	 * The variable paths a template prints, in order of first use.
	 *
	 * A path is a name followed by `.attribute` parts, read from `{{ … }}`
	 * tags. Filters, functions, and names a `{% for %}` or `{% set %}` binds
	 * are not fields. A template that does not lex lists no fields.
	 *
	 * @param string $content The Twig template content.
	 *
	 * @return array<int, string> The paths.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function paths(string $content): array {
		$tokens = $this->tokens(content: $content);
		$bound = $this->boundNames(tokens: $tokens);
		$paths = [];
		foreach ($this->printedPaths(tokens: $tokens) as $path) {
			$root = explode('.', $path)[0];
			if (isset($bound[$root]) === true || in_array($path, $paths, true) === true) {
				continue;
			}

			$paths[] = $path;
		}

		return $paths;
	}//end paths()

	/**
	 * The tokens of a template; none when it does not lex.
	 *
	 * @param string $content The Twig template content.
	 *
	 * @return array<int, Token> The tokens.
	 */
	private function tokens(string $content): array {
		try {
			$twig = new Environment(loader: new ArrayLoader(templates: []));
			$stream = $twig->tokenize(source: new Source(code: $content, name: 'merge-fields'));
		} catch (Throwable $e) {
			return [];
		}

		$tokens = [];
		while ($stream->isEOF() === false) {
			$tokens[] = $stream->next();
		}

		return $tokens;
	}//end tokens()

	/**
	 * Every variable path inside `{{ … }}` tags, in order and with repeats.
	 *
	 * Filters, attributes after a filter and function or method calls are
	 * left out.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 *
	 * @return array<int, string> The paths.
	 */
	private function printedPaths(array $tokens): array {
		$paths = [];
		$flags = $this->printFlags(tokens: $tokens);
		for ($i = 0; $i < count($tokens); $i++) {
			[$path, $next] = $this->printedPathAt(tokens: $tokens, index: $i, inPrint: $flags[$i]);
			$i = ($next - 1);
			if ($path !== null) {
				$paths[] = $path;
			}
		}

		return $paths;
	}//end printedPaths()

	/**
	 * For each token, whether it sits inside a `{{ … }}` print tag.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 *
	 * @return array<int, bool> Whether each token is inside a print tag.
	 */
	private function printFlags(array $tokens): array {
		$flags = [];
		$inPrint = false;
		foreach ($tokens as $token) {
			if ($token->test(type: Token::VAR_START_TYPE) === true || $token->test(type: Token::VAR_END_TYPE) === true) {
				$inPrint = $token->test(type: Token::VAR_START_TYPE);
			}

			$flags[] = $inPrint;
		}

		return $flags;

	}//end printFlags()

	/**
	 * The variable path that starts at a token, and where reading went on.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 * @param int               $index   The token to read from.
	 * @param bool              $inPrint Whether the token sits inside a print tag.
	 *
	 * @return array{0: string|null, 1: int} The path (null when none starts here or it is a call) and the next index.
	 */
	private function printedPathAt(array $tokens, int $index, bool $inPrint): array {
		if ($inPrint === false || $this->startsPath(tokens: $tokens, index: $index) === false) {
			return [null, ($index + 1)];
		}

		[$path, $next] = $this->readPath(tokens: $tokens, start: $index);
		$following = ($tokens[$next] ?? null);
		if ($following !== null && $this->isSymbol(token: $following, symbols: ['(']) === true) {
			return [null, $next];
		}

		return [$path, $next];

	}//end printedPathAt()

	/**
	 * Whether a path starts at this token: a name that no filter bar or
	 * attribute dot precedes.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 * @param int               $index  The index of the token.
	 *
	 * @return bool True when a path starts here.
	 */
	private function startsPath(array $tokens, int $index): bool {
		if ($tokens[$index]->test(type: Token::NAME_TYPE) === false) {
			return false;
		}

		$previous = $tokens[$index - 1] ?? null;
		return $previous === null || $this->isSymbol(token: $previous, symbols: ['|', '.']) === false;
	}//end startsPath()

	/**
	 * The merge fields of a template in a data context.
	 *
	 * Fields the template declares in `mergeFields` come first, in their
	 * order and with their labels; printed paths it does not declare follow,
	 * labelled by their path.
	 *
	 * @param array<string, mixed> $template The template (content, mergeFields).
	 * @param array<string, mixed> $data     The data context the template renders with.
	 *
	 * @return array{fields: array<int, array{path: string, label: string, source: string, value: string, filled: bool}>, complete: bool}
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md
	 */
	public function resolve(array $template, array $data): array {
		$declared = $this->declaredFields(mergeFields: (array)($template['mergeFields'] ?? []));
		$paths = array_merge(array_keys($declared), array_diff($this->paths(content: (string)($template['content'] ?? '')), array_keys($declared)));

		$fields = [];
		foreach ($paths as $path) {
			$fields[] = $this->fieldOf(path: (string) $path, declared: ($declared[$path] ?? []), value: $this->valueAt(data: $data, path: (string) $path));
		}

		return ['fields' => $fields, 'complete' => (in_array(false, array_column($fields, 'filled'), true) === false)];
	}//end resolve()

	/**
	 * One resolved merge field.
	 *
	 * @param string               $path     The variable path.
	 * @param array<string, mixed> $declared What the template declares for it, [] when nothing.
	 * @param string               $value    What the data holds at the path.
	 *
	 * @return array{path: string, label: string, source: string, value: string, filled: bool} The field.
	 */
	private function fieldOf(string $path, array $declared, string $value): array {
		return [
			'path'   => $path,
			'label'  => ($declared['label'] ?? $path),
			'source' => ($declared['source'] ?? ''),
			'value'  => $value,
			'filled' => ($value !== ''),
		];

	}//end fieldOf()

	/**
	 * The declared merge fields by path, the first declaration of each path, trimmed;
	 * a field without a label is labelled by its path.
	 *
	 * @param array<int|string, mixed> $mergeFields The template's mergeFields.
	 *
	 * @return array<string, array{label: string, source: string}> The fields.
	 */
	private function declaredFields(array $mergeFields): array {
		$declared = [];
		foreach ($mergeFields as $field) {
			$path = trim((string)(((array)$field)['path'] ?? ''));
			if ($path !== '' && isset($declared[$path]) === false) {
				$declared[$path] = $this->declaredEntry(field: (array) $field, path: $path);
			}
		}

		return $declared;
	}//end declaredFields()

	/**
	 * The label and source a template declares for one path.
	 *
	 * @param array<string, mixed> $field The declared merge field.
	 * @param string               $path  Its variable path.
	 *
	 * @return array{label: string, source: string} The entry; the label falls back to the path.
	 */
	private function declaredEntry(array $field, string $path): array {
		$label = trim((string)($field['label'] ?? ''));
		if ($label === '') {
			$label = $path;
		}

		return ['label' => $label, 'source' => trim((string)($field['source'] ?? ''))];

	}//end declaredEntry()

	/**
	 * The names `{% for %}` and `{% set %}` tags bind.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 *
	 * @return array<string, true> The bound names.
	 */
	private function boundNames(array $tokens): array {
		$bound = [];
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			$tag = ($tokens[$i + 1] ?? null);
			$opens = ($tokens[$i]->test(type: Token::BLOCK_START_TYPE) === true && $tag !== null);
			if ($opens === true && $tag->test(type: Token::NAME_TYPE, values: ['for', 'set']) === true) {
				$bound += $this->namesFrom(tokens: $tokens, start: ($i + 2));
			}
		}

		return $bound;
	}//end boundNames()

	/**
	 * The comma-separated names that follow a `for` or `set` tag.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 * @param int               $start  The first token after the tag name.
	 *
	 * @return array<string, bool> The names, each mapped to true.
	 */
	private function namesFrom(array $tokens, int $start): array {
		$names = [];
		for ($j = $start; $j < count($tokens); $j++) {
			if ($tokens[$j]->test(type: Token::NAME_TYPE) === true) {
				$names[(string)$tokens[$j]->getValue()] = true;
			} elseif ($this->isSymbol(token: $tokens[$j], symbols: [',']) === false) {
				break;
			}
		}

		return $names;

	}//end namesFrom()

	/**
	 * Read a dotted path starting at a name token.
	 *
	 * @param array<int, Token> $tokens The template's tokens.
	 * @param int               $start  The index of the first name.
	 *
	 * @return array{0: string, 1: int} The path and the index after it.
	 */
	private function readPath(array $tokens, int $start): array {
		$parts = [(string)$tokens[$start]->getValue()];
		$index = $start + 1;
		while (isset($tokens[$index], $tokens[$index + 1]) === true
			&& $this->isSymbol(token: $tokens[$index], symbols: ['.']) === true
			&& $tokens[$index + 1]->test(type: Token::NAME_TYPE) === true
		) {
			$parts[] = (string)$tokens[$index + 1]->getValue();
			$index += 2;
		}

		return [implode('.', $parts), $index];
	}//end readPath()

	/**
	 * Whether a token is one of these symbols. Twig lexes `.` as an operator
	 * and `|`, `(` and `,` as punctuation, so both types are asked.
	 *
	 * @param Token              $token   The token.
	 * @param array<int, string> $symbols The symbols.
	 *
	 * @return bool True when it is one of them.
	 */
	private function isSymbol(Token $token, array $symbols): bool {
		return $token->test(type: Token::PUNCTUATION_TYPE, values: $symbols) === true
			|| $token->test(type: Token::OPERATOR_TYPE, values: $symbols) === true;
	}//end isSymbol()

	/**
	 * The value at a dotted path, as text; '' when absent or empty.
	 *
	 * @param array<string, mixed> $data The data context.
	 * @param string               $path The dotted path.
	 *
	 * @return string The value.
	 */
	private function valueAt(array $data, string $path): string {
		$value = $data;
		foreach (explode('.', $path) as $part) {
			if (is_array($value) === false || array_key_exists($part, $value) === false) {
				return '';
			}

			$value = $value[$part];
		}

		if (is_scalar($value) === true) {
			return trim((string)$value);
		}

		return $this->listed(value: $value);
	}//end valueAt()

	/**
	 * The filled scalar entries of a list, joined; nothing for a non-list.
	 *
	 * @param mixed $value The value at a path.
	 *
	 * @return string The entries joined by commas, '' when the value is not an array.
	 */
	private function listed(mixed $value): string {
		if (is_array($value) === false) {
			return '';
		}

		$items = array_filter($value, static fn ($item): bool => is_scalar($item) === true && trim((string)$item) !== '');

		return implode(', ', array_map('strval', $items));

	}//end listed()
}//end class
