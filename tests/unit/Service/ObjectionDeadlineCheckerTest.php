<?php

/**
 * Unit tests for ObjectionDeadlineChecker
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ObjectionDeadlineChecker;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit tests for ObjectionDeadlineChecker
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.nl
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class ObjectionDeadlineCheckerTest extends TestCase {

	/**
	 * @var ObjectionDeadlineChecker
	 */
	private ObjectionDeadlineChecker $checker;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $mockLogger;

	/**
	 * @var ContainerInterface|MockObject
	 */
	private ContainerInterface|MockObject $mockContainer;

	/**
	 * @var IAppManager|MockObject
	 */
	private IAppManager|MockObject $mockAppManager;

	/**
	 * @var IAppConfig|MockObject
	 */
	private IAppConfig|MockObject $mockConfig;

	/**
	 * Set up test environment
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->mockLogger = $this->createMock(LoggerInterface::class);
		$this->mockContainer = $this->createMock(ContainerInterface::class);
		$this->mockAppManager = $this->createMock(IAppManager::class);
		$this->mockConfig = $this->createMock(IAppConfig::class);

		$this->checker = new ObjectionDeadlineChecker(
			$this->mockLogger,
			$this->mockContainer,
			$this->mockAppManager,
			$this->mockConfig
		);

	}//end setUp()

	/**
	 * Test getObjectionPeriodDays returns configured value
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-objection-deadline-keeps-the-configurable-woo-period
	 */
	public function testGetObjectionPeriodDaysReturnsConfiguredValue(): void {
		$this->mockConfig->method('getValueString')
			->with('filinq', 'publication_objection_period_days', '28')
			->willReturn('14');

		$this->assertEquals(14, $this->checker->getObjectionPeriodDays());

	}//end testGetObjectionPeriodDaysReturnsConfiguredValue()

	/**
	 * Test getObjectionPeriodDays returns default value
	 *
	 * @return void
	 */
	public function testGetObjectionPeriodDaysReturnsDefault(): void {
		$this->mockConfig->method('getValueString')
			->with('filinq', 'publication_objection_period_days', '28')
			->willReturn('28');

		$this->assertEquals(28, $this->checker->getObjectionPeriodDays());

	}//end testGetObjectionPeriodDaysReturnsDefault()

	/**
	 * Test calculateDeadline returns future date
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-consent/spec.md#scenario-objection-deadline-keeps-the-configurable-woo-period
	 * @spec openspec/specs/consent-management/spec.md#scenario-default-28-day-objection-period
	 */
	public function testCalculateDeadlineReturnsFutureDate(): void {
		$this->mockConfig->method('getValueString')
			->willReturn('28');

		$before = new \DateTime('+28 days -5 seconds');
		$deadline = $this->checker->calculateDeadline();
		$after = new \DateTime('+28 days +5 seconds');

		$this->assertGreaterThan(new \DateTime(), $deadline);
		$this->assertGreaterThanOrEqual($before, $deadline);
		$this->assertLessThanOrEqual($after, $deadline);

	}//end testCalculateDeadlineReturnsFutureDate()

	/**
	 * Test checkObjectionDeadline throws when OpenRegister not installed
	 *
	 * @return void
	 */
	public function testCheckObjectionDeadlineThrowsWhenNotInstalled(): void {
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Failed to check objection deadline');

		$this->mockAppManager->method('getInstalledApps')
			->willReturn([]);

		$this->checker->checkObjectionDeadline('uuid-1', 'reg-1', 'sch-1');

	}//end testCheckObjectionDeadlineThrowsWhenNotInstalled()


	/**
	 * Wire OpenRegister into the container, answering $found from find().
	 *
	 * @param mixed $found What find() answers.
	 *
	 * @return void
	 */
	private function openRegisterFinding(mixed $found): void {
		$objects = $this->createMock(\OCA\OpenRegister\Service\ObjectService::class);
		$objects->method('find')->willReturn($found);
		$this->mockAppManager->method('getInstalledApps')->willReturn(['openregister']);
		$this->mockContainer->method('get')->with('OCA\OpenRegister\Service\ObjectService')->willReturn($objects);

	}//end openRegisterFinding()

	/**
	 * A consent with its deadline before or after now, or none at all.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function deadlines(): array {
		return [
			'passed' => [['objectionDeadline' => '2000-01-01T00:00:00+00:00'], true],
			'future' => [['objectionDeadline' => '2999-01-01T00:00:00+00:00'], false],
			'none'   => [[], false],
		];

	}//end deadlines()

	/**
	 * The deadline has passed only when it lies before now.
	 *
	 * @param array<string, mixed> $data     The consent's data.
	 * @param bool                 $expected Whether it has expired.
	 *
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consent-management/spec.md#scenario-check-if-objection-deadline-has-passed
	 * @spec openspec/specs/consent-management/spec.md#scenario-objection-deadline-not-yet-passed
	 */
	#[DataProvider('deadlines')]
	public function testCheckObjectionDeadlineComparesWithNow(array $data, bool $expected): void {
		$consent = $this->createMock(\OCA\OpenRegister\Db\ObjectEntity::class);
		$consent->method('getObject')->willReturn($data);
		$this->openRegisterFinding(found: $consent);

		$this->assertSame($expected, $this->checker->checkObjectionDeadline(consentId: 'c-1', register: 'r', schema: 's'));

	}//end testCheckObjectionDeadlineComparesWithNow()

	/**
	 * A consent that is not found is logged and refused.
	 *
	 * @return void
	 */
	public function testCheckObjectionDeadlineRefusesAMissingConsent(): void {
		$this->openRegisterFinding(found: null);
		$this->mockLogger->expects($this->once())->method('error')
			->with('Failed to check objection deadline: Consent record not found: c-9');

		$this->expectExceptionMessage('Failed to check objection deadline: Consent record not found: c-9');
		$this->checker->checkObjectionDeadline(consentId: 'c-9', register: 'r', schema: 's');

	}//end testCheckObjectionDeadlineRefusesAMissingConsent()

	/**
	 * The active organisation's own period wins over the app config.
	 *
	 * @return void
	 */
	public function testTheOrganisationsOwnPeriodWins(): void {
		$effective = $this->createMock(\OCA\Filinq\Service\EffectiveSettings::class);
		$effective->method('consentPeriodDays')->willReturn(14);
		$this->mockConfig->expects($this->never())->method('getValueString');
		$checker = new ObjectionDeadlineChecker(
			$this->mockLogger,
			$this->mockContainer,
			$this->mockAppManager,
			$this->mockConfig,
			$effective
		);

		$this->assertSame(14, $checker->getObjectionPeriodDays());

	}//end testTheOrganisationsOwnPeriodWins()
}//end class
