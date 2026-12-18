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
	 * Constructor.
	 *
	 * @param SettingsServiceInterface $settingsService Owns the register bindings and the ObjectService.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsServiceInterface $settingsService,
	) {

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
		$objectService = $this->settingsService->getObjectService();
		['register' => $signerRegister, 'schema' => $signerSchema] = $this->records()->signerBinding();

		$signers = $entries->entries;
		$links = $entries->links;
		$ids = [];
		$guardiansLast = array_diff_key($signers, $links) + array_intersect_key($signers, $links);

		foreach ($guardiansLast as $index => $signerData) {
			$signerData = (array)$signerData;
			$signerRecord = array_merge(
				[
					'signingRequestId' => $requestId,
					'userId' => $signerData['userId'] ?? '',
					'displayName' => $signerData['displayName'] ?? '',
					'order' => $signerData['order'] ?? $index,
					'status' => 'PENDING',
				],
				($entries->fields[$index] ?? []),
				// A signer named by user id alone has no address: `format: email` refuses ''.
				// An envelope's signer records carry envelopeRef, so the per-document notification skips them.
				array_filter(
					[
						'email' => trim((string) ($signerData['email'] ?? '')),
						'envelopeRef' => (string) ($signerData['envelopeRef'] ?? ''),
						// Where an accountless signer signs, recorded by the initiating app (signing-turn-mail-carries-a-link 2).
						'portalUrl' => (new PortalAddress())->absoluteOrEmpty(value: $signerData['portalUrl'] ?? null),
					]
				)
			);

			if (isset($links[$index]) === true) {
				$signerRecord['guardianForSignerId'] = $ids[$links[$index]];
			}

			// An accept-only recipient (signing-accept-only-recipient D1).
			if (RecipientRole::accepts(recipient: $signerData) === true) {
				$signerRecord['role'] = RecipientRole::ACCEPT;
			}

			$created = $this->records()->toArray(
				object: $objectService->saveObject(
					object: $signerRecord,
					options: new ObjectSaveOptions(
						target: new ObjectFindTarget(register: $signerRegister, schema: $signerSchema),
						actor: new SaveActor(unowned: true)
					),
					_rbac: false
				)
			);
			$ids[$index] = (string)($created['id'] ?? $created['uuid'] ?? '');
		}//end foreach

		// Back into entry order: array_replace() keeps the key order of its first argument.
		return array_values(array_replace(array_fill_keys(array_keys($signers), ''), $ids));

	}//end persistSigners()
}//end class
