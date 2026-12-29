<?php

/**
 * Filinq PresentationCodec
 *
 * Reads and edits presentation shapes, dispatched to the package family.
 *
 * 🔴 Slides are addressed by ID and shapes by ID — never by ordinal position.
 * Slide order is not a stable identity: an agent told to edit "slide 4" and a
 * human who reordered the deck disagree about which slide that is, and the
 * agent edits the wrong one confidently.
 *
 * ⚠️ Speaker notes are a DISTINCT region, not a shape that happens to sit
 * nearby. Drafting talking points must not be able to alter what is on screen,
 * so `region` is explicit on every read and every write, and defaults to the
 * slide rather than to whatever was found first.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Editing
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://filinq.app
 *
 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#2-presentation
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Editing;

use RuntimeException;

/**
 * Cell-free, id-addressed editing for presentations.
 */
class PresentationCodec {

	/**
	 * The regions a shape can live in.
	 *
	 * @var array<int, string>
	 */
	public const REGIONS = ['slide', 'notes'];

	/**
	 * The most shapes one call may write.
	 *
	 * @var int
	 */
	public const MAX_SHAPES_PER_CALL = 100;

	/**
	 * The per-family codecs, tried in order.
	 *
	 * @var array<int, PresentationFamilyCodec>
	 */
	private array $families;

	/**
	 * Constructor.
	 *
	 * @param PackagePartIo $io Package reader/writer.
	 * @param array<int, PresentationFamilyCodec>|null $families Optional override, for tests.
	 */
	public function __construct(PackagePartIo $io, ?array $families = null) {
		$this->families = ($families ?? [new PptxPresentationCodec($io), new OdpPresentationCodec($io)]);
	}//end __construct()

	/**
	 * Whether this codec handles an extension.
	 *
	 * @param string $extension The lower-case file extension.
	 *
	 * @return bool True when handled.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-2.1
	 */
	public function supports(string $extension): bool {
		return ($this->codecFor(extension: $extension) !== null);
	}//end supports()

	/**
	 * Read every text-bearing shape.
	 *
	 * @param string $packageBytes The package.
	 * @param string $extension The file extension.
	 *
	 * @return array<int, array{slide: string, shape: string, region: string, text: string}> The shapes.
	 *
	 * @throws RuntimeException When the extension is not a presentation.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#task-2.1
	 */
	public function readShapes(string $packageBytes, string $extension): array {
		return $this->requireCodec(extension: $extension)->readShapes(packageBytes: $packageBytes);
	}//end readShapes()

	/**
	 * Replace the text of addressed shapes.
	 *
	 * @param string $packageBytes The package.
	 * @param string $extension The file extension.
	 * @param array $edits Each `{slide, shape, text, region?}`.
	 *
	 * @return array{bytes: string, applied: array<int, string>} The result.
	 *
	 * @throws RuntimeException When an edit is refused.
	 *
	 * @spec openspec/changes/archive/2026-10-07-multi-format-editing-tools/tasks.md#2-presentation
	 */
	public function applyShapeEdits(string $packageBytes, string $extension, array $edits): array {
		$this->assertEditCount(edits: $edits);

		$codec = $this->requireCodec(extension: $extension);
		$bytes = $packageBytes;
		$applied = [];

		foreach ($edits as $position => $edit) {
			$result = $this->applyShapeEdit(codec: $codec, call: ['packageBytes' => $bytes, 'edit' => $edit, 'number' => ((int)$position + 1)]);
			$bytes = $result['bytes'];
			$applied[] = $result['label'];
		}

		return ['bytes' => $bytes, 'applied' => $applied];
	}//end applyShapeEdits()

