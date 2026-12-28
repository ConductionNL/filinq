<?php

/**
 * Unit tests for EmailMessageReader
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\EmailIngestion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\EmailIngestion;

use OCA\Filinq\Service\EmailIngestion\EmailMessageReader;
use OCA\Filinq\Service\EmailIngestion\EmailThreadHeaders;
use OCP\Files\File;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A file without a stream is read whole; a parser without the structured reader is no parser.
 */
#[CoversClass(EmailMessageReader::class)]
#[UsesClass(EmailThreadHeaders::class)]
class EmailMessageReaderTest extends TestCase {

	private const EML = "Message-ID: <m-1@example.org>\r\nSubject: Verzoek\r\n\r\nTekst";

	/**
	 * A file whose stream cannot be opened.
	 *
	 * @return File
	 */
	private function streamless(): File {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(false);
		$file->method('getContent')->willReturn(self::EML);
		return $file;
	}//end streamless()

	/**
	 * The reader over a container answering the given parser.
	 *
	 * @param object $parser The parser.
	 *
	 * @return EmailMessageReader
	 */
	private function reader(object $parser): EmailMessageReader {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($parser);
		return new EmailMessageReader($container, new EmailThreadHeaders(), $this->createMock(LoggerInterface::class));
	}//end reader()

	/**
	 * Without a stream the hash and the headers are read from the content.
	 *
	 * @return void
	 */
	public function testAStreamlessFileIsHashedAndReadFromItsContent(): void {
		$reader = $this->reader(parser: new \stdClass());

		$this->assertSame(hash('sha256', self::EML), $reader->contentHash(file: $this->streamless()));
		$fields = $reader->read(file: $this->streamless());
		$this->assertSame(['m-1@example.org', '', []], [$fields['messageId'], $fields['subject'], $fields['toAddresses']]);
	}//end testAStreamlessFileIsHashedAndReadFromItsContent()

	/**
	 * A single address given as text is a list of one.
	 *
	 * @return void
	 */
	public function testASingleAddressIsAListOfOne(): void {
		$parser = new class {
			/**
			 * The parsed structure.
			 *
			 * @param File $file The file.
			 *
			 * @return object
			 */
			public function parseEmlStructured(File $file): object {
				return (object) ['headers' => ['subject' => 'Verzoek', 'to' => ' a@example.org ', 'cc' => ['', 'b@example.org']], 'attachments' => []];
			}
		};

		$fields = $this->reader(parser: $parser)->read(file: $this->streamless());

		$this->assertSame([['a@example.org'], ['b@example.org'], 'Verzoek'], [$fields['toAddresses'], $fields['ccAddresses'], $fields['subject']]);
	}//end testASingleAddressIsAListOfOne()
}//end class
