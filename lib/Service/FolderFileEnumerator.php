<?php

/**
 * Folder File Enumerator
 *
 * Resolves the Nextcloud folder a batch is created from (by node ID or by
 * relative path) and enumerates its analysable file children, applying the
 * legacy `_anonymized` output filter and the optional confidentiality-based
 * analysis-priority ordering. Extracted from `FolderBatchService`, which keeps
 * the batch lifecycle itself.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\Filinq\Service\Support\AppConfigFlag;
use Exception;
use OCA\Filinq\Service\Conversion\OutputLayoutResolver;
use OCA\Filinq\Service\Review\ReviewRenditionRepository;
use OCP\Constants;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;

/**
 * Resolves a source folder and enumerates its analysable files.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class FolderFileEnumerator {
	/**
	 * App config key for the optional confidentiality-based analysis-priority
	 * hint. Defaults to off — ordering is byte-for-byte identical to the
	 * pre-change behaviour until an admin opts in (files-confidential-labels,
	 * design.md D3).
	 *
	 * @var string
	 */
	private const PRIORITISE_ANALYSIS_KEY = 'filinq.confidentiality.prioritise_analysis';

	/**
	 * Constructor for FolderFileEnumerator
	 *
	 * @param OutputLayoutResolver $layout Output-layout helper (used here to
	 *                                     identify legacy `_anonymized` outputs
	 *                                     and exclude them from source discovery).
	 * @param ConfidentialityLabelService $confidentialityLabel Read-only files_confidential signal,
	 *                                                          used (only when
	 *                                                          `filinq.confidentiality.prioritise_analysis`
	 *                                                          is on) as a secondary, tie-breaking
	 *                                                          sort key so higher-confidentiality
	 *                                                          files are analysed sooner
	 *                                                          (files-confidential-labels).
	 * @param IAppConfig $appConfig App configuration for the priority-hint flag
	 * @param ReviewRenditionRepository|null $renditions The review renditions filinq wrote next to
	 *                                                their sources: a folder batch leaves them out,
	 *                                                since they are copies of a source it already has.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OutputLayoutResolver $layout,
		private readonly ConfidentialityLabelService $confidentialityLabel,
		private readonly IAppConfig $appConfig,
		private readonly ?ReviewRenditionRepository $renditions = null,
	) {

	}//end __construct()

	/**
	 * Resolve the source folder from either a folder ID or folder path
	 *
	 * Enforces XOR on the inputs (exactly one must be provided). When ID is
	 * used, chooses a writable mount first, falling back to the first
	 * readable node. When path is used, preserves the existing lookup via
	 * Folder::get(). Maps the "not found" case to HTTP 404 for both inputs,
	 * and a resolved non-folder node to HTTP 400.
	 *
	 * @param int|null $folderId Node ID of the folder, or null
	 * @param string|null $folderPath Relative path of the folder, or null
	 * @param Folder $userFolder The current user's root folder
	 *
	 * @return Folder The resolved folder
	 *
	 * @throws Exception If neither/both inputs provided (400), folder not found (404),
	 *                   or the resolved node is not a folder (400)
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
	 * @spec openspec/changes/archive/2026-06-14-folder-batch-accept-folder-id/tasks.md#task-4
	 */
	public function resolveFolder(?int $folderId, ?string $folderPath, Folder $userFolder): Folder {
		$node = $this->resolveFolderNode(
			reference: new FolderReference(folderId: $folderId, folderPath: $folderPath),
			userFolder: $userFolder
		);

		if (($node instanceof Folder) === false) {
			throw new Exception('Path is not a folder', 400);
		}

		return $node;
	}//end resolveFolder()

	/**
	 * Resolve the folder node from either a folder ID or folder path
	 *
	 * @param FolderReference $reference  The folder id or path the request gave.
	 * @param Folder          $userFolder The current user's root folder
	 *
	 * @return Node The resolved node (type is validated by the caller)
	 *
	 * @throws Exception If neither/both inputs provided (400), or folder not found (404)
	 *
	 * @spec openspec/changes/archive/2026-06-14-folder-batch-accept-folder-id/tasks.md#task-4
	 */
	private function resolveFolderNode(FolderReference $reference, Folder $userFolder): Node {
		$this->refuseAmbiguousReference(reference: $reference);

		if ($reference->hasId() === true) {
			return $this->folderNodeById(reference: $reference, userFolder: $userFolder);
		}

		try {
			return $userFolder->get($reference->folderPath);
		} catch (NotFoundException $e) {
			throw new Exception('Folder not found', 404, $e);
		}

	}//end resolveFolderNode()

	/**
	 * Refuse a reference that names no folder, or names one twice.
	 *
	 * @param FolderReference $reference The folder id or path the request gave.
	 *
	 * @return void
	 *
	 * @throws Exception If neither or both of id and path are given (400).
	 */
	private function refuseAmbiguousReference(FolderReference $reference): void {
		if ($reference->hasId() === false && $reference->hasPath() === false) {
			throw new Exception('Either folderId or folderPath must be provided', 400);
		}

		if ($reference->hasId() === true && $reference->hasPath() === true) {
			throw new Exception('Provide only one of folderId or folderPath', 400);
		}

	}//end refuseAmbiguousReference()

	/**
	 * The preferred node for a folder id.
	 *
	 * @param FolderReference $reference  The folder reference, carrying an id.
	 * @param Folder          $userFolder The current user's root folder.
	 *
	 * @return Node The preferred node among the mounts the id surfaces through.
	 *
	 * @throws Exception If no node has the id (404).
	 */
	private function folderNodeById(FolderReference $reference, Folder $userFolder): Node {
		$nodes = $userFolder->getById($reference->folderId);
		if (empty($nodes) === true) {
			throw new Exception('Folder not found', 404);
		}

		return $this->pickPreferredNode(nodes: $nodes);

	}//end folderNodeById()

	/**
	 * Pick the preferred node when getById returns multiple mounts
	 *
	 * The same file ID can surface through multiple mounts in one user's
	 * tree (personal storage + share + group folder). Prefer a writable
	 * mount because the batch anonymization flow writes output files back
	 * into the source folder; a read-only mount would succeed at extraction
	 * but fail at write-back time. Fall back to the first readable node
	 * when no writable mount exists — extraction-only use remains valid.
	 *
	 * @param Node[] $nodes Non-empty array of nodes returned by getById
	 *
	 * @return Node The preferred node
	 */
	private function pickPreferredNode(array $nodes): Node {
		foreach ($nodes as $candidate) {
			if (($candidate->getPermissions() & Constants::PERMISSION_UPDATE) === Constants::PERMISSION_UPDATE) {
				return $candidate;
			}
		}

		return $nodes[0];
	}//end pickPreferredNode()

	/**
	 * Enumerate direct file children of a folder (flat, no recursion)
	 *
	 * Files whose base name ends with the legacy `_anonymized` suffix are
	 * excluded so a re-run of folder-analysis on a folder that already
	 * contains prior anonymisation outputs does not pick up the redacted
	 * copies as fresh source material. The discriminator lives on
	 * `OutputLayoutResolver::isLegacyAnonymizedOutput()` so the same
	 * filter is reused across the folder flow and any future
	 * folder-flow integration point.
	 *
	 * @param Folder $folder The folder to enumerate
	 *
	 * @return File[] Array of file nodes
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#requirement-batch-creation-via-multi-file-upload
	 * @spec openspec/changes/archive/2026-06-14-anonymisation-folder-output-folder-layout/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-07-23-files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-optionally-suggest-batchfolder-analysis-priority-req-ddfcl-003
	 */
	public function enumerate(Folder $folder): array {
		$files = [];
		foreach ($this->withoutRenditions(nodes: $folder->getDirectoryListing()) as $node) {
			if ($node instanceof File === false) {
				continue;
			}

			$baseName = pathinfo($node->getName(), PATHINFO_FILENAME);
			if ($this->layout->isLegacyAnonymizedOutput(baseName: $baseName) === true) {
				continue;
			}

			$files[] = $node;
		}

		return $this->applyConfidentialityPriorityOrdering(files: $files);
	}//end enumerate()

	/**
	 * Every source file under a folder and its subfolders, depth-first.
	 *
	 * The anonymised-output subfolder is not walked: its files are redacted
	 * copies, not source material. The same legacy-output filter and the same
	 * optional confidentiality ordering as the flat scan apply.
	 *
	 * @param Folder $folder The folder to walk
	 *
	 * @return File[] The files, in analysis order
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/folder-batch-analysis/spec.md#requirement-optional-recursive-folder-enumeration-req-ddras-011
	 */
	public function enumerateRecursive(Folder $folder): array {
		return $this->applyConfidentialityPriorityOrdering(files: $this->collectRecursive(folder: $folder));
	}//end enumerateRecursive()

	/**
	 * Every source file under a folder, depth-first.
	 *
	 * @param Folder $folder The folder to walk.
	 *
	 * @return File[] The files, in walk order.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/folder-batch-analysis/spec.md#requirement-optional-recursive-folder-enumeration-req-ddras-011
	 */
	private function collectRecursive(Folder $folder): array {
		$outputFolder = $this->layout->getSubfolderName();
		$files = [];
		foreach ($this->withoutRenditions(nodes: $folder->getDirectoryListing()) as $node) {
			if ($node instanceof Folder) {
				if ($node->getName() !== $outputFolder) {
					array_push($files, ...$this->collectRecursive(folder: $node));
				}

				continue;
			}

			if ($node instanceof File === false) {
				continue;
			}

			$baseName = pathinfo($node->getName(), PATHINFO_FILENAME);
			if ($this->layout->isLegacyAnonymizedOutput(baseName: $baseName) === false) {
				$files[] = $node;
			}
		}

		return $files;
	}//end collectRecursive()

	/**
	 * One folder's listing without the review renditions filinq wrote into it.
	 *
	 * Detection writes a converted source's review rendition next to it, as
	 * `<name>.pdf` (anonymization-review-workbench 5.1). A later folder batch
	 * over the same folder took those renditions as documents of their own:
	 * live, a second batch over 160 letters held 320 files. A PDF is left out
	 * only when a sibling of the same name has a rendition record naming that
	 * very file, so a person's own PDF beside a same-named source stays in.
	 *
	 * @param array<int, Node> $nodes The folder's listing.
	 *
	 * @return array<int, Node> The listing without the renditions.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/folder-batch-analysis/spec.md#requirement-optional-recursive-folder-enumeration-req-ddras-011
	 */
	private function withoutRenditions(array $nodes): array {
		if ($this->renditions === null) {
			return $nodes;
		}

		[$pdfs, $sources] = self::pdfsAndSources(nodes: $nodes);
		$renditionIds     = $this->renditionIdsAmong(sources: $sources, pdfs: $pdfs);
		if ($renditionIds === []) {
			return $nodes;
		}

		return array_values(
			array_filter($nodes, static fn (Node $node): bool => isset($renditionIds[(int) $node->getId()]) === false)
		);
	}//end withoutRenditions()

	/**
	 * The listing's files split into PDFs and the other files, by name without extension.
	 *
	 * @param array<int, Node> $nodes The folder's listing.
	 *
	 * @return array{0: array<string, int>, 1: array<string, array<int, int>>} PDF id per name, source ids per name.
	 */
	private static function pdfsAndSources(array $nodes): array {
		$pdfs    = [];
		$sources = [];
		foreach (array_filter($nodes, static fn (Node $node): bool => $node instanceof File) as $node) {
			$name = pathinfo($node->getName(), PATHINFO_FILENAME);
			if (strtolower(pathinfo($node->getName(), PATHINFO_EXTENSION)) === 'pdf') {
				$pdfs[$name] = (int) $node->getId();
				continue;
			}

			$sources[$name][] = (int) $node->getId();
		}

		return [$pdfs, $sources];

	}//end pdfsAndSources()

	/**
	 * The PDFs that are the recorded review rendition of a same-named sibling.
	 *
	 * @param array<string, array<int, int>> $sources Source file ids per name without extension.
	 * @param array<string, int>             $pdfs    PDF file id per name without extension.
	 *
	 * @return array<int, true> The rendition file ids, as keys.
	 *
	 * @spec openspec/changes/archive/2026-11-28-redaction-at-scale/specs/folder-batch-analysis/spec.md#requirement-optional-recursive-folder-enumeration-req-ddras-011
	 */
	private function renditionIdsAmong(array $sources, array $pdfs): array {
		$renditionIds = [];
		foreach (array_intersect_key($sources, $pdfs) as $name => $sourceIds) {
			foreach ($sourceIds as $sourceId) {
				$rendition = $this->renditions?->findFor(sourceFileId: $sourceId);
				if ((int) ($rendition['fileId'] ?? 0) === $pdfs[$name]) {
					$renditionIds[$pdfs[$name]] = true;
				}
			}
		}

		return $renditionIds;

	}//end renditionIdsAmong()

	/**
	 * Optionally reorder enumerated files by confidentiality level.
	 *
	 * A pure suggestion signal: when
	 * `filinq.confidentiality.prioritise_analysis` is off (default),
	 * returns `$files` untouched — ordering stays byte-for-byte identical to
	 * today. When on, sorts by the normalised confidentiality level
	 * descending (unlabelled files = level 0), using each file's original
	 * position as an explicit, deterministic tie-break — it never skips,
	 * blocks or redacts anything, it only reorders the work queue
	 * (files-confidential-labels, design.md D3).
	 *
	 * @param File[] $files Enumerated files, in their original (directory-listing) order
	 *
	 * @return File[] Files in analysis order
	 *
	 * @spec openspec/changes/archive/2026-07-23-files-confidential-labels/specs/files-confidential-labels/spec.md#requirement-optionally-suggest-batchfolder-analysis-priority-req-ddfcl-003
	 */
	private function applyConfidentialityPriorityOrdering(array $files): array {
		if ((new AppConfigFlag(config: $this->appConfig))->isOn(app: 'filinq', key: self::PRIORITISE_ANALYSIS_KEY) === false) {
			return $files;
		}

		$decorated = [];
		foreach (array_values($files) as $index => $file) {
			$decorated[] = [
				'level' => $this->confidentialityLevelOf(file: $file),
				'index' => $index,
				'file' => $file,
			];
		}

		usort($decorated, static fn (array $a, array $b): int => [$b['level'], $a['index']] <=> [$a['level'], $b['index']]);

		return array_map(static fn (array $entry) => $entry['file'], $decorated);
	}//end applyConfidentialityPriorityOrdering()

	/**
	 * The confidentiality level of a file, 0 when it carries no label.
	 *
	 * @param File $file The file.
	 *
	 * @return int The level.
	 */
	private function confidentialityLevelOf(File $file): int {
		$label = $this->confidentialityLabel->getLabelForFile($file->getId());
		if ($label === null) {
			return 0;
		}

		return $label->getLevel();

	}//end confidentialityLevelOf()
}//end class
