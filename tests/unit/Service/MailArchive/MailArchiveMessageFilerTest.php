<?php

/**
 * Unit tests for MailArchiveMessageFiler
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\MailArchive
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\MailArchive;

use OCA\Filinq\Kernel\Contracts\EmailDocumentRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\IntakeRepositoryInterface;
use OCA\Filinq\Kernel\Contracts\IntakeServiceInterface;
use OCA\Filinq\Service\EmailIngestion\EmailFiling;
use OCA\Filinq\Service\EmailIngestion\EmailMessageReader;
use OCA\Filinq\Service\EmailIngestion\EmailThreadHeaders;
use OCA\Filinq\Service\MailArchive\MailArchiveInboxDelivery;
use OCA\Filinq\Service\MailArchive\MailArchiveMessageFiler;
use OCA\Filinq\Service\MailArchive\MailArchiveWorkspace;
use OCA\Filinq\Service\Support\EmailHandling;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * What the filer does when storing a message breaks.
 *
 * @spec openspec/changes/archive/2026-11-25-intake-mailbox-archive-import/tasks.md#3-2
 */
class MailArchiveMessageFilerTest extends TestCase {

	/**
	 * A move into the dossier that breaks is a filing-failed failure, and the written file is removed.
	 *
	 * @return void
	 */
	public function testABrokenMoveIsAFailureAndLeavesNoFile(): void {
		$staged = $this->createMock(File::class);
		$staged->expects($this->once())->method('delete');
		$workspace = $this->createMock(MailArchiveWorkspace::class);
		$workspace->method('stage')->willReturn($staged);
		$reader = $this->createMock(EmailMessageReader::class);
		$reader->method('read')->willReturn(['subject' => 'Brug']);
		$filing = $this->createMock(EmailFiling::class);
		$filing->method('file')->willThrowException(new RuntimeException('storage gone'));
		$emails = $this->createMock(EmailDocumentRepositoryInterface::class);
		$emails->expects($this->never())->method('save');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->anything(), ['name' => '1.eml', 'exception' => 'storage gone']);

		$filer = new MailArchiveMessageFiler(
			headers: new EmailThreadHeaders(),
			handling: new EmailHandling(reader: $reader, filing: $filing),
			emailDocuments: $emails,
			inbox: new MailArchiveInboxDelivery(intake: $this->createMock(IntakeRepositoryInterface::class), intakeService: $this->createMock(IntakeServiceInterface::class)),
			workspace: $workspace,
			clock: $this->createMock(ITimeFactory::class),
			logger: $logger
		);

		$result = $filer->file(
			archive: $this->createMock(File::class),
			message: ['folder' => 'Brug', 'name' => '1.eml', 'raw' => "Message-ID: <brug@demostad.nl>\r\nSubject: Brug\r\n\r\nx"],
			dossier: 'dossier-1'
		);

		$this->assertSame(
			['outcome' => 'failed', 'failure' => ['messageId' => 'brug@demostad.nl', 'archiveFolder' => 'Brug', 'name' => '1.eml', 'reason' => 'filing-failed']],
			$result
		);

	}//end testABrokenMoveIsAFailureAndLeavesNoFile()

	/**
	 * A filed message is stored with the PDF rendering's reference when one was made.
	 *
	 * @return void
	 */
	public function testAFiledMessageKeepsItsPdfReference(): void {
		$staged = $this->createMock(File::class);
		$filedFile = $this->createMock(File::class);
		$filedFile->method('getId')->willReturn(77);
		$workspace = $this->createMock(MailArchiveWorkspace::class);
		$workspace->method('stage')->willReturn($staged);
		$reader = $this->createMock(EmailMessageReader::class);
		$reader->method('read')->willReturn(['subject' => 'Brug']);
		$filing = $this->createMock(EmailFiling::class);
		$filing->method('file')->willReturn($filedFile);
		$filing->method('convert')->willReturn('88');
		$emails = $this->createMock(EmailDocumentRepositoryInterface::class);
		$emails->expects($this->once())->method('save')->with(
			$this->callback(
				static fn (array $record): bool => $record['pdfFileRef'] === '88'
					&& $record['sourceFileRef'] === '77'
					&& $record['dossierRef'] === 'dossier-1'
					&& $record['status'] === 'filed'
					&& $record['subject'] === 'Brug'
			)
		);

		$result = $this->filer(workspace: $workspace, reader: $reader, filing: $filing, emails: $emails, logger: $this->createMock(LoggerInterface::class))->file(
			archive: $this->createMock(File::class),
			message: ['folder' => 'Brug', 'name' => '1.eml', 'raw' => "Message-ID: <brug@demostad.nl>\r\nSubject: Brug\r\n\r\nx"],
			dossier: 'dossier-1'
		);

		$this->assertSame(['outcome' => 'filed'], $result);

	}//end testAFiledMessageKeepsItsPdfReference()

	/**
	 * A written message that cannot be removed after a failed move is logged, and the failure still reported.
	 *
	 * @return void
	 */
	public function testAnUnremovableWrittenMessageIsLogged(): void {
		$staged = $this->createMock(File::class);
		$staged->method('getId')->willReturn(55);
		$staged->method('delete')->willThrowException(new RuntimeException('locked'));
		$workspace = $this->createMock(MailArchiveWorkspace::class);
		$workspace->method('stage')->willReturn($staged);
		$reader = $this->createMock(EmailMessageReader::class);
		$reader->method('read')->willReturn([]);
		$filing = $this->createMock(EmailFiling::class);
		$filing->method('file')->willThrowException(new RuntimeException('storage gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with($this->stringContains('could not be removed'), ['fileId' => 55]);

		$result = $this->filer(workspace: $workspace, reader: $reader, filing: $filing, emails: $this->createMock(EmailDocumentRepositoryInterface::class), logger: $logger)->file(
			archive: $this->createMock(File::class),
			message: ['folder' => 'Brug', 'name' => '1.eml', 'raw' => "Subject: Brug\r\n\r\nx"],
			dossier: 'dossier-1'
		);

		$this->assertSame('failed', $result['outcome']);
		$this->assertSame('filing-failed', $result['failure']['reason']);

	}//end testAnUnremovableWrittenMessageIsLogged()

	/**
	 * The filer over the given doubles.
	 *
	 * @param MailArchiveWorkspace             $workspace The workspace.
	 * @param EmailMessageReader               $reader    The reader.
	 * @param EmailFiling                      $filing    The filing.
	 * @param EmailDocumentRepositoryInterface $emails    The email documents.
	 * @param LoggerInterface                  $logger    The logger.
	 *
	 * @return MailArchiveMessageFiler
	 */
	private function filer(MailArchiveWorkspace $workspace, EmailMessageReader $reader, EmailFiling $filing, EmailDocumentRepositoryInterface $emails, LoggerInterface $logger): MailArchiveMessageFiler {
		return new MailArchiveMessageFiler(
			headers: new EmailThreadHeaders(),
			handling: new EmailHandling(reader: $reader, filing: $filing),
			emailDocuments: $emails,
			inbox: new MailArchiveInboxDelivery(intake: $this->createMock(IntakeRepositoryInterface::class), intakeService: $this->createMock(IntakeServiceInterface::class)),
			workspace: $workspace,
			clock: $this->createMock(ITimeFactory::class),
			logger: $logger
		);

	}//end filer()
}//end class
