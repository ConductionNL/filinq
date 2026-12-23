<?php

/**
 * LibreOffice Headless Conversion Backend
 *
 * Invokes `soffice --headless` to convert any LibreOffice-supported
 * input to PDF/A-3b. Serialises concurrent invocations via an
 * ILockingProvider lock (`soffice:headless:convert`) to avoid the
 * user-profile lock contention that soffice exhibits under concurrent
 * headless use. If the lock cannot be acquired, the backend fails fast
 * and the cascade falls through to the next tier.
 *
 * Configuration keys (IAppConfig, app "filinq"):
 *   - filinq.conversion.backends.libreoffice_enabled  (default "true")
 *   - filinq.conversion.libreoffice_binary_path       (default "soffice")
 *   - filinq.conversion.timeout_seconds               (default "60")
 *
 * @category Service
 * @package  OCA\Filinq\Service\Conversion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Conversion;

use OCA\Filinq\Exception\ConversionFailedException;
use OCA\Filinq\Service\StripsFileExtension;
use OCP\Files\File;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Converts documents to PDF/A-3b via LibreOffice headless (`soffice --headless`).
 *
 * The conversion is performed by writing the source file to a temp path,
 * invoking soffice with `proc_open`, and collecting the emitted `.pdf`
 * file. A global ILockingProvider lock serialises concurrent calls;
 * a `proc_open` + stream-select loop enforces the configured timeout.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Conversion
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
 */
class LibreOfficeHeadlessBackend implements ConversionBackendInterface {
	use StripsFileExtension;

	/**
	 * App config key controlling whether this backend is attempted.
	 */
	private const ENABLED_KEY = 'filinq.conversion.backends.libreoffice_enabled';

	/**
	 * App config key for the path to the soffice binary.
	 */
	private const BINARY_KEY = 'filinq.conversion.libreoffice_binary_path';

	/**
	 * App config key for conversion timeout in seconds.
	 */
	private const TIMEOUT_KEY = 'filinq.conversion.timeout_seconds';

	/**
	 * ILockingProvider lock key — one concurrent soffice process per NC host.
	 */
	private const LOCK_KEY = 'soffice:headless:convert';

	/**
	 * App identifier used for IAppConfig reads.
	 */
	private const APP_ID = 'filinq';

	/**
	 * The file name (without extension) the source is written under; soffice
	 * names its output after it.
	 */
	private const INPUT_STEM = 'input';

	/**
	 * How soffice opens a source for tagged export: HTML in Writer, not
	 * Writer/Web, whose PDF export does not write the structure tree.
	 */
	private const INPUT_FILTERS = [
		'html' => ['--infilter=HTML (StarWriter)'],
		'htm' => ['--infilter=HTML (StarWriter)'],
	];

	/**
	 * The --convert-to argument per editable output. HTML opened in Writer
	 * (see INPUT_FILTERS) needs the named Writer export filter.
	 */
	private const EXPORT_FILTERS = [
		'docx' => 'docx:MS Word 2007 XML',
		'odt' => 'odt:writer8',
	];

	/**
	 * The outputs an office document converts to: the editable formats plus
	 * HTML, which the office rows of multi-format output take from a filled
	 * DOCX (office-template-authoring task 2.7).
	 */
	private const DOCUMENT_EXPORT_FILTERS = self::EXPORT_FILTERS + [
		'html' => 'html:XHTML Writer File:UTF8',
	];

	/**
	 * Why an editable format cannot be made: the one sentence the format
	 * matrix reports and a forced conversion fails with.
	 */
	public const UNAVAILABLE_REASON = 'LibreOffice is not available on this server';

	/**
	 * The --convert-to argument of the default (archival) conversion.
	 */
	private const FILTER_PDFA = 'pdf:writer_pdf_Export:UseTaggedPDF=true,SelectPdfVersion=2';

