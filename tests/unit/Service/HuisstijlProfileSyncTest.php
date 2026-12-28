<?php

/**
 * One managed house style per thematiq token set, filled from the profile.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-templates-house-style-from-thematiq/tasks.md#task-1.2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use ArrayObject;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\HuisstijlProfileMapper;
use OCA\Filinq\Service\HuisstijlProfileSync;
use OCA\Filinq\Service\HuisstijlWriteGate;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Service\ObjectService;
use OCP\App\IAppManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(HuisstijlProfileSync::class)]
#[UsesClass(HuisstijlProfileMapper::class)]
#[UsesClass(HuisstijlWriteGate::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class HuisstijlProfileSyncTest extends TestCase {

	private ContainerInterface&MockObject $container;

	private IAppManager&MockObject $appManager;

	private ObjectService&MockObject $objectService;

	private IUserSession&MockObject $userSession;

	private LoggerInterface&MockObject $logger;

	/**
	 * The users the stub profile service was asked for.
	 *
	 * @var ArrayObject<int, string|null>
	 */
	private ArrayObject $asked;

	protected function setUp(): void {
		parent::setUp();

		$this->container = $this->createMock(ContainerInterface::class);
		$this->appManager = $this->createMock(IAppManager::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->asked = new ArrayObject();
	}//end setUp()

	/**
	 * The documented thematiq profile of one token set.
	 *
	 * @param string $logo The logo URL.
	 *
	 * @return array<string, mixed> The profile.
	 */
	private function profile(string $logo = '/apps/thematiq/document-style/logo?v=1'): array {
		return [
			'tokenSet' => ['id' => 'bergen', 'name' => 'Gemeente Bergen'],
			'organisation' => 'Gemeente Bergen',
			'logo' => ['url' => $logo, 'mime' => 'image/png'],
			'cover' => ['url' => '/apps/thematiq/document-style/cover?v=2', 'mime' => 'image/jpeg'],
			'colours' => ['primary' => '#154273', 'primaryText' => '#ffffff', 'text' => '#000000', 'background' => '#ffffff', 'accent' => null],
			'fonts' => [
				'heading' => ['family' => 'Fira Sans', 'url' => '/apps/thematiq/font/3'],
				'body' => ['family' => 'Noto Serif', 'url' => null],
			],
			'footer' => [
				'lines' => ['Gemeente Bergen', 'Postbus 175, 1860 AD Bergen'],
				'accessibilityUrl' => 'https://bergen.nl/toegankelijkheid',
				'privacyUrl' => '',
			],
			'warnings' => [],
		];
	}//end profile()

	/**
	 * A sync whose thematiq answers with the given profile.
	 *
	 * @param array<string, mixed>|null $profile The profile; null when thematiq is not enabled.
	 * @param IURLGenerator|null        $urls    The server's URL generator; null when the container has none.
	 *
	 * @return HuisstijlProfileSync The sync.
	 */
	private function sync(?array $profile, ?IURLGenerator $urls=null): HuisstijlProfileSync {
		$this->appManager->method('isEnabledForUser')->with('thematiq')->willReturn($profile !== null);

		$service = new class($profile, $this->asked) {
			/**
			 * @param array<string, mixed>|null $profile
			 * @param ArrayObject<int, string|null> $asked
			 */
			public function __construct(private ?array $profile, private ArrayObject $asked) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function forUser(?string $uid): array {
				$this->asked[] = $uid;

				return ($this->profile ?? []);
			}
		};
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($service, $urls) {
				if ($id === HuisstijlProfileSync::PROFILE_SERVICE) {
					return $service;
				}

				if ($id === IURLGenerator::class && $urls !== null) {
					return $urls;
				}

				throw new RuntimeException('unexpected ' . $id);
			}
		);

		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objectService);

		return new HuisstijlProfileSync(
			$this->container,
			$this->appManager,
			$resolver,
			new HuisstijlProfileMapper(),
			new HuisstijlWriteGate(),
			$this->userSession,
			$this->logger
		);
	}//end sync()

	public function testWithoutThematiqNothingIsReadOrWritten(): void {
		$sync = $this->sync(null);

		$this->container->expects($this->never())->method('get');
		$this->objectService->expects($this->never())->method('searchObjectsBySlug');
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertNull($sync->syncFor('clerk'));
	}//end testWithoutThematiqNothingIsReadOrWritten()

	public function testAMissingProfileServiceMeansNoHouseStyle(): void {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->container->method('get')->willThrowException(new RuntimeException('no such service'));
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->expects($this->never())->method('resolve');

		$sync = new HuisstijlProfileSync($this->container, $this->appManager, $resolver, new HuisstijlProfileMapper(), new HuisstijlWriteGate(), $this->userSession, $this->logger);

		$this->assertNull($sync->syncFor('clerk'));
	}//end testAMissingProfileServiceMeansNoHouseStyle()

	public function testTheFirstUseCreatesOneManagedHouseStyleThroughTheOpenGate(): void {
		$sync = $this->sync($this->profile());
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);

		$gateWasOpen = null;
		$written = null;
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (...$args) use (&$gateWasOpen, &$written) {
				$gateWasOpen = (new HuisstijlWriteGate())->isOpen();
				$written = [
					'object' => $args[0],
					'register' => $args[1]->target->register,
					'schema' => $args[1]->target->schema,
					'uuid' => $args[1]->uuid,
					'_rbac' => $args[2],
					'_multitenancy' => $args[3],
				];

				return $args[0] + ['@self' => ['id' => 'hs-1']];
			}
		);

		$result = $sync->syncFor('clerk-bergen');

		$this->assertTrue($gateWasOpen);
		$this->assertFalse((new HuisstijlWriteGate())->isOpen());
		$this->assertSame('filinq', $written['register']);
		$this->assertSame('huisstijl', $written['schema']);
		$this->assertNull($written['uuid']);
		$this->assertFalse($written['_rbac']);
		$this->assertFalse($written['_multitenancy']);
		$this->assertSame('thematiq', $written['object']['managedBy']);
		$this->assertSame('bergen', $written['object']['tokenSetId']);
		$this->assertSame(['clerk-bergen'], $this->asked->getArrayCopy());
		$this->assertSame('hs-1', $result['@self']['id']);
		$this->assertSame('Gemeente Bergen', $result['name']);
	}//end testTheFirstUseCreatesOneManagedHouseStyleThroughTheOpenGate()

	/**
	 * A server-relative logo is stored at an absolute address; an absolute cover is left as it is.
	 *
	 * @return void
	 */
	public function testTheLogoAndCoverAreStoredAtAnAbsoluteAddress(): void {
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(
			static fn (string $url): string => 'https://cloud.example.nl' . $url
		);
		$profile = $this->profile();
		$profile['cover']['url'] = 'https://cdn.example.nl/cover.jpg';
		$sync = $this->sync(profile: $profile, urls: $urls);
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);
		$written = null;
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (...$args) use (&$written) {
				$written = $args[0];

				return $args[0];
			}
		);

		$sync->syncFor(uid: 'clerk-bergen');

		$this->assertSame(expected: 'https://cloud.example.nl/apps/thematiq/document-style/logo?v=1', actual: $written['logo']);
		$this->assertSame(expected: 'https://cdn.example.nl/cover.jpg', actual: $written['coverImage']);
		$this->assertStringContainsString(
			needle: '<img src="https://cloud.example.nl/apps/thematiq/document-style/logo?v=1"',
			haystack: $written['headerHtml']
		);
	}//end testTheLogoAndCoverAreStoredAtAnAbsoluteAddress()

	public function testAnUnchangedProfileWritesNothing(): void {
		$sync = $this->sync($this->profile());
		$stored = (new HuisstijlProfileMapper())->mapProfile($this->profile()) + ['@self' => ['id' => 'hs-1']];

		$this->objectService->expects($this->once())->method('searchObjectsBySlug')
			->with('filinq', 'huisstijl', ['managedBy' => 'thematiq', 'tokenSetId' => 'bergen'], false, false)
			->willReturn([$stored]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertSame($stored, $sync->syncFor('clerk'));
	}//end testAnUnchangedProfileWritesNothing()

	public function testAChangedProfileUpdatesTheStoredHouseStyle(): void {
		$sync = $this->sync($this->profile('/apps/thematiq/document-style/logo?v=9'));
		$old = (new HuisstijlProfileMapper())->mapProfile($this->profile()) + ['@self' => ['id' => 'hs-1']];

		$this->objectService->method('searchObjectsBySlug')->willReturn([$old]);
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (...$args) {
				$this->assertSame('hs-1', $args[1]->uuid);
				$this->assertSame('/apps/thematiq/document-style/logo?v=9', $args[0]['logo']);

				return null;
			}
		);

		$result = $sync->syncFor('clerk');

		// Nothing usable came back from the save: the mapped values stand in.
		$this->assertSame('/apps/thematiq/document-style/logo?v=9', $result['logo']);
	}//end testAChangedProfileUpdatesTheStoredHouseStyle()

	public function testAHandMadeRowWithTheSameTokenSetIsNotTakenOver(): void {
		$sync = $this->sync($this->profile());
		$this->objectService->method('searchObjectsBySlug')->willReturn([['name' => 'Eigen', 'tokenSetId' => 'bergen', 'id' => 'own-1']]);
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (...$args) {
				$this->assertNull($args[1]->uuid);

				return [];
			}
		);

		$this->assertSame('thematiq', $sync->syncFor('clerk')['managedBy']);
	}//end testAHandMadeRowWithTheSameTokenSetIsNotTakenOver()

	public function testWithoutANamedUserTheSignedInUserIsAsked(): void {
		$sync = $this->sync($this->profile());
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('clerk-uitgeest');
		$this->userSession->method('getUser')->willReturn($user);
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);
		$this->objectService->method('saveObject')->willReturn([]);

		$sync->syncFor(null);

		$this->assertSame(['clerk-uitgeest'], $this->asked->getArrayCopy());
	}//end testWithoutANamedUserTheSignedInUserIsAsked()

	public function testWithoutAnyUserTheInstanceDefaultIsAsked(): void {
		$sync = $this->sync($this->profile());
		$this->userSession->method('getUser')->willReturn(null);
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);
		$this->objectService->method('saveObject')->willReturn([]);

		$sync->syncFor(null);

		$this->assertSame([null], $this->asked->getArrayCopy());
	}//end testWithoutAnyUserTheInstanceDefaultIsAsked()

	public function testAProfileWithoutATokenSetIsIgnored(): void {
		$profile = $this->profile();
		unset($profile['tokenSet']);
		$sync = $this->sync($profile);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertNull($sync->syncFor('clerk'));
	}//end testAProfileWithoutATokenSetIsIgnored()

	public function testAFailingWriteIsLoggedAndLeavesNoHouseStyle(): void {
		$sync = $this->sync($this->profile());
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);
		$this->objectService->method('saveObject')->willThrowException(new RuntimeException('register down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('register down'), ['uid' => 'clerk']);

		$this->assertNull($sync->syncFor('clerk'));
		$this->assertFalse((new HuisstijlWriteGate())->isOpen());
	}//end testAFailingWriteIsLoggedAndLeavesNoHouseStyle()

	/**
	 * A sync over a container answering from a map, with thematiq enabled.
	 *
	 * @param array<string, mixed> $services Service id => what the container answers.
	 *
	 * @return HuisstijlProfileSync The sync.
	 */
	private function syncOver(array $services): HuisstijlProfileSync {
		$this->appManager->method('isEnabledForUser')->willReturn(true);
		$this->container->method('get')->willReturnCallback(
			static function (string $id) use ($services) {
				if (array_key_exists($id, $services) === true) {
					return $services[$id];
				}

				throw new RuntimeException('unexpected ' . $id);
			}
		);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($this->objectService);

		return new HuisstijlProfileSync($this->container, $this->appManager, $resolver, new HuisstijlProfileMapper(), new HuisstijlWriteGate(), $this->userSession, $this->logger);
	}//end syncOver()

	public function testAServiceThatCannotReadAProfileMeansNoHouseStyle(): void {
		$this->objectService->expects($this->never())->method('searchObjectsBySlug');

		$this->assertNull($this->syncOver([HuisstijlProfileSync::PROFILE_SERVICE => new \stdClass()])->syncFor('clerk'));
	}//end testAServiceThatCannotReadAProfileMeansNoHouseStyle()

	public function testAProfileThatIsNoMapMeansNoHouseStyle(): void {
		$service = new class () {
			/**
			 * @return string
			 */
			public function forUser(?string $uid): string {
				return 'not a profile';
			}
		};
		$this->objectService->expects($this->never())->method('searchObjectsBySlug');

		$this->assertNull($this->syncOver([HuisstijlProfileSync::PROFILE_SERVICE => $service])->syncFor('clerk'));
	}//end testAProfileThatIsNoMapMeansNoHouseStyle()

	/**
	 * A profile service answering the documented profile, with one change.
	 *
	 * @param array<string, mixed> $profile The profile.
	 *
	 * @return object The service.
	 */
	private function profileServiceOf(array $profile): object {
		return new class ($profile) {
			/**
			 * @param array<string, mixed> $profile
			 */
			public function __construct(private array $profile) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function forUser(?string $uid): array {
				return $this->profile;
			}
		};
	}//end profileServiceOf()

	public function testAUrlGeneratorThatIsNoneLeavesAddressesAsTheyAre(): void {
		$sync = $this->syncOver([HuisstijlProfileSync::PROFILE_SERVICE => $this->profileServiceOf($this->profile()), IURLGenerator::class => new \stdClass()]);
		$this->objectService->method('searchObjectsBySlug')->willReturn(3);
		$written = null;
		$this->objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			static function (...$args) use (&$written) {
				$written = $args;

				return $args[0];
			}
		);

		$sync->syncFor('clerk');

		$this->assertSame('/apps/thematiq/document-style/logo?v=1', $written[0]['logo']);
		$this->assertNull($written[1]->uuid, 'a search answering a count finds no stored row: a new one is created');
	}//end testAUrlGeneratorThatIsNoneLeavesAddressesAsTheyAre()

	public function testAProfileWithoutALogoKeepsTheCoverAbsolute(): void {
		$urls = $this->createMock(originalClassName: IURLGenerator::class);
		$urls->method('getAbsoluteURL')->willReturnCallback(static fn (string $url): string => 'https://cloud.example.nl' . $url);
		$profile = $this->profile();
		$profile['logo'] = null;
		$sync = $this->syncOver([HuisstijlProfileSync::PROFILE_SERVICE => $this->profileServiceOf($profile), IURLGenerator::class => $urls]);
		$this->objectService->method('searchObjectsBySlug')->willReturn([]);
		$written = null;
		$this->objectService->method('saveObject')->willReturnCallback(
			static function (...$args) use (&$written) {
				$written = $args[0];

				return $args[0];
			}
		);

		$sync->syncFor('clerk');

		$this->assertSame('https://cloud.example.nl/apps/thematiq/document-style/cover?v=2', $written['coverImage']);
	}//end testAProfileWithoutALogoKeepsTheCoverAbsolute()

	public function testStoredRowsAreReadFromEntitiesAndOddRowsSkipped(): void {
		$stored = (new HuisstijlProfileMapper())->mapProfile($this->profile()) + ['@self' => ['id' => 'hs-1']];
		$entity = new class ($stored) {
			/**
			 * @param array<string, mixed> $data
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
		$serialisable = new class () implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['name' => 'Eigen'];
			}
		};
		$sync = $this->syncOver([HuisstijlProfileSync::PROFILE_SERVICE => $this->profileServiceOf($this->profile())]);
		$this->objectService->method('searchObjectsBySlug')->willReturn(['scalar', new \stdClass(), $serialisable, $entity]);
		$this->objectService->expects($this->never())->method('saveObject');

		$this->assertSame($stored, $sync->syncFor('clerk'));
	}//end testStoredRowsAreReadFromEntitiesAndOddRowsSkipped()
}//end class
