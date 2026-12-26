<?php

/**
 * Render Engine
 *
 * Reads a generation's `options.engine`: absent or `filinq` is filinq's own
 * render, `vendor:<sourceSlug>` names a document generation source, and any
 * other value is refused.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Vendor
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-render-names-its-engine-req-tev-001
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Vendor;

use Exception;

/**
 * The engine a render names.
 *
 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-render-names-its-engine-req-tev-001
 */
final class RenderEngine {

	/**
	 * Filinq's own engine.
	 *
	 * @var string
	 */
	public const FILINQ = 'filinq';

	/**
	 * The prefix of a vendor engine; the source slug follows it.
	 *
	 * @var string
	 */
	public const VENDOR_PREFIX = 'vendor:';

	/**
	 * The source slug a vendor engine names, or null for filinq's own render.
	 *
	 * @param mixed $engine The `options.engine` value as the caller sent it.
	 *
	 * @return string|null The source slug, or null when filinq renders.
	 *
	 * @throws Exception 400 naming the value when it is no engine.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-a-render-names-its-engine-req-tev-001
	 */
	public function vendorSlug(mixed $engine): ?string {
		if (self::isFilinq(engine: $engine) === true) {
			return null;
		}

		$slug = self::slugOf(engine: $engine);
		if ($slug !== '') {
			return $slug;
		}

		throw new Exception(
			message: 'options.engine ' . self::shown(engine: $engine) . ' is no engine; use "filinq" or "vendor:<sourceSlug>".',
			code: 400
		);

	}//end vendorSlug()

	/**
	 * Whether the `options.engine` value asks for filinq's own rendering: absent, empty or `filinq`.
	 *
	 * @param mixed $engine The `options.engine` value.
	 *
	 * @return bool
	 */
	private static function isFilinq(mixed $engine): bool {
		return $engine === null || $engine === '' || $engine === self::FILINQ;
	}//end isFilinq()

	/**
	 * The source slug after the `vendor:` prefix, empty when the value has none.
	 *
	 * @param mixed $engine The `options.engine` value.
	 *
	 * @return string
	 */
	private static function slugOf(mixed $engine): string {
		if (is_string($engine) === true && str_starts_with($engine, self::VENDOR_PREFIX) === true) {
			return trim(substr($engine, strlen(self::VENDOR_PREFIX)));
		}

		return '';
	}//end slugOf()

	/**
	 * How a refused engine value is named in the error.
	 *
	 * @param mixed $engine The refused value.
	 *
	 * @return string The quoted value, or a description when it is not text.
	 */
	private static function shown(mixed $engine): string {
		if (is_scalar($engine) === true) {
			return '"' . (string) $engine . '"';
		}

		return 'a non-text value';
	}//end shown()

	/**
	 * The engine name of a vendor source slug.
	 *
	 * @param string $slug The source slug.
	 *
	 * @return string `vendor:<slug>`.
	 *
	 * @spec openspec/specs/document-creatie-sjablonen/spec.md#requirement-the-engines-an-instance-offers-are-listed-req-tev-004
	 */
	public function forVendor(string $slug): string {
		return self::VENDOR_PREFIX . $slug;

	}//end forVendor()
}//end class
