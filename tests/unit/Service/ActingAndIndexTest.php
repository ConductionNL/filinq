<?php

/**
 * Unit tests for the Service dossier index, acting person and threshold setting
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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\ActingPersonResolver;
use OCA\Filinq\Service\BasisProposalRun;
use OCA\Filinq\Service\Charts\ChartPass;
use OCA\Filinq\Service\DossierFileIndex;
use OCA\Filinq\Service\Extraction\UnattendedThresholdSetting;
use OCA\Filinq\Service\Extraction\UnattendedVerdict;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Unit tests for the dossier file index, acting person resolver, threshold setting and small run carriers
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @covers \OCA\Filinq\Service\ActingPersonResolver
 * @covers \OCA\Filinq\Service\BasisProposalRun
 * @covers \OCA\Filinq\Service\Charts\ChartPass
 * @covers \OCA\Filinq\Service\DossierFileIndex
 * @covers \OCA\Filinq\Service\Extraction\UnattendedThresholdSetting
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\Filinq\Service\Extraction\UnattendedVerdict::class)]
class ActingAndIndexTest extends TestCase {

	/**
	 * Build a session whose user has the given uid and display name, or no user.
	 *
	 * @param string|null $uid         The uid, or null for no user.
	 * @param string      $displayName The display name.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid, string $displayName=''): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn($displayName);
		$session->method('getUser')->willReturn($user);
		return $session;
	}//end session()

	/**
	 * An explicit actor id and name are used as given.
	 *
	 * @return void
	 */
	public function testActorGivenExplicitly(): void {
		$resolver = new ActingPersonResolver($this->session('sess', 'Session Person'));
		$this->assertSame(['id' => 'ext', 'name' => 'External'], $resolver->resolve('ext', 'External'));
	}//end testActorGivenExplicitly()

	/**
	 * Without an actor the session user and display name stand in.
	 *
	 * @return void
	 */
	public function testActorFallsBackToSessionUser(): void {
		$resolver = new ActingPersonResolver($this->session('sess', 'Session Person'));
		$this->assertSame(['id' => 'sess', 'name' => 'Session Person'], $resolver->resolve(null, null));
		$this->assertSame(['id' => 'sess', 'name' => 'Session Person'], $resolver->resolve('sess', ''));
	}//end testActorFallsBackToSessionUser()

	/**
	 * A blank session display name falls back to the id.
	 *
	 * @return void
	 */
	public function testBlankDisplayNameFallsBackToId(): void {
		$resolver = new ActingPersonResolver($this->session('sess', ''));
		$this->assertSame(['id' => 'sess', 'name' => 'sess'], $resolver->resolve(null, null));
	}//end testBlankDisplayNameFallsBackToId()

	/**
	 * Another person than the session user is named by their id, never by the session display name.
	 *
	 * @return void
	 */
	public function testOtherActorIsNamedById(): void {
		$resolver = new ActingPersonResolver($this->session('sess', 'Session Person'));
		$this->assertSame(['id' => 'other', 'name' => 'other'], $resolver->resolve('other', null));
		$resolver = new ActingPersonResolver($this->session(null));
		$this->assertSame(['id' => 'other', 'name' => 'other'], $resolver->resolve('other', ''));
	}//end testOtherActorIsNamedById()

	/**
	 * No actor and no session user is refused.
	 *
	 * @return void
	 */
	public function testNoActorAtAllIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Making a document final needs a named person, and there is no acting user.');
		(new ActingPersonResolver($this->session(null)))->resolve(null, 'Name');
	}//end testNoActorAtAllIsRefused()

	/**
	 * The dossier index ignores a dossier without an id and the first dossier wins per file.
	 *
	 * @return void
	 */
	public function testDossierIndexFirstWins(): void {
		$index = new DossierFileIndex();
		$index->add(['id' => ''], [1, 2], 10);
		$this->assertSame([], $index->byFile());

		$first  = ['id' => 'A'];
		$second = ['id' => 'B'];
		$index->add($first, [1, ['id' => 2], ['name' => 'no id'], 0, -4], 10);
		$index->add($second, [2, 3], 10);

		$this->assertSame([1 => $first, 2 => $first, 3 => $second], $index->byFile());
		$this->assertSame($first, $index->dossierOf(1));
		$this->assertSame($first, $index->dossierOf(99, 10));
		$this->assertNull($index->dossierOf(99, 11));
		$this->assertNull($index->dossierOf(99));
	}//end testDossierIndexFirstWins()

	/**
	 * A file match beats a folder match and a zero folder is not indexed.
	 *
	 * @return void
	 */
	public function testDossierIndexFileBeatsFolder(): void {
		$index = new DossierFileIndex();
		$index->add(['id' => 'A'], [], 5);
		$index->add(['id' => 'B'], [7], 0);
		$this->assertSame(['id' => 'B'], $index->dossierOf(7, 5));
		$this->assertSame(['id' => 'A'], $index->dossierOf(8, 5));
		$this->assertNull($index->dossierOf(8, 0));
	}//end testDossierIndexFileBeatsFolder()

	/**
	 * The threshold setting accepts absence and values in range, and refuses the rest.
	 *
	 * @return void
	 */
	public function testThresholdSetting(): void {
		$setting = new UnattendedThresholdSetting();
		$setting->assertValid([]);
		foreach ([0.6, '1.0', 0.9] as $good) {
			$setting->assertValid([UnattendedVerdict::SETTING_KEY => $good]);
		}

		foreach ([0.59, 1.01, 'high', null] as $bad) {
			try {
				$setting->assertValid([UnattendedVerdict::SETTING_KEY => $bad]);
				$this->fail('expected a refusal');
			} catch (RuntimeException $e) {
				$this->assertSame('Choose a value between 0.6 and 1.0.', $e->getMessage());
				$this->assertSame(400, $e->getCode());
			}
		}
	}//end testThresholdSetting()

	/**
	 * The run carriers start empty.
	 *
	 * @return void
	 */
	public function testRunCarriers(): void {
		$run = new BasisProposalRun();
		$this->assertNull($run->mapper);
		$this->assertSame([], $run->mapping);
		$this->assertSame(0, $run->fileId);

		$pass = new ChartPass(true, 'svg');
		$this->assertTrue($pass->locked);
		$this->assertSame('svg', $pass->format);
		$this->assertSame([], $pass->warnings);
	}//end testRunCarriers()
}//end class
