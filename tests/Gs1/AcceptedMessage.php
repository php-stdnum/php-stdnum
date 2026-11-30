<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Gs1\ElementString;
use Stdnum\Gs1\InvalidElementStringException;
use Stdnum\Gs1\Representation;
use Stdnum\Gs1\Validation;

/** A known-positive vector requires success before its representation can be inspected. */
function gs1AcceptedMessage(Closure $construct): ElementString
{
    try {
        return $construct();
    } catch (InvalidElementStringException $e) {
        test()->fail('Expected the qualified input to be accepted, received '.$e->reason->value.'.');
    }
}

function gs1AcceptedElements(array $pairs, Validation $validation): ElementString
{
    return gs1AcceptedMessage(fn () => ElementString::fromElements($pairs, $validation));
}

function gs1AcceptedParse(string $input, Representation $representation, Validation $validation): ElementString
{
    return gs1AcceptedMessage(fn () => ElementString::parse($input, $representation, $validation));
}
