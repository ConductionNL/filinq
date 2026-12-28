<?php

/**
 * AnonymizationController: the files list, a forced re-extraction, a refused
 * extraction and a review refusal without its own instruction.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AnonymizationController;
use OCA\Filinq\Controller\Support\AnonymizationServices;
use OCA\Filinq\Controller\Support\OutputFormatChoice;
use OCA\Filinq\Controller\Support\SanitizeChoice;
use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Kernel\AnonymizeCall;
use OCA\Filinq\Kernel\Contracts\AnonymizationServiceInterface;
use OCA\Filinq\Kernel\Contracts\AnonymizeRequestServiceInterface;
use OCA\Filinq\Kernel\Contracts\FileListingServiceInterface;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[CoversClass(AnonymizationController::class)]
#[UsesClass(AnonymizationServices::class)]
#[UsesClass(OutputFormatChoice::class)]
#[UsesClass(SanitizeChoice::class)]
#[UsesClass(RedactionNotReviewedException::class)]
#[UsesClass(AnonymizeCall::class)]
class AnonymizationControllerTailTest extends TestCase {

	private AnonymizationServiceInterface&MockObject $anonymization;

	private FileListingServiceInterface&MockObject $files;

	private AnonymizeRequestServiceInterface&MockObject $guard;

	/**
	 * Fresh doubles: a signed-in caller who may read every file.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->anonymization = $this->createMock(AnonymizationServiceInterface::class);
		$this->files = $this->createMock(FileListingServiceInterface::class);
		$this->guard = $this->createMock(AnonymizeRequestServiceInterface::class);

	}//end setUp()

	/**
	 * The controller over the doubles.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return AnonymizationController The controller.
	 */
	private function controller(array $params = []): AnonymizationController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => (array_key_exists($key, $params) === true ? $params[$key] : $default)
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $args = []): string => vsprintf($text, $args));

		return new AnonymizationController(
			services: new AnonymizationServices(anonymization: $this->anonymization, files: $this->files),
			request: $request,
			logger: new NullLogger(),
			l10n: $l10n,
			appConfig: $this->createMock(IAppConfig::class),
			anonymizeRequest: $this->guard
		);

	}//end controller()

	/**
	 * The processed files are listed as the service answers them.
	 *
	 * @return void
	 */
	public function testTheProcessedFilesAreListed(): void {
		$this->files->expects($this->once())->method('listProcessedFiles')->willReturn([['fileId' => 3]]);

		$response = $this->controller()->files();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame([['fileId' => 3]], $response->getData());

	}//end testTheProcessedFilesAreListed()

	/**
	 * force=true re-extracts; a file the caller may not read is refused before anything runs.
	 *
	 * @return void
	 */
	public function testForcedReExtractionAndRefusedAccess(): void {
		$this->anonymization->expects($this->once())->method('reExtractAndDetectEntities')->with(5)->willReturn(['entities' => []]);
		$this->anonymization->expects($this->never())->method('extractAndDetectEntities');
		$this->guard->method('verifyFileAccess')->willReturnCallback(
			static fn (int $fileId): ?array => ($fileId === 6 ? ['status' => 404, 'body' => ['error' => 'File not found']] : null)
		);

		$forced = $this->controller(['force' => 'true'])->extract(5);
		$refused = $this->controller()->extract(6);

		$this->assertSame(['entities' => []], $forced->getData());
		$this->assertSame(404, $refused->getStatus());
		$this->assertSame(['error' => 'File not found'], $refused->getData());

	}//end testForcedReExtractionAndRefusedAccess()

	/**
	 * A review refusal without its own instruction tells the reviewer to check the detected data.
	 *
	 * @return void
	 */
	public function testAReviewRefusalWithoutAnInstructionGetsTheDefaultOne(): void {
		$this->guard->method('validateBody')->willReturn(['error' => null, 'request' => ['unredactedEntities' => []]]);
		$this->guard->method('executeAnonymize')->willThrowException(
			new RedactionNotReviewedException(reason: 'not_reviewed', message: 'Nobody checked this run', document: 'doc-1')
		);

		$response = $this->controller(['outputFormat' => 'pdf-only'])->anonymize(5);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('Check the detected data first', $response->getData()['error']);

	}//end testAReviewRefusalWithoutAnInstructionGetsTheDefaultOne()

	/**
	 * An extraction without a session answers the guard's own refusal and runs nothing.
	 *
	 * @return void
	 */
	public function testAnUnauthenticatedExtractionRunsNothing(): void {
		$this->guard->method('requireAuthenticated')->willReturn(['status' => 401, 'body' => ['error' => 'Not authenticated']]);
		$this->guard->expects($this->never())->method('verifyFileAccess');
		$this->anonymization->expects($this->never())->method('extractAndDetectEntities');

		$response = $this->controller()->extract(5);

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());

	}//end testAnUnauthenticatedExtractionRunsNothing()
}//end class
