<?php

/**
 * Pseudonym Map Recorder
 *
 * The step at the end of an anonymise run that keeps, replaces or removes the
 * key of the copy just written. A reversible run stores the key and points the
 * anonymisation link at it; an irreversible run removes any key a previous run
 * of the same file left behind, because that key belongs to a copy the link no
 * longer points at.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Pseudonymisation
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Pseudonymisation;

use OCA\Filinq\Service\AnonymizationPersistenceService;
use OCA\Filinq\Service\EntityRelationReads;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Keep, replace or remove the key of one anonymised copy.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Pseudonymisation
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class PseudonymMapRecorder {

	/**
	 * Constructor.
	 *
	 * @param PseudonymPairs $pairs Joins placeholders with original values.
	 * @param PseudonymMapService $maps The encrypted key store.
	 * @param AnonymizationPersistenceService $persistence Writes `mappingRef` on the link.
	 * @param OpenRegisterServiceLocator $locator Resolves OpenRegister's EntityRelationMapper.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly PseudonymPairs $pairs,
		private readonly PseudonymMapService $maps,
		private readonly AnonymizationPersistenceService $persistence,
		private readonly OpenRegisterServiceLocator $locator,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Keep the key of a reversible run, or remove a stale one after an irreversible run.
	 *
	 * The irreversible path adds nothing to the result unless it removed a key,
	 * so the default response stays what it was. The reversible path always says
	 * whether the key was kept: an operator who asked for a reversible copy and
	 * silently got an irreversible one would find out only when it is too late.
	 *
	 * @param array<string, mixed> $resultInfo The result, carrying `anonymizationLinkId`.
	 * @param array<string, mixed> $run fileId, entities (as sent to OpenRegister),
	 *                                  placeholderMap, reversible, scope, userId.
	 *
	 * @return array<string, mixed> The result, with `pseudonymisation` when there is something to say.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	public function record(array $resultInfo, array $run): array {
		$linkId = (string) ($resultInfo['anonymizationLinkId'] ?? '');
		$fileId = (int) ($run['fileId'] ?? 0);

		if (($run['reversible'] ?? false) !== true) {
			return $this->removeStaleKey(resultInfo: $resultInfo, linkId: $linkId, fileId: $fileId);
		}

		if ($linkId === '') {
			return $this->notKept(resultInfo: $resultInfo, reason: 'link_not_recorded');
		}

		$pairs = $this->pairsOf(run: $run);
		if ($pairs === []) {
			// A key for this copy cannot exist, and the old one opens a copy
			// the link no longer points at.
			$this->removeStaleKey(resultInfo: $resultInfo, linkId: $linkId, fileId: $fileId);
			return $this->notKept(resultInfo: $resultInfo, reason: 'no_placeholders');
		}

		$stored = $this->storeKey(source: ['linkId' => $linkId, 'fileId' => $fileId, 'pairs' => $pairs], run: $run);
		if ($stored === null) {
			return $this->notKept(resultInfo: $resultInfo, reason: 'store_failed');
		}

		$resultInfo['pseudonymisation'] = self::kept(stored: $stored);

		return $resultInfo;

	}//end record()

	/**
	 * The placeholder pairs of the run, each entity under the id it was stored with.
	 *
	 * @param array<string, mixed> $run The anonymisation run: fileId, entities, placeholderMap.
	 *
	 * @return array<int, array{placeholder: string, originalValue: string, entityType: string}> The pairs; empty when the copy has no placeholders.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function pairsOf(array $run): array {
		return $this->pairs->build(
			entities: (array) ($run['entities'] ?? []),
			idsByValue: $this->idsByValue(fileId: (int) ($run['fileId'] ?? 0)),
			placeholderMap: (array) ($run['placeholderMap'] ?? [])
		);

	}//end pairsOf()

	/**
	 * The pseudonymisation result of a kept key.
	 *
	 * @param array<string, mixed> $stored The stored key: uuid and entryCount.
	 *
	 * @return array<string, mixed> The result block.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private static function kept(array $stored): array {
		return [
			'reversible' => true,
			'keyKept' => true,
			'entryCount' => $stored['entryCount'],
			'mappingRef' => $stored['uuid'],
		];

	}//end kept()

	/**
	 * Store the run's key and point the file at it.
	 *
	 * @param array<string, mixed> $source What the key is for: linkId (the anonymisation link it opens), fileId (the source file) and pairs (the
	 *                                     placeholder pairs).
	 * @param array<string, mixed> $run    The run (scope, userId).
	 *
	 * @return array{uuid: string, entryCount: int}|null The stored key, or null when it was not kept.
	 *
	 * @spec openspec/changes/archive/2026-09-29-reversible-pseudonymization/tasks.md#task-2.2
	 */
	private function storeKey(array $source, array $run): ?array {
		try {
			$stored = $this->maps->store(
				linkId: $source['linkId'],
				sourceFileId: $source['fileId'],
				pairs: $source['pairs'],
				scope: (string) ($run['scope'] ?? 'document'),
				userId: (string) ($run['userId'] ?? '')
			);
			$this->persistence->setMappingRef(fileId: $source['fileId'], mappingRef: $stored['uuid']);
			return $stored;
		} catch (Throwable $e) {
			return $this->keyNotKept(source: $source, error: $e);
		}

	}//end storeKey()

	/**
	 * Log that a reversible run's key was not kept.
	 *
	 * @param array<string, mixed> $source The file and link the key was for (linkId, fileId).
	 * @param Throwable            $error  Why the key was not kept.
	 *
	 * @return null Always null: no key was kept.
	 */
	private function keyNotKept(array $source, Throwable $error): null {
		$this->logger->error(
			message: '[PseudonymMapRecorder] the key of a reversible run was not kept',
			context: ['fileId' => $source['fileId'], 'linkId' => $source['linkId'], 'error' => $error->getMessage()]
		);

		return null;

	}//end keyNotKept()

	/**
	 * Remove the key a previous run of this file kept, if any.
	 *
	 * @param array<string, mixed> $resultInfo The result.
	 * @param string $linkId The link uuid, '' when the link was not recorded.
	 * @param int $fileId The source file id.
	 *
	 * @return array<string, mixed> The result, unchanged unless a key was removed or could not be.
	 */
	private function removeStaleKey(array $resultInfo, string $linkId, int $fileId): array {
		if ($linkId === '') {
			return $resultInfo;
		}

		try {
			if ($this->maps->deleteForLink(linkId: $linkId) === false) {
				return $resultInfo;
			}

			$this->persistence->setMappingRef(fileId: $fileId, mappingRef: '');
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[PseudonymMapRecorder] a key from an earlier run could not be removed',
				context: ['fileId' => $fileId, 'linkId' => $linkId, 'error' => $e->getMessage()]
			);
			$resultInfo['pseudonymisation'] = ['reversible' => false, 'previousKeyRemoved' => false];

			return $resultInfo;
		}

		$resultInfo['pseudonymisation'] = ['reversible' => false, 'previousKeyRemoved' => true];

		return $resultInfo;

	}//end removeStaleKey()

	/**
	 * Say that a reversible run kept no key, and why.
	 *
	 * @param array<string, mixed> $resultInfo The result.
	 * @param string $reason `link_not_recorded`, `no_placeholders` or `store_failed`.
	 *
	 * @return array<string, mixed> The result.
	 */
	private function notKept(array $resultInfo, string $reason): array {
		$resultInfo['pseudonymisation'] = [
			'reversible' => true,
			'keyKept' => false,
			'reason' => $reason,
		];

		return $resultInfo;

	}//end notKept()

	/**
	 * OpenRegister's entity rows for the file: value to `{id, type}`.
	 *
	 * @param int $fileId The source file id.
	 *
	 * @return array<string, array<string, mixed>> The rows, [] when they cannot be read.
	 */
	private function idsByValue(int $fileId): array {
		try {
			$reads = EntityRelationReads::fromLocator(locator: $this->locator);

			return (array) $reads->findEntityIdsByValueForFile($fileId);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[PseudonymMapRecorder] the entity rows of the file could not be read',
				context: ['fileId' => $fileId, 'error' => $e->getMessage()]
			);

			return [];
		}

	}//end idsByValue()
}//end class
