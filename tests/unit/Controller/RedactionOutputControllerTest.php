<?php

/**
 * The redaction output surface, asserted from the caller.
 *
 * 🔴 THESE ARE CALLER-SIDE ASSERTIONS ON PURPOSE. The composer and the download
 * gate have their own suites, and nothing in those can see whether a route ever
 * reaches them. A gate with a green suite and no caller is a gate the product
 * does not have.
 *
 * 🔴 A LIST THAT IS NOT READY AND AN AGREEMENT THAT IS NOT MET BOTH ANSWER 409,
 * NEVER 200 WITH A BODY THAT SAYS SO. A caller reading the status alone is the
 * ordinary case, and a refusal dressed as success is how an unredacted record
 * leaves the building.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\RedactionOutputController;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\Redaction\DownloadAgreementGate;
use OCA\Filinq\Service\Redaction\PublicationListComposer;
use OCA\Filinq\Service\Review\WorkbenchEngineBridge;
use OCP\AppFramework\Http;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * `RedactionOutputController`.
 */
#[CoversClass(RedactionOutputController::class)]
class RedactionOutputControllerTest extends TestCase {

	/**
	 * A composer double.
	 *
	 * `onlyMethods` so it cannot answer a question the real composer lacks: a
	 * controller calling a method nothing implements would pass here and 500 on
	 * the route.
	 *
	 * @return PublicationListComposer The double.
	 */
	private function composer(): PublicationListComposer {
		return $this->getMockBuilder(PublicationListComposer::class)
			->disableOriginalConstructor()
			->onlyMethods(['compose'])
			->getMock();
	}//end composer()

	/**
	 * A download-agreement double.
	 *
	 * @return DownloadAgreementGate The double.
	 */
	private function agreements(): DownloadAgreementGate {
		return $this->getMockBuilder(DownloadAgreementGate::class)
			->disableOriginalConstructor()
			->onlyMethods(['check', 'accept'])
			->getMock();
	}//end agreements()

	/**
	 * A controller over the given collaborators.
	 *
	 * @param PublicationListComposer      $composer   The composer.
	 * @param DownloadAgreementGate        $agreements The agreement gate.
	 * @param string                       $uid        Who is asking, or '' for nobody.
	 * @param WorkbenchEngineBridge|null    $guard      The review guard, or a silent double.
	 * @param AnonymizeRequestService|null $access     The file access check, or one that grants.
	 *
	 * @return RedactionOutputController The controller.
	 */
	private function controller(
		PublicationListComposer $composer,
		DownloadAgreementGate $agreements,
		string $uid = 'beheerder',
		?WorkbenchEngineBridge $guard = null,
		?AnonymizeRequestService $access = null,
	): RedactionOutputController {
		$session = $this->createMock(IUserSession::class);
		if ($uid === '') {
			$session->method('getUser')->willReturn(null);
		} else {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
			$session->method('getUser')->willReturn($user);
		}

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new RedactionOutputController(
			'filinq',
			$this->createMock(IRequest::class),
			($guard ?? $this->guard()),
			$composer,
			$agreements,
			$session,
			($access ?? $this->access(denied: [])),
			$l10n,
			new NullLogger()
		);
	}//end controller()

