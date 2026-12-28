<?php

/**
 * Unit tests for the OfficeSourceTools collaborator bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\OfficeTemplate
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\OfficeTemplate;

use OCA\Filinq\Service\Conversion\LibreOfficeHeadlessBackend;
use OCA\Filinq\Service\OfficeTemplate\MergeTagClassifier;
use OCA\Filinq\Service\OfficeTemplate\MergeTagReader;
use OCA\Filinq\Service\OfficeTemplate\OfficeSourceGuard;
use OCA\Filinq\Service\OfficeTemplate\OfficeSourceStore;
use OCA\Filinq\Service\OfficeTemplate\OfficeSourceTools;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands out exactly the collaborators it was built with.
 */
#[CoversClass(OfficeSourceTools::class)]
class OfficeSourceToolsCoverageTest extends TestCase {

	/**
	 * Each collaborator is the instance given to the constructor.
	 *
	 * @return void
	 */
	public function testTheBundleKeepsItsCollaborators(): void {
		$guard       = $this->createMock(OfficeSourceGuard::class);
		$reader      = $this->createMock(MergeTagReader::class);
		$classifier  = $this->createMock(MergeTagClassifier::class);
		$store       = $this->createMock(OfficeSourceStore::class);
		$libreOffice = $this->createMock(LibreOfficeHeadlessBackend::class);

		$tools = new OfficeSourceTools(guard: $guard, reader: $reader, classifier: $classifier, store: $store, libreOffice: $libreOffice);

		self::assertSame($guard, $tools->guard);
		self::assertSame($reader, $tools->reader);
		self::assertSame($classifier, $tools->classifier);
		self::assertSame($store, $tools->store);
		self::assertSame($libreOffice, $tools->libreOffice);
	}//end testTheBundleKeepsItsCollaborators()
}//end class
