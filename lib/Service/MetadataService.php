<?php

/**
 * Metadata Service
 *
 * Service for enhancing and managing document metadata.
 * This service works with documents stored in OpenRegister via ObjectService
 * and provides functionality to enrich metadata with text analysis results.
 * Delegates text extraction and date normalization to DocumentTextExtractor.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/metadata-enrichment/spec.md
 * @spec openspec/specs/metadata-enrichment/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use Exception;
use OCA\Filinq\Kernel\Contracts\MetadataServiceInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Log\LoggerInterface;

/**
 * Service for enhancing document metadata via text analysis
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/metadata-enrichment/spec.md
 */
class MetadataService implements MetadataServiceInterface {
	/**
	 * Reads, merges and saves the enriched metadata.
	 *
	 * @var EnrichedMetadataStore
	 */
	private readonly EnrichedMetadataStore $store;

	/**
	 * Constructor for MetadataService
	 *
	 * @param LoggerInterface $logger Logger for error reporting
	 * @param DocumentObjectServiceResolver $objects Resolves the OpenRegister object service and schema mapper
	 * @param TextAnalysisService $textAnalysisService Text analysis service
	 * @param DocumentTextExtractor $textExtractor Text extraction and date normalization
	 *
	 * @return void
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly DocumentObjectServiceResolver $objects,
		private readonly TextAnalysisService $textAnalysisService,
		private readonly DocumentTextExtractor $textExtractor,
	) {
		$this->store = new EnrichedMetadataStore($objects);

	}//end __construct()

	/**
	 * Get the ObjectService from OpenRegister
	 *
	 * Returns the published CONTRACT, not the concrete class (ADR-084). This is
	 * an availability-guarded lookup — the ADR-083 rule-1 exception — so the
	 * lookup itself stays, but what it hands back is a type this app can name
	 * without depending on a class it cannot load.
	 *
	 * @return ObjectServiceInterface The object service.
	 *
	 * @throws \RuntimeException If OpenRegister is not available
	 */
	private function getObjectService(): ObjectServiceInterface {
		return $this->objects->contract();
	}//end getObjectService()

	/**
	 * Enhance text-based metadata (language, keywords, topic)
	 *
	 * @param string $text The text content to analyze
	 * @param array<string, mixed> $objectData The document object data
	 *
	 * @return array<string, mixed> Enhanced metadata from text analysis
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 */
	private function enhanceTextMetadata(string $text, array $objectData): array {
		$metadata = [];

		if (empty($objectData['language']) === true) {
			$detected = $this->textAnalysisService->detectLanguage($text);
			if ($detected !== null) {
				$metadata['language'] = $detected;
			}
		}

		if (empty($objectData['keywords']) === true) {
			$keywords = $this->textAnalysisService->extractKeywords($text);
			if (empty($keywords) === false) {
				$metadata['keywords'] = $keywords;
			}
		}

		if (empty($objectData['topic']) === true) {
			$topic = $this->textAnalysisService->classifyTopic($text);
			if ($topic !== null) {
				$metadata['topic'] = $topic;
			}
		}

		return $metadata;
	}//end enhanceTextMetadata()

	/**
	 * Enhance metadata for a document object
	 *
	 * @param array<string, mixed> $objectData The document object data from OpenRegister
	 *
	 * @return array<string, mixed> Enhanced metadata fields
	 *
	 * @throws Exception If metadata enhancement fails
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 */
	public function enhanceMetadata(array $objectData): array {
		try {
			$metadata = [];
			$text = $this->textExtractor->extractTextContent($objectData);

			if (empty($text) === false) {
				$metadata = $this->enhanceTextMetadata(text: $text, objectData: $objectData);
			}

			if (empty($objectData['documentType']) === false) {
				$metadata['documentType'] = $this->textAnalysisService->standardizeDocumentType(
					$objectData['documentType']
				);
			}

			$metadata = array_merge($metadata, $this->textExtractor->normalizeDateFields($objectData));

			$this->logger->debug(
				'Metadata enhanced for document object',
				['enhancedFields' => array_keys($metadata)]
			);

			return $metadata;
		} catch (Exception $e) {
			$this->logger->error('Failed to enhance metadata: ' . $e->getMessage(), ['exception' => $e]);
			throw new Exception('Failed to enhance metadata: ' . $e->getMessage(), 0, $e);
		}//end try

	}//end enhanceMetadata()

