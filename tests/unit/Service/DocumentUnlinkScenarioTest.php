<?php

/**
 * Scenario test: an unlinked document is not deleted
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/specs/document-register/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\DocumentDomainService;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\FinalDocumentRepository;
use OCA\Filinq\Service\IntakeAuthorizationGate;
use OCA\Filinq\Tests\Support\LegacyObjectArgs;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unlinks the only domain of a record over a stateful fake register, then
 * reads the creator's documents list from that same register.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class DocumentUnlinkScenarioTest extends TestCase {

	/**
	 * The fake register, by uuid.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $store = [];

	/**
	 * Find the first filters array in a call's arguments.
	 *
	 * @param array<int|string, mixed> $arguments The call's arguments.
	 *
	 * @return array<string, mixed> The filters, or an empty array.
	 */
	private static function filtersIn(array $arguments): array {
		foreach ($arguments as $argument) {
			if (is_array($argument) === false) {
				continue;
			}

			if (array_key_exists('createdByUser', $argument) === true) {
				return $argument;
			}

			$inner = self::filtersIn($argument);
			if ($inner !== []) {
				return $inner;
			}
		}

		return [];
	}//end filtersIn()

	/**
	 * Build the service over the stateful fake register.
	 *
	 * @return DocumentDomainService The service under test.
	 */
	private function service(): DocumentDomainService {
		$objectService = $this->createMock(ObjectService::class);
		$objectService->method('find')->willReturnCallback(
			function (...$arguments): ?array {
				$arguments = LegacyObjectArgs::positional(method: 'find', args: $arguments);

				return ($this->store[(string)($arguments[0] ?? '')] ?? null);
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (...$arguments): array {
				$arguments = LegacyObjectArgs::positional(method: 'saveObject', args: $arguments);
				$object = ($arguments[0] ?? []);
				$uuid = (string)($arguments[3] ?? ($object['uuid'] ?? 'record-1'));
				$this->store[$uuid] = ($object + ['uuid' => $uuid]);

				return $this->store[$uuid];
			}
		);
		$objectService->method('searchObjectsBySlug')->willReturnCallback(
			function (...$arguments): array {
				$filters = self::filtersIn($arguments);
				$hits = [];
				foreach ($this->store as $row) {
					if (($row['createdByUser'] ?? null) === ($filters['createdByUser'] ?? false)) {
						$hits[] = $row;
					}
				}

				return $hits;
			}
		);

		$resolver = $this->createMock(DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn($objectService);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$gate = $this->createMock(originalClassName: IntakeAuthorizationGate::class);
		$gate->method('mayFileOnto')->willReturn(true);

		return new DocumentDomainService(
			new FinalDocumentRepository($resolver, $this->createMock(LoggerInterface::class)),
			$session,
			$this->createMock(LoggerInterface::class),
			$gate
		);

	}//end service()

	/**
	 * Removing the only domain link keeps the record, owned by its creator,
	 * and the record is in the creator's documents list afterwards.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-register/spec.md
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-an-unlinked-document-is-not-deleted
	 */
	public function testAnUnlinkedDocumentStaysAndIsInItsCreatorsList(): void {
		$this->store['record-1'] = [
			'uuid' => 'record-1',
			'documentName' => 'Advies.odt',
			'createdByUser' => 'anna',
			'domains' => [['register' => 'zaken', 'schema' => 'zaak', 'id' => 'zaak-1']],
		];
		$this->store['record-2'] = [
			'uuid' => 'record-2',
			'documentName' => 'Andermans.odt',
			'createdByUser' => 'bram',
			'domains' => [],
		];

		$service = $this->service();
		$service->unlink(uuid: 'record-1', domain: ['register' => 'zaken', 'schema' => 'zaak', 'id' => 'zaak-1']);

		$this->assertArrayHasKey(key: 'record-1', array: $this->store, message: 'Unlinking must not delete the record.');
		$this->assertSame(expected: [], actual: $this->store['record-1']['domains']);
		$this->assertSame(expected: 'anna', actual: $this->store['record-1']['createdByUser']);

		$mine = $service->listMine();
		$this->assertSame(expected: ['record-1'], actual: array_column($mine, 'uuid'));
		$this->assertSame(expected: 'Advies.odt', actual: $mine[0]['documentName']);

	}//end testAnUnlinkedDocumentStaysAndIsInItsCreatorsList()

}//end class
