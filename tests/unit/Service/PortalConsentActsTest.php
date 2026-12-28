<?php

/**
 * PortalConsentActs tests
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 * @version   GIT: <git_id>
 *
 * @spec openspec/changes/portal-consent-actions/specs/portal-consent-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Filinq\Exception\PortalConsentRefused;
use OCA\Filinq\Kernel\Contracts\ConsentCrudServiceInterface;
use OCA\Filinq\Kernel\Contracts\ConsentServiceInterface;
use OCA\Filinq\Kernel\PortalConsentTarget;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\PortalConsentActs;
use OCP\AppFramework\Http;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The data subject's consent and objection on their own consent.
 */
class PortalConsentActsTest extends TestCase {
	private const CONFIG = ['register' => 'filinq', 'schema' => 'publicationConsent'];

	/**
	 * @var ConsentServiceInterface|MockObject
	 */
	private ConsentServiceInterface|MockObject $consents;

	/**
	 * @var ConsentCrudServiceInterface|MockObject
	 */
	private ConsentCrudServiceInterface|MockObject $crud;

	/**
	 * @var list<string>
	 */
	private array $reasons = [];

	/**
	 * Build the service over mocks; the cross-organisation run just runs the act.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->consents = $this->createMock(ConsentServiceInterface::class);
		$this->crud = $this->createMock(ConsentCrudServiceInterface::class);
		$this->crud->method('getConsentConfig')->willReturn(self::CONFIG);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return PortalConsentActs
	 */
	private function acts(): PortalConsentActs {
		$objects = $this->createMock(DocumentObjectServiceResolver::class);
		$objects->method('acrossOrganisations')->willReturnCallback(
			function (string $reason, callable $operation): mixed {
				$this->reasons[] = $reason;
				return $operation();
			}
		);

		return new PortalConsentActs(consents: $this->consents, crud: $this->crud, objects: $objects);
	}//end acts()

	/**
	 * The subject's consent record.
	 *
	 * @param string $contactRef The contact the consent belongs to.
	 *
	 * @return void
	 */
	private function withConsent(string $contactRef = 'contact-1'): void {
		$this->crud->method('getConsent')->willReturn(['id' => 'consent-1', 'contactRef' => $contactRef, 'consentStatus' => 'pending']);
	}//end withConsent()

	/**
	 * An objection records its status, reason and evidence through the staff update path.
	 *
	 * @return void
	 */
	public function testObjectionIsRecordedThroughTheUpdatePath(): void {
		$this->withConsent();
		$this->consents->method('checkObjectionDeadline')->willReturn(false);
		$this->consents->expects($this->once())->method('updateConsentStatus')->with(
			'consent-1',
			'filinq',
			'publicationConsent',
			['consentStatus' => 'objection_received', 'objectionReason' => 'Wrong person', 'evidence' => 'Objection made by the data subject on the portal.'],
			'portal:contact-1',
			'portal'
		)->willReturn(['consentStatus' => 'objection_received']);

		$record = $this->acts()->object(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'), reason: '  Wrong person ');

		$this->assertSame('objection_received', $record['consentStatus']);
		$this->assertCount(1, $this->reasons, 'The act runs through the logged cross-organisation seam');
	}//end testObjectionIsRecordedThroughTheUpdatePath()

	/**
	 * Consent moves the consent to consent_given.
	 *
	 * @return void
	 */
	public function testConsentMovesTheConsentToConsentGiven(): void {
		$this->withConsent();
		$this->consents->expects($this->never())->method('checkObjectionDeadline');
		$this->consents->expects($this->once())->method('updateConsentStatus')->with(
			'consent-1',
			'filinq',
			'publicationConsent',
			$this->callback(static fn (array $data): bool => ($data['consentStatus'] === 'consent_given' && $data['evidence'] !== '')),
			'portal:contact-1',
			'portal'
		)->willReturn(['consentStatus' => 'consent_given']);

		$record = $this->acts()->consent(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'));

		$this->assertSame('consent_given', $record['consentStatus']);
	}//end testConsentMovesTheConsentToConsentGiven()

	/**
	 * After the deadline an objection is refused with 409 and nothing is written.
	 *
	 * @return void
	 */
	public function testObjectionAfterTheDeadlineIsRefused(): void {
		$this->withConsent();
		$this->consents->method('checkObjectionDeadline')->willReturn(true);
		$this->consents->expects($this->never())->method('updateConsentStatus');

		try {
			$this->acts()->object(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'), reason: 'Too late');
			$this->fail('The objection after the deadline must be refused');
		} catch (PortalConsentRefused $refused) {
			$this->assertSame(Http::STATUS_CONFLICT, $refused->getCode());
			$this->assertSame('The objection period of this consent has ended.', $refused->getMessage());
		}
	}//end testObjectionAfterTheDeadlineIsRefused()

	/**
	 * Someone else's consent answers 403 for both acts and nothing is written.
	 *
	 * @return void
	 */
	public function testAnotherSubjectsConsentIsForbidden(): void {
		$this->withConsent(contactRef: 'someone-else');
		$this->consents->expects($this->never())->method('updateConsentStatus');

		foreach (['consent', 'object'] as $act) {
			try {
				($act === 'consent')
					? $this->acts()->consent(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'))
					: $this->acts()->object(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'), reason: 'No');
				$this->fail("The {$act} on a foreign consent must be refused");
			} catch (PortalConsentRefused $refused) {
				$this->assertSame(Http::STATUS_FORBIDDEN, $refused->getCode());
			}
		}
	}//end testAnotherSubjectsConsentIsForbidden()

	/**
	 * A consent that does not exist answers the same 403 as a foreign one.
	 *
	 * @return void
	 */
	public function testAMissingConsentIsForbidden(): void {
		$this->crud->method('getConsent')->willReturn(null);

		$this->expectException(PortalConsentRefused::class);
		$this->expectExceptionCode(Http::STATUS_FORBIDDEN);

		$this->acts()->consent(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'));
	}//end testAMissingConsentIsForbidden()

	/**
	 * An objection without a reason is refused with 422 before anything is read.
	 *
	 * @return void
	 */
	public function testAnObjectionNeedsAReason(): void {
		$this->crud->expects($this->never())->method('getConsent');

		$this->expectException(PortalConsentRefused::class);
		$this->expectExceptionCode(Http::STATUS_UNPROCESSABLE_ENTITY);

		$this->acts()->object(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'), reason: '   ');
	}//end testAnObjectionNeedsAReason()

	/**
	 * A move the consent does not allow answers 422 with the service's message.
	 *
	 * @return void
	 */
	public function testADisallowedMoveIsUnprocessable(): void {
		$this->withConsent();
		$this->consents->method('updateConsentStatus')->willThrowException(new InvalidArgumentException('consentStatus cannot move from consent_given to objection_received.', 400));

		try {
			$this->acts()->consent(target: new PortalConsentTarget(contactId: 'contact-1', consentId: 'consent-1'));
			$this->fail('A disallowed move must be refused');
		} catch (PortalConsentRefused $refused) {
			$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $refused->getCode());
			$this->assertStringContainsString('cannot move', $refused->getMessage());
		}
	}//end testADisallowedMoveIsUnprocessable()
}//end class