	/**
	 * MIME types LibreOffice can convert to PDF. Only common document
	 * formats are listed; the Office-app backend handles these first
	 * when present.
	 *
	 * @var array<string, true>
	 */
	private const SUPPORTED_MIMES = [
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => true,
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => true,
		'application/vnd.openxmlformats-officedocument.presentationml.presentation' => true,
		'application/msword' => true,
		'application/vnd.ms-excel' => true,
		'application/vnd.ms-powerpoint' => true,
		'application/vnd.oasis.opendocument.text' => true,
		'application/vnd.oasis.opendocument.spreadsheet' => true,
		'application/vnd.oasis.opendocument.presentation' => true,
		'application/rtf' => true,
		'text/rtf' => true,
		'text/html' => true,
		'text/plain' => true,
		'image/png' => true,
		'image/jpeg' => true,
	];

	/**
	 * File extensions that LibreOffice handles. Used as fallback when the
	 * MIME type is generic (e.g. application/octet-stream).
	 *
	 * @var array<string, true>
	 */
	private const SUPPORTED_EXTENSIONS = [
		'doc' => true,
		'docx' => true,
		'xls' => true,
		'xlsx' => true,
		'ppt' => true,
		'pptx' => true,
		'odt' => true,
		'ods' => true,
		'odp' => true,
		'rtf' => true,
		'html' => true,
		'htm' => true,
		'txt' => true,
		'png' => true,
		'jpg' => true,
		'jpeg' => true,
	];

