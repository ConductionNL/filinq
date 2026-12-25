<?php

/**
 * The response to retrying a failed case-system delivery.
 *
 * @category  Controller
 * @package   OCA\Filinq\Controller\Support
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

namespace OCA\Filinq\Controller\Support;

use OCA\Filinq\Kernel\Contracts\CaseSystemDeliveryServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use RuntimeException;

/**
 * Runs a delivery retry and maps what it throws to 404, 409 or 500.
 *
 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-deliverys-outcome-is-visible-and-a-failure-can-be-retried-req-gsc-003
 */
class DeliveryRetryAnswer {
	/**
	 * Retry a delivery and answer with the waiting delivery or the refusal.
	 *
	 * @param CaseSystemDeliveryServiceInterface $deliveries The deliveries.
	 * @param string                             $id         The delivery id.
	 *
	 * @return JSONResponse 200 with the waiting delivery; 404 or 409 as the service reports; 500 otherwise.
	 *
	 * @spec openspec/changes/archive/2026-11-25-generate-store-in-case-system/specs/case-system-delivery/spec.md#requirement-a-deliverys-outcome-is-visible-and-a-failure-can-be-retried-req-gsc-003
	 */
	public function answer(CaseSystemDeliveryServiceInterface $deliveries, string $id): JSONResponse {
		try {
			return new JSONResponse($deliveries->retry(id: $id));
		} catch (RuntimeException $e) {
			$status = Http::STATUS_INTERNAL_SERVER_ERROR;
			if (in_array($e->getCode(), [Http::STATUS_NOT_FOUND, Http::STATUS_CONFLICT], true) === true) {
				$status = $e->getCode();
			}

			return new JSONResponse(['error' => $e->getMessage()], $status);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'Delivery not found'], Http::STATUS_NOT_FOUND);
		}

	}//end answer()
}//end class
