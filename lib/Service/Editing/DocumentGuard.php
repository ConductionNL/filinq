<?php

/**
 * Document Guard
 *
 * The standing refusals for agent-reachable document operations. Each one is a
 * distinct, named condition rather than a shared "not allowed", because an
 * agent that cannot tell WHY it was refused will retry the same call.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Editing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-12-05-document-editing-tools/tasks.md#task-2-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\FinalDocumentService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use Psr\Log\LoggerInterface;
use Throwable;
use ZipArchive;

/**
 * Enforces the refusals that bound what an agent may do to a document.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/document-editing/spec.md#requirement-documents-under-signature-or-produced-by-anonymisation-are-not-editable
 */
class DocumentGuard {

	/**
	 * The one signing-request status under which the underlying document is
	 * still editable, because the process it belonged to was abandoned.
	 *
	 * @var string
	 */
	private const CANCELLED = 'cancelled';

	/**
	 * The OpenRegister register holding Filinq's document schemas.
	 *
	 * `filinq`, not `document`: this app declares ONE register holding all 23
	 * schemas. The five it used to declare are retired.
	 *
	 * @var string
	 */
	private const REGISTER = 'filinq';

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param FinalDocumentService $finalDocuments The final-document guard.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
		private readonly FinalDocumentService $finalDocuments,
	) {

	}//end __construct()

	/**
	 * Refuse to edit a version somebody has made final.
	 *
	 * A final version is the record of what was published. Editing it does not
	 * correct the document, it destroys the only proof of what the document
	 * said. The correction is a new version, and the refusal says so.
	 *
	 * FAILS CLOSED, like the signature check and for the same reason: an
	 * unreachable register is exactly when an unnoticed edit to a besluit is
	 * most likely.
	 *
	 * @param File $file The file to check.
	 *
	 * @return string|null A refusal message, or null when the version is not final.
	 *
	 * @spec openspec/changes/archive/2026-10-07-final-documents-frozen/specs/document-versions/spec.md
	 */
	public function finalRefusal(File $file): ?string {
		return $this->finalDocuments->refusalFor(
			fileId: $file->getId(),
			action: 'edit this document'
		);

	}//end finalRefusal()

	/**
	 * Refuse to edit a file that is under a live signature process.
	 *
	 * Editing the artefact behind a signature invalidates what the signature
	 * attests to. This is checked before the lock is taken, so a refusal never
	 * disturbs a file it is about to decline to touch.
	 *
	 * FAILS CLOSED: if OpenRegister cannot be reached, the answer is "refuse",
	 * not "allow". An unreachable register is exactly when an unnoticed edit to
	 * a document under signature is most likely.
	 *
	 * @param File $file The file to check.
	 *
	 * @return string|null A refusal message, or null when the file is free to edit.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-documents-under-signature-or-produced-by-anonymisation-are-not-editable
	 */
	public function signatureRefusal(File $file): ?string {
		$matches = $this->query(
			schema: 'signingRequest',
			filter: ['documentFileId' => (string)$file->getId()]
		);

		if ($matches === null) {
			return 'Could not verify whether this document is under signature '
				. '(the document register is unreachable), so it is not edited.';
		}

		return $this->signedMessage(reported: $this->liveStatus(matches: $matches));
	}//end signatureRefusal()

	/**
	 * The refusal for a live signing request status.
	 *
	 * @param string|null $reported The live status, or null when none is live.
	 *
	 * @return string|null The refusal, or null when no signing request is live.
	 */
	private function signedMessage(?string $reported): ?string {
		if ($reported === null) {
			return null;
		}

		return sprintf(
			'This document is part of a signing request (status "%s") and cannot be edited. '
			. 'Editing a document under signature invalidates the signature.',
			$reported
		);
	}//end signedMessage()

	/**
	 * The status of the first signing request that is not cancelled.
	 *
	 * An unreadable status is still a signing request: "I could not tell" is
	 * not "it is fine" when the question is whether a signature depends on
	 * this document.
	 *
	 * @param array<int, mixed> $matches The signing requests found.
	 *
	 * @return string|null The status ("unknown" when unreadable), or null when none is live.
	 */
	private function liveStatus(array $matches): ?string {
		foreach ($matches as $match) {
			$status = strtolower((string)($this->field(row: $match, key: 'status') ?? ''));
			if ($status === self::CANCELLED) {
				continue;
			}

			if ($status === '') {
				return 'unknown';
			}

			return $status;
		}

		return null;
	}//end liveStatus()

	/**
	 * Refuse to edit anonymisation output.
	 *
	 * A redacted document is a deliberate artefact produced under a legal basis.
	 * Re-editing it risks re-identification, and the edit would not be visible
	 * to whoever relies on the redaction.
	 *
	 * Unlike the signature check this one fails OPEN: an unreachable register
	 * here would block every ordinary edit on every instance that has never run
	 * an anonymisation, and the harm it guards against is narrower.
	 *
	 * @param File $file The file to check.
	 *
	 * @return string|null A refusal message, or null when the file is not redaction output.
	 *
	 * @spec openspec/specs/document-editing/spec.md#requirement-documents-under-signature-or-produced-by-anonymisation-are-not-editable
	 */
	public function anonymisationRefusal(File $file): ?string {
		$matches = $this->query(
			schema: 'anonymizationLink',
			filter: ['anonymizedFileId' => $file->getId()]
		);

		if ($matches === null || $matches === []) {
			return null;
		}

		return 'This document is the output of an anonymisation run and cannot be edited. '
			. 'Edit the source document and re-anonymise it instead.';

	}//end anonymisationRefusal()

	/**
	 * Run a filtered OpenRegister query, distinguishing "no rows" from "no answer".
	 *
	 * @param string $schema The schema slug.
	 * @param array<string, mixed> $filter The property filter.
	 *
	 * @return array<int, mixed>|null The matching rows, or null when the register could not be read.
	 */
	private function query(string $schema, array $filter): ?array {
		try {
			return $this->fetchRows(schema: $schema, filter: $filter);
		} catch (DoesNotExistException $e) {
			return $this->absentSchema(schema: $schema, error: $e);
		} catch (Throwable $e) {
			return $this->unreadable(schema: $schema, error: $e);
		}

	}//end query()

	/**
	 * The answer for a schema this instance never imported: no rows.
	 *
	 * @param string $schema The schema slug.
	 * @param Throwable $error The lookup failure.
	 *
	 * @return array<int, mixed> Always empty.
	 */
	private function absentSchema(string $schema, Throwable $error): array {
		// 🔴 AN ABSENT SCHEMA IS `[]`, NOT `null`. `null` means "could not
		// read" and makes signatureRefusal() refuse every edit. A schema
		// this instance never imported holds no rows, which is a real
		// answer: there is no signing request and no anonymisation output,
		// so the edit is free to proceed. Returning `null` here would take
		// editing down on every instance that never enabled signing.
		$this->logger->warning(
			'Filinq document guard found no ' . $schema . ' schema on this instance, so nothing is guarded by it',
			['schema' => $schema, 'error' => $error->getMessage()]
		);

		return [];
	}//end absentSchema()

	/**
	 * The answer for a register that could not be read: no answer.
	 *
	 * @param string $schema The schema slug.
	 * @param Throwable $error The query failure.
	 *
	 * @return null Always null.
	 */
	private function unreadable(string $schema, Throwable $error): null {
		$this->logger->warning(
			'Filinq document guard could not query ' . $schema . ': ' . $error->getMessage(),
			['schema' => $schema]
		);

		return null;
	}//end unreadable()

	/**
	 * Search the register by slug.
	 *
	 * 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
	 * `self::REGISTER` is `filinq` and `$schema` is a slug too, and
	 * `searchObjects` reads both as numeric ids: it answered every call here
	 * with zero rows and no error. Because zero rows arrive as `[]` and not as
	 * `null`, signatureRefusal() walked an empty list and returned no refusal,
	 * so a document under a live signing request was editable.
	 *
	 * @param string               $schema The schema slug.
	 * @param array<string, mixed> $filter The property filter.
	 *
	 * @return array<int, mixed> The rows; empty when the result is not a list.
	 */
	private function fetchRows(string $schema, array $filter): array {
		$results = $this->objectResolver->slugSearch(_rbac: false)->search(
			register: self::REGISTER,
			schema: $schema,
			filters: $filter
		);

		if (is_array($results) === false) {
			return [];
		}

		return $results;
	}//end fetchRows()

	/**
	 * Read one property off an OpenRegister row, whatever shape it came back in.
	 *
	 * @param mixed $row The row.
	 * @param string $key The property name.
	 *
	 * @return mixed The value, or null.
	 */
	private function field(mixed $row, string $key): mixed {
		if (is_array($row) === true) {
			return ($row[$key] ?? ($row['object'][$key] ?? null));
		}

		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$data = $row->jsonSerialize();
			if (is_array($data) === true) {
				return ($data[$key] ?? ($data['object'][$key] ?? null));
			}
		}

		return null;
	}//end field()

	/**
	 * Refuse a file whose FORMAT must never be content-edited.
	 *
	 * 🔴 Determined from CONTENT, not from the filename. An extension is a
	 * caller's claim about a file; the bytes are the file. A `.docx` that
	 * actually carries a VBA project is exactly the input a name-based check
	 * waves through, and writing into a macro-bearing package is a
	 * code-execution vector in document clothing.
	 *
	 * Three standing refusals:
	 * - macro-bearing OOXML (`.docm`/`.xlsm`/`.pptm`, or ANY package carrying
	 *   `vbaProject.bin`)
	 * - `.odb`, which is a database rather than a document and has no
	 *   meaningful "edit a block" semantics
	 * - PDF content rewriting; a PDF is a final-form artefact and silently
	 *   rewriting its text produces something forgery-shaped
	 *
	 * @param File $file The file to check.
	 *
	 * @return string|null A refusal message, or null when the format is editable.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#3-refusals
	 */
	public function formatRefusal(File $file): ?string {
		$byMime = $this->mimeRefusal(mime: strtolower((string)$file->getMimeType()));
		if ($byMime !== null) {
			return $byMime;
		}

		if ($this->carriesMacros(file: $file) === true) {
			return 'This file carries a VBA macro project. Writing into a macro-bearing package is a '
				. 'code-execution vector in document clothing, so it is refused regardless of its '
				. 'extension — the refusal is based on the bytes, not the file name.';
		}

		return null;
	}//end formatRefusal()

	/**
	 * The refusal a MIME type alone earns, or null.
	 *
	 * @param string $mime The lower-cased MIME type.
	 *
	 * @return string|null A refusal message.
	 */
	private function mimeRefusal(string $mime): ?string {
		if (str_contains($mime, 'pdf') === true) {
			return 'A PDF is a final-form artefact. Filinq annotates and fills PDF forms but never '
				. 'rewrites PDF content — a silently rewritten PDF is forgery-shaped.';
		}

		if (str_contains($mime, 'oasis.opendocument.database') === true) {
			return 'An .odb is a database, not a document. It has no "edit a block" semantics and its '
				. 'backing store is not a package.';
		}

		return null;
	}//end mimeRefusal()

	/**
	 * Whether a package carries a VBA macro project.
	 *
	 * ⚠️ Reads the package rather than trusting `.docm`/`.xlsm`/`.pptm`. Both
	 * halves matter: a renamed `.docx` is caught, and an unreadable package is
	 * treated as macro-bearing — "I could not tell" must not resolve to "safe"
	 * for a code-execution check.
	 *
	 * @param File $file The file to inspect.
	 *
	 * @return bool True when macros are present or cannot be ruled out.
	 */
	private function carriesMacros(File $file): bool {
		$path = tempnam(sys_get_temp_dir(), 'ddmacro');
		if ($path === false) {
			return true;
		}

		try {
			file_put_contents($path, $file->getContent());
			return $this->packageHasVbaProject(path: $path);
		} catch (Throwable $e) {
			return $this->uninspectable(error: $e);
		} finally {
			$this->removeTemp(path: $path);
		}
	}//end carriesMacros()

	/**
	 * Log a package that could not be inspected; it is treated as macro-bearing.
	 *
	 * @param Throwable $error Why the inspection failed.
	 *
	 * @return bool Always true: "I could not tell" must not resolve to "safe".
	 */
	private function uninspectable(Throwable $error): bool {
		$this->logger->warning(
			message: '[DocumentGuard] could not inspect a package for macros; treating it as macro-bearing',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);

		return true;
	}//end uninspectable()

	/**
	 * Whether the package at a path holds a vbaProject; a file that is not a zip holds none.
	 *
	 * @param string $path The package copy.
	 *
	 * @return bool True when a vbaProject is present.
	 */
	private function packageHasVbaProject(string $path): bool {
		$zip = new ZipArchive();
		if ($zip->open($path) !== true) {
			// Not a zip at all: no OOXML package, so no vbaProject to find.
			return false;
		}

		$found = $this->hasVbaProject(zip: $zip);
		$zip->close();

		return $found;

	}//end packageHasVbaProject()

	/**
	 * Remove a temporary package copy, logging (not failing) when it cannot be removed.
	 *
	 * @param string $path The temp file.
	 *
	 * @return void
	 */
	private function removeTemp(string $path): void {
		// The temp file is ours and may already be gone if the write never
		// happened; a failure to remove it is not a reason to fail the
		// guard, but suppressing the diagnostic entirely hides a full disk.
		if (file_exists($path) === true && unlink($path) === false) {
			$this->logger->warning(
				message: '[DocumentGuard] could not remove a temporary package copy',
				context: ['file' => __FILE__, 'line' => __LINE__, 'path' => $path]
			);
		}

	}//end removeTemp()

	/**
	 * Whether an open package lists a `vbaProject.bin` part, in any folder or casing.
	 *
	 * @param ZipArchive $zip The open package.
	 *
	 * @return bool True when a VBA project part is present.
	 */
	private function hasVbaProject(ZipArchive $zip): bool {
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$name = strtolower((string)$zip->getNameIndex($i));
			if (str_contains($name, 'vbaproject.bin') === true) {
				return true;
			}
		}

		return false;

	}//end hasVbaProject()
}//end class
