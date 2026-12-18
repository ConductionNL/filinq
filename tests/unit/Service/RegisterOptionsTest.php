<?php

/**
 * Register Options Test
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

use OCA\Filinq\Service\RegisterOptions;
use PHPUnit\Framework\TestCase;

/**
 * The options point at the register and schema the caller names.
 */
class RegisterOptionsTest extends TestCase
{
    /**
     * Find options carry the register and schema.
     *
     * @return void
     */
    public function testFindPointsAtTheSchema(): void
    {
        $options = (new RegisterOptions())->find(register: 'filinq', schema: 'template');

        $this->assertSame(expected: 'filinq', actual: $options->register);
        $this->assertSame(expected: 'template', actual: $options->schema);
    }//end testFindPointsAtTheSchema()

    /**
     * Save options carry the target and the id.
     *
     * @return void
     */
    public function testSavePointsAtTheSchemaAndId(): void
    {
        $options = (new RegisterOptions())->save(register: 'filinq', schema: 'template', uuid: 't-1');

        $this->assertSame(expected: 'template', actual: $options->target->schema);
        $this->assertSame(expected: 't-1', actual: $options->uuid);
        $this->assertNull(actual: (new RegisterOptions())->save(register: 'filinq', schema: 'template')->uuid);
    }//end testSavePointsAtTheSchemaAndId()

    /**
     * A deletion carries the id and the target.
     *
     * @return void
     */
    public function testDeletionPointsAtTheObject(): void
    {
        $deletion = (new RegisterOptions())->deletion(register: 'filinq', schema: 'consent', uuid: 'c-1');

        $this->assertSame(expected: 'c-1', actual: $deletion->uuid);
        $this->assertSame(expected: 'consent', actual: $deletion->target->schema);
    }//end testDeletionPointsAtTheObject()
}//end class
