<?php

/**
 * Unit tests for TemplateEnginesController
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-template-engine-renders-through-a-vendor/tasks.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Controller;

use OCA\Filinq\Controller\TemplateEnginesController;
use OCA\Filinq\Service\Vendor\VendorRenderSources;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * GET /api/templates/engines answers filinq and one engine per active vendor source.
 */
#[CoversClass(TemplateEnginesController::class)]
#[UsesClass(\OCA\Filinq\Service\Vendor\RenderEngine::class)]
class TemplateEnginesControllerTest extends TestCase {

	/**
	 * The controller over the given sources.
	 *
	 * @param list<array{id: string, slug: string, name: string}> $sources The active sources.
	 * @param bool                                                $user    Whether a user is signed in.
	 *
	 * @return TemplateEnginesController The controller.
	 */
	private function controller(array $sources, bool $user = true): TemplateEnginesController {
		$vendor = $this->createMock(originalClassName: VendorRenderSources::class);
		$vendor->method('active')->willReturn($sources);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$signedIn = null;
		if ($user === true) {
			$signedIn = $this->createMock(originalClassName: IUser::class);
		}

		$session->method('getUser')->willReturn($signedIn);

		return new TemplateEnginesController(request: $this->createMock(originalClassName: IRequest::class), sources: $vendor, userSession: $session);

	}//end controller()

	/**
	 * Without integriq only filinq is offered.
	 *
	 * @return void
	 */
	public function testWithoutIntegriqOnlyFilinqIsOffered(): void {
		$response = $this->controller(sources: [])->index();

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => [['id' => 'filinq', 'name' => 'Filinq', 'type' => 'filinq']]], actual: $response->getData());

	}//end testWithoutIntegriqOnlyFilinqIsOffered()

	/**
	 * Each active vendor source is one `vendor:<slug>` engine with its display name.
	 *
	 * @return void
	 */
	public function testEachActiveSourceIsAnEngine(): void {
		$response = $this->controller(sources: [['id' => 'src-1', 'slug' => 'smartdocuments', 'name' => 'SmartDocuments']])->index();

		$this->assertSame(
			expected: [
				['id' => 'filinq', 'name' => 'Filinq', 'type' => 'filinq'],
				['id' => 'vendor:smartdocuments', 'name' => 'SmartDocuments', 'type' => 'vendor'],
			],
			actual: $response->getData()['results']
		);

	}//end testEachActiveSourceIsAnEngine()

	/**
	 * Any signed-in user may read the list; without a user it is 401.
	 *
	 * @return void
	 */
	public function testASignedInUserIsNeeded(): void {
		$this->assertSame(expected: 401, actual: $this->controller(sources: [], user: false)->index()->getStatus());
		$attributes = (new ReflectionMethod(TemplateEnginesController::class, 'index'))->getAttributes(NoAdminRequired::class);
		$this->assertNotSame(expected: [], actual: $attributes);

	}//end testASignedInUserIsNeeded()

	/**
	 * The route is declared before the template id route, so `engines` is never read as an id.
	 *
	 * @return void
	 */
	public function testTheRouteComesBeforeTheTemplateIdRoute(): void {
		$routes = (string) file_get_contents(__DIR__ . '/../../../appinfo/routes.php');
		$engines = strpos($routes, "'templateEngines#index', 'url' => 'api/templates/engines', 'verb' => 'GET'");
		$byId    = strpos($routes, "'templates#show', 'url' => 'api/templates/{id}'");

		$this->assertIsInt(actual: $engines);
		$this->assertIsInt(actual: $byId);
		$this->assertLessThan(expected: $byId, actual: $engines);

	}//end testTheRouteComesBeforeTheTemplateIdRoute()
}//end class
