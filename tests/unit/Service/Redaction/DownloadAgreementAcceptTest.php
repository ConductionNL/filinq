<?php

/**
 * Unit tests for DownloadAgreementGate::accept() on an unreadable store and an ungated document.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Redaction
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

namespace OCA\Filinq\Tests\Unit\Service\Redaction;

use OCA\Filinq\Exception\AgreementStoreUnreadableException;
use OCA\Filinq\Service\Redaction\DownloadAgreementGate;
use OCA\Filinq\Service\Redaction\DownloadAgreementRepository;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An acceptance is never recorded when the terms cannot be read or do not exist.
 */
#[CoversClass(DownloadAgreementGate::class)]
#[UsesClass(AgreementStoreUnreadableException::class)]
class DownloadAgreementAcceptTest extends TestCase {

	/**
	 * An unreadable terms store refuses the download; nothing is recorded.
	 *
	 * @return void
	 */
	public function testAnUnreadableStoreCannotTell(): void {
		$repository = $this->createMock(DownloadAgreementRepository::class);
		$repository->method('forDocument')->willThrowException(new AgreementStoreUnreadableException('terms store offline'));
		$repository->expects($this->never())->method('recordAcceptance');

		$verdict = (new DownloadAgreementGate(agreements: $repository))->accept(document: 'doc-1', person: 'burger-7', version: '2');

		$this->assertFalse($verdict['mayDownload']);
		$this->assertTrue($verdict['gated']);
		$this->assertSame('terms store offline', $verdict['error']);
	}

	/**
	 * A document without terms may be downloaded, and nothing is recorded.
	 *
	 * @return void
	 */
	public function testADocumentWithoutTermsIsNotGated(): void {
		$repository = $this->createMock(DownloadAgreementRepository::class);
		$repository->method('forDocument')->willReturn(null);
		$repository->expects($this->never())->method('recordAcceptance');

		$verdict = (new DownloadAgreementGate(agreements: $repository))->accept(document: 'doc-1', person: 'burger-7', version: '2');

		$this->assertSame(['mayDownload' => true, 'gated' => false], $verdict);
	}
}
