<?php

/**
 * Intake Controller
 *
 * The HTTP surface of the intake inbox: what is waiting, assign one document to
 * a record, reject one with a reason. Every refusal the service decides keeps
 * its status here, so a missing right answers 403 and a request that could
 * never be right answers 400.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Controller;

use OCA\Filinq\Controller\Support\IntakeHandling;
use OCA\Filinq\Controller\Support\TranslatableDisplay;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Kernel\Contracts\IntakeNotificationReachInterface;
use OCA\Filinq\Kernel\Contracts\PartySuggestionServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Throwable;

/**
 * Controller for the documents waiting for a record.
 *
 * @category Controller
 * @package  OCA\Filinq\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
 */
class IntakeController extends Controller {
	use AnswersIntakeRefusals;
	use ReadsTypedRequestParameters;

	/**
	 * The intakeDocument properties the register declares translatable.
	 *
	 * @var array<int, string>
	 */
	private const TRANSLATABLE = ['subject', 'rejectReason', 'detachReason'];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IntakeHandling $handling The inbox, detachment and routing.
	 * @param PartySuggestionServiceInterface $parties Party suggestions and the corrections corpus.
	 * @param IUserSession $userSession The current session.
	 * @param IntakeNotificationReachInterface $reach Whether a failed reading reaches anybody.
	 * @param IGroupManager $groups Counts the people in the notified group.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		private readonly IntakeHandling $handling,
		private readonly PartySuggestionServiceInterface $parties,
		private readonly IUserSession $userSession,
		private readonly IntakeNotificationReachInterface $reach,
		private readonly IGroupManager $groups,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

	}//end __construct()

	/**
	 * List the documents waiting for a clerk, or with mode `overdue` the ones past their deadline.
	 *
	 * @param string $mode `waiting` (the default) or `overdue`.
	 *
	 * @return JSONResponse The documents.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-the-worklist-shows-what-is-overdue-req-iws-002
	 */
	#[NoAdminRequired]
	public function index(string $mode = 'waiting'): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			// A translatable subject or reason is a language map in the slug search's rows; show its text.
			$display = new TranslatableDisplay(acceptLanguage: $this->request->getHeader('Accept-Language'));
			return $this->listing(mode: $mode, display: $display);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end index()

	/**
	 * The intake list for a mode: the overdue documents, the ones taken back off a record, or the ones waiting for a case.
	 *
	 * @param string              $mode    `overdue`, `detached`, or anything else for the waiting list.
	 * @param TranslatableDisplay $display Shows translatable subjects and reasons as text.
	 *
	 * @return JSONResponse The list.
	 *
	 * @spec openspec/specs/document-intake-inbox/spec.md
	 */
	private function listing(string $mode, TranslatableDisplay $display): JSONResponse {
		if ($mode === 'overdue') {
			return $this->overdueListing(display: $display);
		}

		if ($mode === 'detached') {
			return $this->detachedListing();
		}

		return $this->waitingListing(display: $display);

	}//end listing()

	/**
	 * The documents taken back off a record.
	 *
	 * @return JSONResponse The list.
	 *
	 * @spec openspec/specs/document-intake-inbox/spec.md
	 */
	private function detachedListing(): JSONResponse {
		$detached = $this->handling->intake->listDetached();

		return new JSONResponse(
			data: ['results' => $detached, 'total' => count($detached), 'mode' => 'detached'],
			statusCode: Http::STATUS_OK
		);

	}//end detachedListing()

	/**
	 * The documents waiting for a case, with how far the notification reaches.
	 *
	 * @param TranslatableDisplay $display Shows translatable subjects and reasons as text.
	 *
	 * @return JSONResponse The list.
	 *
	 * @spec openspec/specs/document-intake-inbox/spec.md
	 */
	private function waitingListing(TranslatableDisplay $display): JSONResponse {
		$waiting = $display->rows(rows: $this->handling->intake->listWaiting(), fields: self::TRANSLATABLE);

		return new JSONResponse(
			data: [
				'results' => $waiting,
				'total' => count($waiting),
				'notificationReach' => $this->notificationReach(waiting: $waiting),
			],
			statusCode: Http::STATUS_OK
		);

	}//end waitingListing()

	/**
	 * The overdue documents.
	 *
	 * @param TranslatableDisplay $display Shows translatable subjects and reasons as text.
	 *
	 * @return JSONResponse The list.
	 *
	 * @spec openspec/specs/document-intake-inbox/spec.md
	 */
	private function overdueListing(TranslatableDisplay $display): JSONResponse {
		$overdue = $display->rows(rows: $this->handling->overdue->list(), fields: self::TRANSLATABLE);

		return new JSONResponse(
			data: ['results' => $overdue, 'total' => count($overdue), 'mode' => 'overdue'],
			statusCode: Http::STATUS_OK
		);

	}//end overdueListing()

	/**
	 * Whether the readingFailed notification reaches anybody, said on the inbox.
	 *
	 * Counts the failed readings in the worklist and the people in the group the
	 * rule addresses. A group that does not exist, or a backend that cannot
	 * count, reaches nobody.
	 *
	 * @param array<int, array<string, mixed>> $waiting The waiting documents.
	 *
	 * @return array<string, mixed> The reach, the failure count and the group name.
	 *
	 * @spec openspec/changes/archive/2026-10-09-intake-failure-reaches-someone/tasks.md#task-3.3
	 */
	private function notificationReach(array $waiting): array {
		$failed = 0;
		foreach ($waiting as $document) {
			if (($document['readingState'] ?? null) === 'failed') {
				$failed++;
			}
		}

		$members = 0;
		$group   = $this->groups->get(IntakeNotificationReachInterface::GROUP);
		if ($group !== null) {
			$counted = $group->count();
			if (is_int($counted) === true) {
				$members = $counted;
			}
		}

		$reach = $this->reach->describe(failureCount: $failed, groupMembers: $members);
		$reach['failureCount'] = $failed;
		$reach['group']        = IntakeNotificationReachInterface::GROUP;

		return $reach;

	}//end notificationReach()

	/**
	 * Assign one waiting document to a record.
	 *
	 * The request body names the target: `register`, `schema` and `id`, and
	 * `declaringApp` and `typeReference` for the app that owns the record type,
	 * each a string that defaults to ''. `withAttachments` says whether
	 * everything that arrived with the message goes along; it defaults to
	 * false. A target value that is not a string answers a bare 400, before
	 * the session is checked, as the dispatcher does for a typed argument.
	 *
	 * @param string $uuid The intake document.
	 *
	 * @return Response The assigned document, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	#[NoAdminRequired]
	public function assign(string $uuid): Response {
		$body = $this->assignParameters();
		if ($body === null) {
			return $this->badRequest();
		}

		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			return new JSONResponse(
				data: $this->assignTo(uuid: $uuid, body: $body),
				statusCode: Http::STATUS_OK
			);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end assign()

	/**
	 * The typed target of an assign request, or null when it is malformed.
	 *
	 * @return array<string, mixed>|null The target and `withAttachments`, or null.
	 *
	 * @spec openspec/specs/document-intake-inbox/spec.md
	 */
	private function assignParameters(): ?array {
		return $this->typedRequestParameters(
			spec: [
				'register' => ['string', ''],
				'schema' => ['string', ''],
				'id' => ['string', ''],
				'declaringApp' => ['string', ''],
				'typeReference' => ['string', ''],
				'withAttachments' => ['bool', false],
			]
		);

	}//end assignParameters()

	/**
	 * Assign one document, with its attachments when asked.
	 *
	 * @param string               $uuid The intake document.
	 * @param array<string, mixed> $body The target (register, schema, id, declaringApp, typeReference) and
	 *                                   withAttachments, whether the attachments go along.
	 *
	 * @return array<string, mixed> The assigned document.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function assignTo(string $uuid, array $body): array {
		$withAttachments = $body['withAttachments'];
		$target          = $body;
		unset($target['withAttachments']);
		if ($withAttachments === true) {
			return $this->handling->intake->assignWithAttachments(uuid: $uuid, target: $target);
		}

		return $this->handling->intake->assign(uuid: $uuid, target: $target);

	}//end assignTo()

	/**
	 * Reject one waiting document.
	 *
	 * @param string $uuid The intake document.
	 * @param string $reason Why it does not belong here.
	 *
	 * @return JSONResponse The rejected document, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	#[NoAdminRequired]
	public function reject(string $uuid, string $reason = ''): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$document = $this->handling->intake->reject(uuid: $uuid, reason: $reason);

			return new JSONResponse(data: $document, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end reject()

	/**
	 * Move a waiting document's handling deadline, with a reason.
	 *
	 * @param string $uuid     The intake document.
	 * @param string $deadline The new deadline (Y-m-d).
	 * @param string $reason   Why it moved.
	 *
	 * @return JSONResponse The document, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-intake-worklist-deadline-and-duplicates/specs/intake-worklist-signals/spec.md#requirement-every-waiting-document-has-a-handling-deadline-req-iws-001
	 */
	#[NoAdminRequired]
	public function changeDeadline(string $uuid, string $deadline = '', string $reason = ''): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$document = $this->handling->intake->changeDeadline(uuid: $uuid, deadline: $deadline, reason: $reason);

			return new JSONResponse(data: $document, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end changeDeadline()

	/**
	 * List the documents taken back off a record.
	 *
	 * @return JSONResponse The worklist.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	#[NoAdminRequired]
	public function detached(): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$worklist = $this->handling->intake->listDetached();

			return new JSONResponse(
				data: ['results' => $worklist, 'total' => count($worklist)],
				statusCode: Http::STATUS_OK
			);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end detached()

	/**
	 * Take one document off the record it is filed on.
	 *
	 * @param int $fileId The Nextcloud file id.
	 * @param string $reason Why it does not belong there.
	 * @param string $documentName The document's name, for a file that never had an intake record.
	 *
	 * @return JSONResponse The intake document, now on the worklist.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	#[NoAdminRequired]
	public function detach(int $fileId, string $reason = '', string $documentName = ''): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$document = $this->handling->detachment->detach(
				fileId: $fileId,
				reason: $reason,
				documentName: $documentName
			);

			return new JSONResponse(data: $document, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end detach()

	/**
	 * Record what a clerk did with a party suggestion.
	 *
	 * @param string $sender The sender the suggestion was made for.
	 * @param string $decision One of `accepted`, `edited`, `rejected`.
	 * @param array<string, mixed> $suggested What was proposed.
	 * @param array<string, mixed> $accepted What was filed, empty on a rejection.
	 * @param string $intakeDocument The intake document it was shown on.
	 *
	 * @return JSONResponse The stored correction.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	#[NoAdminRequired]
	public function decideParty(
		string $sender = '',
		string $decision = '',
		array $suggested = [],
		array $accepted = [],
		string $intakeDocument = '',
	): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		if (in_array($decision, ['accepted', 'edited', 'rejected'], true) === false) {
			return $this->error(message: 'A party decision is accepted, edited or rejected.', status: Http::STATUS_BAD_REQUEST);
		}

		try {
			$correction = $this->parties->recordDecision(...compact('sender', 'decision', 'suggested', 'accepted', 'intakeDocument'));

			return new JSONResponse(data: $correction, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end decideParty()

	/**
	 * Accept, correct or dismiss one registry suggestion on an intake document.
	 *
	 * @param string $uuid     The intake document.
	 * @param int    $index    The suggestion's position on the document.
	 * @param string $decision `accepted` or `dismissed`.
	 * @param array  $fields   Corrections to name, address or KvK number before accepting.
	 *
	 * @return JSONResponse The saved intake document.
	 *
	 * @spec openspec/changes/archive/2026-11-28-intake-base-registry-enrichment/specs/intake-registry-enrichment/spec.md#requirement-a-person-accepts-or-dismisses-a-registry-suggestion-req-ibr-004
	 */
	#[NoAdminRequired]
	public function decideRegistry(
		string $uuid,
		int $index = -1,
		string $decision = '',
		array $fields = [],
	): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		if ($this->handling->registry === null) {
			return $this->error(message: 'Registry suggestions are not available.', status: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		try {
			$document = $this->handling->registry->decide(
				uuid: $uuid,
				index: $index,
				decision: $decision,
				fields: $fields
			);

			return new JSONResponse(data: $document, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end decideRegistry()

	/**
	 * An error response with a message and a status.
	 *
	 * @param string $message The error message.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse The error response.
	 */
	private function error(string $message, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $message], statusCode: $status);

	}//end error()

	/**
	 * Store what a consuming app declares about one of its record types.
	 *
	 * @param string $declaringApp The app making the declaration.
	 * @param string $typeReference The record type, in that app's vocabulary.
	 * @param string $routeTo The group inbound documents go to.
	 * @param bool $requiresAcceptance Whether that group has to accept them.
	 *
	 * @return JSONResponse The stored declaration.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `$requiresAcceptance` is a
	 * field of the declaration the consuming app posts, not a mode this code
	 * chose. It is stored on the routing rule and read back from there; it does
	 * not branch this method at all, so there is no second responsibility here
	 * to split off.
	 *
	 * @spec openspec/changes/archive/2026-10-09-inbound-documents-and-the-worklist/specs/inbound-auto-classification/spec.md
	 */
	#[NoAdminRequired]
	public function declareRouting(
		string $declaringApp = '',
		string $typeReference = '',
		string $routeTo = '',
		bool $requiresAcceptance = false,
	): JSONResponse {
		$unauthenticated = $this->requireUser();
		if ($unauthenticated !== null) {
			return $unauthenticated;
		}

		try {
			$declaration = $this->handling->routing->declare(
				declaringApp: $declaringApp,
				typeReference: $typeReference,
				routeTo: $routeTo,
				requiresAcceptance: $requiresAcceptance
			);

			return new JSONResponse(data: $declaration, statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->failure(error: $e);
		}

	}//end declareRouting()

	/**
	 * Refuse an anonymous caller.
	 *
	 * @return JSONResponse|null The refusal, or null when somebody is logged in.
	 *
	 * @spec openspec/changes/archive/2026-11-25-document-intake-inbox/specs/document-intake-inbox/spec.md
	 */
	private function requireUser(): ?JSONResponse {
		if ($this->userSession->getUser() !== null) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'You must be logged in to use the intake inbox.'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);

	}//end requireUser()
}//end class
