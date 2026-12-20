<?php

/**
 * Unit tests for DocumentCopyAudit: the audit entry of a copy, and a failed write that only logs.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentCopyAudit;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The copy audit entry.
 */
#[CoversClass(DocumentCopyAudit::class)]
class DocumentCopyAuditTest extends TestCase {

	/**
	 * The audit writer over an object service that finds $found.
	 *
	 * @param mixed            $found  What find() answers.
	 * @param AuditTrailMapper $trail  The audit trail.
	 * @param LoggerInterface  $logger The logger.
	 *
	 * @return DocumentCopyAudit
	 */
	private function audit(mixed $found, AuditTrailMapper $trail, LoggerInterface $logger): DocumentCopyAudit {
		$objects = $this->getMockBuilder(ObjectService::class)->onlyMethods(['find'])->getMock();
		$objects->method('find')->willReturn($found);
		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objects);

		return new DocumentCopyAudit($resolver, $trail, $logger);
	}//end audit()

	/**
	 * A record OpenRegister does not find is audited as a bare object with its uuid.
	 *
	 * @return void
	 */
	public function testAMissingRecordIsAuditedByItsUuid(): void {
		$events = [];
		$trail  = $this->createMock(AuditTrailMapper::class);
		$trail->method('recordObjectEvent')->willReturnCallback(
			static function (ObjectAuditEvent $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->audit(found: null, trail: $trail, logger: $this->createMock(LoggerInterface::class))
			->write(record: ['id' => 'u-1', 'register' => 'filinq', 'schema' => 'document'], entry: ['action' => 'copied', 'context' => ['from' => 'u-0']]);

		self::assertCount(1, $events);
		self::assertSame('u-1', $events[0]->object->getUuid());
		self::assertSame('copied', $events[0]->action);
		self::assertSame(['from' => 'u-0'], $events[0]->context);
	}//end testAMissingRecordIsAuditedByItsUuid()

	/**
	 * A found record is audited as found.
	 *
	 * @return void
	 */
	public function testAFoundRecordIsAuditedAsFound(): void {
		$found = new ObjectEntity();
		$found->setUuid('u-2');
		$events = [];
		$trail  = $this->createMock(AuditTrailMapper::class);
		$trail->method('recordObjectEvent')->willReturnCallback(
			static function (ObjectAuditEvent $event) use (&$events): void {
				$events[] = $event;
			}
		);

		$this->audit(found: $found, trail: $trail, logger: $this->createMock(LoggerInterface::class))
			->write(record: ['id' => 'u-2', 'register' => 'filinq', 'schema' => 'document'], entry: ['action' => 'copied', 'context' => []]);

		self::assertSame($found, $events[0]->object);
	}//end testAFoundRecordIsAuditedAsFound()

	/**
	 * A trail that fails is logged, never thrown: the copy is already done.
	 *
	 * @return void
	 */
	public function testAFailedWriteIsLoggedNotThrown(): void {
		$trail = $this->createMock(AuditTrailMapper::class);
		$trail->method('recordObjectEvent')->willThrowException(new RuntimeException('db down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('audit entry could not be written'),
			$this->callback(static fn (array $context): bool => $context['error'] === 'db down' && $context['action'] === 'copied')
		);

		$this->audit(found: null, trail: $trail, logger: $logger)
			->write(record: ['id' => 'u-3', 'register' => 'filinq', 'schema' => 'document'], entry: ['action' => 'copied', 'context' => []]);
	}//end testAFailedWriteIsLoggedNotThrown()
}//end class
