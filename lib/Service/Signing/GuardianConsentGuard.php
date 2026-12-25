<?php

/**
 * Guardian Consent Guard
 *
 * A signer under the age of consent signs only with a guardian beside them.
 * This guard holds that rule at the three moments it can break: when a
 * request is created, when a signer acts, and when the request completes.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Signing
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Signing;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\Filinq\Service\SettingsService;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use RuntimeException;

/**
 * Guards signatures by signers under the age of consent.
 *
 * A guardian is a signer record on the same request with `role: guardian`
 * and `guardianForSignerId`. The guardian acts through the same `sign()` path,
 * and so the same identity rails, as every other signer; this guard adds only
 * what is specific to guardians. Refusals at an act are RuntimeExceptions with
 * code 403 and happen before anything is written.
 *
 * `SigningService` takes this guard as a required dependency rather than a
 * nullable seam: a safety rule that silently does nothing when unwired is the
 * failure the guard exists to prevent.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Signing
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
 */
class GuardianConsentGuard {

	/**
	 * The assurance levels an identity can carry, weakest first.
	 *
	 * @var list<string>
	 */
	private const ASSURANCES = ['low', 'substantial', 'high'];

	/**
	 * Answers which age applies and whether a signer was under it.
	 *
	 * @var GuardianAgePolicy
	 */
	private readonly GuardianAgePolicy $agePolicy;

	/**
	 * Validates the signer entries of a new request.
	 *
	 * @var GuardianEntryPreparer
	 */
	private readonly GuardianEntryPreparer $preparer;