	/**
	 * A composed list is served as it stands.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testAComposedListIsServed(): void {
		$composer = $this->composer();
		$composer->expects($this->once())
			->method('compose')
			->with('woo-2026', 'Woo-verzoek 2026')
			->willReturn(['view' => 'woo-2026', 'title' => 'Woo-verzoek 2026', 'count' => 2, 'entries' => []]);

		$response = $this->controller($composer, $this->agreements())
			->composeList(view: 'woo-2026', title: 'Woo-verzoek 2026');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('woo-2026', $response->getData()['view']);
	}//end testAComposedListIsServed()

	/**
	 * A view holding an unredacted record is refused with 409, not served.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testAViewThatIsNotReadyIsRefusedWithAConflict(): void {
		$composer = $this->composer();
		$composer->method('compose')->willReturn(
			['refused' => 'notReady', 'message' => 'One record has no redacted copy yet.', 'notReady' => [7]]
		);

		$response = $this->controller($composer, $this->agreements())->composeList(view: 'woo-2026');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame('notReady', $response->getData()['refused']);
	}//end testAViewThatIsNotReadyIsRefusedWithAConflict()

	/**
	 * The conditions are read for the person asking, never for nobody.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testTheAgreementIsCheckedForThePersonAsking(): void {
		$agreements = $this->agreements();
		$agreements->expects($this->once())
			->method('check')
			->with('doc-1', 'beheerder')
			->willReturn(['mayDownload' => false, 'terms' => 'Niet verder verspreiden.']);

		$response = $this->controller($this->composer(), $agreements, 'beheerder')
			->agreement(document: 'doc-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertFalse($response->getData()['mayDownload']);
	}//end testTheAgreementIsCheckedForThePersonAsking()

	/**
	 * An acceptance that does not free the file answers 409.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testAnAcceptanceThatDoesNotFreeTheFileIsAConflict(): void {
		$agreements = $this->agreements();
		$agreements->expects($this->once())
			->method('accept')
			->with('doc-1', 'beheerder', '3')
			->willReturn(['mayDownload' => false, 'reason' => 'The version shown is not the current one.']);

		$response = $this->controller($this->composer(), $agreements, 'beheerder')
			->acceptAgreement(document: 'doc-1', version: '3');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
	}//end testAnAcceptanceThatDoesNotFreeTheFileIsAConflict()

	/**
	 * An acceptance that frees the file answers 200.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testAnAcceptanceThatFreesTheFileIsServed(): void {
		$agreements = $this->agreements();
		$agreements->method('accept')->willReturn(['mayDownload' => true, 'acceptedAt' => '2026-09-18T20:00:00+00:00']);

		$response = $this->controller($this->composer(), $agreements, 'beheerder')
			->acceptAgreement(document: 'doc-1', version: '4');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertTrue($response->getData()['mayDownload']);
	}//end testAnAcceptanceThatFreesTheFileIsServed()

	/**
	 * With no session the acceptance is recorded against nobody, not a guess.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-07-redaction-and-what-leaves-the-building/specs/redaction-output-guarantee/spec.md
	 */
	public function testWithNoSessionTheAcceptanceNamesNobody(): void {
		$agreements = $this->agreements();
		$agreements->expects($this->once())
			->method('accept')
			->with('doc-1', '', '1')
			->willReturn(['mayDownload' => false]);

		$this->controller($this->composer(), $agreements, '')
			->acceptAgreement(document: 'doc-1', version: '1');
	}//end testWithNoSessionTheAcceptanceNamesNobody()

	/**
	 * A review guard double that can only do what the real one can.
	 *
	 * @return WorkbenchEngineBridge&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function guard(): WorkbenchEngineBridge {
		return $this->getMockBuilder(className: WorkbenchEngineBridge::class)
			->disableOriginalConstructor()
			->onlyMethods(['markReviewed', 'marksFor'])
			->getMock();
	}//end guard()

	/**
	 * A file access check that refuses the listed file ids with a 404.
	 *
	 * @param array<int, int> $denied The file ids the caller cannot open.
	 *
	 * @return AnonymizeRequestService The double.
	 */
	private function access(array $denied): AnonymizeRequestService {
		$access = $this->getMockBuilder(AnonymizeRequestService::class)
			->disableOriginalConstructor()
			->onlyMethods(['verifyFileAccess'])
			->getMock();
		$access->method('verifyFileAccess')->willReturnCallback(
			static function (int $fileId) use ($denied): ?array {
				if (in_array($fileId, $denied, true) === true) {
					return ['status' => Http::STATUS_NOT_FOUND, 'body' => ['error' => 'File not found']];
				}

				return null;
			}
		);

		return $access;
	}//end access()

