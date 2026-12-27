<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO\Cnp\Symfony;

use Attribute;
use LogicException;
use Symfony\Component\Validator\Constraint;

/**
 * Stops an application that still uses this constraint, which v0.6.0 replaced
 * with {@see \Stdnum\Symfony\Validator\Identifier} and the type `ro.cnp`.
 *
 * Symfony filters attributes by Constraint. Keeping this class in v0.6.x
 * prevents that filter from silently dropping the old check.
 *
 * @deprecated Construction throws. See docs/guide/cnp-migration.md
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class CnpConstraint extends Constraint
{
    /** @throws LogicException always, with the replacement. */
    public function __construct(#[\SensitiveParameter] mixed ...$options)
    {
        throw new LogicException('CnpConstraint no longer validates. Replace it with Stdnum\Symfony\Validator\Identifier and the type "ro.cnp". Move an age or a sex to its requirements. See docs/guide/cnp-migration.md in php-stdnum/php-stdnum.');
    }
}
