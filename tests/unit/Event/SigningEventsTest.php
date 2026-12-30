<?php

/**
 * Unit tests for the cross-app signing event contract
 *
 * Verifies the filinq-signing-events contract classes: the request event's
 * immutable getters + writable result slot, and the conclusion event's
 * immutable getters + fromRequest() factory.
 *
 * @category  Tests
 * @package   OCA\Filinq\Tests\Unit\Event
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-10-07-filinq-signing-events/specs/filinq-signing-events/spec.md
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Event;

use OCA\Filinq\Event\DocumentSigningRequestedEvent;
use OCA\Filinq\Event\SigningConcludedEventFactory;
use OCA\Filinq\Event\SigningProvenance;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the signing event contract classes.
 *
 * @category Tests
 * @package  OCA\Filinq\Tests\Unit\Event
 * @author   Conduction B.V. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://www.filinq.app
 */
class SigningEventsTest extends TestCase {

	/**
	 * The request event exposes constructed values and a writable result slot.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-request-getters-are-immutable
	 */
	public function testRequestedEventGettersAndResultSlot(): void {
		$event = new DocumentSigningRequestedEvent(
			provenance: new SigningProvenance(
				sourceApp: 'shillinq',
				subjectRegister: 'finance',
				subjectSchema: 'invoice',
				subjectId: 'inv-1',
				externalReference: 'ext-1',
				correlationId: 'corr-1'
			),
			subjectLabel: 'Invoice 1',
			documentReference: 'file-1',
			signers: [['userId' => 'bob']],
			signatureLevel: 'AdES',
			signingMode: 'parallel'
		);

		$this->assertSame('shillinq', $event->getSourceApp());
		$this->assertSame('finance', $event->getSubjectRegister());
		$this->assertSame('invoice', $event->getSubjectSchema());
		$this->assertSame('inv-1', $event->getSubjectId());
		$this->assertSame('Invoice 1', $event->getSubjectLabel());
		$this->assertSame('file-1', $event->getDocumentReference());
		$this->assertSame([['userId' => 'bob']], $event->getSigners());
		$this->assertSame('AdES', $event->getSignatureLevel());
		$this->assertSame('parallel', $event->getSigningMode());
		$this->assertSame('ext-1', $event->getExternalReference());
		$this->assertSame('corr-1', $event->getCorrelationId());

		// Result slot defaults, then writes.
		$this->assertNull($event->getSigningRequestId());
		$this->assertFalse($event->isHandled());

		$event->setSigningRequestId('req-1');
		$event->setHandled(true);
		$this->assertSame('req-1', $event->getSigningRequestId());
		$this->assertTrue($event->isHandled());

	}//end testRequestedEventGettersAndResultSlot()

	/**
	 * fromRequest() maps the persisted request + status onto the conclusion event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-concluded-event-exposes-the-outcome-envelope-to-consumers
	 */
	public function testConcludedEventFromRequest(): void {
		$request = [
			'id' => 'req-9',
			'signerIds' => ['s1', 's2'],
			'signedAt' => '2026-06-15T10:00:00+00:00',
			'sourceApp' => 'shillinq',
			'subjectRegister' => 'finance',
			'subjectSchema' => 'invoice',
			'subjectId' => 'inv-9',
			'externalReference' => 'ext-9',
			'correlationId' => 'corr-9',
		];

		$event = (new SigningConcludedEventFactory())->create(
			request: $request,
			status: 'signed',
			signedDocumentRef: 'file-signed-9'
		);

		$this->assertSame('req-9', $event->getSigningRequestId());
		$this->assertSame('signed', $event->getStatus());
		$this->assertSame('file-signed-9', $event->getSignedDocumentRef());
		$this->assertSame(['s1', 's2'], $event->getSigners());
		$this->assertSame('2026-06-15T10:00:00+00:00', $event->getSignedAt());
		$this->assertSame('shillinq', $event->getSourceApp());
		$this->assertSame('finance', $event->getSubjectRegister());
		$this->assertSame('invoice', $event->getSubjectSchema());
		$this->assertSame('inv-9', $event->getSubjectId());
		$this->assertSame('ext-9', $event->getExternalReference());
		$this->assertSame('corr-9', $event->getCorrelationId());

	}//end testConcludedEventFromRequest()

	/**
	 * An accept-only recipient is listed as accepted, never among the
	 * signers (signing-accept-only-recipient D3); without accepters both
	 * read as before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-signing-accept-only-recipient/tasks.md#2-service-and-routes
	 */
	public function testAnAccepterIsListedAsAcceptedNeverAsASigner(): void {
		$event = (new SigningConcludedEventFactory())->create(
			request: ['id' => 'req-3', 'signerIds' => ['tenant', 'officer', 'landlord'], 'accepterIds' => ['officer']],
			status: 'signed',
			signedDocumentRef: 'file:3@v2'
		);

		$this->assertSame(['tenant', 'landlord'], $event->getSigners());
		$this->assertSame(['officer'], $event->getAccepted());

		$plain = (new SigningConcludedEventFactory())->create(request: ['id' => 'req-4', 'signerIds' => ['s1']], status: 'signed');
		$this->assertSame(['s1'], $plain->getSigners());
		$this->assertSame([], $plain->getAccepted());

	}//end testAnAccepterIsListedAsAcceptedNeverAsASigner()

	/**
	 * fromRequest() tolerates a minimal internal request (no provenance).
	 *
	 * @return void
	 */
	public function testConcludedEventFromMinimalRequest(): void {
		$event = (new SigningConcludedEventFactory())->create(
			request: ['uuid' => 'req-min'],
			status: 'cancelled'
		);

		$this->assertSame('req-min', $event->getSigningRequestId());
		$this->assertSame('cancelled', $event->getStatus());
		$this->assertNull($event->getSignedDocumentRef());
		$this->assertSame([], $event->getSigners());
		$this->assertSame('', $event->getSourceApp());

	}//end testConcludedEventFromMinimalRequest()
	/**
	 * The request event has no setter for a request field: every request field
	 * is a private readonly constructor property, and the only writers are the
	 * result slot (signingRequestId, handled, and the refusal reason added later
	 * for consent refusals).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/filinq-signing-events/spec.md#scenario-request-getters-are-immutable
	 */
	public function testTheRequestEventExposesOnlyTheResultSlotAsWritable(): void {
		$class = new \ReflectionClass(DocumentSigningRequestedEvent::class);

		$writers = [];
		foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->getDeclaringClass()->getName() === DocumentSigningRequestedEvent::class
				&& preg_match('/^(set|with|add|remove|update)[A-Z]/', $method->getName()) === 1
			) {
				$writers[] = $method->getName();
			}
		}

		sort($writers);
		$this->assertSame(expected: ['setHandled', 'setRefusal', 'setSigningRequestId'], actual: $writers);

		$resultSlot = ['signingRequestId', 'handled', 'refusal'];
		foreach ($class->getProperties() as $property) {
			if ($property->getDeclaringClass()->getName() !== DocumentSigningRequestedEvent::class) {
				continue;
			}

			$this->assertFalse($property->isPublic(), $property->getName() . ' must not be public');
			if (in_array($property->getName(), $resultSlot, true) === false) {
				$this->assertTrue($property->isReadOnly(), $property->getName() . ' is a request field and must be readonly');
			}
		}

	}//end testTheRequestEventExposesOnlyTheResultSlotAsWritable()
}//end class
