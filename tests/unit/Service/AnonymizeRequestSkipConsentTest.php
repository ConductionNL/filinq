<?php

/**
 * Anonymise request service skip-consent refusal tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\AnonymizeRequestValidator;
use OCA\Filinq\Service\SkipRelationConsentGate;
use OCA\Filinq\Service\UnredactedEntitiesValidator;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The anonymise call answers 422 with `blockingConsents` while a skipped relation's consent window is open.
 */
#[CoversClass(AnonymizeRequestService::class)]
#[UsesClass(AnonymizeRequestValidator::class)]
#[UsesClass(UnredactedEntitiesValidator::class)]
class AnonymizeRequestSkipConsentTest extends TestCase {

	/**
	 * The service over the given gate.
	 *
	 * @param SkipRelationConsentGate|null $gate The gate, or null.
	 *
	 * @return AnonymizeRequestService
	 */
	private function service(?SkipRelationConsentGate $gate): AnonymizeRequestService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new AnonymizeRequestService(
			logger: $this->createMock(LoggerInterface::class),
			anonymizationService: $this->createMock(AnonymizationService::class),
			l10n: $l10n,
			rootFolder: $this->createMock(IRootFolder::class),
			userSession: $this->createMock(IUserSession::class),
			skipConsents: $gate
		);
	}

	/**
	 * A blocking consent is a 422 listing it; nothing blocking, or no gate, is null.
	 *
	 * @return void
	 */
	public function testABlockingConsentIsA422WithItsList(): void {
		$entry = ['consentId' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2027-01-06T12:00:00+00:00', 'reason' => 'objection_window_open'];
		$blocking = $this->createMock(SkipRelationConsentGate::class);
		$blocking->method('refusal')->willReturn(['status' => 422, 'body' => ['error' => 'x', 'blockingConsents' => [$entry]]]);
		$clear = $this->createMock(SkipRelationConsentGate::class);
		$clear->method('refusal')->willReturn(null);

		$refusal = $this->service(gate: $blocking)->checkSkipRelationConsents(fileId: 7);

		$this->assertSame(422, $refusal['status']);
		$this->assertSame([$entry], $refusal['body']['blockingConsents']);
		$this->assertArrayHasKey('error', $refusal['body']);
		$this->assertNull($this->service(gate: $clear)->checkSkipRelationConsents(fileId: 7));
		$this->assertNull($this->service(gate: null)->checkSkipRelationConsents(fileId: 7));
	}
}
