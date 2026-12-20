<?php

/**
 * Upload Policy Service
 *
 * The one place that answers whether a file may be stored. The policy is an
 * administered object rather than a list in code, and every write path asks the
 * same question of the same object: the API, the intake channels and the
 * upload surface. A policy enforced on one of four paths is not a policy.
 *
 * The media type is read from the BYTES. A .exe renamed to bijlage.pdf is the
 * case this check exists for, and reading the name would pass it.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use finfo;
use OCA\Filinq\Exception\UploadRefusedException;
use OCA\Filinq\Kernel\Contracts\UploadPolicyServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Checks one upload against the administered policy.
 *
 * @category Service
 * @package  OCA\Filinq\Service
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
 */
class UploadPolicyService implements UploadPolicyServiceInterface {

	/**
	 * Constructor.
	 *
	 * @param DocumentObjectServiceResolver $objectResolver Resolver for OpenRegister's ObjectService.
	 * @param LoggerInterface $logger Logger for diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DocumentObjectServiceResolver $objectResolver,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Check one file against the active policy, or refuse it.
	 *
	 * @param string $fileName The name the file arrived under.
	 * @param string $contents The bytes, which is what the media type is read from.
	 *
	 * @return array<string, mixed> What the check found: the detected type and the policy that allowed it.
	 *
	 * @throws UploadRefusedException When the policy refuses the file.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function check(string $fileName, string $contents): array {
		$policy = $this->activePolicy();
		if ($policy === null) {
			// No policy is not a refusal. An instance that never declared one
			// worked before this change and keeps working; refusing everything
			// on an undeclared policy would take every upload down on upgrade.
			return ['detectedType' => $this->detect(contents: $contents), 'policy' => '', 'checked' => false];
		}

		$name = (string)($policy['name'] ?? '');

		$this->refuseOversize(contents: $contents, policy: $policy, name: $name);
		$this->refuseExtension(fileName: $fileName, policy: $policy, name: $name);

		$detected = $this->detect(contents: $contents);
		if ($detected === '') {
			return $this->unreadableType(fileName: $fileName, policy: $policy, name: $name);
		}

		$this->refuseMediaType(detected: $detected, policy: $policy, name: $name);

		return ['detectedType' => $detected, 'policy' => $name, 'checked' => true];

	}//end check()

	/**
	 * Refuse a file the policy says is too big.
	 *
	 * @param string $contents The bytes.
	 * @param array<string, mixed> $policy The policy in force.
	 * @param string $name The policy's name, for the refusal.
	 *
	 * @return void
	 *
	 * @throws UploadRefusedException When the file is over the ceiling.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function refuseOversize(string $contents, array $policy, string $name): void {
		$size = strlen($contents);
		$maximum = (int)($policy['maxSizeBytes'] ?? 0);
		if ($maximum <= 0 || $size <= $maximum) {
			return;
		}

		throw new UploadRefusedException(
			message: 'This file is ' . $this->megabytes(bytes: $size)
				. ' and the policy allows ' . $this->megabytes(bytes: $maximum) . '.',
			detectedType: '',
			policy: $name
		);

	}//end refuseOversize()

	/**
	 * Refuse a file whose extension the policy does not allow.
	 *
	 * @param string $fileName The name it arrived under.
	 * @param array<string, mixed> $policy The policy in force.
	 * @param string $name The policy's name, for the refusal.
	 *
	 * @return void
	 *
	 * @throws UploadRefusedException When the extension is not on the list.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function refuseExtension(string $fileName, array $policy, string $name): void {
		$extensions = $this->stringList(value: ($policy['allowedExtensions'] ?? []));
		$extension = strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION));
		if ($extensions === [] || in_array($extension, $extensions, true) === true) {
			return;
		}

		$named = '.' . $extension;
		if ($extension === '') {
			$named = 'a file without an extension';
		}

		throw new UploadRefusedException(
			message: 'The policy does not allow ' . $named . '.',
			detectedType: '',
			policy: $name
		);

	}//end refuseExtension()

	/**
	 * What to do with a file whose type could not be read from its bytes.
	 *
	 * @param string $fileName The name it arrived under.
	 * @param array<string, mixed> $policy The policy in force.
	 * @param string $name The policy's name, for the refusal.
	 *
	 * @return array{detectedType: string, policy: string, checked: bool} The verdict, when the policy allows it.
	 *
	 * @throws UploadRefusedException When the policy refuses unreadable types.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function unreadableType(string $fileName, array $policy, string $name): array {
		if (($policy['refuseUnknownType'] ?? true) === true) {
			throw new UploadRefusedException(
				message: 'The type of this file could not be read from its contents, and the policy refuses those.',
				detectedType: '',
				policy: $name
			);
		}

		$this->logger->warning(
			message: '[UploadPolicyService] stored a file whose type could not be read, as the policy allows',
			context: ['file' => __FILE__, 'line' => __LINE__, 'fileName' => $fileName]
		);

		return ['detectedType' => '', 'policy' => $name, 'checked' => true];

	}//end unreadableType()

	/**
	 * Refuse a file whose media type the policy does not allow.
	 *
	 * @param string $detected The type read from the bytes.
	 * @param array<string, mixed> $policy The policy in force.
	 * @param string $name The policy's name, for the refusal.
	 *
	 * @return void
	 *
	 * @throws UploadRefusedException When the type is not on the list.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function refuseMediaType(string $detected, array $policy, string $name): void {
		$types = $this->stringList(value: ($policy['allowedMediaTypes'] ?? []));
		if ($types === [] || in_array($detected, $types, true) === true) {
			return;
		}

		throw new UploadRefusedException(
			message: 'This file is a ' . $detected . ', which the policy does not allow.',
			detectedType: $detected,
			policy: $name
		);

	}//end refuseMediaType()

	/**
	 * The policy in force, or null when none is declared.
	 *
	 * @return array<string, mixed>|null The active policy.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	public function activePolicy(): ?array {
		$results = $this->activePolicyRows();
		if (is_array($results) === false || $results === []) {
			return null;
		}

		return $this->policyOf(row: $results[0]);

	}//end activePolicy()

	/**
	 * The stored rows of the active upload policy; null when they cannot be read.
	 *
	 * @return mixed The search result, or null after a failed read.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function activePolicyRows(): mixed {
		try {
			// 🔴 SLUGS GO THROUGH `searchObjectsBySlug`, NEVER `searchObjects`.
			// `searchObjects` answers a slug with zero rows and no error, so
			// activePolicy() was always null, check() returned
			// `checked: false` and every upload passed unexamined on an
			// instance that had declared a policy.
			$results = $this->objectResolver->slugSearch()->search(
				register: IntakeRepository::REGISTER,
				schema: self::SCHEMA,
				filters: ['active' => true]
			);
		} catch (Throwable $e) {
			$this->logUnreadablePolicy(failure: $e);

			return null;
		}

		return $results;
	}//end activePolicyRows()

	/**
	 * Log an upload policy that could not be read.
	 *
	 * @param Throwable $failure The read failure.
	 *
	 * @return void
	 */
	private function logUnreadablePolicy(Throwable $failure): void {
		$this->logger->warning(
			message: '[UploadPolicyService] could not read the upload policy',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $failure->getMessage()]
		);

	}//end logUnreadablePolicy()

	/**
	 * The policy fields of one stored row, whether it is an entity, an array or an envelope around `object`.
	 *
	 * @param mixed $row The first search row.
	 *
	 * @return array<string, mixed>|null The policy, or null when the row is not one.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function policyOf(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === false) {
			return null;
		}

		if (isset($row['object']) === true && is_array($row['object']) === true) {
			return $row['object'];
		}

		return $row;
	}//end policyOf()

	/**
	 * The media type of some bytes.
	 *
	 * @param string $contents The bytes.
	 *
	 * @return string The media type, or an empty string when it could not be read.
	 *
	 * @spec openspec/changes/archive/2026-10-09-case-documents-and-the-flat-list/specs/document-register/spec.md
	 */
	private function detect(string $contents): string {
		if ($contents === '') {
			return '';
		}

		try {
			$info = new finfo(FILEINFO_MIME_TYPE);
			$detected = $info->buffer($contents);
		} catch (Throwable $e) {
			return '';
		}

		if (is_string($detected) === false || $detected === '' || $detected === 'application/octet-stream') {
			return '';
		}

		return $detected;

	}//end detect()

	/**
	 * Read a declared list into lower-case strings.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return array<int, string> The list.
	 *
	 * @spec exclude Shape adapter over a declared list; no behaviour of its own.
	 */
	private function stringList(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		$list = [];
		foreach ($value as $item) {
			$item = strtolower(trim((string)$item));
			if ($item !== '') {
				$list[] = $item;
			}
		}

		return $list;

	}//end stringList()

	/**
	 * A byte count in megabytes, for a sentence somebody reads.
	 *
	 * @param int $bytes The byte count.
	 *
	 * @return string The size.
	 *
	 * @spec exclude Formatting helper.
	 */
	private function megabytes(int $bytes): string {
		return (string)round(((float)$bytes / 1048576.0), 1) . ' MB';

	}//end megabytes()
}//end class
