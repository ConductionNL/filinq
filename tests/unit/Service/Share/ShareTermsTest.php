<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Share;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use OCA\Filinq\Service\Share\ShareTerms;
use PHPUnit\Framework\TestCase;

/**
 * The terms of a link share request.
 *
 * @spec openspec/changes/archive/2026-11-25-share-document-links/specs/document-share-links/spec.md
 */
class ShareTermsTest extends TestCase {

	/**
	 * Only positive integers and digit strings are file ids, each once.
	 *
	 * @return void
	 */
	public function testFileIdsKeepsPositiveIdsOnce(): void {
		$ids = (new ShareTerms())->fileIds(fileIds: [7, '8', '8', 'x', -1, 0, 1.5, '9a', 7]);
		$this->assertSame([7, 8], $ids);
	}//end testFileIdsKeepsPositiveIdsOnce()

	/**
	 * No maximum, or a maximum of zero days or less, sets no latest expiry.
	 *
	 * @return void
	 */
	public function testNoPositiveMaximumSetsNoLatestExpiry(): void {
		$today = new DateTimeImmutable('2026-12-24', new DateTimeZone('UTC'));
		$terms = new ShareTerms();
		$this->assertNull($terms->latestExpiry(today: $today, maxDays: null));
		$this->assertNull($terms->latestExpiry(today: $today, maxDays: 0));
		$this->assertNull($terms->latestExpiry(today: $today, maxDays: -3));
		$this->assertSame('2026-12-31', $terms->latestExpiry(today: $today, maxDays: 7)?->format('Y-m-d'));
	}//end testNoPositiveMaximumSetsNoLatestExpiry()

	/**
	 * An empty expiry is the default days ahead; a malformed one is refused.
	 *
	 * @return void
	 */
	public function testAskedExpiry(): void {
		$today = new DateTimeImmutable('2026-12-24', new DateTimeZone('UTC'));
		$terms = new ShareTerms();
		$this->assertSame('2027-01-07', $terms->askedExpiry(expiresOn: '', today: $today)->format('Y-m-d'));
		$this->assertSame('2027-02-01', $terms->askedExpiry(expiresOn: '2027-02-01', today: $today)->format('Y-m-d'));
		$this->expectException(InvalidArgumentException::class);
		$terms->askedExpiry(expiresOn: '2027-02-30', today: $today);
	}//end testAskedExpiry()

	/**
	 * A labelled document needs a confirmation; an unlabelled one does not.
	 *
	 * @return void
	 */
	public function testRequireConfirmation(): void {
		$terms = new ShareTerms();
		$terms->requireConfirmation(labels: ['', ''], confirmed: false, what: 'This document is');
		$terms->requireConfirmation(labels: ['Geheim'], confirmed: true, what: 'This document is');
		$this->assertSame(['Geheim'], $terms->labelled(labels: ['Geheim', '', 'Geheim']));
		$this->expectExceptionCode(409);
		$terms->requireConfirmation(labels: ['Geheim'], confirmed: false, what: 'This document is');
	}//end testRequireConfirmation()
}//end class
