<?php

/**
 * Unit tests for IntakeController's Overdue mode and deadline move.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\IntakeController;
use OCA\Filinq\Controller\Support\IntakeHandling;
use OCA\Filinq\Controller\Support\TranslatableDisplay;
use OCA\Filinq\Exception\IntakeRefusedException;
use OCA\Filinq\Kernel\Contracts\IntakeDetachmentServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeRoutingServiceInterface;
use OCA\Filinq\Kernel\Contracts\IntakeServiceInterface;
use OCA\Filinq\Service\Intake\IntakeNotificationReach;
use OCA\Filinq\Service\Intake\IntakeOverdueList;
use OCA\Filinq\Service\PartySuggestionService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The worklist answers the Overdue mode, and a deadline moves through the service.
 */
#[CoversClass(IntakeController::class)]
#[UsesClass(IntakeHandling::class)]
#[UsesClass(IntakeRefusedException::class)]
#[UsesClass(IntakeNotificationReach::class)]
#[UsesClass(TranslatableDisplay::class)]
class IntakeControllerSignalsTest extends TestCase {

	/**
	 * The intake service.
	 *
	 * @var IntakeServiceInterface&MockObject
	 */
	private IntakeServiceInterface&MockObject $intake;

	/**
	 * The overdue list.
	 *
	 * @var IntakeOverdueList&MockObject
	 */
	private IntakeOverdueList&MockObject $overdue;

	/**
	 * The controller for a signed-in registrar.
	 *
	 * @return IntakeController
	 */
	private function controller(): IntakeController {
		$this->intake ??= $this->createMock(IntakeServiceInterface::class);
		$this->overdue ??= $this->createMock(IntakeOverdueList::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new IntakeController(
			$this->createMock(IRequest::class),
			new IntakeHandling(
				intake: $this->intake,
				detachment: $this->createMock(IntakeDetachmentServiceInterface::class),
				routing: $this->createMock(IntakeRoutingServiceInterface::class),
				overdue: $this->overdue
			),
			$this->createMock(PartySuggestionService::class),
			$session,
			new IntakeNotificationReach(),
			$this->createMock(IGroupManager::class)
		);
	}//end controller()

	/**
	 * Mode `overdue` lists the overdue documents and not the waiting ones.
	 *
	 * @return void
	 */
	public function testTheOverdueModeListsTheOverdueDocuments(): void {
		$this->intake = $this->createMock(IntakeServiceInterface::class);
		$this->intake->expects($this->never())->method('listWaiting');
		$this->overdue = $this->createMock(IntakeOverdueList::class);
		$this->overdue->expects($this->once())->method('list')->willReturn([['uuid' => 'late', 'handlingDeadline' => '2026-10-08']]);

		$response = $this->controller()->index(mode: 'overdue');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			['results' => [['uuid' => 'late', 'handlingDeadline' => '2026-10-08']], 'total' => 1, 'mode' => 'overdue'],
			$response->getData()
		);
	}//end testTheOverdueModeListsTheOverdueDocuments()

	/**
	 * Mode `detached` lists the documents taken back off a record, so the intake page's tabs share one route.
	 *
	 * @return void
	 */
	public function testTheDetachedModeListsTheDocumentsTakenOffARecord(): void {
		$this->intake = $this->createMock(IntakeServiceInterface::class);
		$this->intake->expects($this->never())->method('listWaiting');
		$this->intake->expects($this->once())->method('listDetached')->willReturn([['uuid' => 'back', 'detachReason' => 'Wrong case']]);
		$this->overdue = $this->createMock(IntakeOverdueList::class);
		$this->overdue->expects($this->never())->method('list');

		$response = $this->controller()->index(mode: 'detached');

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(
			['results' => [['uuid' => 'back', 'detachReason' => 'Wrong case']], 'total' => 1, 'mode' => 'detached'],
			$response->getData()
		);
	}//end testTheDetachedModeListsTheDocumentsTakenOffARecord()

	/**
	 * Without a mode the worklist is still the waiting list.
	 *
	 * @return void
	 */
	public function testTheDefaultModeIsWaiting(): void {
		$this->intake = $this->createMock(IntakeServiceInterface::class);
		$this->intake->expects($this->once())->method('listWaiting')->willReturn([['uuid' => 'w']]);
		$this->overdue = $this->createMock(IntakeOverdueList::class);
		$this->overdue->expects($this->never())->method('list');

		$data = $this->controller()->index()->getData();

		self::assertSame([['uuid' => 'w']], $data['results']);
		self::assertSame(1, $data['total']);
	}//end testTheDefaultModeIsWaiting()

	/**
	 * A translatable subject in the worklist is answered as text, in both modes (seen live as raw JSON).
	 *
	 * @return void
	 */
	public function testATranslatableSubjectIsAnsweredAsText(): void {
		$this->intake = $this->createMock(type: IntakeServiceInterface::class);
		$this->intake->method('listWaiting')->willReturn([['uuid' => 'w', 'subject' => ['nl' => 'Bezwaarschrift']]]);
		$this->overdue = $this->createMock(type: IntakeOverdueList::class);
		$this->overdue->method('list')->willReturn([['uuid' => 'late', 'subject' => ['nl' => 'Aanvraag'], 'rejectReason' => ['nl' => 'Niet voor ons']]]);

		$waiting = $this->controller()->index()->getData();
		$overdue = $this->controller()->index(mode: 'overdue')->getData();

		self::assertSame(expected: 'Bezwaarschrift', actual: $waiting['results'][0]['subject']);
		self::assertSame(expected: 'Aanvraag', actual: $overdue['results'][0]['subject']);
		self::assertSame(expected: 'Niet voor ons', actual: $overdue['results'][0]['rejectReason']);
	}//end testATranslatableSubjectIsAnsweredAsText()

	/**
	 * A moved deadline answers the document; a refusal answers its status.
	 *
	 * @return void
	 */
	public function testADeadlineMoveAnswersTheDocumentOrTheRefusal(): void {
		$this->intake = $this->createMock(IntakeServiceInterface::class);
		$this->intake->method('changeDeadline')->willReturnCallback(
			static function (string $uuid, string $deadline, string $reason): array {
				if ($reason === '') {
					throw new IntakeRefusedException(message: 'Moving a deadline says why it moved.', status: 400);
				}

				return ['uuid' => $uuid, 'handlingDeadline' => $deadline, 'deadlineReason' => $reason];
			}
		);

		$moved = $this->controller()->changeDeadline(uuid: 'doc-1', deadline: '2026-10-21', reason: 'waiting for the attachment');
		self::assertSame(Http::STATUS_OK, $moved->getStatus());
		self::assertSame(['uuid' => 'doc-1', 'handlingDeadline' => '2026-10-21', 'deadlineReason' => 'waiting for the attachment'], $moved->getData());

		$refused = $this->controller()->changeDeadline(uuid: 'doc-1', deadline: '2026-10-21');
		self::assertSame(400, $refused->getStatus());
	}//end testADeadlineMoveAnswersTheDocumentOrTheRefusal()
}//end class
