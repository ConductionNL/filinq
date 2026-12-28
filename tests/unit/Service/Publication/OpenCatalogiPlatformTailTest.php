<?php

/**
 * OpenCatalogiPlatform: the schema question failing closed, and attach/read refusals.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Publication
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-24-diwoo-documentsoort-to-opencatalogi/tasks.md#task-2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Publication;

use OCA\Filinq\Service\Publication\OpenCatalogiPlatform;
use OCP\App\IAppManager;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(OpenCatalogiPlatform::class)]
class OpenCatalogiPlatformTailTest extends TestCase {

	/**
	 * The platform with OpenCatalogi installed over the given services.
	 *
	 * @param callable $get The container's get.
	 * @param IRootFolder|null $root The root folder.
	 *
	 * @return OpenCatalogiPlatform The platform.
	 */
	private function platform(callable $get, ?IRootFolder $root = null): OpenCatalogiPlatform {
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturn(true);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback($get);

		return new OpenCatalogiPlatform(appManager: $apps, container: $container, rootFolder: $root ?? $this->createMock(IRootFolder::class));

	}//end platform()

	/**
	 * No field name, an unreadable register, and a register without the schema all answer no.
	 *
	 * @return void
	 */
	public function testTheSchemaQuestionFailsClosed(): void {
		$unreadable = $this->platform(static fn (string $id) => throw new RuntimeException('no mapper'));
		$this->assertFalse($unreadable->publicationDeclares(''));
		$this->assertFalse($unreadable->publicationDeclares('documentsoort'));

		$register = new class () {
			/**
			 * The register's schema ids.
			 *
			 * @return array<int, int> The ids.
			 */
			public function getSchemas(): array {
				return [3];
			}
		};
		$registers = new class ($register) {
			/**
			 * Constructor.
			 *
			 * @param object $register The register found.
			 */
			public function __construct(private readonly object $register) {
			}

			/**
			 * Find the register.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return object The register.
			 */
			public function find(mixed ...$args): object {
				return $this->register;
			}
		};
		$schemas = new class () {
			/**
			 * No such schema.
			 *
			 * @param mixed ...$args Ignored.
			 *
			 * @return null Nothing.
			 */
			public function findBySlugInIds(mixed ...$args): mixed {
				return null;
			}
		};
		$noSchema = $this->platform(static fn (string $id) => str_ends_with($id, 'RegisterMapper') ? $registers : $schemas);
		$this->assertFalse($noSchema->publicationDeclares('documentsoort'));

	}//end testTheSchemaQuestionFailsClosed()

	/**
	 * An attach OpenRegister refuses names the cause.
	 *
	 * @return void
	 */
	public function testAFailedAttachIsReported(): void {
		$platform = $this->platform(static fn (string $id) => throw new RuntimeException('FileService gone'));

		try {
			$platform->attach('pub-1', 'besluit.pdf', '%PDF');
			$this->fail('A failed attach was not reported.');
		} catch (RuntimeException $e) {
			$this->assertSame('The redacted copy could not be attached to the publication: FileService gone', $e->getMessage());
			$this->assertNotNull($e->getPrevious());
		}

	}//end testAFailedAttachIsReported()

	/**
	 * A copy the actor cannot find, or that is a folder, is a 404.
	 *
	 * @return void
	 */
	public function testACopyThatIsNotAFileCannotBeRead(): void {
		$userFolder = $this->createMock(Folder::class);
		$userFolder->expects($this->once())->method('getById')->with(17)->willReturn([$this->createMock(Folder::class)]);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($userFolder);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionCode(404);
		$this->expectExceptionMessage('The redacted copy 17 cannot be read');
		$this->platform(static fn (string $id) => null, $root)->readCopy('17', 'alice');

	}//end testACopyThatIsNotAFileCannotBeRead()
}//end class
