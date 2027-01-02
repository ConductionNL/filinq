<?php

/**
 * Tests that a blocking validation check stops an upload and skips only the failing batch file.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-validation-checks/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\ValidationBlockedException;
use OCA\Filinq\Service\BatchStateService;
use OCA\Filinq\Service\BatchUploadService;
use OCA\Filinq\Service\DocumentValidationService;
use OCA\Filinq\Service\FileUploadService;
use OCA\Filinq\Service\UploadChecks;
use OCA\Filinq\Service\UploadPolicyService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The upload path runs the validation checks and refuses on a blocking finding.
 */
class UploadValidationGateTest extends TestCase {

	private const ENCRYPTED = ['check' => 'pdf-encrypted', 'severity' => 'blocking', 'message' => 'The PDF is encrypted.'];

	private const NO_TEXT = ['check' => 'pdf-text-layer', 'severity' => 'warning', 'message' => 'The PDF has no text layer.'];

	/**
	 * The validator double.
	 *
	 * @var DocumentValidationService&MockObject
	 */
	private DocumentValidationService&MockObject $validation;

	/**
	 * The Filinq folder double that stores the uploads.
	 *
	 * @var Folder&MockObject
	 */
	private Folder&MockObject $folder;

	/**
	 * The service under test.
	 *
	 * @var FileUploadService
	 */
	private FileUploadService $service;