	/**
	 * Refuse an empty call and a call over the per-call limit.
	 *
	 * @param array $edits The shape edits.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When there are none or too many.
	 */
	private function assertEditCount(array $edits): void {
		if ($edits === []) {
			throw new RuntimeException('At least one shape edit is required.');
		}

		if (count($edits) > self::MAX_SHAPES_PER_CALL) {
			throw new RuntimeException(
				sprintf(
					'This call writes %d shapes; the limit is %d. The call is refused rather than '
					. 'truncated — a partial write reports success for edits it never made.',
					count($edits),
					self::MAX_SHAPES_PER_CALL
				)
			);
		}
	}//end assertEditCount()

	/**
	 * Write one addressed shape.
	 *
	 * @param PresentationFamilyCodec                                           $codec The format's codec.
	 * @param array{packageBytes: string, edit: array<string, mixed>, number: int} $call  The package bytes so far, the edit and its place in the call
	 *                                                                                    (from 1).
	 *
	 * @return array{bytes: string, label: string} The new bytes and the applied label.
	 *
	 * @throws RuntimeException When the edit is refused.
	 */
	private function applyShapeEdit(PresentationFamilyCodec $codec, array $call): array {
		$edit    = $call['edit'];
		$address = $this->shapeAddress(edit: $edit, number: $call['number']);
		$bytes = $codec->writeShape(
			packageBytes: $call['packageBytes'],
			slide: $address['slide'],
			shape: $address['shape'],
			region: $address['region'],
			text: (string)($edit['text'] ?? '')
		);

		return ['bytes' => $bytes, 'label' => $address['slide'] . '/' . $address['region'] . '!' . $address['shape']];
	}//end applyShapeEdit()

	/**
	 * The slide, shape and region an edit addresses.
	 *
	 * @param array<string, mixed> $edit   The edit.
	 * @param int                  $number The edit's place in the call, from 1.
	 *
	 * @return array{slide: string, shape: string, region: string} The address.
	 *
	 * @throws RuntimeException When the slide or shape is missing or the region is unknown.
	 */
	private function shapeAddress(array $edit, int $number): array {
		$slide = (string)($edit['slide'] ?? '');
		$shape = (string)($edit['shape'] ?? '');
		$region = strtolower((string)($edit['region'] ?? 'slide'));

		if ($slide === '' || $shape === '') {
			throw new RuntimeException(
				sprintf('Edit %d: both a slide id and a shape id are required.', $number)
			);
		}

		$this->assertKnownRegion(region: $region, number: $number);

		return ['slide' => $slide, 'shape' => $shape, 'region' => $region];

	}//end shapeAddress()

	/**
	 * Refuse an unknown region rather than quietly treating it as the slide:
	 * "notez" must not silently publish talking points on screen.
	 *
	 * @param string $region The lower-cased region.
	 * @param int    $number The edit's place in the call, from 1.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the region is not one of the supported regions.
	 */
	private function assertKnownRegion(string $region, int $number): void {
		if (in_array($region, self::REGIONS, true) === false) {
			throw new RuntimeException(
				sprintf(
					'Edit %d: unknown region "%s". Supported: %s.',
					$number,
					$region,
					implode(', ', self::REGIONS)
				)
			);
		}
	}//end assertKnownRegion()

	/**
	 * The codec for an extension, or null.
	 *
	 * @param string $extension The file extension.
	 *
	 * @return PresentationFamilyCodec|null The codec, or null.
	 */
	private function codecFor(string $extension): ?PresentationFamilyCodec {
		foreach ($this->families as $codec) {
			if ($codec->supports(extension: $extension) === true) {
				return $codec;
			}
		}

		return null;
	}//end codecFor()

	/**
	 * The codec for an extension, refusing by name when absent.
	 *
	 * @param string $extension The file extension.
	 *
	 * @return PresentationFamilyCodec The codec.
	 *
	 * @throws RuntimeException When unsupported.
	 */
	private function requireCodec(string $extension): PresentationFamilyCodec {
		$codec = $this->codecFor(extension: $extension);
		if ($codec === null) {
			throw new RuntimeException(
				sprintf('"%s" is not a presentation this codec edits. Supported: pptx, odp.', $extension)
			);
		}

		return $codec;
	}//end requireCodec()
}//end class
