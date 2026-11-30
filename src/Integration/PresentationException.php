<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Integration;

use UnexpectedValueException;

/** Safe presentation failure: no identifier, derived value or input-bearing cause. */
final class PresentationException extends UnexpectedValueException
{
    public function __construct(
        public readonly string $reason,
        public readonly ?string $type = null,
    ) {
        parent::__construct('Identifier presentation failed ('.$reason.').');
    }
}
