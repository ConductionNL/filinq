<?php

/**
 * Unit tests for OpenRegisterServiceLocator's reflective reads of an OpenRegister FileService.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterServiceLocator;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Residual entities and the last verification, from a FileService that may or may not offer them.
 */
#[CoversClass(OpenRegisterServiceLocator::class)]
class OpenRegisterServiceLocatorTest extends TestCase {

	/**
	 * The locator under test.
	 *
	 * @return OpenRegisterServiceLocator The locator.
	 */
	private function locator(): OpenRegisterServiceLocator {
		return new OpenRegisterServiceLocator($this->createMock(IAppManager::class), $this->createMock(ContainerInterface::class));
	}//end locator()

	/**
	 * A FileService with the best-effort API answers its residual entities; one without answers none.
	 *
	 * @return void
	 */
	public function testResidualEntitiesComeFromAFileServiceThatHasThem(): void {
		$fileService = new class {
			/**
			 * @return array<int, array<string, string>> The residuals.
			 */
			public function getLastResidualEntities(): array {
				return [['type' => 'PERSON', 'text' => 'Jansen']];
			}
		};

		$this->assertSame([['type' => 'PERSON', 'text' => 'Jansen']], $this->locator()->lastResidualEntities(fileService: $fileService));
		$this->assertSame([], $this->locator()->lastResidualEntities(fileService: new \stdClass()));
	}//end testResidualEntitiesComeFromAFileServiceThatHasThem()

	/**
	 * A verification that is not an array is no verification.
	 *
	 * @return void
	 */
	public function testAVerificationThatIsNotAnArrayIsNone(): void {
		$fileService = new class {
			/**
			 * @var mixed What the verifier answers.
			 */
			public mixed $answer = 'verified';

			/**
			 * @return mixed The last verification.
			 */
			public function getLastVerification(): mixed {
				return $this->answer;
			}
		};

		$this->assertNull($this->locator()->lastVerification(fileService: $fileService));
		$this->assertNull($this->locator()->lastVerification(fileService: 'not an object'));

		$fileService->answer = ['verdict' => 'clean'];
		$this->assertSame(['verdict' => 'clean'], $this->locator()->lastVerification(fileService: $fileService));
	}//end testAVerificationThatIsNotAnArrayIsNone()
}//end class
