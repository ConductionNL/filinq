<?php

/**
 * Unit tests for the leaf declarations in the register descriptor.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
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
 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * What the register says about the leaves, checked here or nowhere.
 *
 * The import runs at boot against a live OpenRegister and answers HTTP 200 even
 * when it wrote nothing: a schema whose `configuration` OpenRegister refuses is
 * logged and skipped, and the rest of the register lands. So an unknown
 * `mailObjectTemplate` key or a linked type outside the accepted vocabulary is
 * not a loud failure anywhere — it is a leaf that never appears.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Settings
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @psalm-suppress PropertyNotSetInConstructor
 */
class LeafIntegrationsConfigurationTest extends TestCase {

	/**
	 * Every leaf id OpenRegister accepts in `configuration.linkedTypes`.
	 *
	 * Taken from `Schema::legacyLinkedTypeIds()`, the allow-list the entity
	 * falls back on when the integration registry is not reachable — which is
	 * every hydration outside a booted request.
	 *
	 * @var array<int, string>
	 */
	private const ACCEPTED_LINKED_TYPES = [
		'files',
		'mail',
		'contacts',
		'notes',
		'todos',
		'calendar',
		'talk',
		'deck',
	];

	/**
	 * The leaves each schema is declared to host.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const EXPECTED = [
		'signingRequest' => ['mail', 'calendar'],
		'signerRecord' => ['contacts'],
		'publicationConsent' => ['mail', 'calendar', 'deck'],
		'correspondence' => ['mail'],
		'generatedDocument' => ['files'],
		'dossier' => ['files', 'deck'],
	];

	/**
	 * The parsed register descriptor.
	 *
	 * @return array<string, mixed> The descriptor.
	 */
	private function descriptor(): array {
		$raw = file_get_contents(__DIR__ . '/../../../lib/Settings/filinq_register.json');
		$this->assertIsString($raw);

		$parsed = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
		$this->assertIsArray($parsed);

		return $parsed;

	}//end descriptor()

	/**
	 * Every schema in the descriptor.
	 *
	 * @return array<string, array<string, mixed>> The schemas.
	 */
	private function schemas(): array {
		return $this->descriptor()['components']['schemas'];

	}//end schemas()

	/**
	 * Exactly the six named schemas host leaves, with the declared ids.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
	 */
	public function testTheSixSchemasDeclareTheirLeaves(): void {
		$schemas = $this->schemas();

		foreach (self::EXPECTED as $name => $types) {
			$this->assertArrayHasKey($name, $schemas);
			$configuration = $schemas[$name]['configuration'];
			$this->assertArrayHasKey('linkedTypes', $configuration, $name . ' declares no leaves');
			$this->assertSame($types, $configuration['linkedTypes'], $name);
		}

	}//end testTheSixSchemasDeclareTheirLeaves()

	/**
	 * No other schema was swept along.
	 *
	 * @return void
	 */
	public function testNoOtherSchemaDeclaresALeaf(): void {
		$declaring = [];
		foreach ($this->schemas() as $name => $schema) {
			if (isset($schema['configuration']['linkedTypes']) === true) {
				$declaring[] = $name;
			}
		}

		sort($declaring);
		$expected = array_keys(self::EXPECTED);
		sort($expected);

		$this->assertSame($expected, $declaring);

	}//end testNoOtherSchemaDeclaresALeaf()

	/**
	 * Every declared leaf id is one OpenRegister will accept.
	 *
	 * An id outside the vocabulary throws inside `setConfiguration()`, which
	 * the import catches per schema: the schema is skipped and the register
	 * still reports success.
	 *
	 * @return void
	 */
	public function testEveryLinkedTypeIsAcceptedByOpenRegister(): void {
		foreach ($this->schemas() as $name => $schema) {
			foreach (($schema['configuration']['linkedTypes'] ?? []) as $type) {
				$this->assertContains($type, self::ACCEPTED_LINKED_TYPES, $name . ' declares ' . $type);
			}
		}

	}//end testEveryLinkedTypeIsAcceptedByOpenRegister()

	/**
	 * Every create-from-email field names a real property of its own schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/publication-consent/spec.md
	 */
	public function testEveryMailTemplateKeyIsAPropertyOfItsSchema(): void {
		$withTemplate = [];
		foreach ($this->schemas() as $name => $schema) {
			$template = ($schema['configuration']['mailObjectTemplate'] ?? null);
			if ($template === null) {
				continue;
			}

			$withTemplate[] = $name;
			$properties = array_keys($schema['properties']);
			foreach ($template as $field => $value) {
				$this->assertContains($field, $properties, $name . '.' . $field . ' is not a property');
				$this->assertIsScalar($value, $name . '.' . $field . ' must be scalar');
			}
		}

		sort($withTemplate);
		$this->assertSame(['correspondence', 'publicationConsent'], $withTemplate);

	}//end testEveryMailTemplateKeyIsAPropertyOfItsSchema()

