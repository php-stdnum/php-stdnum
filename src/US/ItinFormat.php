<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\US;

/** Native presentation of {@see Itin}; Masked hides every digit. */
enum ItinFormat
{
    case Raw;
    case Masked;
    case Separated;
}