	/**
	 * Runs and supervises the headless soffice subprocess.
	 *
	 * @var SofficeProcessRunner
	 */
	private readonly SofficeProcessRunner $processRunner;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig Tenant configuration provider.
	 * @param ILockingProvider $lockingProvider Nextcloud locking for soffice serialisation.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 * @param SofficeProcessRunner|null $processRunner Subprocess runner; autowired in
	 *                                                 production, defaulted here so existing
	 *                                                 call sites stay source-compatible.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ILockingProvider $lockingProvider,
		private readonly LoggerInterface $logger,
		?SofficeProcessRunner $processRunner = null,
	) {
		$this->processRunner = ($processRunner ?? new SofficeProcessRunner($logger));

	}//end __construct()

	/**
	 * Backend identifier used in attempt records and diagnostics.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
	 */
	public function name(): string {
		return 'libreoffice_headless';
	}//end name()

	/**
	 * Returns true iff:
	 *  - the tenant flag is enabled (default true)
	 *  - the configured soffice binary exists and is executable
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
	 */
	public function isAvailable(): bool {
		$enabled = $this->appConfig->getValueString(self::APP_ID, self::ENABLED_KEY, 'true');
		if ($enabled === 'false') {
			return false;
		}

		$binary = $this->resolveBinaryPath();
		return $this->isBinaryExecutable(binary: $binary);
	}//end isAvailable()

	/**
	 * Returns true when the MIME type or extension is in the supported set.
	 *
	 * @param string $mimeType Source MIME.
	 * @param string $extension Lowercased extension without dot.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
	 */
	public function canHandle(string $mimeType, string $extension): bool {
		if (isset(self::SUPPORTED_MIMES[$mimeType]) === true) {
			return true;
		}

		return isset(self::SUPPORTED_EXTENSIONS[$extension]);
	}//end canHandle()

	/**
	 * Convert via LibreOffice headless. Acquires the global lock to
	 * serialise concurrent soffice calls, writes the source to a temp
	 * directory, invokes soffice with `proc_open`, enforces the
	 * configured timeout, and resolves the output PDF back to a
	 * Nextcloud File node.
	 *
	 * @param File $source Source file node.
	 *
	 * @return File Newly written PDF file node.
	 *
	 * @throws ConversionFailedException On lock failure, timeout, or non-zero exit.
	 *
	 * @spec openspec/changes/pdf-conversion-service/tasks.md#task-6
	 */
	public function convert(File $source): File {
		$binary = $this->resolveBinaryPath();
		$timeout = $this->resolveTimeout();

		return $this->underLock(
			work: fn (): File => $this->runConversion(source: $source, binary: $binary, timeout: $timeout)
		);

	}//end convert()

	/**
	 * Write source to a temp dir, invoke soffice, wait (with timeout),
	 * then write the emitted PDF to Nextcloud Files beside the source.
	 *
	 * @param File $source Source file node.
	 * @param string $binary Path to the soffice binary.
	 * @param int $timeout Timeout in seconds.
	 *
	 * @return File Newly written PDF file node.
	 *
	 * @throws ConversionFailedException On soffice failure, timeout, or file I/O error.
	 */
	private function runConversion(File $source, string $binary, int $timeout): File {
		// Defensive: strip any path components from the file name before
		// using it to build temp paths. NC nodes shouldn't surface '../'
		// in getName(), but some external storage / DAV mounts have been
		// observed returning trailing path segments. basename() makes us
		// robust to that source of path traversal.
		$name = basename($source->getName());
		$baseName = $this->stripExtension(name: $name);

		$pdfBytes = $this->exportPdfBytes(
			export: new SofficeExport(
				bytes: $this->sourceBytes(source: $source),
				extension: $this->extractExtension(name: $name),
				convertTo: self::FILTER_PDFA
			),
			command: new SofficeCommand(binary: $binary, timeout: $timeout)
		);

		$parent = $source->getParent();
		$outputName = $baseName . '.pdf';
		if ($parent->nodeExists($outputName) === true) {
			$parent->get($outputName)->delete();
		}

		return $parent->newFile($outputName, $pdfBytes);

	}//end runConversion()

	/**
	 * Tagged (PDF/UA) export of a document's bytes: the accessible mode.
	 *
	 * Asks LibreOffice for tagged PDF with PDF/UA compliance, keeping
	 * PDF/A-3 when asked for. HTML is opened in Writer (not Writer/Web),
	 * whose PDF export writes the structure tree. Without a usable soffice
	 * this throws: nothing else in the cascade can tag, so there is no
	 * fallback to an untagged PDF.
	 *
	 * @param string $bytes     The source document.
	 * @param string $extension Its extension (html, docx, odt ...).
	 * @param bool   $pdfa      Whether to keep PDF/A-3 conformance as well.
	 *
	 * @return string The PDF bytes.
	 *
	 * @throws ConversionFailedException When soffice is unavailable or fails.
	 *
	 * @spec openspec/changes/archive/2026-09-29-pdfua-accessible-output/tasks.md#task-1.1
	 */
	public function convertTagged(string $bytes, string $extension, bool $pdfa): string {
		if ($this->isAvailable() === false) {
			throw $this->taggedUnavailable();
		}

		// SelectPdfVersion 3 is PDF/A-3b, 0 is plain PDF.
		$pdfVersion = ['0', '3'][(int) $pdfa];
		$filter = [
			'UseTaggedPDF' => ['type' => 'boolean', 'value' => 'true'],
			'PDFUACompliance' => ['type' => 'boolean', 'value' => 'true'],
			'SelectPdfVersion' => ['type' => 'long', 'value' => $pdfVersion],
		];
		$ext = strtolower($extension);
		$binary = $this->resolveBinaryPath();
		$timeout = $this->resolveTimeout();

		return $this->underLock(
			work: fn (): string => $this->exportPdfBytes(
				export: new SofficeExport(bytes: $bytes, extension: $ext, convertTo: 'pdf:writer_pdf_Export:' . json_encode($filter)),
				command: new SofficeCommand(binary: $binary, timeout: $timeout, inputFilter: (self::INPUT_FILTERS[$ext] ?? []))
			)
		);

	}//end convertTagged()

	/**
	 * Convert rendered HTML to an editable office format (DOCX or ODT), the
	 * one soffice path every non-PDF generated output goes through.
	 *
	 * Same lock, temp-dir hygiene and timeout as the PDF conversion; the HTML
	 * is opened in Writer. The caller checks {@see isAvailable()} first
	 * ({@see HtmlToOfficeConverter} does, and fails with
	 * {@see self::UNAVAILABLE_REASON}).
	 *
	 * @param string $html        The rendered HTML.
	 * @param string $toExtension The output: docx or odt.
	 *
	 * @return string The output bytes.
	 *
	 * @throws ConversionFailedException When soffice fails.
	 *
	 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.1
	 */
	public function convertHtml(string $html, string $toExtension): string {
		$exportFilter = self::EXPORT_FILTERS[$toExtension];
		$binary = $this->resolveBinaryPath();
		$timeout = $this->resolveTimeout();

		return $this->underLock(
			work: fn (): string => $this->exportPdfBytes(
				export: new SofficeExport(bytes: $html, extension: 'html', convertTo: $exportFilter, outputExtension: $toExtension),
				command: new SofficeCommand(binary: $binary, timeout: $timeout, inputFilter: self::INPUT_FILTERS['html'])
			)
		);

	}//end convertHtml()

	/**
	 * Convert an office document to another editable office format, such as
	 * an uploaded ODT template to the DOCX that is filled.
	 *
	 * Same lock, temp-dir hygiene and timeout as the other conversions. Unlike
	 * {@see convertHtml()} the source opens with soffice's own detection.
	 *
	 * @param string $bytes         The source document.
	 * @param string $fromExtension The source's extension, such as odt.
	 * @param string $toExtension   The output: docx, odt or html.
	 *
	 * @return string The output bytes.
	 *
	 * @throws ConversionFailedException When LibreOffice is not available or soffice fails.
	 *
	 * @spec openspec/changes/archive/2026-11-25-office-template-authoring/specs/office-template-authoring/spec.md
	 */
	public function convertDocument(string $bytes, string $fromExtension, string $toExtension): string {
		if ($this->isAvailable() === false || isset(self::DOCUMENT_EXPORT_FILTERS[$toExtension]) === false) {
			throw $this->documentRefused(toExtension: $toExtension);
		}

		$binary = $this->resolveBinaryPath();
		$timeout = $this->resolveTimeout();

		return $this->underLock(
			work: fn (): string => $this->exportPdfBytes(
				export: new SofficeExport(
					bytes: $bytes,
					extension: strtolower($fromExtension),
					convertTo: self::DOCUMENT_EXPORT_FILTERS[$toExtension],
					outputExtension: $toExtension
				),
				command: new SofficeCommand(binary: $binary, timeout: $timeout)
			)
		);

	}//end convertDocument()

	/**
	 * The refusal for accessible PDF output when soffice is not available.
	 *
	 * @return ConversionFailedException The refusal, status 503.
	 */
	private function taggedUnavailable(): ConversionFailedException {
		return new ConversionFailedException(
			message: 'Accessible PDF output needs LibreOffice, which is not available; no untagged PDF is made instead.',
			attempts: [
				['name' => $this->name(), 'available' => false, 'supports' => true, 'reason' => 'backend disabled or soffice binary not found'],
			],
			code: 503
		);

	}//end taggedUnavailable()

	/**
	 * The refusal for a document conversion soffice cannot do.
	 *
	 * @param string $toExtension The requested output extension.
	 *
	 * @return ConversionFailedException The refusal, status 503.
	 */
	private function documentRefused(string $toExtension): ConversionFailedException {
		return new ConversionFailedException(
			message: self::UNAVAILABLE_REASON,
			attempts: [
				[
					'name' => $this->name(),
					'available' => $this->isAvailable(),
					'supports' => isset(self::DOCUMENT_EXPORT_FILTERS[$toExtension]),
					'reason' => 'backend disabled, soffice binary not found or no such output',
				],
			],
			code: 503
		);

	}//end documentRefused()

	/**
	 * The failure for a soffice lock that is already taken.
	 *
	 * @param LockedException $cause The locking provider's exception.
	 *
	 * @return ConversionFailedException The failure, letting the cascade fall through.
	 */
	private function lockContention(LockedException $cause): ConversionFailedException {
		return new ConversionFailedException(
			message: 'LibreOffice headless lock contention; cascade falling through.',
			attempts: [
				[
					'name' => $this->name(),
					'available' => true,
					'supports' => true,
					'reason' => 'could not acquire soffice:headless:convert lock: ' . $cause->getMessage(),
				],
			],
			previous: $cause
		);

	}//end lockContention()

	/**
	 * Release the soffice lock; a failure is logged, never thrown.
	 *
	 * @return void
	 */
	private function releaseQuietly(): void {
		try {
			$this->lockingProvider->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (Throwable $ignored) {
			$this->logger->warning(
				'[LibreOfficeHeadlessBackend] Failed to release lock after conversion',
				['message' => $ignored->getMessage()]
			);
		}

	}//end releaseQuietly()

	/**
	 * Run work while holding the soffice lock, which serialises soffice
	 * processes (they share a user profile).
	 *
	 * @param callable $work The work.
	 *
	 * @return mixed What the work returns.
	 *
	 * @throws ConversionFailedException When the lock is taken.
	 */
	private function underLock(callable $work): mixed {
		try {
			$this->lockingProvider->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException $e) {
			throw $this->lockContention(cause: $e);
		}

		try {
			return $work();
		} finally {
			$this->releaseQuietly();
		}//end try

	}//end underLock()

	/**
	 * Write bytes to a temp dir, run soffice on them and read back the PDF.
	 *
	 * The source is written as `input.<ext>`, so soffice emits `input.pdf`:
	 * that is the name read back, whatever the original file was called.
	 *
	 * @param SofficeExport  $export  The source and the output asked for.
	 * @param SofficeCommand $command How soffice is started.
	 *
	 * @return string The output bytes.
	 *
	 * @throws ConversionFailedException On soffice failure, timeout, or file I/O error.
	 */
	private function exportPdfBytes(SofficeExport $export, SofficeCommand $command): string {
		$tmpDir = sys_get_temp_dir() . '/filinq_libreoffice_' . bin2hex(random_bytes(8));
		mkdir($tmpDir, 0700, true);

		$srcPath = $tmpDir . '/' . rtrim(self::INPUT_STEM . '.' . $export->extension, '.');

		try {
			file_put_contents($srcPath, $export->bytes);

			$argv     = $command->argv(export: $export, srcPath: $srcPath);
			$exitCode = $this->processRunner->run(argv: $argv, timeout: $command->timeout, tmpDir: $tmpDir, backendName: $this->name());
			if ($exitCode !== 0) {
				throw $command->failure(backend: $this->name(), exitCode: $exitCode);
			}

			return $this->readEmittedPdf(tmpDir: $tmpDir, baseName: self::INPUT_STEM, extension: $export->outputExtension);
		} finally {
			// Clean up the temp directory regardless of outcome.
			$this->cleanupDir(dir: $tmpDir);
		}//end try

	}//end exportPdfBytes()

	/**
	 * The node's bytes.
	 *
	 * @param File $source Source file node.
	 *
	 * @return string The bytes.
	 *
	 * @throws ConversionFailedException When the node yields no readable content.
	 */
	private function sourceBytes(File $source): string {
		$bytes = $source->getContent();
		if (is_string($bytes) === false) {
			throw new ConversionFailedException(
				message: 'LibreOffice backend could not read source content.',
				attempts: [
					[
						'name' => $this->name(),
						'available' => true,
						'supports' => true,
						'reason' => 'File::getContent returned non-string',
					],
				]
			);
		}

		return $bytes;

	}//end sourceBytes()

	/**
	 * Locate, containment-check, and read the PDF soffice emitted.
	 *
	 * Soffice emits the file with the source basename + ".pdf". Even though
	 * $baseName is derived from basename($source->getName()), the output path
	 * is realpath'd, checked to stay inside $tmpDir, and the resolved path is
	 * what gets read, so a link swapped after the check is not followed.
	 *
	 * @param string $tmpDir Temp directory soffice wrote its output into.
	 * @param string $baseName Source basename without extension.
	 * @param string $extension The output's extension.
	 *
	 * @return string Non-empty output bytes.
	 *
	 * @throws ConversionFailedException When the output is missing, escapes
	 *                                   the sandbox, or is empty.
	 */
	private function readEmittedPdf(string $tmpDir, string $baseName, string $extension = 'pdf'): string {
		$outputTmp = $tmpDir . '/' . $baseName . '.' . $extension;
		if (file_exists($outputTmp) === false) {
			throw $this->outputFailure(
				message: 'soffice reported success but output PDF was not found.',
				reason: 'expected output at ' . $outputTmp . ' but file is missing'
			);
		}

		$resolved = $this->resolveInsideDir(dir: $tmpDir, path: $outputTmp);
		if ($resolved === '') {
			throw $this->outputFailure(
				message: 'soffice output path escaped the conversion sandbox.',
				reason: 'output path not contained in tmp dir'
			);
		}

		$pdfBytes = file_get_contents($resolved);
		if ($pdfBytes === false || $pdfBytes === '') {
			throw $this->outputFailure(message: 'soffice emitted an empty PDF file.', reason: 'output PDF was empty');
		}

		return $pdfBytes;
	}//end readEmittedPdf()

	/**
	 * A path with its links resolved, when it lies inside a directory.
	 *
	 * The caller reads the resolved path, so a link changed after this check
	 * cannot point the read elsewhere.
	 *
	 * @param string $dir The directory.
	 * @param string $path The path.
	 *
	 * @return string The resolved path, or '' when either does not resolve or the path lies outside.
	 */
	private function resolveInsideDir(string $dir, string $path): string {
		$realDir = realpath($dir);
		$realPath = realpath($path);
		if ($realDir === false || str_starts_with((string)$realPath, $realDir . '/') === false) {
			return '';
		}

		return (string)$realPath;
	}//end resolveInsideDir()

	/**
	 * The failure for output soffice should have written but did not, usably.
	 *
	 * @param string $message The exception message.
	 * @param string $reason The reason in the attempt record.
	 *
	 * @return ConversionFailedException The failure, with this backend's attempt record.
	 */
	private function outputFailure(string $message, string $reason): ConversionFailedException {
		return new ConversionFailedException(
			message: $message,
			attempts: [
				[
					'name' => $this->name(),
					'available' => true,
					'supports' => true,
					'reason' => $reason,
				],
			]
		);
	}//end outputFailure()


	/**
	 * Read and resolve the configured soffice binary path.
	 * Defaults to `"soffice"` (resolved via PATH).
	 *
	 * @return string Binary path.
	 */
	private function resolveBinaryPath(): string {
		$path = $this->appConfig->getValueString(self::APP_ID, self::BINARY_KEY, 'soffice');
		if ($path === '') {
			return 'soffice';
		}

		return $path;
	}//end resolveBinaryPath()

	/**
	 * Read and resolve the configured conversion timeout.
	 * Defaults to 60 seconds; minimum clamped to 1.
	 *
	 * @return int Timeout in seconds.
	 */
	private function resolveTimeout(): int {
		$raw = $this->appConfig->getValueString(self::APP_ID, self::TIMEOUT_KEY, '60');
		$val = (int)$raw;
		return max(1, $val);
	}//end resolveTimeout()

	/**
	 * Check whether the given binary path is executable.
	 * Wraps the `is_executable` filesystem check.
	 *
	 * @param string $binary Path to check.
	 *
	 * @return bool True when the path resolves to an executable file.
	 */
	private function isBinaryExecutable(string $binary): bool {
		// When given an unqualified binary name (e.g. "soffice"), walk
		// $PATH ourselves rather than shelling out to `which` — `which`
		// is absent on minimal container images, and a PHP-native walk
		// avoids any shell layer regardless of input.
		if (str_contains($binary, '/') === false) {
			$pathEnv = getenv('PATH');
			if ($pathEnv === false || $pathEnv === '') {
				return false;
			}

			foreach (explode(PATH_SEPARATOR, $pathEnv) as $dir) {
				if ($dir === '') {
					continue;
				}

				$candidate = rtrim($dir, '/') . '/' . $binary;
				if (is_file($candidate) === true && is_executable($candidate) === true) {
					return true;
				}
			}

			return false;
		}

		return is_file($binary) === true && is_executable($binary) === true;
	}//end isBinaryExecutable()

	/**
	 * Recursively delete a temp directory and its contents.
	 *
	 * @param string $dir Directory path.
	 *
	 * @return void
	 */
	private function cleanupDir(string $dir): void {
		if (is_dir($dir) === false) {
			return;
		}

		$files = scandir($dir);
		if ($files === false) {
			return;
		}

		foreach ($files as $file) {
			if ($file === '.' || $file === '..') {
				continue;
			}

			$path = $dir . '/' . $file;
			if (is_dir($path) === true) {
				$this->cleanupDir(dir: $path);
				continue;
			}

			unlink($path);
		}

		rmdir($dir);

	}//end cleanupDir()
}//end class
