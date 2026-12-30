<?php

/**
 * Unit tests for CorrespondenceSendService's edges: no recipient, no subject, an unusable file name.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Exception\CorrespondenceSendRefused;
use OCA\Filinq\Service\CorrespondenceSendService;
use OCA\Filinq\Service\CorrespondenceService;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\TemplateService;
use OCP\IConfig;
use OCP\Mail\IMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * What a letter by e-mail needs before anything is sent.
 */
#[CoversClass(CorrespondenceSendService::class)]
class CorrespondenceSendServiceTest extends TestCase {

	/**
	 * A request without a recipient reference is a 400, before any read or mail.
	 *
	 * @return void
	 */
	public function testARequestWithoutARecipientIsRefused(): void {
		$mailer = $this->createMock(IMailer::class);
		$mailer->expects($this->never())->method('send');
		$service = new CorrespondenceSendService(
			$this->createMock(CorrespondenceService::class),
			$this->createMock(TemplateService::class),
			$this->createMock(DocumentObjectServiceResolver::class),
			$mailer,
			$this->createMock(IConfig::class),
			$this->createMock(LoggerInterface::class)
		);

		try {
			$service->preview(templateId: 'tpl-1', dataRefs: ['not a reference']);
			$this->fail('A request without a recipient was accepted.');
		} catch (CorrespondenceSendRefused $e) {
			$this->assertSame(400, $e->getCode());
			$this->assertSame(CorrespondenceSendService::NO_RECIPIENT, $e->getMessage());
		}
	}//end testARequestWithoutARecipientIsRefused()

	/**
	 * A template without a subject or name has an empty subject, and the attachment is then called letter.pdf.
	 *
	 * @return void
	 */
	public function testWithoutASubjectTheAttachmentIsCalledLetter(): void {
		$subjectOf = new ReflectionMethod(CorrespondenceSendService::class, 'subjectOf');
		$pdfName = new ReflectionMethod(CorrespondenceSendService::class, 'pdfName');

		$this->assertSame('', $subjectOf->invoke(null, ['subject' => '  ', 'name' => 7]));
		$this->assertSame('letter.pdf', $pdfName->invoke(null, ''));
		$this->assertSame('letter.pdf', $pdfName->invoke(null, '<>:*?'));
		$this->assertSame('Besluit 12.pdf', $pdfName->invoke(null, 'Besluit/ 12'));
	}//end testWithoutASubjectTheAttachmentIsCalledLetter()
}//end class