	/**
	 * Builds the consent basis of a completing request.
	 *
	 * @var ConsentBasisBuilder
	 */
	private readonly ConsentBasisBuilder $basisBuilder;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService Reads the configured age and loads signer records.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
	) {
		$this->agePolicy = new GuardianAgePolicy(settingsService: $settingsService);
		$this->preparer = new GuardianEntryPreparer(agePolicy: $this->agePolicy);
		$this->basisBuilder = new ConsentBasisBuilder(agePolicy: $this->agePolicy);

	}//end __construct()

	/**
	 * The age of consent that applies to a request.
	 *
	 * @param array<string, mixed> $data The request, or its creation payload.
	 *
	 * @return int The configured age (default 16), raised to the request's own when that is higher.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function appliedAge(array $data): int {
		return $this->agePolicy->appliedAge(data: $data);

	}//end appliedAge()

	/**
	 * Validate the signer entries of a new request and link guardians to signers.
	 *
	 * @param array<int|string, mixed> $signers The signer entries as the consumer sent them.
	 * @param int $age The age of consent that applies.
	 * @param DateTimeImmutable $now The moment of creation.
	 *
	 * @return array{fields: array<int|string, array<string, mixed>>, links: array<int|string, int|string>}
	 *
	 * @throws InvalidArgumentException With code 400 when an entry is invalid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function prepareSigners(array $signers, int $age, DateTimeImmutable $now): array {
		return $this->preparer->prepare(signers: $signers, age: $age, now: $now);

	}//end prepareSigners()

	/**
	 * Guard one signing act, before anything is written.
	 *
	 * @param string $requestId The signing request id.
	 * @param array<string, mixed> $request The signing request.
	 * @param array<string, mixed> $signer The authorised signer record about to sign.
	 * @param array<string, mixed>|null $verifiedActor The verified portal actor, or null for a Nextcloud session.
	 * @param DateTimeImmutable $now The moment of the act.
	 *
	 * @return array{record: array<string, mixed>, audit: array<string, mixed>}
	 *     Fields to add to the signer record, and audit metadata; both [] for
	 *     a signer outside the rule.
	 *
	 * @throws RuntimeException With code 403 when the act must be refused.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function guardSigningAct(
		string $requestId,
		array $request,
		array $signer,
		?array $verifiedActor,
		DateTimeImmutable $now,
	): array {
		if (($signer['role'] ?? '') === 'guardian') {
			return $this->guardGuardianAct(requestId: $requestId, request: $request, guardian: $signer, verifiedActor: $verifiedActor, now: $now);
		}

		$age = $this->agePolicy->appliedAge(data: $request);
		if ($this->isUnderAge(person: $signer, when: ['age' => $age, 'now' => $now]) === false) {
			return ['record' => [], 'audit' => []];
		}

		$guardianIds = $this->requireGuardians(request: $request, under: ['signer' => $signer, 'age' => $age]);

		return $this->actedFor(
			who: ['signer' => $signer, 'verifiedActor' => $verifiedActor, 'now' => $now],
			consent: ['required' => true, 'guardianConsentAge' => $age, 'guardianSignerIds' => $guardianIds]
		);

	}//end guardSigningAct()

	/**
	 * The consent basis of a request whose signers have all signed.
	 *
	 * @param array<string, mixed> $request The completing request.
	 * @param array<string, array<string, mixed>> $signers Its signer records, keyed by signer record id.
	 *
	 * @return list<array<string, mixed>> One entry per signer who signed under the age; [] when there is none.
	 *
	 * @throws RuntimeException With code 409 when a signer signed under the age and no guardian acted for them.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function consentBasis(array $request, array $signers): array {
		return $this->basisBuilder->build(request: $request, signers: $signers);

	}//end consentBasis()

	/**
	 * The completing request, with its consent basis when it has one.
	 *
	 * A request between adults comes back unchanged, so neither the stored
	 * request nor the artifact assertion gains a field it did not have.
	 *
	 * @param array<string, mixed> $request The completing request.
	 * @param array<string, array<string, mixed>> $signers Its signer records, keyed by signer record id.
	 *
	 * @return array<string, mixed> The request, with `consentBasis` set when a signer signed under the age.
	 *
	 * @throws RuntimeException With code 409 when a signer signed under the age and no guardian acted for them.
	 *
	 * @spec openspec/changes/archive/2026-11-24-signer-identity-rails/specs/signer-identity-rails/spec.md
	 */
	public function withConsentBasis(array $request, array $signers): array {
		$basis = $this->consentBasis(request: $request, signers: $signers);
		if ($basis !== []) {
			$request['consentBasis'] = $basis;
		}

		return $request;

	}//end withConsentBasis()

	/**
	 * Guard a guardian's act.
	 *
	 * @param string $requestId The signing request id.
	 * @param array<string, mixed> $request The signing request.
	 * @param array<string, mixed> $guardian The guardian's signer record.
	 * @param array<string, mixed>|null $verifiedActor The verified portal actor, or null.
	 * @param DateTimeImmutable $now The moment of the act.
	 *
	 * @return array{record: array<string, mixed>, audit: array<string, mixed>}
	 *
	 * @throws RuntimeException With code 403 when the guardian may not act.
	 */
	private function guardGuardianAct(
		string $requestId,
		array $request,
		array $guardian,
		?array $verifiedActor,
		DateTimeImmutable $now,
	): array {
		$age = $this->agePolicy->appliedAge(data: $request);
		$minorId = $this->minorOf(act: ['requestId' => $requestId, 'request' => $request, 'age' => $age, 'now' => $now], guardian: $guardian);

		return $this->actedFor(
			who: ['signer' => $guardian, 'verifiedActor' => $verifiedActor, 'now' => $now],
			consent: [
				'role' => 'guardian',
				'guardianAct' => (string)($guardian['guardianAct'] ?? 'co-sign'),
				'guardianForSignerId' => $minorId,
			]
		);

	}//end guardGuardianAct()

	/**
	 * The ids of the guardians beside a signer under the age.
	 *
	 * @param array<string, mixed>                          $request The signing request.
	 * @param array{signer: array<string, mixed>, age: int} $under   The signer under the age and the applied age.
	 *
	 * @return list<string> The guardian signer record ids; never empty.
	 *
	 * @throws RuntimeException With code 403 when the request names no guardian for the signer.
	 */
	private function requireGuardians(array $request, array $under): array {
		$guardianIds = $this->guardiansFor(request: $request, signerId: (string)($under['signer']['id'] ?? ''));
		if ($guardianIds === []) {
			throw new RuntimeException(
				'A signer under ' . $under['age'] . ' signs only with a guardian, and this request names no guardian for them',
				403
			);
		}

		return $guardianIds;

	}//end requireGuardians()

	/**
	 * The id of the signer a guardian acts for, once the guardian may act.
	 *
	 * @param array{requestId: string, request: array<string, mixed>, age: int, now: DateTimeImmutable} $act The request record id, the signing
	 *                                                                                                       request, the applied age and the moment
	 *                                                                                                       of the act.
	 * @param array<string, mixed>                                                                      $guardian The guardian signer record.
	 *
	 * @return string The signer record id the guardian acts for.
	 *
	 * @throws RuntimeException With code 403 when the guardian may not act.
	 */
	private function minorOf(array $act, array $guardian): string {
		if ($this->isUnderAge(person: $guardian, when: ['age' => $act['age'], 'now' => $act['now']]) === true) {
			throw new RuntimeException('A guardian must have reached the age of ' . $act['age'], 403);
		}

		$minorId = (string)($guardian['guardianForSignerId'] ?? '');
		$minor = $this->signerOnRequest(requestId: $act['requestId'], request: $act['request'], signerId: $minorId);
		if ($minor === null) {
			throw new RuntimeException('This guardian record points at no signer on this request', 403);
		}

		if ($this->samePerson(first: $guardian, second: $minor) === true) {
			throw new RuntimeException('A signer cannot act as their own guardian', 403);
		}

		return $minorId;

	}//end minorOf()

	/**
	 * Whether a person has a birth date on record.
	 *
	 * @param array<string, mixed> $person The signer record.
	 *
	 * @return bool True when a birth date is present.
	 */
	private function hasBirthDate(array $person): bool {
		return (string)($person['birthDate'] ?? '') !== '';

	}//end hasBirthDate()

	/**
	 * Whether a person with a birth date is under the age at the moment.
	 *
	 * @param array<string, mixed>                        $person The signer record.
	 * @param array{age: int, now: DateTimeImmutable} $when   The applied age and the moment of the act.
	 *
	 * @return bool True when the person has a birth date and is under the age.
	 */
	private function isUnderAge(array $person, array $when): bool {
		if ($this->hasBirthDate(person: $person) === false) {
			return false;
		}

		return $this->agePolicy->isUnderAge(birthDate: (string)$person['birthDate'], age: $when['age'], moment: $when['now']);

	}//end isUnderAge()

	/**
	 * The signer record fields and audit metadata of an act under the consent rule.
	 *
	 * @param array{signer: array<string, mixed>, verifiedActor: array<string, mixed>|null, now: DateTimeImmutable} $who The acting signer record,
	 *                                                                                                                   the verified portal actor
	 *                                                                                                                   (or null) and the moment of
	 *                                                                                                                   the act.
	 * @param array<string, mixed>                                                                                $consent The guardian consent
	 *                                                                                                                     audit entry.
	 *
	 * @return array{record: array<string, mixed>, audit: array<string, mixed>}
	 */
	private function actedFor(array $who, array $consent): array {
		return [
			'record' => ['actingIdentity' => $this->actingIdentity(signer: $who['signer'], verifiedActor: $who['verifiedActor'], now: $who['now'])],
			'audit' => ['guardianConsent' => $consent],
		];

	}//end actedFor()

	/**
	 * The ids of the guardian records on this request that stand beside a signer.
	 *
	 * @param array<string, mixed> $request The signing request.
	 * @param string $signerId The signer record id.
	 *
	 * @return list<string> The guardian signer record ids; a guardian who declined does not count.
	 */
	private function guardiansFor(array $request, string $signerId): array {
		$guardianIds = [];
		foreach ((array)($request['signerIds'] ?? []) as $candidateId) {
			$candidateId = (string)$candidateId;
			if ($candidateId === '' || $candidateId === $signerId) {
				continue;
			}

			$candidate = $this->loadSigner(signerId: $candidateId);
			if ($this->standsAsGuardianFor(candidate: $candidate, signerId: $signerId) === true) {
				$guardianIds[] = $candidateId;
			}
		}

		return $guardianIds;

	}//end guardiansFor()

	/**
	 * Whether a signer is a guardian for this signer who has not declined.
	 *
	 * @param array<string, mixed> $candidate The candidate's signer record.
	 * @param string               $signerId  The signer they would stand beside.
	 *
	 * @return bool True when they stand as guardian.
	 */
	private function standsAsGuardianFor(array $candidate, string $signerId): bool {
		$standsHere = ($candidate['guardianForSignerId'] ?? '') === $signerId;

		return ($candidate['role'] ?? '') === 'guardian' && $standsHere === true && ($candidate['status'] ?? '') !== 'DECLINED';

	}//end standsAsGuardianFor()

	/**
	 * Load a signer record that belongs to this request.
	 *
	 * @param string $requestId The signing request id.
	 * @param array<string, mixed> $request The signing request.
	 * @param string $signerId The signer record id.
	 *
	 * @return array<string, mixed>|null The record, or null when it is not a signer on this request.
	 */
	private function signerOnRequest(string $requestId, array $request, string $signerId): ?array {
		if ($signerId === '' || in_array($signerId, (array)($request['signerIds'] ?? []), true) === false) {
			return null;
		}

		$signer = $this->loadSigner(signerId: $signerId);
		if (($signer['signingRequestId'] ?? '') !== $requestId) {
			return null;
		}

		return $signer;

	}//end signerOnRequest()

	/**
	 * Is this the same person, by Nextcloud user id or by email.
	 *
	 * @param array<string, mixed> $first One signer record.
	 * @param array<string, mixed> $second The other signer record.
	 *
	 * @return bool True when the user ids or the emails match.
	 */
	private function samePerson(array $first, array $second): bool {
		$firstUid = (string)($first['userId'] ?? '');
		$firstEmail = (string)($first['email'] ?? '');
		$sameUid = $firstUid !== '' && $firstUid === (string)($second['userId'] ?? '');
		$sameEmail = $firstEmail !== '' && strcasecmp($firstEmail, (string)($second['email'] ?? '')) === 0;

		return $sameUid === true || $sameEmail === true;

	}//end samePerson()

	/**
	 * The identity the rails resolved for this act, and nothing more identifying.
	 *
	 * Identity evidence from the signer-authentication seam wins when the
	 * record carries it. Otherwise a portal actor is `portaliq` at the
	 * verified trust, and a Nextcloud session is `nextcloud-session` at `low`.
	 * No pseudonym, no subject reference and no token leave this method.
	 *
	 * @param array<string, mixed> $signer The signer record.
	 * @param array<string, mixed>|null $verifiedActor The verified portal actor, or null.
	 * @param DateTimeImmutable $now The moment of the act.
	 *
	 * @return array{provider: string, assurance: string, authenticatedAt: string}
	 */
	private function actingIdentity(array $signer, ?array $verifiedActor, DateTimeImmutable $now): array {
		$moment = $now->format(DateTimeInterface::ATOM);
		$evidence = $signer['identityEvidence'] ?? null;
		if (is_array($evidence) === true && (string)($evidence['provider'] ?? '') !== '') {
			return [
				'provider' => (string)$evidence['provider'],
				'assurance' => $this->assurance(value: ($evidence['assurance'] ?? '')),
				'authenticatedAt' => (string)($evidence['authenticatedAt'] ?? $moment),
			];
		}

		if ($verifiedActor !== null) {
			return [
				'provider' => 'portaliq',
				'assurance' => $this->assurance(value: ($verifiedActor['trust'] ?? '')),
				'authenticatedAt' => $moment,
			];
		}

		return ['provider' => 'nextcloud-session', 'assurance' => 'low', 'authenticatedAt' => $moment];

	}//end actingIdentity()

	/**
	 * An assurance level, where anything undeclared degrades to the weakest.
	 *
	 * @param mixed $value The candidate level.
	 *
	 * @return string `low`, `substantial` or `high`.
	 */
	private function assurance(mixed $value): string {
		if (in_array($value, self::ASSURANCES, true) === true) {
			return (string)$value;
		}

		return 'low';

	}//end assurance()

	/**
	 * Load one signer record as an array.
	 *
	 * @param string $signerId The signer record id.
	 *
	 * @return array<string, mixed> The record, or [] when it does not exist.
	 *
	 * @throws RuntimeException When the signer record binding is not configured.
	 */
	private function loadSigner(string $signerId): array {
		$binding = $this->settingsService->resolveSignerRecordBinding();
		if ($binding === null) {
			throw new RuntimeException('Signer record register/schema not configured');
		}

		$object = $this->settingsService->getObjectService()->find(
			id: $signerId,
			options: new ObjectFindOptions(register: $binding['register'], schema: $binding['schema']),
			_rbac: false
		);

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return (array)$object;

	}//end loadSigner()
}//end class
