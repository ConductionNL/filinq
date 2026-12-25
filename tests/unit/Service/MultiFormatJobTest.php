<?php

/**
 * Unit tests for MultiFormatJob.
 *
 * @category Test
 * @package  OCA\Filinq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Filinq\Tests\Unit\Service;

use OCA\Filinq\Service\MultiFormatJob;
use PHPUnit\Framework\TestCase;

/**
 * The job keeps the template id the caller asked for.
 *
 * @spec openspec/changes/archive/2026-09-29-multi-format-output/tasks.md#task-2.4
 */
class MultiFormatJobTest extends TestCase {

	/**
	 * A slug the caller passed wins over the id the stored template carries.
	 *
	 * @return void
	 */
	public function testTheRequestedSlugWinsOverTheStoredId(): void {
		$job = new MultiFormatJob(
			template: ['id' => 'uuid-1', 'name' => 'Besluit'],
			dataRefs: [],
			formats: ['pdf'],
			options: ['userId' => 'alice'],
			requestedTemplateId: 'besluit'
		);

		$this->assertSame('besluit', $job->templateId());
		$this->assertSame('uuid-1', $job->template['id']);
	}//end testTheRequestedSlugWinsOverTheStoredId()

	/**
	 * Without a requested id the template's own id is used, and none gives ''.
	 *
	 * @return void
	 */
	public function testWithoutARequestedIdTheTemplateIdIsUsed(): void {
		$job = new MultiFormatJob(template: ['id' => 'uuid-1'], dataRefs: [], formats: ['pdf'], options: []);
		$this->assertSame('uuid-1', $job->templateId());

		$none = new MultiFormatJob(template: [], dataRefs: [], formats: ['pdf'], options: []);
		$this->assertSame('', $none->templateId());
	}//end testWithoutARequestedIdTheTemplateIdIsUsed()
}//end class
