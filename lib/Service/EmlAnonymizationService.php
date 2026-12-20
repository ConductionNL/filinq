<?php

/**
 * EML Anonymization Service
 *
 * The EML replacement for the standard anonymizeDocument + convertToPdf path:
 * OpenRegister's `anonymizeDocument()` throws on `message/rfc822`, so EML
 * inputs are routed to OR's dedicated anonymise-EML API and assembled into a
 * PDF/A-3b written beside the source. Extracted verbatim from
 * AnonymizationService.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Exception\ConversionFailedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Anonymises EML input through OpenRegister and assembles it into a PDF/A-3b.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */
class EmlAnonymizationService {
	use RaisesEmlStructureFailures;
	use StripsFileExtension;

	/**
	 * Constructor for EmlAnonymizationService
	 *
	 * @param LoggerInterface $logger Logger for API-failure diagnostics.
	 * @param EntityDetectionService $entityDetection Parser for the anonymisation result payload.
	 * @param EmlPdfAssemblyService $emlAssembly Assembles OR's redacted EML result into a PDF/A-3b.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly EntityDetectionService $entityDetection,
		private readonly EmlPdfAssemblyService $emlAssembly,
	) {

	}//end __construct()

	/**
	 * Whether a file node is an EML (email) input.
	 *
	 * Detected by MIME `message/rfc822` or a `.eml` extension. EML inputs are
	 * routed to the dedicated anonymise-EML + assembly path.
	 *
	 * @param mixed $node The source file node.
	 *
	 * @return bool True when the node is an EML message.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function isEmlInput(mixed $node): bool {
		if (is_object($node) === false) {
			return false;
		}

		return $this->hasEmlMimeType(node: $node) === true || $this->hasEmlExtension(node: $node) === true;
	}//end isEmlInput()

	/**
	 * Whether a node reports the `message/rfc822` MIME type.
	 *
	 * @param object $node The source file node.
	 *
	 * @return bool True when the node has getMimeType() and it answers `message/rfc822`.
	 */
	private function hasEmlMimeType(object $node): bool {
		return method_exists($node, 'getMimeType') === true
			&& (string)$node->getMimeType() === 'message/rfc822';
	}//end hasEmlMimeType()

	/**
	 * Whether a node's name ends in a `.eml` extension, in any case.
	 *
	 * @param object $node The source file node.
	 *
	 * @return bool True when the node has getName() and its last extension is `eml`.
	 */
	private function hasEmlExtension(object $node): bool {
		if (method_exists($node, 'getName') === false) {
			return false;
		}

		$name = (string)$node->getName();
		$dot = strrpos($name, '.');
		return $dot !== false && strtolower(substr($name, ($dot + 1))) === 'eml';
	}//end hasEmlExtension()

	/**
	 * Anonymise an EML input and assemble the redacted result into a PDF/A-3b.
	 *
	 * EML always produces a PDF — `outputFormat: "preserve"` is silently
	 * overridden here (the caller is never told; design D8), because OR redacts
	 * components, not a re-serialised native `.eml`, so there is no native
	 * intermediate to keep. On OR API failure a `ConversionFailedException` is
	 * raised with NO raw-parse fallback (design D9), so the controller maps it
	 * to HTTP 422 and no un-redacted content is ever written.
	 *
	 * @param EmlAnonymizeRequest $request The source, the entities and the placeholder scope.
	 * @param mixed $fileService OR FileService (resolved reflectively).
	 *
	 * @return array{resultInfo: array<string, mixed>, node: mixed,
	 *               placeholderMap: array<string, string>} The result info the controller expects,
	 *                                                      the written PDF node, and OR's per-entity
	 *                                                      placeholder map for the summary.
	 *
	 * @throws ConversionFailedException On OR API failure or assembly failure.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	public function anonymize(EmlAnonymizeRequest $request, mixed $fileService): array {
		$structure = $this->requestStructure(request: $request, fileService: $fileService);
		$node = $request->node;

		$sourceName = $this->sourceName(node: $node);

		// The assemble() call throws ConversionFailedException on unrecoverable
		// failure; let it propagate so the controller surfaces 422.
		$pdfBytes = $this->emlAssembly->assemble(result: $structure, sourceFilename: $sourceName);

		$pdfNode = $this->writeBesideSource(node: $node, pdfBytes: $pdfBytes);

		$this->logger->info(
			'EML anonymised and assembled to PDF',
			[
				'fileId' => $request->fileId,
				'entityCount' => count($request->mappedEntities),
			]
		);

		// The placeholder map is read before the result info is built, as before.
		$placeholderMap = $this->placeholderMapOf(fileService: $fileService);

		return [
			'resultInfo' => $this->buildResultInfo(pdfNode: $pdfNode, mappedEntities: $request->mappedEntities),
			'node' => $pdfNode,
			'placeholderMap' => $placeholderMap,
		];

	}//end anonymize()

	/**
	 * The source node's name, or '' when it has none.
	 *
	 * @param mixed $node The source node.
	 *
	 * @return string The name.
	 */
	private function sourceName(mixed $node): string {
		if (method_exists($node, 'getName') === true) {
			return (string)$node->getName();
		}

		return '';

	}//end sourceName()

