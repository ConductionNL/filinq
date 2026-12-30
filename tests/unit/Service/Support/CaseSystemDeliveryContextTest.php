<?php

/**
 * Unit tests for CaseSystemDeliveryContext.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Service\Support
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
 *
 * @spec openspec/specs/case-system-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service\Support;

use OCA\Filinq\Service\Support\CaseSystemDeliveryContext;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests the author, generator, date and mime type a delivery sends.
 */
#[CoversClass(CaseSystemDeliveryContext::class)]
class CaseSystemDeliveryContextTest extends TestCase {

	/**
	 * The author is the user's display name when the user is known.
	 *
	 * @return void
	 */
	public function testTheAuthorIsTheDisplayNameOfAKnownUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getDisplayName')->willReturn(value: 'Griffier Gerrit');
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->with(value: 'griffier')->willReturn(value: $user);

		$context = (new CaseSystemDeliveryContext(users: $users))->forDelivery(options: ['userId' => 'griffier'], format: 'pdf');

		$this->assertSame(expected: 'Griffier Gerrit', actual: $context['author']);
		$this->assertSame(expected: 'griffier', actual: $context['generatedBy']);
		$this->assertSame(expected: 'application/pdf', actual: $context['mimeType']);
		$this->assertSame(expected: date('Y-m-d'), actual: $context['createdAt']);

	}//end testTheAuthorIsTheDisplayNameOfAKnownUser()

	/**
	 * An unknown user, no user manager or no user id leaves the id as the author.
	 *
	 * @return void
	 */
	public function testTheAuthorIsTheIdWhenNoUserCanBeNamed(): void {
		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->method('get')->willReturn(value: null);

		$unknown = (new CaseSystemDeliveryContext(users: $users))->forDelivery(options: ['userId' => 'gone'], format: 'pdf');
		$without = (new CaseSystemDeliveryContext())->forDelivery(options: ['userId' => 'griffier'], format: 'pdf');
		$none    = (new CaseSystemDeliveryContext(users: $users))->forDelivery(options: [], format: 'pdf');

		$this->assertSame(expected: 'gone', actual: $unknown['author']);
		$this->assertSame(expected: 'griffier', actual: $without['author']);
		$this->assertSame(expected: '', actual: $none['author']);
		$this->assertSame(expected: '', actual: $none['generatedBy']);

	}//end testTheAuthorIsTheIdWhenNoUserCanBeNamed()

	/**
	 * Each known format has its mime type and an unknown one falls back to octet-stream.
	 *
	 * @return void
	 */
	public function testEachFormatHasItsMimeType(): void {
		$context = new CaseSystemDeliveryContext();

		$this->assertSame(expected: 'application/vnd.oasis.opendocument.text', actual: $context->forDelivery(options: [], format: 'odf')['mimeType']);
		$this->assertSame(expected: 'text/html', actual: $context->forDelivery(options: [], format: 'html')['mimeType']);
		$this->assertSame(
			expected: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			actual: $context->forDelivery(options: [], format: 'docx')['mimeType']
		);
		$this->assertSame(expected: 'application/octet-stream', actual: $context->forDelivery(options: [], format: 'zip')['mimeType']);

	}//end testEachFormatHasItsMimeType()
}//end class
