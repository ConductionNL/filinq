<?php

/**
 * Unit tests for OfficeTemplateReading
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use OCA\Filinq\Kernel\Contracts\TemplateServiceInterface;
use OCA\Filinq\Service\DataResolverService;
use OCA\Filinq\Service\OfficeTemplate\OfficeSourceStore;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateReading;
use OCA\Filinq\Service\OfficeTemplate\OfficeTemplateRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The reading bundle exposes exactly what it was built with.
 */
#[CoversClass(OfficeTemplateReading::class)]
class OfficeTemplateReadingTest extends TestCase {

	/**
	 * Every collaborator is readable as given.
	 *
	 * @return void
	 */
	public function testTheBundleExposesItsCollaborators(): void {
		$templates = $this->createMock(TemplateServiceInterface::class);
		$renderer = $this->createMock(OfficeTemplateRenderer::class);
		$store = $this->createMock(OfficeSourceStore::class);
		$data = $this->createMock(DataResolverService::class);

		$reading = new OfficeTemplateReading($templates, $renderer, $store, $data);

		$this->assertSame([$templates, $renderer, $store, $data], [$reading->templates, $reading->renderer, $reading->store, $reading->data]);
	}//end testTheBundleExposesItsCollaborators()
}//end class