	/**
	 * Write the assembled PDF beside the source as <base>_anonymized.pdf, replacing an earlier one.
	 *
	 * @param mixed  $node     The source node.
	 * @param string $pdfBytes The assembled PDF.
	 *
	 * @return mixed The written PDF node.
	 */
	private function writeBesideSource(mixed $node, string $pdfBytes): mixed {
		$parent = $node->getParent();
		// Fall back to a generic base name when the source node has no name.
		$safeName = $this->sourceName(node: $node);
		if ($safeName === '') {
			$safeName = 'email';
		}

		$outputName = $this->stripExtension(name: $safeName) . '_anonymized.pdf';
		if ($parent->nodeExists($outputName) === true) {
			$parent->get($outputName)->delete();
		}

		return $parent->newFile($outputName, $pdfBytes);

	}//end writeBesideSource()

	/**
	 * OR's per-entity placeholder map of the last anonymisation, or [] when the file service has none.
	 *
	 * @param mixed $fileService OR's FileService.
	 *
	 * @return array<mixed> The placeholder map.
	 */
	private function placeholderMapOf(mixed $fileService): array {
		if (method_exists($fileService, 'getLastPlaceholderMap') === true) {
			return (array)$fileService->getLastPlaceholderMap();
		}

		return [];

	}//end placeholderMapOf()

	/**
	 * Call OpenRegister's anonymise-EML API and validate its return value.
	 *
	 * @param EmlAnonymizeRequest $request The source, the entities and the placeholder scope.
	 * @param mixed $fileService OR FileService (resolved reflectively).
	 *
	 * @return object The redacted EML structure.
	 *
	 * @throws ConversionFailedException When the API is absent, throws, or returns no structure.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function requestStructure(EmlAnonymizeRequest $request, mixed $fileService): object {
		if (method_exists($fileService, 'anonymizeEmlStructured') === false) {
			throw new ConversionFailedException(
				message: 'OpenRegister does not expose the anonymise-EML API; cannot anonymise EML input.',
				attempts: [$this->emlAttempt(available: false, reason: 'anonymizeEmlStructured not present on OpenRegister FileService')]
			);
		}

		try {
			$structure = $fileService->anonymizeEmlStructured(
				$request->node,
				$request->mappedEntities,
				$request->scope(),
				$request->dossierKey()
			);
		} catch (ConversionFailedException $e) {
			throw $e;
		} catch (Throwable $e) {
			// NO raw-parse fallback — leaking un-redacted EML is the worse
			// failure. Surface as a typed conversion failure (HTTP 422).
			$this->logger->warning(
				'EML anonymise-API failed; no raw-parse fallback.',
				['fileId' => $request->fileId, 'exception' => get_class($e), 'message' => $e->getMessage()]
			);
			throw $this->emlApiFailed(error: $e);
		}

		return $this->requireEmlStructure(structure: $structure);
	}//end requestStructure()

	/**
	 * Build the anonymise result payload for the assembled EML PDF.
	 *
	 * #286: do not fabricate replacementCount from count($mappedEntities).
	 * The EML output is an assembled binary PDF, so the replacement layer
	 * cannot verify how many mapped entities actually appeared in — and were
	 * therefore removed from — the source text (same limitation as any binary
	 * format). Surface the truth: how many were attempted, that none could be
	 * verified, and let the legacy replacementCount fall back to the attempted
	 * count with replacementsVerified=false telling callers it is unconfirmed.
	 * This preserves the #286 anti-fabrication fix on the EML path (issue #312).
	 *
	 * @param mixed $pdfNode The assembled PDF node.
	 * @param array<int, array<string,mixed>> $mappedEntities Entities forwarded to OpenRegister.
	 *
	 * @return array<string, mixed> The result info.
	 *
	 * @spec openspec/specs/anonymization/spec.md
	 */
	private function buildResultInfo(mixed $pdfNode, array $mappedEntities): array {
		$resultInfo = $this->entityDetection->parseAnonymizationResult($pdfNode);

		$resultInfo['replacementsAttempted'] = count($mappedEntities);
		$resultInfo['replacementsApplied'] = null;
		$resultInfo['replacementsVerified'] = false;
		$resultInfo['unmatchedEntities'] = [];
		// The replacementsApplied value is null on the EML path (the assembled
		// binary PDF cannot confirm applied replacements), so the legacy
		// replacementCount deliberately falls back to the attempted count with
		// replacementsVerified=false marking it unconfirmed (#286/#312).
		$resultInfo['replacementCount'] = $resultInfo['replacementsAttempted'];
		// OR's anonymise-EML path does not surface a residual list; the
		// assembled PDF is the authoritative redacted output.
		$resultInfo['complete'] = true;
		$resultInfo['residualCount'] = 0;
		$resultInfo['residualEntities'] = [];

		return $resultInfo;
	}//end buildResultInfo()
}//end class
