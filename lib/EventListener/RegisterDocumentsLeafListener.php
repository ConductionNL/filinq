<?php

/**
 * Filinq RegisterDocumentsLeafListener.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Contributes the `filinq-documents` leaf to OpenRegister's cross-app leaf
 * catalogue (`RegisterLeafProvidersEvent`, ADR-066), so the documents Filinq
 * holds for an object are visible on that object wherever it is shown, and not
 * only on Filinq's own pages.
 *
 * WHY THIS EXISTS. Filinq declared no leaf at all. Its flat case-document list
 * has always been reachable at `GET /api/case-documents/files?register=&schema=
 * &id=`, which takes exactly the object context a leaf is handed, and nothing
 * outside Filinq could reach it. Declaring the schemas as leaf HOSTS
 * (`configuration.linkedTypes`, this change's other half) makes other apps'
 * leaves land on Filinq records; this listener is the opposite direction.
 *
 * RENDER-AND-READ ONLY. The descriptor carries no verb and no provider: the
 * leaf reads the list through Filinq's own authenticated route, under the same
 * access control that route already applies. It is a render surface, so it
 * passes `null` where an `IntegrationProvider` would go.
 *
 * BOTH HALVES OR NEITHER. The render half lives in Filinq's own JS under the
 * SAME id (`src/integrations/registerDocumentsLeaf.js`, shipped as the
 * `filinq-leaves` bundle). `SURFACES` below is written out verbatim rather than
 * left to the host's default, because a half that declares its surfaces by
 * omission is how two registrations of one leaf drift apart without any gate
 * noticing.
 *
 * @category EventListener
 * @package  OCA\Filinq\EventListener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.filinq.app
 *
 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\EventListener;

use OCA\Filinq\Kernel\AppIdentity;
use OCA\OpenRegister\Service\Integration\LeafAvailability;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\Integration\LeafIdentity;
use OCA\OpenRegister\Service\Integration\LeafRendering;

/**
 * Contributes the `filinq-documents` render leaf to OpenRegister.
 *
 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/specs/document-register/spec.md
 */
class RegisterDocumentsLeafListener extends MountedLeafListener {

	/**
	 * The shared leaf id, equal to the JS `register()` id.
	 *
	 * @var string
	 */
	public const LEAF_ID = 'filinq-documents';

	/**
	 * The icon, shared with the JS half.
	 *
	 * @var string
	 */
	public const ICON = 'FileDocumentMultipleOutline';

	/**
	 * The render surfaces this leaf targets — the SAME set, in the same order,
	 * as `src/integrations/registerDocumentsLeaf.js` declares.
	 *
	 * Both dashboard surfaces are deliberately absent: the leaf renders the
	 * documents of ONE object and has nothing to say without one, so offering
	 * it as a dashboard widget would advertise a surface that can only render
	 * empty.
	 *
	 * @var array<int, string>
	 */
	public const SURFACES = [
		'detail-page',
		'single-entity',
	];

	/**
	 * The descriptor this listener contributes, written out in full so the
	 * integration-parity gate can compare it with the JS half.
	 *
	 * @return LeafDescriptor The leaf.
	 *
	 * @spec openspec/changes/archive/2026-11-29-leaf-integrations/tasks.md#task-2-1
	 */
	protected function descriptor(): LeafDescriptor {
		return new LeafDescriptor(
			identity: new LeafIdentity(
				id: self::LEAF_ID,
				label: $this->l10n->t('Documents'),
				icon: self::ICON,
				group: 'documents',
			),
			kinds: [LeafDescriptor::KIND_RENDER_SURFACE],
			availability: new LeafAvailability(requiredApp: AppIdentity::APP_ID),
			// Filinq is Vue 3 and a consuming host may still be Vue 2.7, so
			// the JS half hands over a bare DOM element and roots its own
			// app there. The server half MUST name the same mode under the
			// shared id or the host renders the leaf the wrong way.
			rendering: new LeafRendering(
				surfaces: self::SURFACES,
				referenceType: self::LEAF_ID,
				renderMode: LeafDescriptor::RENDER_MODE_MOUNT,
			),
		);
	}//end descriptor()
}//end class
