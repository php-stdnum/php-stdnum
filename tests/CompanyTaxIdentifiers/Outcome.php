<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CompanyTaxIdentifiers;

use Closure;
use LogicException;

/** Observe the result of a public operation on an independently valid input. */
final class Outcome
{
    public static function of(Closure $operation): mixed
    {
        try {
            return $operation();
        } catch (LogicException $exception) {
            return $exception::class;
        }
    }
}
