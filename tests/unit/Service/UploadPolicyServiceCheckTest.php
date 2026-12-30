<?php

/**
 * Upload policy check tests
 *
 * @category  Test
 * @package   OCA\Filinq\Tests\Unit\Service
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

namespace OCA\Filinq\Tests\Unit\Service;

use JsonSerializable;
use OCA\Filinq\Exception\UploadRefusedException;
use OCA\Filinq\Service\DocumentObjectServiceResolver;
use OCA\Filinq\Service\SlugSearch;
use OCA\Filinq\Service\UploadPolicyService;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * UploadPolicyService::check() measures an upload against the active upload policy:
 * size, extension, the type read from the contents, and what to do with an unreadable type.
 */
#[CoversClass(UploadPolicyService::class)]
#[UsesClass(UploadRefusedException::class)]
#[UsesClass(SlugSearch::class)]
class UploadPolicyServiceCheckTest extends TestCase {

	private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";

	/**
	 * The service over an object store whose slug search answers these rows.
	 *
	 * @param mixed                $rows   What the search answers.
	 * @param LoggerInterface|null $logger The logger, or a mock that expects nothing in particular.
	 *
	 * @return UploadPolicyService
	 */
	private function service(mixed $rows, ?LoggerInterface $logger = null): UploadPolicyService {
		$objects = $this->createMock(originalClassName: ObjectService::class);
		if ($rows instanceof RuntimeException === true) {
			$objects->method('searchObjectsBySlug')->willThrowException(exception: $rows);
		} else {
			$objects->method('searchObjectsBySlug')->willReturn(value: $rows);
		}

		$resolver = $this->createMock(originalClassName: DocumentObjectServiceResolver::class);
		$resolver->method('resolve')->willReturn(value: $objects);

		return new UploadPolicyService(
			objectResolver: $resolver,
			logger: ($logger ?? $this->createMock(originalClassName: LoggerInterface::class))
		);
	}

	/**
	 * A service whose one active policy is this.
	 *
	 * @param array<string, mixed> $policy The policy.
	 *
	 * @return UploadPolicyService
	 */
	private function withPolicy(array $policy): UploadPolicyService {
		return $this->service(rows: [['name' => 'Uploads'] + $policy]);
	}

	/**
	 * The refusal check() throws for this upload.
	 *
	 * @param UploadPolicyService $service  The service.
	 * @param string              $fileName The file name.
	 * @param string              $contents The contents.
	 *
	 * @return UploadRefusedException
	 */
	private function refusal(UploadPolicyService $service, string $fileName, string $contents): UploadRefusedException {
		try {
			$service->check(fileName: $fileName, contents: $contents);
		} catch (UploadRefusedException $refused) {
			return $refused;
		}

		$this->fail(message: 'The upload was not refused.');
	}

	/**
	 * Without a policy nothing is refused: the type is still read, and the answer says it was not checked.
	 *
	 * @return void
	 */
	public function testWithoutAPolicyTheUploadIsNotChecked(): void {
		$this->assertSame(
			expected: ['detectedType' => 'application/pdf', 'policy' => '', 'checked' => false],
			actual: $this->service(rows: [])->check(fileName: 'a.exe', contents: self::PDF)
		);
	}

	/**
	 * A policy that cannot be read is logged and treated as no policy.
	 *
	 * @return void
	 */
	public function testAnUnreadablePolicyIsLoggedAndTreatedAsNone(): void {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains(string: 'could not read the upload policy'),
			$this->callback(callback: static fn (array $context): bool => $context['error'] === 'store down')
		);

		$service = $this->service(rows: new RuntimeException(message: 'store down'), logger: $logger);

		$this->assertNull(actual: $service->activePolicy());
	}

	/**
	 * A row given as an object, or wrapped under `object`, is read as the policy itself.
	 *
	 * @return void
	 */
	public function testAPolicyRowIsUnwrapped(): void {
		$row = new class implements JsonSerializable {
			/**
			 * The row as OpenRegister serialises it.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['object' => ['name' => 'Wrapped', 'active' => true]];
			}
		};

		$this->assertSame(expected: ['name' => 'Wrapped', 'active' => true], actual: $this->service(rows: [$row])->activePolicy());
		$this->assertNull(actual: $this->service(rows: ['not a row'])->activePolicy());
	}

	/**
	 * An upload that meets every rule is checked, with the type read and the policy named.
	 *
	 * @return void
	 */
	public function testAnAllowedUploadIsChecked(): void {
		$service = $this->withPolicy(
			policy: ['allowedExtensions' => [' PDF '], 'allowedMediaTypes' => ['Application/PDF'], 'maxSizeBytes' => 1048576]
		);

		$this->assertSame(
			expected: ['detectedType' => 'application/pdf', 'policy' => 'Uploads', 'checked' => true],
			actual: $service->check(fileName: 'Besluit.PDF', contents: self::PDF)
		);
	}

	/**
	 * An upload above the maximum size is refused with both sizes in megabytes.
	 *
	 * @return void
	 */
	public function testAnOversizeUploadIsRefused(): void {
		$refused = $this->refusal(
			service: $this->withPolicy(policy: ['maxSizeBytes' => 1048576]),
			fileName: 'big.pdf',
			contents: str_repeat(string: 'a', times: 1572864)
		);

		$this->assertSame(expected: 'This file is 1.5 MB and the policy allows 1 MB.', actual: $refused->getMessage());
		$this->assertSame(expected: 'Uploads', actual: $refused->getPolicy());
		$this->assertSame(expected: '', actual: $refused->getDetectedType());
	}

	/**
	 * An extension outside the list is refused, and a file without one is named as such.
	 *
	 * @return void
	 */
	public function testAnExtensionOutsideTheListIsRefused(): void {
		$service = $this->withPolicy(policy: ['allowedExtensions' => ['pdf']]);

		$this->assertSame(
			expected: 'The policy does not allow .docx.',
			actual: $this->refusal(service: $service, fileName: 'brief.docx', contents: self::PDF)->getMessage()
		);
		$this->assertSame(
			expected: 'The policy does not allow a file without an extension.',
			actual: $this->refusal(service: $service, fileName: 'README', contents: self::PDF)->getMessage()
		);
	}

	/**
	 * A type read from the contents that is not allowed is refused and named.
	 *
	 * @return void
	 */
	public function testAMediaTypeOutsideTheListIsRefused(): void {
		$refused = $this->refusal(
			service: $this->withPolicy(policy: ['allowedMediaTypes' => ['application/pdf']]),
			fileName: 'notes.pdf',
			contents: "plain words, not a document\n"
		);

		$this->assertSame(expected: 'This file is a text/plain, which the policy does not allow.', actual: $refused->getMessage());
		$this->assertSame(expected: 'text/plain', actual: $refused->getDetectedType());
	}

	/**
	 * Contents whose type cannot be read are refused unless the policy allows them,
	 * and then they are stored with a warning.
	 *
	 * @return void
	 */
	public function testAnUnreadableTypeIsRefusedUnlessThePolicyAllowsIt(): void {
		$refused = $this->refusal(service: $this->withPolicy(policy: []), fileName: 'empty.pdf', contents: '');
		$this->assertStringContainsString(needle: 'could not be read', haystack: $refused->getMessage());

		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$lenient = $this->service(rows: [['name' => 'Lenient', 'refuseUnknownType' => false]], logger: $logger);

		$this->assertSame(
			expected: ['detectedType' => '', 'policy' => 'Lenient', 'checked' => true],
			actual: $lenient->check(fileName: 'empty.pdf', contents: '')
		);
	}
}
