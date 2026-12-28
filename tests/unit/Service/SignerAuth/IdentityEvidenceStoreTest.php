<?php

/**
 * Unit tests for IdentityEvidenceStore: unreadable evidence in the session is no evidence.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\SignerAuth
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\SignerAuth;

use OCA\Filinq\Service\SignerAuth\IdentityEvidence;
use OCA\Filinq\Service\SignerAuth\IdentityEvidenceStore;
use OCP\ISession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Reading the evidence of one signing act from the session.
 */
#[CoversClass(IdentityEvidenceStore::class)]
#[UsesClass(IdentityEvidence::class)]
class IdentityEvidenceStoreTest extends TestCase {

	/**
	 * Stored evidence that names no provider, or that is no array, reads as none; readable evidence is returned.
	 *
	 * @return void
	 */
	public function testUnreadableEvidenceIsNone(): void {
		$session = $this->createMock(ISession::class);
		$session->method('get')->with(IdentityEvidenceStore::SESSION_KEY)->willReturn(
			[
				'req-1|s-1' => ['provider' => '', 'authenticatedAt' => '2026-12-08T10:00:00+00:00'],
				'req-1|s-2' => 'garbage',
				'req-1|s-3' => ['provider' => 'phone-code', 'means' => 'sms', 'authenticatedAt' => '2026-12-08T10:00:00+00:00'],
			]
		);
		$store = new IdentityEvidenceStore(session: $session);

		$this->assertNull($store->get(requestId: 'req-1', signerId: 's-1'));
		$this->assertNull($store->get(requestId: 'req-1', signerId: 's-2'));
		$this->assertNull($store->get(requestId: 'req-1', signerId: 'unknown'));
		$this->assertSame('phone-code', $store->get(requestId: 'req-1', signerId: 's-3')?->provider);
	}//end testUnreadableEvidenceIsNone()
}//end class
