<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Gs1;

/** Validation scope for a single carrier. See GS1 element strings for the offline semantic boundary. */
enum Validation
{
    case Structural;
    case Qualified;

    public const GENERAL_SPECIFICATIONS = '26.0.0';

    public const SYNTAX_DICTIONARY = '2026-01-27';
}
