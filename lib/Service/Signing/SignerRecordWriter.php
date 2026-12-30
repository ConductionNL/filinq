<?php

/**
 * Writes the signer records of a new signing request.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * @spec openspec/specs/document-signing/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use OCA\Filinq\Kernel\Contracts\SettingsServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SaveActor;

/**
 * Writes the signer records of a new signing request.
 *
 * @spec openspec/specs/document-signing/spec.md
 */
class SignerRecordWriter {

	/**
	 * The request's document name and deadline, copied onto every record so a reminder can name them.
	 *
	 * @var array<string, string>
	 */
	private array $reminder = [];

	/**
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the register bindings and the ObjectService.
	 * @param array<string, mixed>     $request         The request being stored; its document name and deadline go onto each record.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
		array $request = [],
	) {
		$this->reminder = $this->reminderFieldsOf(request: $request);

	}//end __construct()

	/**
	 * The reader of signer records and register bindings, built per call.
	 *
	 * @return SigningRecordReader The reader.
	 */
	private function records(): SigningRecordReader {
		return new SigningRecordReader(settingsService: $this->settingsService);

	}//end records()


	/**
	 * Persist the signer records of a new request, guardians last.
	 *
	 * A guardian's record points at the signer it stands beside by record id,
	 * which exists only once that signer is saved. Signers are therefore saved
	 * first and guardians after; the returned ids keep the order of the entries.
	 *
	 * @param string $requestId The id of the saved signing request.
	 * @param SignerEntries $entries The signer entries, their guardian fields and guardian-to-signer links.
	 *
	 * @return list<string> The signer record ids, in entry order.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function persistSigners(string $requestId, SignerEntries $entries): array {
		$store = ['objects' => $this->settingsService->getObjectService()] + $this->records()->signerBinding();

		$signers       = $entries->entries;
		$links         = $entries->links;
		$ids           = [];
		$guardiansLast = array_diff_key($signers, $links) + array_intersect_key($signers, $links);

		foreach ($guardiansLast as $index => $signerData) {
			$signerRecord = $this->recordOf(entry: ['index' => $index, 'data' => (array)$signerData, 'requestId' => $requestId], entries: $entries);
			if (isset($links[$index]) === true) {
				$signerRecord['guardianForSignerId'] = $ids[$links[$index]];
			}

			$ids[$index] = $this->save(record: $signerRecord, store: $store);
		}

		// Back into entry order: array_replace() keeps the key order of its first argument.
		return array_values(array_replace(array_fill_keys(array_keys($signers), ''), $ids));

	}//end persistSigners()

	/**
	 * The signer record one entry becomes, before any guardian link.
	 *
	 * @param array<string, mixed> $entry   The entry's index, its data and the request id.
	 * @param SignerEntries        $entries The entries, for the entry's guardian fields.
	 *
	 * @return array<string, mixed> The signer record.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RecipientRole is the stateless rule for a recipient's role
	 * (sign or accept); an instance would add nothing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	private function recordOf(array $entry, SignerEntries $entries): array {
		$signerData = $entry['data'];
		$identity   = ['userId' => $signerData['userId'] ?? '', 'displayName' => $signerData['displayName'] ?? ''];
		$base       = ['signingRequestId' => $entry['requestId']] + $identity + ['order' => $signerData['order'] ?? $entry['index'], 'status' => 'PENDING'];
		$record     = array_merge($base, $this->reminder, ($entries->fields[$entry['index']] ?? []), $this->contactOf(signerData: $signerData));

		// An accept-only recipient (signing-accept-only-recipient D1).
		if (RecipientRole::accepts(recipient: $signerData) === true) {
			$record['role'] = RecipientRole::ACCEPT;
		}

		return $record;
	}//end recordOf()

	/**
	 * The request's document name and deadline, as far as they are set.
	 *
	 * The signer reminder is rendered from the signer record alone, so it carries
	 * the two things the reminder names.
	 *
	 * @param array<string, mixed> $request The request being stored.
	 *
	 * @return array<string, string> The documentName and deadline that are not empty.
	 *
	 * @spec openspec/specs/document-signing/spec.md#requirement-a-pending-signer-is-reminded-until-they-sign-req-scr-001
	 */
	private function reminderFieldsOf(array $request): array {
		return array_filter(
			[
				'documentName' => trim((string) ($request['documentName'] ?? '')),
				'deadline'     => trim((string) ($request['deadline'] ?? '')),
			]
		);
	}//end reminderFieldsOf()

	/**
	 * The contact fields of one signer entry that are set.
	 *
	 * A signer named by user id alone has no address: `format: email` refuses ''.
	 * An envelope's signer records carry envelopeRef, so the per-document
	 * notification skips them.
	 *
	 * @param array<string, mixed> $signerData The signer entry.
	 *
	 * @return array<string, string> The email, envelopeRef and portalUrl that are not empty.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	private function contactOf(array $signerData): array {
		return array_filter(
			[
				'email'       => trim((string) ($signerData['email'] ?? '')),
				'envelopeRef' => (string) ($signerData['envelopeRef'] ?? ''),
				// Where an accountless signer signs, recorded by the initiating app (signing-turn-mail-carries-a-link 2).
				'portalUrl'   => (new PortalAddress())->absoluteOrEmpty(value: $signerData['portalUrl'] ?? null),
			]
		);
	}//end contactOf()

	/**
	 * Save one signer record, unowned, and return its id.
	 *
	 * @param array<string, mixed> $record The signer record.
	 * @param array<string, mixed> $store  The ObjectService and the signer register and schema.
	 *
	 * @return string The saved record's id.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	private function save(array $record, array $store): string {
		$created = $this->records()->toArray(
			object: $store['objects']->saveObject(
				object: $record,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $store['register'], schema: $store['schema']),
					actor: new SaveActor(unowned: true)
				),
				_rbac: false
			)
		);

		return (string)($created['id'] ?? $created['uuid'] ?? '');
	}//end save()
}//end class