	/**
	 * A check is recorded for the session user, in OpenRegister (REQ-RWB-02).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-2
	 * @spec openspec/changes/archive/2026-12-01-redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function testACheckIsSignedByTheSessionUser(): void {
		$guard = $this->guard();
		$guard->expects($this->once())
			->method('markReviewed')
			->with(42, 'ingrid', '')
			->willReturn(['checkedBy' => 'ingrid', 'checkedAt' => '2026-11-30T08:00:00+00:00', 'entityCount' => 1]);

		$response = $this->controller($this->composer(), $this->agreements(), 'ingrid', $guard)
			->markChecked(fileId: 42);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('ingrid', $response->getData()['checkedBy']);
	}//end testACheckIsSignedByTheSessionUser()

	/**
	 * A file the caller cannot open cannot be marked checked, and nothing is written.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-2
	 *
	 * @spec openspec/specs/redaction-output-guarantee/spec.md#scenario-a-file-the-caller-cannot-open
	 */
	public function testAFileTheCallerCannotOpenIsNotMarked(): void {
		$guard = $this->guard();
		$guard->expects($this->never())->method('markReviewed');

		$response = $this->controller($this->composer(), $this->agreements(), 'ingrid', $guard, $this->access(denied: [42]))
			->markChecked(fileId: 42);

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testAFileTheCallerCannotOpenIsNotMarked()

	/**
	 * A store that cannot record the check says so, and names no internals.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-2
	 */
	public function testAMarkThatCannotBeStoredSaysSo(): void {
		$guard = $this->guard();
		$guard->method('markReviewed')->willThrowException(new RuntimeException('database password in here'));

		$response = $this->controller($this->composer(), $this->agreements(), 'ingrid', $guard)
			->markChecked(fileId: 42);

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertStringNotContainsString('password', $response->getData()['error']);
	}//end testAMarkThatCannotBeStoredSaysSo()

	/**
	 * The status read answers only for the files the caller can open.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-3
	 */
	public function testTheStatusLeavesOutFilesTheCallerCannotOpen(): void {
		$guard = $this->guard();
		$guard->expects($this->once())
			->method('marksFor')
			->with([7, 9])
			->willReturn([7 => ['checkedBy' => 'ingrid', 'checkedAt' => '2026-10-16T10:00:00+00:00', 'entityCount' => 3]]);

		$response = $this->controller($this->composer(), $this->agreements(), 'ingrid', $guard, $this->access(denied: [8]))
			->checkedStatus(fileIds: '7,8,9');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('ingrid', $response->getData()['marks'][7]['checkedBy']);
	}//end testTheStatusLeavesOutFilesTheCallerCannotOpen()

	/**
	 * Without a session the status read refuses before reading anything.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-anonymise-asks-for-the-review-mark/tasks.md#task-3
	 */
	public function testTheStatusNeedsASession(): void {
		$guard = $this->guard();
		$guard->expects($this->never())->method('marksFor');

		$response = $this->controller($this->composer(), $this->agreements(), '', $guard)
			->checkedStatus(fileIds: '7');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testTheStatusNeedsASession()

	/**
	 * Without a session no check is signed: 401, nothing written.
	 *
	 * @return void
	 */
	public function testACheckNeedsASession(): void {
		$guard = $this->guard();
		$guard->expects($this->never())->method('markReviewed');

		$response = $this->controller($this->composer(), $this->agreements(), '', $guard)->markChecked(fileId: 42);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame('A check is signed by a person, and this request has none.', $response->getData()['error']);
	}//end testACheckNeedsASession()

	/**
	 * More than 100 distinct ids is a 400, and no mark is read.
	 *
	 * @return void
	 */
	public function testTheStatusRefusesTooManyIds(): void {
		$guard = $this->guard();
		$guard->expects($this->never())->method('marksFor');

		$response = $this->controller($this->composer(), $this->agreements(), 'ingrid', $guard)
			->checkedStatus(fileIds: implode(',', range(1, 101)));

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame('Ask about at most %s documents at a time.', $response->getData()['error']);
	}//end testTheStatusRefusesTooManyIds()
}//end class
