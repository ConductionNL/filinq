<?php

/**
 * Where executeAnonymize leaves the copy: beside the source, or in the output subfolder.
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

use OCA\Filinq\Kernel\AnonymizeCall;
use OCA\Filinq\Kernel\Contracts\OutputLayoutMoverInterface;
use OCA\Filinq\Service\AnonymizationService;
use OCA\Filinq\Service\AnonymizeRequestService;
use OCP\Files\IRootFolder;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The folder flow's `outputLayout: 'subfolder'` moves the copy; a single-file call does not.
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class AnonymizeRequestSubfolderTest extends TestCase {

	/**
	 * What the mover was asked, in order.
	 *
	 * @var array<int, array{string, int, string}>
	 */
	private array $moves = [];

	/**
	 * The validated request body.
	 *
	 * @var array<string, mixed>
	 */
	private const REQUEST = [
		'entities' => [],
		'unredactedEntities' => [],
		'overrides' => [],
		'appendBasisSummary' => false,
		'hasStrayBases' => false,
	];

	/**
	 * A request service whose anonymise call returns $result, with a recording mover.
	 *
	 * @param array<string, mixed>                                              $result   The anonymise result.
	 * @param array{path: string, warning: array{code: string, message: string}|null} $moved What each move answers.
	 * @param bool                                                              $withMover Whether a mover is injected.
	 *
	 * @return AnonymizeRequestService The service.
	 */
	private function service(array $result, array $moved, bool $withMover=true): AnonymizeRequestService {
		$anonymization = $this->createMock(AnonymizationService::class);
		$anonymization->method('absoluteProhibitionViolations')->willReturn([]);
		$anonymization->method('anonymizeDocument')->willReturn($result);

		$mover = $this->createMock(OutputLayoutMoverInterface::class);
		$mover->method('relocate')->willReturnCallback(
			function (string $userId, int $anonymizedFileId, string $legacyPath) use ($moved): array {
				$this->moves[] = [$userId, $anonymizedFileId, $legacyPath];
				return $moved;
			}
		);

		return new AnonymizeRequestService(
			logger: new NullLogger(),
			anonymizationService: $anonymization,
			l10n: $this->createMock(IL10N::class),
			rootFolder: $this->createMock(IRootFolder::class),
			userSession: $this->createMock(IUserSession::class),
			layoutMover: $withMover === true ? $mover : null
		);

	}//end service()

	/**
	 * Run one anonymise call with the given body params.
	 *
	 * @param AnonymizeRequestService $service The service.
	 * @param array<string, mixed>    $params  The request params.
	 *
	 * @return array<string, mixed> The response body.
	 */
	private function anonymise(AnonymizeRequestService $service, array $params): array {
		$response = $service->executeAnonymize(
			call: new AnonymizeCall(fileId: 42, params: $params, request: self::REQUEST, outputFormat: 'preserve'),
			userId: 'noor'
		);
		self::assertSame(200, $response['status']);
		return $response['body'];

	}//end anonymise()

	/**
	 * Without outputLayout the copy stays where OpenRegister wrote it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/batch-anonymization/spec.md#scenario-single-file-anonymise-stays-in-source-folder-with-suffix
	 */
	public function testASingleFileCallLeavesTheCopyBesideTheSource(): void {
		$body = $this->anonymise(
			service: $this->service(result: ['anonymizedFileId' => 99, 'anonymizedFilePath' => '/noor/files/d/contract_anonymized.pdf'], moved: ['path' => 'x', 'warning' => null]),
			params: ['scope' => 'dossier']
		);

		self::assertSame([], $this->moves);
		self::assertSame('/noor/files/d/contract_anonymized.pdf', $body['anonymizedFilePath']);

	}//end testASingleFileCallLeavesTheCopyBesideTheSource()

	/**
	 * With outputLayout subfolder the copy and its sanitized derivative are moved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/folder-analysis-anonymization/spec.md#scenario-folder-analysis-flow-uses-the-same-layout-as-batch
	 *
	 * @spec openspec/specs/folder-analysis-anonymization/spec.md#scenario-legacy-_anonymized-suffixed-files-in-source-are-not-re-anonymised
	 */
	public function testTheFolderFlowMovesTheCopyAndItsDerivative(): void {
		$body = $this->anonymise(
			service: $this->service(
				result: ['anonymizedFileId' => 99, 'anonymizedFilePath' => '/noor/files/d/contract_anonymized.pdf', 'sanitization' => ['sanitizedFileId' => 100]],
				moved: ['path' => '/noor/files/d/anonymised/contract.pdf', 'warning' => null]
			),
			params: ['scope' => 'dossier', 'outputLayout' => 'subfolder']
		);

		self::assertSame([['noor', 99, '/noor/files/d/contract_anonymized.pdf'], ['noor', 100, '']], $this->moves);
		self::assertSame('/noor/files/d/anonymised/contract.pdf', $body['anonymizedFilePath']);
		self::assertSame('/noor/files/d/anonymised/contract.pdf', $body['sanitization']['sanitizedFilePath']);
		self::assertArrayNotHasKey('warning', $body);

	}//end testTheFolderFlowMovesTheCopyAndItsDerivative()

	/**
	 * A failed move keeps the legacy path and carries the mover's warning.
	 *
	 * @return void
	 */
	public function testAFailedMoveKeepsTheLegacyPathWithAWarning(): void {
		$warning = ['code' => 'MOVE_FAILED', 'message' => 'locked'];
		$body = $this->anonymise(
			service: $this->service(
				result: ['anonymizedFileId' => 99, 'anonymizedFilePath' => '/noor/files/d/contract_anonymized.pdf'],
				moved: ['path' => '/noor/files/d/contract_anonymized.pdf', 'warning' => $warning]
			),
			params: ['outputLayout' => 'subfolder']
		);

		self::assertSame('/noor/files/d/contract_anonymized.pdf', $body['anonymizedFilePath']);
		self::assertSame($warning, $body['warning']);

	}//end testAFailedMoveKeepsTheLegacyPathWithAWarning()

	/**
	 * Without a copy id, or without a mover, nothing is moved.
	 *
	 * @return void
	 */
	public function testNothingMovesWithoutACopyOrAMover(): void {
		$noCopy = $this->anonymise(service: $this->service(result: ['replacementCount' => 0], moved: ['path' => 'x', 'warning' => null]), params: ['outputLayout' => 'subfolder']);
		$noMover = $this->anonymise(service: $this->service(result: ['anonymizedFileId' => 99], moved: ['path' => 'x', 'warning' => null], withMover: false), params: ['outputLayout' => 'subfolder']);

		self::assertSame([], $this->moves);
		self::assertArrayNotHasKey('anonymizedFilePath', $noCopy);
		self::assertSame(['anonymizedFileId' => 99], $noMover);

	}//end testNothingMovesWithoutACopyOrAMover()
}//end class
