<?php

/**
 * The anonymise endpoint refuses a file whose skip-marked relations still have an open consent
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AnonymizationController;
use OCA\Filinq\Controller\Support\AnonymizationServices;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCA\Filinq\Service\ConsentCrudService;
use OCA\Filinq\Service\ConsentService;
use OCA\Filinq\Service\FileListingService;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCA\Filinq\Service\SkipRelationConsentClassifier;
use OCA\Filinq\Service\SkipRelationConsentGate;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Drives the anonymise endpoint with the real consent gate and classifier over stubbed reads.
 *
 * A refused call must not reach the anonymisation service at all, so no file is
 * read, redacted or written. A call whose consents do not block goes on as before.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Controller\AnonymizationController
 * @covers \OCA\Filinq\Service\AnonymizeRequestService
 * @covers \OCA\Filinq\Service\SkipRelationConsentGate
 * @covers \OCA\Filinq\Service\SkipRelationConsentClassifier
 * @uses   \OCA\Filinq\Controller\Support\AnonymizationServices
 * @uses   \OCA\Filinq\Controller\Support\OutputFormatChoice
 * @uses   \OCA\Filinq\Controller\Support\SanitizeChoice
 * @uses   \OCA\Filinq\Kernel\AnonymizeCall
 * @uses   \OCA\Filinq\Service\AnonymizeOptions
 * @uses   \OCA\Filinq\Service\AnonymizeRequestRules
 * @uses   \OCA\Filinq\Service\AnonymizeRequestValidator
 * @uses   \OCA\Filinq\Service\Conversion\SubfolderPlacement
 * @uses   \OCA\Filinq\Service\Support\AnonymizeRefusals
 * @uses   \OCA\Filinq\Service\UnredactedEntitiesValidator
 *
 * @psalm-suppress PropertyNotSetInConstructor
 *
 * @spec openspec/specs/anonymization/spec.md#requirement-the-anonymise-endpoint-must-reject-calls-when-any-skip-marked-relation-has-a-blocking-consent-record
 */
class AnonymizationControllerSkipConsentTest extends TestCase {

	/**
	 * The anonymisation service; every file mutation goes through it.
	 *
	 * @var AnonymizationService&MockObject
	 */
	private AnonymizationService&MockObject $anonymization;

	/**
	 * Set up the anonymisation service mock.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->anonymization = $this->createMock(type: AnonymizationService::class);

	}//end setUp()

	/**
	 * A skip-marked relation whose consent is pending inside its window is a 422, and nothing is anonymised.
	 *
	 * @return void
	 */
	public function testAPendingConsentInsideItsWindowIsRefusedBeforeAnythingChanges(): void {
		$this->anonymization->expects($this->never())->method('absoluteProhibitionViolations');
		$this->anonymization->expects($this->never())->method('anonymizeDocument');

		$response = $this->controller(
			consents: [['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2099-01-06T12:00:00+00:00']]
		)->anonymize(fileId: 7);

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$data = $response->getData();
		$this->assertArrayHasKey(key: 'error', array: $data);
		$this->assertSame(expected: ['c-1'], actual: array_column(array: $data['blockingConsents'], column_key: 'consentId'));
		$this->assertSame(expected: SkipRelationConsentClassifier::WINDOW_OPEN, actual: $data['blockingConsents'][0]['reason']);

	}//end testAPendingConsentInsideItsWindowIsRefusedBeforeAnythingChanges()

	/**
	 * An objection waiting for its decision is a 422 with the under-review reason, and nothing is anonymised.
	 *
	 * @return void
	 */
	public function testAnObjectionUnderReviewIsRefusedBeforeAnythingChanges(): void {
		$this->anonymization->expects($this->never())->method('anonymizeDocument');

		$response = $this->controller(
			consents: [['id' => 'c-2', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'objection_received', 'publicationDecision' => 'pending']]
		)->anonymize(fileId: 7);

		$this->assertSame(expected: 422, actual: $response->getStatus());
		$this->assertSame(expected: SkipRelationConsentClassifier::UNDER_REVIEW, actual: $response->getData()['blockingConsents'][0]['reason']);

	}//end testAnObjectionUnderReviewIsRefusedBeforeAnythingChanges()

