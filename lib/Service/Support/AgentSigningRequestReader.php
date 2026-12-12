<?php

/**
 * Reads a signing request an agent sends the way the tool describes it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\Filinq\Service\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Support;

use OCA\Filinq\Service\ReadableFileResolver;

/**
 * Turns the `startSigningRequest` tool's `data` into what createRequest() takes.
 *
 * The tool describes one object with `documentFileId` and signers with a
 * `name` and `email`. A model often wraps that object in a list, names a
 * signer by `name` where the request keeps `displayName`, and leaves out the
 * `documentName` the validator asks for. This reads all three as meant and
 * leaves the validation itself to createRequest().
 *
 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
 */
final class AgentSigningRequestReader {

	/**
	 * Constructor.
	 *
	 * @param ReadableFileResolver|null $files Finds the file the agent names, as the caller can read it.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?ReadableFileResolver $files,
	) {
	}//end __construct()

	/**
	 * The request data createRequest() takes.
	 *
	 * @param array<mixed> $data The tool's `data` argument.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/filinq-mcp-surface/spec.md#requirement-filinq-exposes-one-curated-document-generation-tool
	 */
	public function read(array $data): array {
		$request = $this->unwrapped(data: $data);
		$request = $this->withSignerNames(request: $request);
		return $this->withDocumentName(request: $request);

	}//end read()

	/**
	 * A list holding exactly one object is that object.
	 *
	 * @param array<mixed> $data The tool's `data` argument.
	 *
	 * @return array<mixed>
	 */
	private function unwrapped(array $data): array {
		if (array_is_list($data) === true && count($data) === 1 && is_array($data[0]) === true) {
			return $data[0];
		}

		return $data;

	}//end unwrapped()

	/**
	 * A signer's `name` is its `displayName` when it has none.
	 *
	 * @param array<mixed> $request The request data.
	 *
	 * @return array<mixed>
	 */
	private function withSignerNames(array $request): array {
		if (is_array($request['signers'] ?? null) === false) {
			return $request;
		}

		foreach ($request['signers'] as $index => $signer) {
			$named = is_array($signer) === true && is_string($signer['name'] ?? null) === true;
			if ($named === true && ($signer['displayName'] ?? '') === '') {
				$request['signers'][$index]['displayName'] = $signer['name'];
			}
		}

		return $request;

	}//end withSignerNames()

	/**
	 * Without a `documentName`, the name of the file the caller can read under
	 * `documentFileId`; an unreadable file adds nothing, so validation refuses as before.
	 *
	 * @param array<mixed> $request The request data.
	 *
	 * @return array<mixed>
	 */
	private function withDocumentName(array $request): array {
		if (($request['documentName'] ?? '') !== '' || $this->files === null || is_numeric($request['documentFileId'] ?? null) === false) {
			return $request;
		}

		$node = $this->files->node(fileId: (int)$request['documentFileId']);
		if ($node !== null) {
			$request['documentName'] = $node->getName();
		}

		return $request;

	}//end withDocumentName()
}//end class