	/**
	 * Wire the upload service with a folder that already exists.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->validation = $this->createMock(DocumentValidationService::class);
		$this->folder = $this->createMock(Folder::class);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('nodeExists')->willReturn(true);
		$userFolder->method('get')->willReturn($this->folder);
		$rootFolder = $this->createMock(IRootFolder::class);
		$rootFolder->method('getUserFolder')->willReturn($userFolder);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->service = new FileUploadService(
			logger: $this->createMock(LoggerInterface::class),
			rootFolder: $rootFolder,
			userSession: $session,
			checks: new UploadChecks(policy: $this->createMock(UploadPolicyService::class), validation: $this->validation),
		);
	}//end setUp()

	/**
	 * A stored file double with an id and a name.
	 *
	 * @param int    $id   The file id.
	 * @param string $name The file name.
	 *
	 * @return File&MockObject
	 */
	private function storedFile(int $id, string $name): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn($name);
		$file->method('getPath')->willReturn('/alice/files/DocuDesk/'.$name);
		$file->method('getSize')->willReturn(7);
		return $file;
	}//end storedFile()

	/**
	 * Scenario "Blocking check rejects a single upload": the upload is refused with
	 * the `pdf-encrypted` finding, and the stored bytes are removed again.
	 *
	 * @return void
	 */
	public function testABlockingFindingRefusesTheUploadAndRemovesTheFile(): void {
		$file = $this->storedFile(id: 7, name: 'secret.pdf');
		$file->expects($this->once())->method('delete');
		$this->folder->method('newFile')->willReturn($file);
		$this->validation->method('validate')->willReturn(
			['validationStatus' => 'failed', 'validationFindings' => [self::ENCRYPTED, self::NO_TEXT]]
		);

		try {
			$this->service->uploadFile('secret.pdf', '%PDF-1.');
			$this->fail('A blocking finding must refuse the upload.');
		} catch (ValidationBlockedException $e) {
			$this->assertSame(422, $e->getCode());
			$this->assertSame([self::ENCRYPTED, self::NO_TEXT], $e->getFindings());
		}
	}//end testABlockingFindingRefusesTheUploadAndRemovesTheFile()

	/**
	 * Scenario "Warnings ride along without blocking": the upload succeeds, keeps
	 * the file and answers the warnings.
	 *
	 * @return void
	 */
	public function testWarningsRideAlongWithoutBlocking(): void {
		$file = $this->storedFile(id: 8, name: 'scan.pdf');
		$file->expects($this->never())->method('delete');
		$this->folder->method('newFile')->willReturn($file);
		$this->validation->method('validate')->willReturn(
			['validationStatus' => 'warnings', 'validationFindings' => [self::NO_TEXT]]
		);

		$result = $this->service->uploadFile('scan.pdf', '%PDF-1.');

		$this->assertSame(8, $result['fileId']);
		$this->assertSame('warnings', $result['validationStatus']);
		$this->assertSame([self::NO_TEXT], $result['validationFindings']);
	}//end testWarningsRideAlongWithoutBlocking()

	/**
	 * Scenario "Batch skips a failing file and continues": of three files the
	 * blocked one is an error entry with its findings, the other two are stored.
	 *
	 * @return void
	 */
	public function testABatchSkipsOnlyTheBlockedFile(): void {
		$names = ['a.pdf', 'locked.pdf', 'c.pdf'];
		$files = [];
		foreach ($names as $i => $name) {
			$files[$name] = $this->storedFile(id: (10 + $i), name: $name);
		}

		$this->folder->method('newFile')->willReturnCallback(static fn (string $name) => $files[$name]);
		$this->validation->method('validate')->willReturnCallback(
			static function (File $file): array {
				if ($file->getName() === 'locked.pdf') {
					return ['validationStatus' => 'failed', 'validationFindings' => [self::ENCRYPTED]];
				}

				return ['validationStatus' => 'passed', 'validationFindings' => []];
			}
		);

		$state = $this->createMock(BatchStateService::class);
		$state->expects($this->once())->method('createBatch')->willReturnCallback(
			static fn (string $userId, array $entries) => ['userId' => $userId, 'files' => $entries]
		);
		$batch = new BatchUploadService(uploadService: $this->service, stateService: $state);

		$uploads = [];
		foreach ($names as $name) {
			$tmp = tempnam(sys_get_temp_dir(), 'filinq');
			file_put_contents($tmp, '%PDF-1.');
			$uploads[] = ['name' => $name, 'tmp_name' => $tmp, 'error' => UPLOAD_ERR_OK];
		}

		$entries = $batch->processBatchUpload('alice', $uploads)['files'];

		$this->assertSame(['uploaded', 'error', 'uploaded'], array_column($entries, 'status'));
		$this->assertSame([10, null, 12], array_column($entries, 'fileId'));
		$this->assertSame([self::ENCRYPTED], $entries[1]['validationFindings']);
		$this->assertArrayNotHasKey('validationFindings', $entries[0]);

		foreach ($uploads as $upload) {
			unlink($upload['tmp_name']);
		}
	}//end testABatchSkipsOnlyTheBlockedFile()
	/**
	 * Scenario "A validation run that fails removes the stored file": the validator
	 * throws after the bytes are stored, so the file is deleted and the upload refused.
	 *
	 * @return void
	 */
	public function testAValidationRunThatFailsRemovesTheStoredFile(): void {
		$file = $this->storedFile(id: 9, name: 'broken.pdf');
		$file->expects($this->once())->method('delete');
		$this->folder->method('newFile')->willReturn($file);
		$this->validation->method('validate')->willThrowException(new \RuntimeException('veraPDF is gone'));

		try {
			$this->service->uploadFile('broken.pdf', '%PDF-1.');
			$this->fail('A validation run that fails must refuse the upload.');
		} catch (\RuntimeException $e) {
			$this->assertSame('veraPDF is gone', $e->getMessage());
		}
	}//end testAValidationRunThatFailsRemovesTheStoredFile()

	/**
	 * Scenario "Intake does not refuse on metadata it cannot have yet": a blocking
	 * metadata-incomplete finding at intake is dropped and the verdict re-derived,
	 * so the upload keeps its file.
	 *
	 * @return void
	 */
	public function testIntakeSkipsTheMetadataCheck(): void {
		$file = $this->storedFile(id: 10, name: 'memo.pdf');
		$file->expects($this->never())->method('delete');
		$this->folder->method('newFile')->willReturn($file);
		$metadata = [
			'checkId'  => DocumentValidationService::CHECK_METADATA_INCOMPLETE,
			'severity' => 'blocking',
			'message'  => 'Required metadata field "{field}" is missing.',
			'field'    => 'title',
		];
		$noText   = ['checkId' => 'pdf-text-layer', 'severity' => 'warning', 'message' => 'The PDF has no text layer.'];
		$this->validation->method('validate')->willReturn(
			['validationStatus' => 'failed', 'validationFindings' => [$metadata, $noText]]
		);
		$this->validation->expects($this->once())->method('aggregate')->with([$noText])->willReturn('warnings');

		$result = $this->service->uploadFile('memo.pdf', '%PDF-1.');

		$this->assertSame('warnings', $result['validationStatus']);
		$this->assertSame([$noText], $result['validationFindings']);
		$this->assertSame(10, $result['fileId']);
	}//end testIntakeSkipsTheMetadataCheck()

	/**
	 * A blocking finding other than metadata still refuses the upload at intake.
	 *
	 * @return void
	 */
	public function testIntakeStillRefusesOnAnotherBlockingFinding(): void {
		$file = $this->storedFile(id: 11, name: 'locked.pdf');
		$file->expects($this->once())->method('delete');
		$this->folder->method('newFile')->willReturn($file);
		$metadata  = ['checkId' => DocumentValidationService::CHECK_METADATA_INCOMPLETE, 'severity' => 'blocking'];
		$encrypted = ['checkId' => 'pdf-encrypted', 'severity' => 'blocking'];
		$this->validation->method('validate')->willReturn(
			['validationStatus' => 'failed', 'validationFindings' => [$metadata, $encrypted]]
		);
		$this->validation->method('aggregate')->with([$encrypted])->willReturn('failed');

		$this->expectException(ValidationBlockedException::class);
		$this->service->uploadFile('locked.pdf', '%PDF-1.');
	}//end testIntakeStillRefusesOnAnotherBlockingFinding()

	/**
	 * Scenario "The refusal messages are translated": both refusal strings have a
	 * Dutch value that differs from the English source.
	 *
	 * @return void
	 */
	public function testTheRefusalMessagesAreTranslated(): void {
		$root = dirname(__DIR__, 3);
		foreach (['en', 'nl'] as $locale) {
			$catalogue = json_decode((string) file_get_contents($root.'/l10n/source/'.$locale.'.json'), true);
			$this->assertIsArray($catalogue);
			$translations = ($catalogue['translations'] ?? $catalogue);
			foreach (['The document failed a blocking validation check.', 'Failed to upload file: %s'] as $key) {
				$this->assertArrayHasKey($key, $translations, $locale.' lacks "'.$key.'"');
				$this->assertNotSame('', $translations[$key]);
				if ($locale === 'nl') {
					$this->assertNotSame($key, $translations[$key], 'nl still shows the English "'.$key.'"');
				}
			}
		}
	}//end testTheRefusalMessagesAreTranslated()
}//end class
