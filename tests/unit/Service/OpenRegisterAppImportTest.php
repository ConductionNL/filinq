<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\OpenRegisterAppImport;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * OpenRegisterAppImport uses importApp(AppImport) when OpenRegister offers it,
 * and the older importFromApp(..., force) call when it does not.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-auto-initialization-on-boot-req-set-03
 */
#[CoversClass(OpenRegisterAppImport::class)]
final class OpenRegisterAppImportTest extends TestCase {

	private const IMPORT = ['appId' => 'filinq', 'data' => ['info' => ['version' => '1.2.3']], 'version' => '1.2.3', 'force' => true];

	public function testANewOpenRegisterGetsTheImportValueObject(): void {
		$importer = new class {
			public ?AppImport $seen = null;

			public function importApp(AppImport $import): array {
				$this->seen = $import;
				return ['registers' => [1]];
			}

			public function importFromApp(string $appId, array $data, string $version, bool $force = false): array {
				throw new \LogicException('the deprecated call must not be used');
			}
		};

		$result = (new OpenRegisterAppImport())->run(importer: $importer, import: self::IMPORT);

		$this->assertSame(['registers' => [1]], $result);
		$this->assertSame('filinq', $importer->seen->appId);
		$this->assertSame('1.2.3', $importer->seen->version);
		$this->assertSame(['info' => ['version' => '1.2.3']], $importer->seen->data);
		$this->assertTrue($importer->seen->force);
	}

	public function testAnOlderOpenRegisterGetsTheNamedArgumentCall(): void {
		$importer = new class {
			public array $seen = [];

			public function importFromApp(string $appId, array $data, string $version, bool $force = false): array {
				$this->seen = ['appId' => $appId, 'version' => $version, 'force' => $force];
				return ['schemas' => [1, 2]];
			}
		};

		$import          = self::IMPORT;
		$import['force'] = false;
		$result          = (new OpenRegisterAppImport())->run(importer: $importer, import: $import);

		$this->assertSame(['schemas' => [1, 2]], $result);
		$this->assertSame(['appId' => 'filinq', 'version' => '1.2.3', 'force' => false], $importer->seen);
	}
}
