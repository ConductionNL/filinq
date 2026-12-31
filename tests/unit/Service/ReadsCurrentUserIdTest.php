<?php

/**
 * Unit tests for the session user id read shared by several services.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Controller\SigningFolderController;
use OCA\Filinq\Service\CaseArchiveService;
use OCA\Filinq\Service\DocumentDomainService;
use OCA\Filinq\Service\DocumentMergeService;
use OCA\Filinq\Service\IntakeDetachmentService;
use OCA\Filinq\Service\IntakeService;
use OCA\Filinq\Service\PartySuggestionService;
use OCA\Filinq\Service\ReadsCurrentUserId;
use OCA\Filinq\Service\Support\MergeParts;
use OCA\Filinq\Service\Support\PdfConversions;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Pins what each class reads as the current user id.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
#[CoversTrait(ReadsCurrentUserId::class)]
#[CoversClass(SigningFolderController::class)]
#[CoversClass(CaseArchiveService::class)]
#[CoversClass(DocumentDomainService::class)]
#[CoversClass(DocumentMergeService::class)]
#[CoversClass(IntakeDetachmentService::class)]
#[CoversClass(IntakeService::class)]
#[CoversClass(PartySuggestionService::class)]
#[CoversClass(PdfConversions::class)]
#[CoversClass(MergeParts::class)]
class ReadsCurrentUserIdTest extends TestCase {

	/**
	 * @return array<string, array{0: class-string}>
	 */
	public static function classes(): array {
		$cases = [];
		foreach ([
			\OCA\Filinq\Controller\SigningFolderController::class,
			\OCA\Filinq\Service\CaseArchiveService::class,
			\OCA\Filinq\Service\DocumentDomainService::class,
			\OCA\Filinq\Service\DocumentMergeService::class,
			\OCA\Filinq\Service\IntakeDetachmentService::class,
			\OCA\Filinq\Service\IntakeService::class,
			\OCA\Filinq\Service\PartySuggestionService::class,
		] as $class) {
			$cases[substr(strrchr($class, '\\'), 1)] = [$class];
		}
		return $cases;
	}

	/**
	 * Call the class's currentUserId() with the given session user.
	 *
	 * @param class-string $class The class.
	 * @param IUser|null $user The session user.
	 *
	 * @return mixed
	 */
	private function read(string $class, ?IUser $user): mixed {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$object = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
		(function () use ($session): void {
			$this->userSession = $session;
		})->call($object);
		return (new \ReflectionMethod($class, 'currentUserId'))->invoke($object);
	}

	/**
	 *
	 * @param class-string $class The class.
	 */
	#[DataProvider('classes')]
	public function testReadsTheSessionUserOrNothing(string $class): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ann');

		$this->assertSame('ann', $this->read(class: $class, user: $user));
		$this->assertSame('', $this->read(class: $class, user: null));
	}
}
