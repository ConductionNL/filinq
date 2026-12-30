<?php

/**
 * The signing, intake, publication, anonymisation and settings controllers
 * take their app id from AppIdentity and register under the app's own id.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec exclude test of controller construction, no behaviour of its own
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\AnonymizationController;
use OCA\Filinq\Controller\ContractController;
use OCA\Filinq\Controller\IntakeController;
use OCA\Filinq\Controller\PublicationController;
use OCA\Filinq\Controller\SettingsController;
use OCA\Filinq\Controller\SigningController;
use OCA\Filinq\Controller\SigningFolderController;
use OCA\Filinq\Controller\SubjectErasureController;
use OCA\Filinq\Controller\Support\AnonymizationServices;
use OCA\Filinq\Controller\Support\AppConfiguration;
use OCA\Filinq\Controller\Support\ContractTerms;
use OCA\Filinq\Controller\Support\IntakeHandling;
use OCA\Filinq\Controller\Support\PublicationFlow;
use OCA\Filinq\Controller\Support\SettingsBackends;
use OCA\Filinq\Controller\Support\SigningServices;
use OCA\Filinq\Kernel\AppIdentity;
use OCA\Filinq\Service\Audit\DocumentDownloadLog;
use OCA\Filinq\Service\Review\DocumentReviewService;
use OCP\AppFramework\Controller;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionProperty;
use PHPUnit\Framework\Attributes\DataProvider;

#[CoversClass(AnonymizationController::class)]
#[CoversClass(ContractController::class)]
#[CoversClass(IntakeController::class)]
#[CoversClass(PublicationController::class)]
#[CoversClass(SettingsController::class)]
#[CoversClass(SigningController::class)]
#[CoversClass(SigningFolderController::class)]
#[CoversClass(SubjectErasureController::class)]
#[CoversClass(AnonymizationServices::class)]
#[CoversClass(AppConfiguration::class)]
#[CoversClass(ContractTerms::class)]
#[CoversClass(IntakeHandling::class)]
#[CoversClass(PublicationFlow::class)]
#[CoversClass(SettingsBackends::class)]
#[CoversClass(SigningServices::class)]
#[UsesClass(AppIdentity::class)]
#[UsesClass(DocumentDownloadLog::class)]
#[UsesClass(DocumentReviewService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Controller\PublicationCatalogController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\CurrentCaller::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Controller\PublicationDeliveryController::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Controller\Support\PublishedCopyDelivery::class)]
final class GuardedControllerAppIdTest extends TestCase {

	/**
	 * The controllers that read the app id from AppIdentity.
	 *
	 * @return array<string, array{class-string<Controller>}>
	 */
	public static function controllers(): array {
		$cases = [];
		foreach (['Anonymization', 'Contract', 'Intake', 'Publication', 'PublicationCatalog', 'PublicationDelivery', 'Settings', 'Signing', 'SigningFolder', 'SubjectErasure'] as $name) {
			$cases[$name] = ['OCA\\Filinq\\Controller\\' . $name . 'Controller'];
		}
		return $cases;
	}

	/**
	 *
	 * @param class-string<Controller> $class The controller.
	 */
	#[DataProvider('controllers')]
	public function testRegistersUnderTheAppId(string $class): void {
		$args = [];
		foreach ((new ReflectionClass($class))->getConstructor()->getParameters() as $parameter) {
			$args[] = $this->double($parameter->getType());
		}
		$controller = new $class(...$args);

		$appName = new ReflectionProperty(Controller::class, 'appName');
		$this->assertSame(AppIdentity::APP_ID, $appName->getValue($controller));
		$this->assertSame('filinq', AppIdentity::APP_ID);
	}

	/**
	 * A double for one constructor parameter: a mock of an interface, or a
	 * bundle built from mocks of its own collaborators.
	 *
	 * @param ReflectionNamedType $type The parameter type.
	 *
	 * @return object The double.
	 */
	private function double(ReflectionNamedType $type): object {
		$name = $type->getName();
		$reflection = new ReflectionClass($name);
		if ($reflection->isInterface() === true || $reflection->isAbstract() === true || $name === IRequest::class) {
			return $this->createMock($name);
		}
		$args = [];
		foreach ($reflection->getConstructor()->getParameters() as $parameter) {
			$args[] = $this->createMock($parameter->getType()->getName());
		}
		return $reflection->newInstanceArgs($args);
	}
}
