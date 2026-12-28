<?php

/**
 * Unit tests for IntakeDefaultRuleService::findRule.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-25-intake-acknowledge-and-stamp
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\IntakeDefaultRuleService;
use OCA\Filinq\Service\SlugSearch;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The rule a document names is found by its uuid among the rule set.
 */
#[CoversClass(IntakeDefaultRuleService::class)]
#[UsesClass(DocumentObjectServiceResolver::class)]
#[UsesClass(SlugSearch::class)]
class IntakeDefaultRuleFindTest extends TestCase {

	/**
	 * The service over a rule set.
	 *
	 * @param array<int, mixed> $rules The rows searchObjectsBySlug answers.
	 *
	 * @return IntakeDefaultRuleService
	 */
	private function service(array $rules): IntakeDefaultRuleService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsBySlug')->willReturn($rules);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);

		return new IntakeDefaultRuleService($resolver, $this->createMock(LoggerInterface::class));
	}//end service()

	/**
	 * A rule is found by uuid, whether the row carries it flat or under @self.
	 *
	 * @return void
	 */
	public function testARuleIsFoundByItsUuid(): void {
		$service = $this->service(
			[
				['uuid' => 'rule-scan', 'channel' => 'scan'],
				['object' => ['channel' => 'mail', 'acknowledgeWith' => 'tpl'], '@self' => ['id' => 'rule-mail']],
			]
		);

		$this->assertSame(['channel' => 'mail', 'acknowledgeWith' => 'tpl', 'uuid' => 'rule-mail'], $service->findRule('rule-mail'));
		$this->assertSame('scan', $service->findRule('rule-scan')['channel']);
	}//end testARuleIsFoundByItsUuid()

	/**
	 * An empty or unknown uuid finds nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyOrUnknownUuidFindsNothing(): void {
		$service = $this->service([['uuid' => 'rule-scan']]);

		$this->assertNull($service->findRule(''));
		$this->assertNull($service->findRule('rule-gone'));
	}//end testAnEmptyOrUnknownUuidFindsNothing()

	/**
	 * The rule a document was stamped with comes back with its BRP purpose,
	 * also when the uuid carries surrounding whitespace.
	 *
	 * @return void
	 */
	public function testARuleIsFoundWithItsPurposeByATrimmedUuid(): void {
		$service = $this->service(
			[
				['uuid' => 'rule-1', 'channel' => 'scan', 'brpPurpose' => ''],
				['@self' => ['id' => 'rule-2'], 'channel' => 'mail', 'brpPurpose' => 'Behandeling bezwaar'],
			]
		);

		$this->assertSame('Behandeling bezwaar', ($service->findRule(uuid: ' rule-2 ')['brpPurpose'] ?? null));
		$this->assertSame('scan', ($service->findRule(uuid: 'rule-1')['channel'] ?? null));
		$this->assertNull($service->findRule(uuid: 'rule-9'));
	}//end testARuleIsFoundWithItsPurposeByATrimmedUuid()

	/**
	 * Serialisable rows are read through jsonSerialize(), rows that are no
	 * array are skipped, and an answer that is no list finds nothing.
	 *
	 * @return void
	 */
	public function testSerialisableRowsAndOddAnswers(): void {
		$row = new class implements \JsonSerializable {
			/**
			 * @return array<string, string>
			 */
			public function jsonSerialize(): array {
				return ['uuid' => 'rule-js', 'channel' => 'web'];
			}
		};
		$service = $this->service(['not a row', $row]);

		$this->assertSame('web', ($service->findRule(uuid: 'rule-js')['channel'] ?? null));

		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('searchObjectsBySlug')->willReturn(3);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);
		$counted = new IntakeDefaultRuleService($resolver, $this->createMock(LoggerInterface::class));

		$this->assertNull($counted->findRule(uuid: 'rule-js'));
	}//end testSerialisableRowsAndOddAnswers()
}//end class
