<?php

/**
 * Twig printed paths
 *
 * Reads a Twig template's tokens and lists the variable paths its print
 * tags read, leaving out filters, calls and names a `{% for %}` or
 * `{% set %}` binds. TemplateMergeFieldService labels and resolves them.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Template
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

namespace OCA\Filinq\Service\Template;

use Throwable;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\Source;
use Twig\Token;

/**
 * Lists the variable paths a Twig template prints.
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md
 */
final class TwigPrintedPaths {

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
		$count = count($tokens);
		for ($i = 0; $i < $count; $i++) {
			[$path, $next] = $this->printedPathAt(tokens: $tokens, at: ['index' => $i, 'inPrint' => $flags[$i]]);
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
	 * @param array<int, Token>    $tokens The template's tokens.
	 * @param array<string, mixed> $at     The token to read from (index) and whether it sits inside a print tag (inPrint).
	 *
	 * @return array{0: string|null, 1: int} The path (null when none starts here or it is a call) and the next index.
	 */
	private function printedPathAt(array $tokens, array $at): array {
		$index = $at['index'];
		if ($at['inPrint'] === false || $this->startsPath(tokens: $tokens, index: $index) === false) {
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
	 * @return array<string, true> The names, each mapped to true.
	 */
	private function namesFrom(array $tokens, int $start): array {
		$names = [];
		$count = count($tokens);
		for ($j = $start; $j < $count; $j++) {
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

}//end class
