<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Laravel\Casts;

use UnexpectedValueException;

/** Safe persistence failure; no original value or input-bearing previous exception. */
final class IdentifierCastException extends UnexpectedValueException
{
    public function __construct(
        public readonly string $type,
        public readonly string $reason,
        public readonly string $direction,
    ) {
        parent::__construct('Identifier '.$type.' '.$direction.' failed: '.$reason.'.');
    }
}
