<?php

/**
 * Register Options
 *
 * Builds the OpenRegister option objects that point at one register and
 * schema, so a caller names the register and schema and not the value
 * classes it takes to say so.
 *
 * @category  Service
 * @package   OCA\Filinq\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.filinq.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the services that read, save and delete objects
 */

declare(strict_types=1);

namespace OCA\Filinq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

/**
 * The find, save and delete options for objects of one register and schema.
 *
 * @spec exclude infrastructure utility with no feature requirement of its own; it is
 *   exercised through the services that read, save and delete objects
 */
class RegisterOptions
{
    /**
     * Options to find objects of one schema.
     *
     * @param string $register The register slug or id.
     * @param string $schema   The schema slug or id.
     *
     * @return ObjectFindOptions The find options.
     *
     * @spec exclude infrastructure utility; exercised through its callers
     */
    public function find(string $register, string $schema): ObjectFindOptions
    {
        return new ObjectFindOptions(register: $register, schema: $schema);
    }//end find()

    /**
     * Options to save an object of one schema.
     *
     * @param string      $register The register slug or id.
     * @param string      $schema   The schema slug or id.
     * @param string|null $uuid     The object's id when it is saved under one, else null.
     *
     * @return ObjectSaveOptions The save options.
     *
     * @spec exclude infrastructure utility; exercised through its callers
     */
    public function save(string $register, string $schema, ?string $uuid=null): ObjectSaveOptions
    {
        return new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid);
    }//end save()

    /**
     * The deletion of one object of one schema.
     *
     * @param string $register The register slug or id.
     * @param string $schema   The schema slug or id.
     * @param string $uuid     The object's id.
     *
     * @return ObjectDeletion The deletion.
     *
     * @spec exclude infrastructure utility; exercised through its callers
     */
    public function deletion(string $register, string $schema, string $uuid): ObjectDeletion
    {
        return new ObjectDeletion(uuid: $uuid, target: new ObjectFindTarget(register: $register, schema: $schema));
    }//end deletion()
}//end class
