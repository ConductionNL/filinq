<?php

/**
 * Engine Review Refusal
 *
 * OpenRegister refuses a copy nobody checked (REQ-RRS-002). This turns that
 * refusal into filinq's RedactionNotReviewedException, so every path answers it
 * the same way, and asks OpenRegister's gate directly on a write path that does
 * not pass it.
 *
 * @category  Service
 * @package   OCA\Filinq\Service\Review
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\Filinq\Service\Review;

use OCA\Filinq\Exception\RedactionNotReviewedException;
use OCA\Filinq\Service\OpenRegisterServiceLocator;
use Throwable;

/**
 * OpenRegister's review refusal, as filinq's.
 *
 * @category Service
 * @package  OCA\Filinq\Service\Review
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 *
 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
 */
final class EngineReviewRefusal {

	/**
	 * OpenRegister's refusal when a document has not been checked (REQ-RRS-002).
	 */
	public const ENGINE_REFUSAL = 'OCA\OpenRegister\Exception\ReviewRequiredException';

	/**
	 * OpenRegister's review gate, asked directly on a path its own write does not pass.
	 */
	public const ENGINE_GATE = 'OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate';

	/**
	 * Ask OpenRegister's review gate directly, for a write path that does not pass it.
	 *
	 * OpenRegister's EML API writes no copy through `FileService::anonymizeDocument()`,
	 * so the EML path asks the same gate before it, and meets the same refusal.
	 *
	 * @param OpenRegisterServiceLocator $locator  Resolver for OpenRegister services.
	 * @param int                        $fileId   The document about to be written.
	 * @param bool|null                  $fourEyes True to require four eyes on this run.
	 *
	 * @return void
	 *
	 * @throws RedactionNotReviewedException When OpenRegister refuses.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function assertReviewed(OpenRegisterServiceLocator $locator, int $fileId, ?bool $fourEyes=null): void {
		try {
			$locator->get(className: self::ENGINE_GATE)->assertMayAnonymise($fileId, $fourEyes);
		} catch (Throwable $e) {
			$refusal = $this->refusalOf(error: $e, fileId: $fileId);
			if ($refusal !== null) {
				throw $refusal;
			}

			throw $e;
		}

	}//end assertReviewed()

	/**
	 * OpenRegister's review refusal as filinq's, also when it arrives wrapped.
	 *
	 * @param Throwable $error  What OpenRegister threw.
	 * @param int       $fileId The document it refused.
	 *
	 * @return RedactionNotReviewedException|null The refusal, or null when it is another error.
	 *
	 * @spec openspec/changes/redaction-guarantees-from-the-engine/tasks.md#task-3
	 */
	public function refusalOf(Throwable $error, int $fileId): ?RedactionNotReviewedException {
		if ($error instanceof RedactionNotReviewedException) {
			return $error;
		}

		if (is_a($error, self::ENGINE_REFUSAL) === true && method_exists($error, 'toRefusal') === true) {
			$refusal = $error->toRefusal();
			$message = (string)($refusal['message'] ?? $error->getMessage());

			return new RedactionNotReviewedException(
				reason: (string)($refusal['reason'] ?? 'review-required'),
				message: $message,
				document: (string)$fileId,
				instruction: $message
			);
		}

		$previous = $error->getPrevious();
		if ($previous === null) {
			return null;
		}

		return $this->refusalOf(error: $previous, fileId: $fileId);

	}//end refusalOf()
}//end class
