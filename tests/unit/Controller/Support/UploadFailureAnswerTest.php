<?php

/**
 * Tests the response for a failed upload.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Controller\Support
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

namespace OCA\Filinq\Tests\Unit\Controller\Support;

use OCA\Filinq\Controller\Support\UploadFailureAnswer;
use OCA\Filinq\Exception\ValidationBlockedException;
use OCP\IL10N;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A blocking finding answers 422 with its findings; other failures keep their code.
 */
class UploadFailureAnswerTest extends TestCase {
	/**
	 * A translator that returns the text with its parameters filled in.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text, array $params = []) => vsprintf($text, $params));
		return $l10n;
	}//end l10n()

	/**
	 * A blocking validation finding answers 422 with every finding and logs no error.
	 *
	 * @return void
	 */
	public function testABlockingFindingAnswers422WithItsFindings(): void {
		$findings = [['check' => 'pdf-encrypted', 'severity' => 'blocking']];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');

		$response = (new UploadFailureAnswer())->answer(new ValidationBlockedException('blocked', $findings), $this->l10n(), $logger);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame($findings, $response->getData()['validationFindings']);
	}//end testABlockingFindingAnswers422WithItsFindings()

	/**
	 * A coded failure keeps its HTTP code; an uncoded one answers 500; both are logged.
	 *
	 * @return void
	 */
	public function testOtherFailuresKeepTheirCodeOrAnswer500(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly(2))->method('error');
		$answer = new UploadFailureAnswer();

		$quota = $answer->answer(new RuntimeException('Quota exceeded', 507), $this->l10n(), $logger);
		$plain = $answer->answer(new RuntimeException('boom'), $this->l10n(), $logger);

		$this->assertSame(507, $quota->getStatus());
		$this->assertSame('Failed to upload file: Quota exceeded', $quota->getData()['error']);
		$this->assertSame(500, $plain->getStatus());
		$this->assertArrayNotHasKey('validationFindings', $plain->getData());
	}//end testOtherFailuresKeepTheirCodeOrAnswer500()
}//end class
