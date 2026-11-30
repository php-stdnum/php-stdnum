<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1;

/** Explicit textual representations of an ordered GS1 AI message. */
enum Representation
{
    case Parenthesized;
    case ElementString;
    case Gs1128Scanner;
}
