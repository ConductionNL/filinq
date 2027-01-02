<?php

/**
 * The documentDraft schema is private to its owner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/generation-drafts/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A draft is read through OpenRegister's access rules, so what keeps a colleague
 * out is the schema's private scope with no extra read, update or delete group.
 */
#[CoversNothing]
class DocumentDraftPrivacyTest extends TestCase {

	/**
	 * The register imported on install.
	 *
	 * @var string
	 */
	private const REGISTER = __DIR__ . '/../../../lib/Settings/filinq_register.json';

	/**
	 * The documentDraft schema as the register declares it.
	 *
	 * @return array<string, mixed>
	 */
	private function draftSchema(): array {
		$register = json_decode((string)file_get_contents(self::REGISTER), true, 512, JSON_THROW_ON_ERROR);

		return $register['components']['schemas']['documentDraft'];

	}//end draftSchema()

	/**
	 * The draft is private, and no group besides the owner can read, change or delete it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generation-drafts/spec.md#scenario-a-colleague-cannot-open-a-clerks-draft
	 */
	public function testADraftIsPrivateToItsOwner(): void {
		$authorization = $this->draftSchema()['authorization'];

		$this->assertSame(expected: 'private', actual: $authorization['scope']);
		$this->assertSame(expected: [], actual: $authorization['read'], message: 'no group may read another clerk\'s draft');
		$this->assertSame(expected: [], actual: $authorization['update']);
		$this->assertSame(expected: [], actual: $authorization['delete']);

	}//end testADraftIsPrivateToItsOwner()

	/**
	 * Only the drafts of the signed-in user can be listed: a private schema without a
	 * public read group means `/drafts` never offers a colleague's draft.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/generation-drafts/spec.md#scenario-a-colleague-cannot-open-a-clerks-draft
	 */
	public function testNoPublicReadGrantExistsOnTheDraftSchema(): void {
		$schema = $this->draftSchema();

		$this->assertNotContains(needle: 'public', haystack: (array)($schema['authorization']['read'] ?? []));
		$this->assertArrayNotHasKey(key: 'x-openregister-archival', array: $schema);

	}//end testNoPublicReadGrantExistsOnTheDraftSchema()

}//end class
