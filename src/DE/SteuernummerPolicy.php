<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

enum SteuernummerPolicy
{
    /** Federal representation, without inferring the issue period. */
    case Structural;

    /** Apply the September 2026 office/state checksum to a federal number. */
    case Elster2026Checksum;
}
