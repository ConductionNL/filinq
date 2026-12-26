<?php

/**
 * Tests for the ChecksOwnPdf trait.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-29-pdfua-verapdf-matterhorn/specs/pdfua-verapdf-matterhorn/spec.md#requirement-a-persisted-accessibility-conformance-report-is-stored-per-document-and-re-runnable-req-ddpum-002
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\ChecksOwnPdf;
use OCA\Filinq\Kernel\Contracts\OwnFileResolverInterface;
use OCA\Filinq\Service\Validation\AccessibilityChecks;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\Files\File;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The PDF an accessibility endpoint works on, and the answers when there is none or no verdict.
 */
#[CoversTrait(ChecksOwnPdf::class)]
#[UsesClass(AccessibilityChecks::class)]
class ChecksOwnPdfTest extends TestCase {

	/**
	 * No verdict answers 503 with validated false, the reason and the sentence.
	 *
	 * @return void
	 */
	public function testNoVerdictAnswersServiceUnavailable(): void {
		$response = $this->host(file: null)->call(method: 'noVerdict', arguments: ['timeout', 'It timed out.']);

		$this->assertSame(expected: Http::STATUS_SERVICE_UNAVAILABLE, actual: $response->getStatus());
		$this->assertSame(
			expected: ['validated' => false, 'reason' => 'timeout', 'error' => 'It timed out.'],
			actual: $response->getData()
		);
	}//end testNoVerdictAnswersServiceUnavailable()

	/**
	 * A PDF Filinq did not generate answers 409 with the reason and a translated sentence.
	 *
	 * @return void
	 */
	public function testNotGeneratedByFilinqAnswersConflict(): void {
		$response = $this->host(file: null)->call(method: 'notGeneratedByFilinq', arguments: ['imported']);

		$this->assertSame(expected: Http::STATUS_CONFLICT, actual: $response->getStatus());
		$this->assertSame(expected: 'imported', actual: $response->getData()['reason']);
		$this->assertStringContainsString(needle: 'did not generate this PDF', haystack: $response->getData()['error']);
	}//end testNotGeneratedByFilinqAnswersConflict()

	/**
	 * A file the caller cannot open answers 404.
	 *
	 * @return void
	 */
	public function testAMissingFileAnswersNotFound(): void {
		$response = $this->host(file: null)->call(method: 'ownPdf', arguments: [5]);

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'File not found'], actual: $response->getData());
	}//end testAMissingFileAnswersNotFound()

	/**
	 * A file that is not a PDF answers 400.
	 *
	 * @return void
	 */
	public function testANonPdfAnswersBadRequest(): void {
		$response = $this->host(file: $this->file(mime: 'text/plain'))->call(method: 'ownPdf', arguments: [5]);

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
	}//end testANonPdfAnswersBadRequest()

	/**
	 * A PDF of the caller is returned as the file itself.
	 *
	 * @return void
	 */
	public function testAPdfIsReturned(): void {
		$file = $this->file(mime: 'application/pdf');

		$this->assertSame(expected: $file, actual: $this->host(file: $file)->call(method: 'ownPdf', arguments: [5]));
	}//end testAPdfIsReturned()

	/**
	 * A PDF the caller cannot change is refused with 403 before regeneration.
	 *
	 * @return void
	 */
	public function testARegenerablePdfMustBeUpdateable(): void {
		$file     = $this->file(mime: 'application/pdf', updateable: false);
		$response = $this->host(file: $file, regeneration: new \stdClass())->call(method: 'regenerablePdf', arguments: [5]);

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testARegenerablePdfMustBeUpdateable()

	/**
	 * Without a regeneration service the answer is 500.
	 *
	 * @return void
	 */
	public function testARegenerablePdfNeedsRegenerationWired(): void {
		$file     = $this->file(mime: 'application/pdf', updateable: true);
		$response = $this->host(file: $file, regeneration: null)->call(method: 'regenerablePdf', arguments: [5]);

		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
	}//end testARegenerablePdfNeedsRegenerationWired()

	/**
	 * An updateable PDF with regeneration wired is returned; a lookup answer passes through unchanged.
	 *
	 * @return void
	 */
	public function testARegenerablePdfIsReturnedAndRefusalsPassThrough(): void {
		$file = $this->file(mime: 'application/pdf', updateable: true);
		$this->assertSame(
			expected: $file,
			actual: $this->host(file: $file, regeneration: new \stdClass())->call(method: 'regenerablePdf', arguments: [5])
		);

		$missing = $this->host(file: null, regeneration: new \stdClass())->call(method: 'regenerablePdf', arguments: [5]);
		$this->assertSame(expected: Http::STATUS_NOT_FOUND, actual: $missing->getStatus());
	}//end testARegenerablePdfIsReturnedAndRefusalsPassThrough()

	/**
	 * An unreadable file has no heuristic findings.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileHasNoFindings(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getContent')->willThrowException(new \RuntimeException('gone'));

		$this->assertSame(expected: [], actual: $this->host(file: null)->call(method: 'heuristicFindings', arguments: [$file]));
	}//end testAnUnreadableFileHasNoFindings()

	/**
	 * A readable file is handed to the checks as application/pdf content.
	 *
	 * @return void
	 */
	public function testAReadableFileIsChecked(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getContent')->willReturn('%PDF-1.4 not a tagged pdf');

		$expected = (new AccessibilityChecks())->findings(profile: [], mime: 'application/pdf', content: '%PDF-1.4 not a tagged pdf');

		$this->assertSame(expected: $expected, actual: $this->host(file: null)->call(method: 'heuristicFindings', arguments: [$file]));
	}//end testAReadableFileIsChecked()

	/**
	 * A mocked PDF or other file.
	 *
	 * @param string $mime       The mime type.
	 * @param bool   $updateable Whether the caller can change it.
	 *
	 * @return File The file.
	 */
	private function file(string $mime, bool $updateable=true): File {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getMimetype')->willReturn($mime);
		$file->method('isUpdateable')->willReturn($updateable);

		return $file;
	}//end file()

	/**
	 * A controller-like host of the trait.
	 *
	 * @param File|null   $file         What the caller's own files resolve to.
	 * @param object|null $regeneration The regeneration service, when wired.
	 *
	 * @return object The host.
	 */
	private function host(?File $file, ?object $regeneration=null): object {
		$ownFiles = $this->createMock(originalClassName: OwnFileResolverInterface::class);
		$ownFiles->method('fileOf')->willReturn($file);

		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new class ($ownFiles, $l10n, $regeneration) {
			use ChecksOwnPdf;

			/**
			 * @param OwnFileResolverInterface $ownFiles     Own files.
			 * @param IL10N                    $l10n         Translations.
			 * @param object|null              $regeneration Regeneration.
			 */
			public function __construct(
				private readonly OwnFileResolverInterface $ownFiles,
				private readonly IL10N $l10n,
				private readonly ?object $regeneration,
			) {
			}//end __construct()

			/**
			 * @param string       $method    The trait method.
			 * @param array<mixed> $arguments Its arguments.
			 *
			 * @return mixed The method's answer.
			 */
			public function call(string $method, array $arguments): mixed {
				return $this->$method(...$arguments);
			}
		};
	}//end host()
}//end class
