<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Integration;

use UnexpectedValueException;

/** A boundary type failure, distinct from a native invalid-number reason. */
final class InputTypeException extends UnexpectedValueException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            'wrong_identifier_type' => 'The object is a different registered identifier type.',
            default => 'The identifier must be a string or an object of the selected identifier type.',
        });
    }
}
