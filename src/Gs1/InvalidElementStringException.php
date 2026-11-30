<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1;

use DomainException;
use Stdnum\GenericInvalidReason;
use Stdnum\InputRejection;

/** An element-string refusal retains only its typed reason. */
final class InvalidElementStringException extends DomainException
{
    public function __construct(public readonly GenericInvalidReason|InputRejection $reason)
    {
        parent::__construct('GS1 element string refused ('.$reason->value.').');
    }
}