	/**
	 * A consent whose window has passed does not block: the call reaches the anonymisation service.
	 *
	 * @return void
	 */
	public function testAConsentPastItsWindowLetsTheCallGoOn(): void {
		$this->anonymization->method('absoluteProhibitionViolations')->willReturn([]);
		$this->anonymization->expects($this->once())->method('anonymizeDocument')->willReturn(['fileId' => 7]);

		$response = $this->controller(
			consents: [['id' => 'c-3', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2001-01-06T12:00:00+00:00']]
		)->anonymize(fileId: 7);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertArrayNotHasKey(key: 'blockingConsents', array: $response->getData());

	}//end testAConsentPastItsWindowLetsTheCallGoOn()

	/**
	 * A file with no skip-marked relation is answered exactly as before: the service's result, no new field.
	 *
	 * @return void
	 */
	public function testAFileWithNoSkippedRelationIsAnsweredWithTheServiceResultAsItIs(): void {
		$result = ['replacementCount' => 2, 'anonymizedFileId' => 'f-9', 'warnings' => []];
		$this->anonymization->method('absoluteProhibitionViolations')->willReturn([]);
		$this->anonymization->expects($this->once())->method('anonymizeDocument')->willReturn($result);

		$response = $this->controller(consents: [], everyRelationIn: true)->anonymize(fileId: 7);

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: $result, actual: $response->getData());

	}//end testAFileWithNoSkippedRelationIsAnsweredWithTheServiceResultAsItIs()

	/**
	 * A refused call and a call that goes on both only read the consents: none is created or changed.
	 *
	 * @return void
	 */
	public function testNeitherARefusedNorAnAllowedCallWritesTheConsentRegister(): void {
		$this->anonymization->method('absoluteProhibitionViolations')->willReturn([]);
		$this->anonymization->method('anonymizeDocument')->willReturn(['fileId' => 7]);

		$blocking = [['id' => 'c-1', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2099-01-06T12:00:00+00:00']];
		$passing = [['id' => 'c-3', 'entityText' => 'Anneke Jansen', 'consentStatus' => 'pending', 'objectionDeadline' => '2001-01-06T12:00:00+00:00']];

		foreach ([[$blocking, 422], [$passing, 200]] as [$consents, $status]) {
			$store = $this->createMock(type: ConsentService::class);
			$crud = $this->createMock(type: ConsentCrudService::class);
			foreach (['createConsentRequest', 'validateAndUpdateConsent', 'updateConsentStatus'] as $write) {
				$store->expects($this->never())->method($write);
			}

			foreach (['createFromRequest', 'updateConsentStatus'] as $write) {
				$crud->expects($this->never())->method($write);
			}

			$response = $this->controller(consents: $consents, store: $store, crud: $crud)->anonymize(fileId: 7);
			$this->assertSame(expected: $status, actual: $response->getStatus());
		}

	}//end testNeitherARefusedNorAnAllowedCallWritesTheConsentRegister()

	/**
	 * The controller over the real request service, consent gate and classifier.
	 *
	 * The file has one detected relation (`Anneke Jansen`) that is not in the
	 * anonymise set, so it is skip-marked; its consent records are the given ones.
	 *
	 * @param list<array<string, mixed>> $consents       The file's consent records.
	 * @param bool                       $everyRelationIn Whether the relation is in the anonymise set, so none is skip-marked.
	 * @param ConsentService|null        $store           The consent store to read through; a plain stub when null.
	 * @param ConsentCrudService|null    $crud            The consent register service; a plain stub when null.
	 *
	 * @return AnonymizationController
	 */
	private function controller(
		array $consents,
		bool $everyRelationIn=false,
		?ConsentService $store=null,
		?ConsentCrudService $crud=null
	): AnonymizationController {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$logger = $this->createMock(type: LoggerInterface::class);

		$request = $this->createMock(type: IRequest::class);
		$request->method('getParams')->willReturn(['entities' => [['text' => 'Utrecht', 'type' => 'LOCATION']]]);

		$user = $this->createMock(type: IUser::class);
		$user->method('getUID')->willReturn('operator');
		$session = $this->createMock(type: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$folder = $this->createMock(type: Folder::class);
		$folder->method('getById')->willReturn([$this->createMock(type: File::class)]);
		$root = $this->createMock(type: IRootFolder::class);
		$root->method('getUserFolder')->willReturn($folder);

		$requestService = new AnonymizeRequestService(
			logger: $logger,
			anonymizationService: $this->anonymization,
			l10n: $l10n,
			rootFolder: $root,
			userSession: $session,
			skipConsents: $this->gate(consents: $consents, logger: $logger, everyRelationIn: $everyRelationIn, store: $store, crud: $crud)
		);

		return new AnonymizationController(
			services: new AnonymizationServices(anonymization: $this->anonymization, files: $this->createMock(type: FileListingService::class)),
			request: $request,
			logger: $logger,
			l10n: $l10n,
			appConfig: $this->createMock(type: IAppConfig::class),
			anonymizeRequest: $requestService
		);

	}//end controller()

	/**
	 * The real consent gate over a stubbed relation mapper and consent store.
	 *
	 * @param list<array<string, mixed>> $consents       The file's consent records.
	 * @param LoggerInterface            $logger         The logger.
	 * @param bool                       $everyRelationIn Whether the relation is in the anonymise set.
	 * @param ConsentService|null        $store          The consent store; a plain stub when null.
	 * @param ConsentCrudService|null    $crud           The consent register service; a plain stub when null.
	 *
	 * @return SkipRelationConsentGate
	 */
	private function gate(
		array $consents,
		LoggerInterface $logger,
		bool $everyRelationIn=false,
		?ConsentService $store=null,
		?ConsentCrudService $crud=null
	): SkipRelationConsentGate {
		$mapper = new class($everyRelationIn) {
			/**
			 * Remember whether the relation is in the anonymise set.
			 *
			 * @param bool $inSet Whether the relation is in the anonymise set.
			 */
			public function __construct(private readonly bool $inSet) {

			}//end __construct()

			/**
			 * The relations detected in the file.
			 *
			 * @param int $fileId The file id.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findEntitiesForFile(int $fileId): array {
				return [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']];
			}

			/**
			 * The relations in the anonymise set: none unless told otherwise, so relation 1 is skip-marked.
			 *
			 * @param int $fileId The file id.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findEntitiesForAnonymization(int $fileId): array {
				if ($this->inSet === true) {
					return [['relation_id' => 1, 'entity_value' => 'Anneke Jansen']];
				}

				return [];
			}
		};
		$locator = $this->createMock(type: OpenRegisterServiceLocator::class);
		$locator->method('get')->willReturn($mapper);
		$locator->method('entityRelationReads')->willReturn($mapper);
		$crud ??= $this->createMock(type: ConsentCrudService::class);
		$crud->method('getConsentConfig')->willReturn(['register' => 'consent', 'schema' => 'publicationConsent']);
		$store ??= $this->createMock(type: ConsentService::class);
		$store->method('getConsentsByDocument')->willReturn($consents);

		return new SkipRelationConsentGate(locator: $locator, consentConfig: $crud, consents: $store, logger: $logger);

	}//end gate()
}//end class