	/**
	 * Create-from-email seeds a record in its initial state, and nothing more.
	 *
	 * A template that prefilled a decision, a status or a deadline would let a
	 * message from the Mail sidebar short-circuit a consent or a generation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/publication-consent/spec.md
	 */
	public function testNoMailTemplateAdvancesARecord(): void {
		$forbidden = [
			'consentStatus',
			'publicationDecision',
			'objectionDeadline',
			'notificationStatus',
			'status',
			'generatedAt',
		];

		foreach ($this->schemas() as $name => $schema) {
			foreach (array_keys($schema['configuration']['mailObjectTemplate'] ?? []) as $field) {
				$this->assertNotContains($field, $forbidden, $name . '.' . $field . ' advances the record');
			}
		}

	}//end testNoMailTemplateAdvancesARecord()

	/**
	 * Linking a mail or a card leaves a correspondence's audit fields and a dossier's review fields alone.
	 *
	 * The leaves are configuration only: a correspondence hosts the mail leaf and a dossier the deck leaf, and
	 * no create-from-email template maps a value onto `status`, `templateId`, `generatedAt`, `generatedBy`,
	 * `bases` or `checkedOn`, so the only way they change is an edit in the app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-register/spec.md#scenario-linking-mail-leaves-the-audit-record-intact
	 * @spec openspec/specs/document-register/spec.md#scenario-follow-up-card-on-a-dossier
	 */
	public function testTheLeavesTouchNoAuditOrReviewField(): void {
		$schemas = $this->schemas();
		$guarded = [
			'correspondence' => ['status', 'templateId', 'generatedAt', 'generatedBy'],
			'dossier'        => ['bases', 'checkedOn'],
		];

		$this->assertContains('mail', $schemas['correspondence']['configuration']['linkedTypes']);
		$this->assertContains('deck', $schemas['dossier']['configuration']['linkedTypes']);

		foreach ($guarded as $name => $fields) {
			$template = array_keys($schemas[$name]['configuration']['mailObjectTemplate'] ?? []);
			foreach ($fields as $field) {
				$this->assertArrayHasKey($field, $schemas[$name]['properties'], $name . '.' . $field . ' is no longer a property');
				$this->assertNotContains($field, $template, $name . '.' . $field . ' is written by a mail template');
			}
		}

	}//end testTheLeavesTouchNoAuditOrReviewField()

	/**
	 * A consent may exist without a deadline, and the calendar and deck leaves
	 * sit beside the record's own fields instead of replacing them.
	 *
	 * The deadline stays a property of the consent (the leaf reads it, it does
	 * not hold a copy), it is not required, so a record without one is valid and
	 * the calendar leaf has nothing to show; and the schema declares the deck
	 * leaf only as a way to track follow-ups, with no property that a card could
	 * write to.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/publication-consent/spec.md
	 */
	public function testAConsentWithoutADeadlineIsValidAndTheLeavesHoldNoCopyOfIt(): void {
		$consent = $this->schemas()['publicationConsent'];

		$this->assertArrayHasKey('objectionDeadline', $consent['properties']);
		$this->assertNotContains('objectionDeadline', ($consent['required'] ?? []), 'a record without a deadline must be valid');
		$this->assertContains('calendar', $consent['configuration']['linkedTypes']);
		$this->assertContains('deck', $consent['configuration']['linkedTypes']);

		$copies = array_filter(
			array_keys($consent['properties']),
			static fn (string $property): bool => preg_match('/deck|card|calendar/i', $property) === 1
		);
		$this->assertSame([], array_values($copies), 'a leaf must not get a second copy of the record on the schema');

	}//end testAConsentWithoutADeadlineIsValidAndTheLeavesHoldNoCopyOfIt()