	/**
	 * Enrich a document object with metadata and save it back via ObjectService
	 *
	 * The read + write run under the requesting user's OpenRegister RBAC. This
	 * is the variant every controller / user-request caller must use. Callers
	 * without a user session (event listeners reacting to webcron-created
	 * objects) must use {@see saveEnrichedMetadataAsSystem()} instead.
	 *
	 * @param string $objectId The object UUID in OpenRegister
	 * @param string $register The register ID
	 * @param string $schema The schema ID
	 * @param array<string, mixed> $metadata The metadata to merge into the object
	 *
	 * @return array<string, mixed> Updated object data
	 *
	 * @throws Exception If saving fails
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 * @spec exclude system-context adoption
	 */
	public function saveEnrichedMetadata(
		string $objectId,
		string $register,
		string $schema,
		array $metadata,
	): array {
		$persist = function () use ($objectId, $register, $schema, $metadata) {
			return $this->store->persist(
				objectService: $this->getObjectService(),
				target: ['objectId' => $objectId, 'register' => $register, 'schema' => $schema, 'metadata' => $metadata]
			);
		};

		return $this->runEnrichedMetadataPersist(
			persist: $persist,
			objectId: $objectId,
			metadata: $metadata
		);

	}//end saveEnrichedMetadata()

	/**
	 * Enrich a document object with metadata as a trusted system operation.
	 *
	 * The read + write run inside OpenRegister's `ObjectService::runAsSystem()`
	 * scoped elevation. This is for app-initiated maintenance without a user
	 * session (event listeners reacting to webcron-created objects), where RBAC
	 * would otherwise deny every write as 'Anonymous'. On released OpenRegister
	 * versions without `runAsSystem()` the call falls back to the direct
	 * (non-elevated) path.
	 *
	 * @param string $objectId The object UUID in OpenRegister
	 * @param string $register The register ID
	 * @param string $schema The schema ID
	 * @param array<string, mixed> $metadata The metadata to merge into the object
	 *
	 * @return array<string, mixed> Updated object data
	 *
	 * @throws Exception If saving fails
	 *
	 * @spec openspec/specs/metadata-enrichment/spec.md
	 * @spec exclude system-context adoption
	 */
	public function saveEnrichedMetadataAsSystem(
		string $objectId,
		string $register,
		string $schema,
		array $metadata,
	): array {
		$persist = function () use ($objectId, $register, $schema, $metadata) {
			$objectService = $this->getObjectService();

			$direct = fn () => $this->store->persist(
				objectService: $objectService,
				target: ['objectId' => $objectId, 'register' => $register, 'schema' => $schema, 'metadata' => $metadata]
			);

			// No method_exists() probe: getObjectService() returns
			// ObjectServiceInterface, which DECLARES runAsSystem() (verified
			// against openregister's real lib/Contract/ObjectServiceInterface.php,
			// not just this repo's stub). The probe was therefore always true and
			// the fallback below it unreachable.
			//
			// Worth removing rather than leaving: the fallback ran $direct()
			// WITHOUT system context, inside a method called
			// saveEnrichedMetadataAsSystem(). Had it ever been reachable it would
			// have been a silent privilege downgrade, not a graceful degradation.
			return $objectService->runAsSystem($direct);
		};

		return $this->runEnrichedMetadataPersist(
			persist: $persist,
			objectId: $objectId,
			metadata: $metadata
		);

	}//end saveEnrichedMetadataAsSystem()

	/**
	 * Execute a metadata persist closure with uniform logging and error wrapping.
	 *
	 * @param \Closure $persist The persist closure to run
	 * @param string $objectId The object UUID, for log context
	 * @param array<string, mixed> $metadata The metadata that was merged, for log context
	 *
	 * @return array<string, mixed> Updated object data
	 *
	 * @throws Exception If saving fails
	 */
	private function runEnrichedMetadataPersist(
		\Closure $persist,
		string $objectId,
		array $metadata,
	): array {
		try {
			$savedObject = $persist();

			$this->logger->info(
				'Enriched metadata saved for object',
				[
					'objectId' => $objectId,
					'enrichedFields' => array_keys($metadata),
				]
			);

			return $savedObject->getObject();
		} catch (DoesNotExistException $e) {
			// The object is not readable (yet): an import can dispatch the
			// created event before the row is findable. Nothing to write to, so
			// the caller decides how loudly to report it.
			throw $e;
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to save enriched metadata: ' . $e->getMessage(),
				['objectId' => $objectId, 'exception' => $e]
			);
			throw new Exception('Failed to save enriched metadata: ' . $e->getMessage(), 0, $e);
		}//end try

	}//end runEnrichedMetadataPersist()
}//end class