	/**
	 * A signing request shows its deadline on the calendar leaf, and a request without one is still valid.
	 *
	 * The deadline stays the signing request's own property, so the calendar
	 * leaf reads it and the record stays its one store; it is not required,
	 * so a request without a deadline is valid and the leaf has no entry to
	 * show; and no property is a second copy of it for the leaf to write.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md
	 */
	public function testASigningRequestShowsItsDeadlineOnTheCalendarLeafAndNeedsNone(): void {
		$request = $this->schemas()['signingRequest'];

		$this->assertContains('calendar', $request['configuration']['linkedTypes']);
		$this->assertArrayHasKey('deadline', $request['properties']);
		$this->assertNotContains('deadline', ($request['required'] ?? []), 'a request without a deadline must be valid');

		$copies = array_filter(
			array_keys($request['properties']),
			static fn (string $property): bool => preg_match('/calendar|expir/i', $property) === 1
		);
		$this->assertSame([], array_values($copies), 'the calendar leaf must not get a second copy of the deadline');

	}//end testASigningRequestShowsItsDeadlineOnTheCalendarLeafAndNeedsNone()

	/**
	 * The agent-facing surface is untouched by this change.
	 *
	 * `signerRecord` and `publicationConsent` are excluded from the MCP surface
	 * by `filinq-mcp-adoption`, and a leaf is an authenticated UI surface, not
	 * an agent one. This is the assertion rather than a grep so the two surfaces
	 * cannot drift apart in silence.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/tasks.md#task-3-3
	 */
	public function testTheLeavesDoNotWidenTheAgentSurface(): void {
		$schemas = $this->schemas();

		foreach (['signerRecord', 'publicationConsent'] as $excluded) {
			$this->assertArrayNotHasKey(
				'x-openregister-mcp',
				$schemas[$excluded]['configuration'],
				$excluded . ' must stay off the MCP surface'
			);
		}

	}//end testTheLeavesDoNotWidenTheAgentSurface()

	/**
	 * The mail leaf is link-only on a signing request: no create-from-email template writes its state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-provider-email-is-linked-to-its-signing-request
	 */
	public function testLinkingAMailLeavesASigningRequestsStateAlone(): void {
		$signingRequest = $this->schemas()['signingRequest'];

		$this->assertContains('mail', $signingRequest['configuration']['linkedTypes']);
		$this->assertArrayNotHasKey('mailObjectTemplate', $signingRequest['configuration'], 'a mail template would create or change a request from a message');
		foreach (['status', 'signerIds', 'deadline'] as $field) {
			$this->assertArrayHasKey($field, $signingRequest['properties'], 'signingRequest.' . $field . ' is no longer a property');
		}

	}//end testLinkingAMailLeavesASigningRequestsStateAlone()

	/**
	 * A signer record can be linked to a contact, and no mail template reads fields out of it.
	 *
	 * The signer record carries the identity fields a contact is matched on, and the contacts leaf
	 * stays off the agent surface.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/document-signing/spec.md#scenario-a-signer-is-linked-to-a-contact
	 */
	public function testASignerRecordIsLinkableToAContactWithItsIdentityFields(): void {
		$signerRecord = $this->schemas()['signerRecord'];

		$this->assertContains('contacts', $signerRecord['configuration']['linkedTypes']);
		foreach (['displayName', 'email'] as $identity) {
			$this->assertArrayHasKey($identity, $signerRecord['properties'], 'signerRecord.' . $identity . ' is no longer a property');
		}

		$this->assertArrayNotHasKey('mailObjectTemplate', $signerRecord['configuration'], 'a mail template would copy signer fields out of the record');
		$this->assertArrayNotHasKey('x-openregister-mcp', $signerRecord['configuration']);

	}//end testASignerRecordIsLinkableToAContactWithItsIdentityFields()

	/**
	 * The change reaches an existing install, or it is inert everywhere.
	 *
	 * `SettingsInitializer` gates the import on `info.version` against the
	 * stored `configuration_version`, and the importer skips a schema whose own
	 * version did not move. Without both bumps this whole change is a no-op on
	 * every instance that already has Filinq, with nothing logged.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/tasks.md#task-1-3
	 */
	public function testTheVersionsMovedSoTheImportRuns(): void {
		$descriptor = $this->descriptor();

		$this->assertTrue(
			version_compare($descriptor['info']['version'], '8.15.0', '>'),
			'the register version must move past the version that shipped before this change'
		);

		$minimums = [
			'signingRequest' => '1.3.0',
			'signerRecord' => '1.1.0',
			'publicationConsent' => '1.1.0',
			'correspondence' => '1.1.0',
			'generatedDocument' => '1.2.0',
			'dossier' => '1.2.0',
		];

		foreach ($minimums as $name => $before) {
			$this->assertTrue(
				version_compare($descriptor['components']['schemas'][$name]['version'], $before, '>'),
				$name . ' kept its old version, so its configuration is dropped on re-import'
			);
		}

	}//end testTheVersionsMovedSoTheImportRuns()
}//end class
